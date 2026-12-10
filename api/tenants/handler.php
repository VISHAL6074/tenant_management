<?php
/**
 * admin/tenant_management/api/tenants/handler.php
 * Renters / Tenants REST CRUD + Profile + Overdue-Guarded Move-Out.
 */

function tm_api_handle_tenants(PDO $pdo, string $method, array $segments): void
{
    $ctx   = tm_api_enforce_gates($pdo, 'tenants', true);
    $subId = (int)$ctx['subscriber_id'];

    $seg1 = $segments[1] ?? '';
    $seg2 = $segments[2] ?? '';
    $renterId = ($seg1 !== '' && ctype_digit((string)$seg1)) ? (int)$seg1 : 0;

    if ($method === 'GET' && $renterId === 0) {
        [$page, $perPage, $offset] = tm_api_pagination_params();
        $status = trim((string)($_GET['status'] ?? 'active'));
        $search = tm_api_clean_str($_GET['search'] ?? '', 120);

        $where = "r.subscriber_id = ? AND r.deleted_at IS NULL";
        $params = [$subId];
        if ($status !== '' && $status !== 'all') {
            $where .= " AND r.status = ?";
            $params[] = $status;
        }
        if ($search !== '') {
            $where .= " AND (r.full_name LIKE ? OR r.father_name LIKE ? OR r.mother_name LIKE ? OR r.mobile_number LIKE ? OR r.id_doc_number LIKE ? OR rm.room_number LIKE ?)";
            $lk = "%{$search}%";
            array_push($params, $lk, $lk, $lk, $lk, $lk, $lk);
        }

        $stCnt = $pdo->prepare("
            SELECT COUNT(DISTINCT r.id)
            FROM tenants_renters r
            LEFT JOIN tenants_room_allocations al ON al.renter_id = r.id AND al.is_active = 1
            LEFT JOIN tenants_rooms rm ON rm.id = al.room_id
            WHERE {$where}
        ");
        $stCnt->execute($params);
        $total = (int)$stCnt->fetchColumn();

        $sql = "
            SELECT r.*,
                   al.id AS active_allocation_id, al.room_id AS active_room_id, al.move_in_date,
                   rm.room_number, fl.floor_name, pr.name AS property_name,
                   ag.monthly_rent AS agreed_rent, ag.security_deposit,
                   COALESCE((SELECT SUM(rh.remaining_balance) FROM tenants_rent_history rh WHERE rh.renter_id = r.id AND rh.subscriber_id = r.subscriber_id AND rh.remaining_balance > 0.009 AND rh.deleted_at IS NULL AND rh.due_date <= CURDATE()), 0) AS total_due
            FROM tenants_renters r
            LEFT JOIN tenants_room_allocations al ON al.renter_id = r.id AND al.is_active = 1 AND al.subscriber_id = r.subscriber_id
            LEFT JOIN tenants_rooms rm ON rm.id = al.room_id
            LEFT JOIN tenants_floors fl ON fl.id = al.floor_id
            LEFT JOIN tenants_properties pr ON pr.id = al.property_id
            LEFT JOIN tenants_rent_agreements ag ON ag.allocation_id = al.id AND ag.is_active = 1
            WHERE {$where}
            ORDER BY r.id DESC
            LIMIT {$perPage} OFFSET {$offset}
        ";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        tm_api_paginated($st->fetchAll(PDO::FETCH_ASSOC) ?: [], $total, $page, $perPage, 'tenants', 'Tenants retrieved');
    }

    if ($method === 'GET' && $renterId > 0) {
        $st = $pdo->prepare("SELECT * FROM tenants_renters WHERE id = ? AND subscriber_id = ? AND deleted_at IS NULL LIMIT 1");
        $st->execute([$renterId, $subId]);
        $renter = $st->fetch(PDO::FETCH_ASSOC);
        if (!$renter) tm_api_error('Tenant not found.', 404, 'NOT_FOUND');

        $stCurr = $pdo->prepare("
            SELECT al.*, p.name AS property_name, f.floor_name, rm.room_number, ag.monthly_rent, ag.security_deposit
            FROM tenants_room_allocations al
            INNER JOIN tenants_properties p ON p.id = al.property_id
            INNER JOIN tenants_floors f ON f.id = al.floor_id
            INNER JOIN tenants_rooms rm ON rm.id = al.room_id
            LEFT JOIN tenants_rent_agreements ag ON ag.allocation_id = al.id AND ag.is_active = 1
            WHERE al.renter_id = ? AND al.subscriber_id = ? AND al.is_active = 1 LIMIT 1
        ");
        $stCurr->execute([$renterId, $subId]);

        $stDocs = $pdo->prepare("SELECT * FROM tenants_renter_documents WHERE renter_id = ? AND subscriber_id = ? AND is_archived = 0 AND deleted_at IS NULL ORDER BY id DESC");
        $stDocs->execute([$renterId, $subId]);

        $stLed = $pdo->prepare("SELECT * FROM tenants_rent_history WHERE renter_id = ? AND subscriber_id = ? AND deleted_at IS NULL ORDER BY billing_year DESC, billing_month DESC LIMIT 24");
        $stLed->execute([$renterId, $subId]);

        tm_api_ok([
            'tenant'             => $renter,
            'current_allocation' => $stCurr->fetch(PDO::FETCH_ASSOC) ?: null,
            'documents'          => $stDocs->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'rent_history'       => $stLed->fetchAll(PDO::FETCH_ASSOC) ?: [],
        ], 'Tenant profile retrieved');
    }

    if ($method === 'POST' && $renterId > 0 && $seg2 === 'move-out') {
        $in = tm_api_read_input();
        $moveOutDate = tm_api_clean_str($in['move_out_date'] ?? date('Y-m-d'), 20) ?: date('Y-m-d');
        $targetStatus = (($in['target_status'] ?? 'moved_out') === 'archived') ? 'archived' : 'moved_out';

        $stDue = $pdo->prepare("SELECT COALESCE(SUM(remaining_balance), 0) FROM tenants_rent_history WHERE renter_id = ? AND subscriber_id = ? AND deleted_at IS NULL AND remaining_balance > 0.009");
        $stDue->execute([$renterId, $subId]);
        $due = round((float)$stDue->fetchColumn(), 2);
        if ($due > 0.009) {
            tm_api_error('Cannot move out: tenant has pending dues of ' . number_format($due, 2), 409, 'OUTSTANDING_BALANCE_BLOCK');
        }

        $pdo->beginTransaction();
        try {
            $stAl = $pdo->prepare("SELECT id, room_id FROM tenants_room_allocations WHERE renter_id = ? AND subscriber_id = ? AND is_active = 1 FOR UPDATE");
            $stAl->execute([$renterId, $subId]);
            foreach ($stAl->fetchAll(PDO::FETCH_ASSOC) as $a) {
                $pdo->prepare("UPDATE tenants_room_allocations SET is_active=0, active_room_lock=NULL, move_out_date=?, close_reason=?, sync_version=sync_version+1 WHERE id=? AND subscriber_id=?")
                    ->execute([$moveOutDate, 'Moved out via API', (int)$a['id'], $subId]);
                $pdo->prepare("UPDATE tenants_rent_agreements SET is_active=0, end_date=?, sync_version=sync_version+1 WHERE allocation_id=? AND subscriber_id=?")
                    ->execute([$moveOutDate, (int)$a['id'], $subId]);
                $pdo->prepare("UPDATE tenants_rooms SET status='vacant', sync_version=sync_version+1 WHERE id=? AND subscriber_id=?")
                    ->execute([(int)$a['room_id'], $subId]);
            }
            $pdo->prepare("UPDATE tenants_renters SET status=?, sync_version=sync_version+1 WHERE id=? AND subscriber_id=?")
                ->execute([$targetStatus, $renterId, $subId]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            tm_api_error($e->getMessage(), 400, 'MOVE_OUT_FAILED');
        }
        tm_audit_log($pdo, $subId, 'api_move_out', 'renter', $renterId);
        tm_api_ok(['id' => $renterId, 'status' => $targetStatus], 'Tenant moved out cleanly');
    }

    if ($method === 'POST' && $renterId === 0) {
        $in       = tm_api_read_input();
        $fullName = tm_api_clean_str($in['full_name'] ?? '', 180);
        $mobile   = tm_api_clean_str($in['mobile_number'] ?? '', 40);
        if ($fullName === '' || $mobile === '') {
            tm_api_error('full_name and mobile_number are required.', 422, 'VALIDATION_ERROR');
        }

        $cuuid = tm_api_clean_str($in['client_uuid'] ?? '', 64) ?: null;
        if ($cuuid) {
            $dup = $pdo->prepare("SELECT * FROM tenants_renters WHERE subscriber_id = ? AND client_uuid = ? LIMIT 1");
            $dup->execute([$subId, $cuuid]);
            if ($ex = $dup->fetch(PDO::FETCH_ASSOC)) {
                tm_api_ok($ex, 'Tenant already synced (idempotent retry)', 200);
            }
        }

        $pdo->beginTransaction();
        try {
            $code = 'RNT-' . date('ym') . '-' . strtoupper(bin2hex(random_bytes(2)));
            $regDate = !empty($in['registration_date']) ? tm_api_clean_str($in['registration_date'], 20) : date('Y-m-d');
            $pdo->prepare("
                INSERT INTO tenants_renters (
                    subscriber_id, renter_code, full_name, father_name, mother_name, mobile_number, email, gender, date_of_birth,
                    permanent_address, emergency_contact_name, emergency_contact_phone, id_doc_type, id_doc_number,
                    registration_date, notes, status, client_uuid, sync_version
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, 1)
            ")->execute([
                $subId, $code, $fullName,
                tm_api_clean_str($in['father_name'] ?? '', 180),
                tm_api_clean_str($in['mother_name'] ?? '', 180),
                $mobile,
                tm_api_clean_str($in['email'] ?? '', 180),
                tm_pick_enum($in['gender'] ?? null, ['', 'male', 'female', 'other'], ''),
                !empty($in['date_of_birth']) ? tm_api_clean_str($in['date_of_birth'], 20) : null,
                tm_api_clean_str($in['permanent_address'] ?? '', 500),
                tm_api_clean_str($in['emergency_contact_name'] ?? '', 140),
                tm_api_clean_str($in['emergency_contact_phone'] ?? '', 40),
                tm_api_clean_str($in['id_doc_type'] ?? 'Aadhaar', 80) ?: 'Aadhaar',
                tm_api_clean_str($in['id_doc_number'] ?? '', 100),
                $regDate,
                tm_api_clean_str($in['notes'] ?? '', 500),
                $cuuid,
            ]);
            $newId = (int)$pdo->lastInsertId();

            $allocInfo = null;
            if (!empty($in['allocate_room_id'])) {
                tm_require_transaction_pin($pdo,$subId,(string)($in['transaction_pin']??''),(string)($in['transaction_username']??''));
                $allocInfo = tm_assign_room_to_renter($pdo, $subId, [
                    'renter_id'                  => $newId,
                    'room_id'                    => (int)$in['allocate_room_id'],
                    'move_in_date'               => $in['move_in_date'] ?? $regDate,
                    'settlement_until_date'      => $in['settlement_until_date'] ?? '',
                    'monthly_rent'               => $in['alloc_monthly_rent'] ?? $in['monthly_rent'] ?? null,
                    'security_deposit'           => $in['security_deposit'] ?? 0,
                    'rent_due_day'               => $in['rent_due_day'] ?? 5,
                    'billing_cycle'              => $in['billing_cycle'] ?? 'monthly',
                    'electricity_billing_method' => $in['electricity_billing_method'] ?? 'unit_based',
                    'initial_meter_reading'      => $in['initial_meter_reading'] ?? 0,
                ]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            tm_api_error($e->getMessage(), 400, 'TENANT_CREATE_FAILED');
        }

        $st = $pdo->prepare("SELECT * FROM tenants_renters WHERE id = ? LIMIT 1");
        $st->execute([$newId]);
        $created = $st->fetch(PDO::FETCH_ASSOC);
        $created['allocation'] = $allocInfo;
        tm_api_ok($created, 'Tenant registered', 201);
    }

    if (($method === 'PUT' || $method === 'PATCH') && $renterId > 0) {
        $in = tm_api_read_input();
        $stEx = $pdo->prepare("SELECT * FROM tenants_renters WHERE id = ? AND subscriber_id = ? AND deleted_at IS NULL LIMIT 1");
        $stEx->execute([$renterId, $subId]);
        $ex = $stEx->fetch(PDO::FETCH_ASSOC);
        if (!$ex) tm_api_error('Tenant not found.', 404, 'NOT_FOUND');

        if (isset($in['base_version']) && (int)$in['base_version'] !== (int)$ex['sync_version']) {
            tm_api_error('Sync version conflict detected on tenant.', 409, 'VERSION_CONFLICT', ['server_record' => $ex]);
        }

        $pdo->prepare("
            UPDATE tenants_renters SET
                full_name=?, father_name=?, mother_name=?, mobile_number=?, email=?, gender=?, date_of_birth=?,
                permanent_address=?, emergency_contact_name=?, emergency_contact_phone=?, id_doc_type=?, id_doc_number=?,
                notes=?, sync_version = sync_version + 1
            WHERE id = ? AND subscriber_id = ?
        ")->execute([
            array_key_exists('full_name', $in) ? tm_api_clean_str($in['full_name'], 180) : $ex['full_name'],
            array_key_exists('father_name', $in) ? tm_api_clean_str($in['father_name'], 180) : $ex['father_name'],
            array_key_exists('mother_name', $in) ? tm_api_clean_str($in['mother_name'], 180) : $ex['mother_name'],
            array_key_exists('mobile_number', $in) ? tm_api_clean_str($in['mobile_number'], 40) : $ex['mobile_number'],
            array_key_exists('email', $in) ? tm_api_clean_str($in['email'], 180) : $ex['email'],
            array_key_exists('gender', $in) ? tm_pick_enum($in['gender'], ['', 'male', 'female', 'other'], $ex['gender']) : $ex['gender'],
            array_key_exists('date_of_birth', $in) ? ($in['date_of_birth'] ?: null) : $ex['date_of_birth'],
            array_key_exists('permanent_address', $in) ? tm_api_clean_str($in['permanent_address'], 500) : $ex['permanent_address'],
            array_key_exists('emergency_contact_name', $in) ? tm_api_clean_str($in['emergency_contact_name'], 140) : $ex['emergency_contact_name'],
            array_key_exists('emergency_contact_phone', $in) ? tm_api_clean_str($in['emergency_contact_phone'], 40) : $ex['emergency_contact_phone'],
            array_key_exists('id_doc_type', $in) ? tm_api_clean_str($in['id_doc_type'], 80) : $ex['id_doc_type'],
            array_key_exists('id_doc_number', $in) ? tm_api_clean_str($in['id_doc_number'], 100) : $ex['id_doc_number'],
            array_key_exists('notes', $in) ? tm_api_clean_str($in['notes'], 500) : $ex['notes'],
            $renterId, $subId,
        ]);
        $stEx->execute([$renterId, $subId]);
        tm_api_ok($stEx->fetch(PDO::FETCH_ASSOC), 'Tenant updated');
    }

    if ($method === 'DELETE' && $renterId > 0) {
        $stDue = $pdo->prepare("SELECT COALESCE(SUM(remaining_balance), 0) FROM tenants_rent_history WHERE renter_id = ? AND subscriber_id = ? AND deleted_at IS NULL AND remaining_balance > 0.009");
        $stDue->execute([$renterId, $subId]);
        if ((float)$stDue->fetchColumn() > 0.009) {
            tm_api_error('Cannot archive tenant with unpaid dues.', 409, 'OUTSTANDING_BALANCE_BLOCK');
        }
        $pdo->prepare("UPDATE tenants_renters SET status='archived', deleted_at=NOW(), sync_version=sync_version+1 WHERE id=? AND subscriber_id=?")
            ->execute([$renterId, $subId]);
        tm_api_ok(['id' => $renterId, 'deleted' => true], 'Tenant archived');
    }

    tm_api_error('Unsupported tenants route.', 404, 'ROUTE_NOT_FOUND');
}
