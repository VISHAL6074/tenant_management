<?php
/**
 * admin/tenant_management/api/agreements/handler.php
 * Room Allocations & Rent Agreements REST API.
 */

function tm_api_handle_agreements(PDO $pdo, string $method, array $segments): void
{
    $ctx = tm_api_enforce_gates($pdo, 'agreements', true);
    $subscriberId = (int)$ctx['subscriber_id'];
    $idParam = $segments[1] ?? '';

    // GET /v1/agreements
    if ($method === 'GET' && $idParam === '') {
        [$page, $perPage, $offset] = tm_api_pagination_params();
        $activeOnly = isset($_GET['active']) ? (int)$_GET['active'] : -1;
        $renterId   = !empty($_GET['renter_id']) ? (int)$_GET['renter_id'] : 0;
        $propId     = !empty($_GET['property_id']) ? (int)$_GET['property_id'] : 0;
        $search     = tm_api_clean_str($_GET['search'] ?? '', 120);

        $where  = "ag.subscriber_id = ? AND ag.deleted_at IS NULL";
        $params = [$subscriberId];
        if ($activeOnly >= 0) {
            $where .= " AND ag.is_active = ?";
            $params[] = $activeOnly ? 1 : 0;
        }
        if ($renterId > 0) {
            $where .= " AND ag.renter_id = ?";
            $params[] = $renterId;
        }
        if ($propId > 0) {
            $where .= " AND al.property_id = ?";
            $params[] = $propId;
        }
        if ($search !== '') {
            $where .= " AND (r.full_name LIKE ? OR rm.room_number LIKE ? OR p.name LIKE ?)";
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like);
        }

        $stCnt = $pdo->prepare("
            SELECT COUNT(*) FROM tenants_rent_agreements ag
            INNER JOIN tenants_room_allocations al ON al.id = ag.allocation_id
            INNER JOIN tenants_renters r ON r.id = ag.renter_id
            INNER JOIN tenants_rooms rm ON rm.id = ag.room_id
            INNER JOIN tenants_properties p ON p.id = al.property_id
            WHERE {$where}
        ");
        $stCnt->execute($params);
        $total = (int)$stCnt->fetchColumn();

        $st = $pdo->prepare("
            SELECT ag.*, al.property_id, al.floor_id, al.move_in_date, al.move_out_date, al.is_active AS allocation_active,
                   r.full_name AS renter_name, r.mobile_number, rm.room_number, rm.room_type, p.name AS property_name, fl.floor_name
            FROM tenants_rent_agreements ag
            INNER JOIN tenants_room_allocations al ON al.id = ag.allocation_id
            INNER JOIN tenants_renters r ON r.id = ag.renter_id
            INNER JOIN tenants_rooms rm ON rm.id = ag.room_id
            INNER JOIN tenants_properties p ON p.id = al.property_id
            INNER JOIN tenants_floors fl ON fl.id = al.floor_id
            WHERE {$where}
            ORDER BY ag.is_active DESC, ag.id DESC
            LIMIT {$perPage} OFFSET {$offset}
        ");
        $st->execute($params);
        tm_api_paginated($st->fetchAll(PDO::FETCH_ASSOC) ?: [], $total, $page, $perPage, 'agreements', 'Agreements fetched successfully.');
    }

    // GET /v1/agreements/{id}
    if ($method === 'GET' && ctype_digit((string)$idParam)) {
        $id = (int)$idParam;
        $st = $pdo->prepare("
            SELECT ag.*, al.property_id, al.floor_id, al.move_in_date, al.move_out_date, al.is_active AS allocation_active,
                   r.full_name AS renter_name, r.mobile_number, rm.room_number, p.name AS property_name, fl.floor_name
            FROM tenants_rent_agreements ag
            INNER JOIN tenants_room_allocations al ON al.id = ag.allocation_id
            INNER JOIN tenants_renters r ON r.id = ag.renter_id
            INNER JOIN tenants_rooms rm ON rm.id = ag.room_id
            INNER JOIN tenants_properties p ON p.id = al.property_id
            INNER JOIN tenants_floors fl ON fl.id = al.floor_id
            WHERE ag.id = ? AND ag.subscriber_id = ? AND ag.deleted_at IS NULL
            LIMIT 1
        ");
        $st->execute([$id, $subscriberId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            tm_api_error('Agreement not found.', 404, 'NOT_FOUND');
        }
        tm_api_ok(['agreement' => $row], 'Agreement fetched successfully.');
    }

    // POST /v1/agreements (assign room + create agreement atomically via shared helper)
    if ($method === 'POST' && $idParam === '') {
        $in = tm_api_read_input();
        $renterId = (int)($in['renter_id'] ?? 0);
        $roomId   = (int)($in['room_id'] ?? 0);
        $uuid     = tm_api_clean_str($in['client_uuid'] ?? '', 64);

        if ($renterId <= 0 || $roomId <= 0) {
            tm_api_error('renter_id and room_id are required.', 422, 'VALIDATION_ERROR');
        }

        if ($uuid !== '') {
            $dup = $pdo->prepare("SELECT * FROM tenants_rent_agreements WHERE subscriber_id = ? AND client_uuid = ? LIMIT 1");
            $dup->execute([$subscriberId, $uuid]);
            if ($row = $dup->fetch(PDO::FETCH_ASSOC)) {
                tm_api_ok(['agreement' => $row, 'idempotent' => true], 'Agreement already created.', 200);
            }
        }

        tm_require_transaction_pin($pdo,$subscriberId,(string)($in['transaction_pin']??''),(string)($in['transaction_username']??''));
        $res = tm_assign_room_to_renter($pdo, $subscriberId, $in);
        if (empty($res['ok'])) {
            tm_api_error((string)($res['error'] ?? 'Could not create agreement.'), 422, 'ALLOCATION_FAILED');
        }

        $agreementId = (int)($res['agreement_id'] ?? 0);
        $allocationId = (int)($res['allocation_id'] ?? 0);
        if ($uuid !== '' && $agreementId > 0) {
            $pdo->prepare("UPDATE tenants_rent_agreements SET client_uuid = ? WHERE id = ? AND subscriber_id = ?")
                ->execute([$uuid, $agreementId, $subscriberId]);
        }

        $st = $pdo->prepare("SELECT * FROM tenants_rent_agreements WHERE id = ? AND subscriber_id = ? LIMIT 1");
        $st->execute([$agreementId, $subscriberId]);
        $agreement = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        tm_api_ok([
            'agreement'     => $agreement,
            'allocation_id' => $allocationId,
            'agreement_id'  => $agreementId,
        ], 'Room assigned and agreement created.', 201);
    }

    // PUT|PATCH /v1/agreements/{id}
    if (in_array($method, ['PUT', 'PATCH'], true) && ctype_digit((string)$idParam)) {
        $id = (int)$idParam;
        $in = tm_api_read_input();

        $st = $pdo->prepare("SELECT * FROM tenants_rent_agreements WHERE id = ? AND subscriber_id = ? AND deleted_at IS NULL LIMIT 1");
        $st->execute([$id, $subscriberId]);
        $existing = $st->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            tm_api_error('Agreement not found.', 404, 'NOT_FOUND');
        }

        if (isset($in['base_version']) && (int)$in['base_version'] !== (int)$existing['sync_version']) {
            tm_api_error('Version conflict detected.', 409, 'VERSION_CONFLICT', ['server_record' => $existing]);
        }

        if (array_intersect(['monthly_rent','security_deposit','rent_due_day','billing_cycle','electricity_billing_method','electricity_rate_override','end_date'], array_keys($in))) tm_require_transaction_pin($pdo,$subscriberId,(string)($in['transaction_pin']??''),(string)($in['transaction_username']??''));
        $monthlyRent  = isset($in['monthly_rent']) ? max(0, (float)$in['monthly_rent']) : (float)$existing['monthly_rent'];
        $securityDep  = isset($in['security_deposit']) ? max(0, (float)$in['security_deposit']) : (float)$existing['security_deposit'];
        $endDate      = array_key_exists('end_date', $in) ? ($in['end_date'] ?: null) : $existing['end_date'];
        $rentDueDay   = isset($in['rent_due_day']) ? max(1, min(28, (int)$in['rent_due_day'])) : (int)$existing['rent_due_day'];
        $billingCycle = tm_pick_enum($in['billing_cycle'] ?? $existing['billing_cycle'], ['monthly', 'quarterly', 'yearly'], 'monthly');
        $elecMethod   = tm_pick_enum($in['electricity_billing_method'] ?? $existing['electricity_billing_method'], ['unit_based', 'fixed', 'included'], 'unit_based');
        $elecRate     = array_key_exists('electricity_rate_override', $in) ? ($in['electricity_rate_override'] !== null && $in['electricity_rate_override'] !== '' ? (float)$in['electricity_rate_override'] : null) : $existing['electricity_rate_override'];
        $termsNotes   = array_key_exists('terms_notes', $in) ? tm_api_clean_str($in['terms_notes'], 2000) : (string)$existing['terms_notes'];

        $pdo->prepare("
            UPDATE tenants_rent_agreements
            SET monthly_rent=?, security_deposit=?, end_date=?, rent_due_day=?, billing_cycle=?,
                electricity_billing_method=?, electricity_rate_override=?, terms_notes=?, sync_version = sync_version + 1
            WHERE id=? AND subscriber_id=?
        ")->execute([$monthlyRent, $securityDep, $endDate, $rentDueDay, $billingCycle, $elecMethod, $elecRate, $termsNotes, $id, $subscriberId]);

        tm_audit_log($pdo,$subscriberId,'update_rent_agreement','agreement',$id,['renter_id'=>(int)$existing['renter_id'],'amount'=>$monthlyRent,'previous_values'=>['monthly_rent'=>(float)$existing['monthly_rent'],'security_deposit'=>(float)$existing['security_deposit'],'rent_due_day'=>(int)$existing['rent_due_day']],'updated_values'=>['monthly_rent'=>$monthlyRent,'security_deposit'=>$securityDep,'rent_due_day'=>$rentDueDay,'end_date'=>$endDate]]);
        $st2 = $pdo->prepare("SELECT * FROM tenants_rent_agreements WHERE id = ? LIMIT 1");
        $st2->execute([$id]);
        tm_api_ok(['agreement' => $st2->fetch(PDO::FETCH_ASSOC)], 'Agreement updated successfully.');
    }

    tm_api_error('Agreement endpoint or method not found.', 404, 'NOT_FOUND');
}
