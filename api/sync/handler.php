<?php
/**
 * admin/tenant_management/api/sync/handler.php
 * Complete Offline-First Synchronization Engine (Device Reg, Dependency-Ordered Push, Cursor Pull, Conflict Resolution).
 */

function tm_sync_canonical_entity(string $entity): string
{
    $map = [
        'setting'                 => 'settings',
        'settings'                => 'settings',
        'property'                => 'properties',
        'properties'              => 'properties',
        'floor'                   => 'floors',
        'floors'                  => 'floors',
        'room'                    => 'rooms',
        'rooms'                   => 'rooms',
        'unit'                    => 'rooms',
        'units'                   => 'rooms',
        'renter'                  => 'renters',
        'renters'                 => 'renters',
        'tenant'                  => 'renters',
        'tenants'                 => 'renters',
        'document'                => 'renter_documents',
        'documents'               => 'renter_documents',
        'renter_document'         => 'renter_documents',
        'renter_documents'        => 'renter_documents',
        'allocation'              => 'room_allocations',
        'allocations'             => 'room_allocations',
        'room_allocation'         => 'room_allocations',
        'room_allocations'        => 'room_allocations',
        'agreement'               => 'rent_agreements',
        'agreements'              => 'rent_agreements',
        'rent_agreement'          => 'rent_agreements',
        'rent_agreements'         => 'rent_agreements',
        'charge_type'             => 'additional_charge_types',
        'charge_types'            => 'additional_charge_types',
        'additional_charge_type'  => 'additional_charge_types',
        'additional_charge_types' => 'additional_charge_types',
        'charge_rule'             => 'charge_rules',
        'charge_rules'            => 'charge_rules',
        'electricity_reading'     => 'electricity_readings',
        'electricity_readings'    => 'electricity_readings',
        'charge'                  => 'additional_charges',
        'charges'                 => 'additional_charges',
        'additional_charge'       => 'additional_charges',
        'additional_charges'      => 'additional_charges',
        'rent_history'            => 'rent_history',
        'payment'                 => 'rent_payments',
        'payments'                => 'rent_payments',
        'rent_payment'            => 'rent_payments',
        'rent_payments'           => 'rent_payments',
    ];
    $k = strtolower(trim($entity));
    return $map[$k] ?? $k;
}

function tm_sync_entity_meta(): array
{
    return [
        'settings'                => ['table' => 'tenants_settings',                'priority' => 1,  'soft_archive_col' => null],
        'properties'              => ['table' => 'tenants_properties',              'priority' => 2,  'soft_archive_col' => 'is_archived'],
        'floors'                  => ['table' => 'tenants_floors',                  'priority' => 3,  'soft_archive_col' => 'is_archived'],
        'rooms'                   => ['table' => 'tenants_rooms',                   'priority' => 4,  'soft_archive_col' => 'is_archived'],
        'renters'                 => ['table' => 'tenants_renters',                 'priority' => 5,  'soft_archive_col' => null],
        'renter_documents'        => ['table' => 'tenants_renter_documents',        'priority' => 6,  'soft_archive_col' => 'is_archived'],
        'room_allocations'        => ['table' => 'tenants_room_allocations',        'priority' => 7,  'soft_archive_col' => null],
        'rent_agreements'         => ['table' => 'tenants_rent_agreements',         'priority' => 8,  'soft_archive_col' => null],
        'additional_charge_types' => ['table' => 'tenants_additional_charge_types', 'priority' => 9,  'soft_archive_col' => null],
        'charge_rules'            => ['table' => 'tenants_charge_rules',            'priority' => 10, 'soft_archive_col' => null],
        'electricity_readings'    => ['table' => 'tenants_electricity_readings',    'priority' => 11, 'soft_archive_col' => null],
        'additional_charges'      => ['table' => 'tenants_additional_charges',      'priority' => 12, 'soft_archive_col' => null],
        'rent_history'            => ['table' => 'tenants_rent_history',            'priority' => 13, 'soft_archive_col' => null],
        'rent_payments'           => ['table' => 'tenants_rent_payments',           'priority' => 14, 'soft_archive_col' => null],
    ];
}

function tm_sync_resolve_parent_id(PDO $pdo, int $subscriberId, array &$uuidMap, string $entity, $directId, $clientUuid): int
{
    $id = (int)$directId;
    if ($id > 0) return $id;
    $cu = trim((string)$clientUuid);
    if ($cu === '') return 0;
    if (!empty($uuidMap[$entity][$cu])) {
        return (int)$uuidMap[$entity][$cu];
    }
    $meta = tm_sync_entity_meta();
    if (!isset($meta[$entity])) return 0;
    $tbl = $meta[$entity]['table'];
    $st = $pdo->prepare("SELECT id FROM `{$tbl}` WHERE subscriber_id = ? AND client_uuid = ? LIMIT 1");
    $st->execute([$subscriberId, $cu]);
    $found = (int)$st->fetchColumn();
    if ($found > 0) {
        $uuidMap[$entity][$cu] = $found;
    }
    return $found;
}

function tm_sync_find_existing(PDO $pdo, string $table, int $subscriberId, int $serverId, string $clientUuid): ?array
{
    if ($serverId > 0) {
        $st = $pdo->prepare("SELECT * FROM `{$table}` WHERE id = ? AND subscriber_id = ? LIMIT 1");
        $st->execute([$serverId, $subscriberId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) return $row;
    }
    if ($clientUuid !== '') {
        $st = $pdo->prepare("SELECT * FROM `{$table}` WHERE subscriber_id = ? AND client_uuid = ? LIMIT 1");
        $st->execute([$subscriberId, $clientUuid]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) return $row;
    }
    return null;
}

function tm_sync_apply_operation(PDO $pdo, int $subscriberId, string $userId, string $entity, string $op, array $opItem, array &$uuidMap, string $now): array
{
    $meta       = tm_sync_entity_meta();
    $table      = $meta[$entity]['table'];
    $clientUuid = tm_api_clean_str($opItem['client_uuid'] ?? ($opItem['payload']['client_uuid'] ?? ''), 64);
    $serverId   = (int)($opItem['server_id'] ?? ($opItem['payload']['id'] ?? 0));
    $hasBaseVer = array_key_exists('base_version', $opItem) && $opItem['base_version'] !== null && $opItem['base_version'] !== '';
    $baseVer    = $hasBaseVer ? (int)$opItem['base_version'] : 0;
    $p          = is_array($opItem['payload'] ?? null) ? $opItem['payload'] : [];

    // Reject cross-subscriber payload tampering
    if (isset($p['subscriber_id']) && (int)$p['subscriber_id'] > 0 && (int)$p['subscriber_id'] !== $subscriberId) {
        return ['outcome' => 'error', 'code' => 'FORBIDDEN_SUBSCRIBER', 'message' => 'Payload subscriber_id does not match authenticated account.'];
    }

    // ---- DELETE ----
    if ($op === 'delete') {
        if ($entity === 'rent_payments' || $entity === 'rent_history' || $entity === 'settings') {
            return ['outcome' => 'error', 'code' => 'IMMUTABLE_ENTITY', 'message' => "Deleting {$entity} directly via sync is disabled."];
        }
        $existing = tm_sync_find_existing($pdo, $table, $subscriberId, $serverId, $clientUuid);
        if (!$existing) {
            return ['outcome' => 'applied', 'server_id' => $serverId, 'sync_version' => 0, 'deduplicated' => true];
        }
        if ($hasBaseVer && (int)$existing['sync_version'] !== $baseVer) {
            return [
                'outcome'        => 'conflict',
                'server_id'      => (int)$existing['id'],
                'base_version'   => $baseVer,
                'server_version' => (int)$existing['sync_version'],
                'server_record'  => $existing,
                'client_payload' => $p,
            ];
        }
        $id = (int)$existing['id'];
        if ($entity === 'properties') {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM tenants_rooms WHERE property_id = ? AND subscriber_id = ? AND status = 'occupied' AND deleted_at IS NULL");
            $chk->execute([$id, $subscriberId]);
            if ((int)$chk->fetchColumn() > 0) {
                return ['outcome' => 'error', 'code' => 'PROPERTY_OCCUPIED', 'message' => 'Cannot delete property with occupied rooms.'];
            }
        }
        if ($entity === 'rooms') {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM tenants_room_allocations WHERE room_id = ? AND subscriber_id = ? AND is_active = 1");
            $chk->execute([$id, $subscriberId]);
            if ((int)$chk->fetchColumn() > 0) {
                return ['outcome' => 'error', 'code' => 'ROOM_OCCUPIED', 'message' => 'Cannot delete occupied room.'];
            }
        }
        $extraSet = '';
        if ($meta[$entity]['soft_archive_col'] === 'is_archived') $extraSet = ', is_archived = 1';
        if ($entity === 'charge_rules') $extraSet = ', is_active = 0';
        if ($entity === 'additional_charge_types') $extraSet = ', is_enabled = 0';
        $pdo->prepare("UPDATE `{$table}` SET deleted_at = ?, updated_at = ?, sync_version = sync_version + 1{$extraSet} WHERE id = ? AND subscriber_id = ?")
            ->execute([$now, $now, $id, $subscriberId]);
        return ['outcome' => 'applied', 'server_id' => $id, 'sync_version' => ((int)$existing['sync_version'] + 1), 'deduplicated' => false];
    }

    // ---- CREATE or UPDATE ----
    // Idempotency for CREATE when client_uuid already exists on server
    if ($op === 'create' && $clientUuid !== '') {
        $dup = tm_sync_find_existing($pdo, $table, $subscriberId, 0, $clientUuid);
        if ($dup) {
            $uuidMap[$entity][$clientUuid] = (int)$dup['id'];
            return ['outcome' => 'applied', 'server_id' => (int)$dup['id'], 'sync_version' => (int)$dup['sync_version'], 'deduplicated' => true];
        }
    }

    if ($op === 'update') {
        $existing = tm_sync_find_existing($pdo, $table, $subscriberId, $serverId, $clientUuid);
        if (!$existing) {
            return ['outcome' => 'error', 'code' => 'NOT_FOUND', 'message' => "Server record not found for {$entity} update."];
        }
        if ($hasBaseVer && (int)$existing['sync_version'] !== $baseVer) {
            return [
                'outcome'        => 'conflict',
                'server_id'      => (int)$existing['id'],
                'base_version'   => $baseVer,
                'server_version' => (int)$existing['sync_version'],
                'server_record'  => $existing,
                'client_payload' => $p,
            ];
        }
    }

    // Entity-specific persistence
    if ($entity === 'properties') {
        $name = tm_api_clean_str($p['name'] ?? ($existing['name'] ?? ''), 180);
        if ($name === '') return ['outcome' => 'error', 'code' => 'VALIDATION_ERROR', 'message' => 'Property name is required.'];
        $code  = tm_api_clean_str($p['property_code'] ?? ($existing['property_code'] ?? ''), 40);
        $addr  = tm_api_clean_str($p['address'] ?? ($existing['address'] ?? ''), 1000);
        $city  = tm_api_clean_str($p['city'] ?? ($existing['city'] ?? ''), 100);
        $state = tm_api_clean_str($p['state'] ?? ($existing['state'] ?? ''), 100);
        $pin   = tm_api_clean_str($p['postal_code'] ?? ($existing['postal_code'] ?? ''), 25);
        $desc  = tm_api_clean_str($p['description'] ?? ($existing['description'] ?? ''), 2000);
        $cp    = tm_api_clean_str($p['contact_person'] ?? ($existing['contact_person'] ?? ''), 140);
        $cph   = tm_api_clean_str($p['contact_phone'] ?? ($existing['contact_phone'] ?? ''), 50);
        $cem   = tm_api_clean_str($p['contact_email'] ?? ($existing['contact_email'] ?? ''), 160);

        if ($op === 'create') {
            $pdo->prepare("
                INSERT INTO tenants_properties
                    (subscriber_id, client_uuid, name, property_code, address, city, state, postal_code, description, contact_person, contact_phone, contact_email, sync_version, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
            ")->execute([$subscriberId, $clientUuid ?: null, $name, $code, $addr, $city, $state, $pin, $desc, $cp, $cph, $cem, $now]);
            $id = (int)$pdo->lastInsertId();
            if ($clientUuid !== '') $uuidMap['properties'][$clientUuid] = $id;
            return ['outcome' => 'applied', 'server_id' => $id, 'sync_version' => 1, 'deduplicated' => false];
        } else {
            $id = (int)$existing['id'];
            $pdo->prepare("
                UPDATE tenants_properties
                SET name=?, property_code=?, address=?, city=?, state=?, postal_code=?, description=?, contact_person=?, contact_phone=?, contact_email=?, sync_version = sync_version + 1, updated_at = ?
                WHERE id=? AND subscriber_id=?
            ")->execute([$name, $code, $addr, $city, $state, $pin, $desc, $cp, $cph, $cem, $now, $id, $subscriberId]);
            return ['outcome' => 'applied', 'server_id' => $id, 'sync_version' => ((int)$existing['sync_version'] + 1), 'deduplicated' => false];
        }
    }

    if ($entity === 'floors') {
        $propId = tm_sync_resolve_parent_id($pdo, $subscriberId, $uuidMap, 'properties', $p['property_id'] ?? ($existing['property_id'] ?? 0), $p['property_client_uuid'] ?? '');
        $fName  = tm_api_clean_str($p['floor_name'] ?? ($existing['floor_name'] ?? ''), 100);
        if ($propId <= 0 || $fName === '') return ['outcome' => 'error', 'code' => 'VALIDATION_ERROR', 'message' => 'property_id and floor_name are required for floor.'];
        $fNum  = tm_api_clean_str($p['floor_number'] ?? ($existing['floor_number'] ?? '1'), 30);
        $sort  = (int)($p['sort_order'] ?? ($existing['sort_order'] ?? 1));
        $notes = tm_api_clean_str($p['notes'] ?? ($existing['notes'] ?? ''), 255);

        if ($op === 'create') {
            $pdo->prepare("INSERT INTO tenants_floors (subscriber_id, client_uuid, property_id, floor_name, floor_number, sort_order, notes, sync_version, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)")
                ->execute([$subscriberId, $clientUuid ?: null, $propId, $fName, $fNum, $sort, $notes, $now]);
            $id = (int)$pdo->lastInsertId();
            if ($clientUuid !== '') $uuidMap['floors'][$clientUuid] = $id;
            return ['outcome' => 'applied', 'server_id' => $id, 'sync_version' => 1, 'deduplicated' => false];
        } else {
            $id = (int)$existing['id'];
            $pdo->prepare("UPDATE tenants_floors SET floor_name=?, floor_number=?, sort_order=?, notes=?, sync_version = sync_version + 1, updated_at = ? WHERE id=? AND subscriber_id=?")
                ->execute([$fName, $fNum, $sort, $notes, $now, $id, $subscriberId]);
            return ['outcome' => 'applied', 'server_id' => $id, 'sync_version' => ((int)$existing['sync_version'] + 1), 'deduplicated' => false];
        }
    }

    if ($entity === 'rooms') {
        $propId = tm_sync_resolve_parent_id($pdo, $subscriberId, $uuidMap, 'properties', $p['property_id'] ?? ($existing['property_id'] ?? 0), $p['property_client_uuid'] ?? '');
        $flrId  = tm_sync_resolve_parent_id($pdo, $subscriberId, $uuidMap, 'floors', $p['floor_id'] ?? ($existing['floor_id'] ?? 0), $p['floor_client_uuid'] ?? '');
        $rNum   = tm_api_clean_str($p['room_number'] ?? ($existing['room_number'] ?? ''), 50);
        if ($propId <= 0 || $flrId <= 0 || $rNum === '') return ['outcome' => 'error', 'code' => 'VALIDATION_ERROR', 'message' => 'property_id, floor_id, and room_number are required.'];
        $rType  = tm_api_clean_str($p['room_type'] ?? ($existing['room_type'] ?? 'Single'), 80);
        $rent   = max(0, (float)($p['monthly_rent'] ?? ($existing['monthly_rent'] ?? 0)));
        $status = tm_pick_enum($p['status'] ?? ($existing['status'] ?? 'vacant'), ['vacant', 'occupied', 'reserved', 'maintenance'], 'vacant');
        $desc   = tm_api_clean_str($p['description'] ?? ($existing['description'] ?? ''), 1500);

        if ($op === 'create') {
            $pdo->prepare("INSERT INTO tenants_rooms (subscriber_id, client_uuid, property_id, floor_id, room_number, room_type, monthly_rent, status, description, sync_version, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)")
                ->execute([$subscriberId, $clientUuid ?: null, $propId, $flrId, $rNum, $rType, $rent, $status, $desc, $now]);
            $id = (int)$pdo->lastInsertId();
            if ($clientUuid !== '') $uuidMap['rooms'][$clientUuid] = $id;
            return ['outcome' => 'applied', 'server_id' => $id, 'sync_version' => 1, 'deduplicated' => false];
        } else {
            $id = (int)$existing['id'];
            $pdo->prepare("UPDATE tenants_rooms SET room_number=?, room_type=?, monthly_rent=?, status=?, description=?, sync_version = sync_version + 1, updated_at = ? WHERE id=? AND subscriber_id=?")
                ->execute([$rNum, $rType, $rent, $status, $desc, $now, $id, $subscriberId]);
            return ['outcome' => 'applied', 'server_id' => $id, 'sync_version' => ((int)$existing['sync_version'] + 1), 'deduplicated' => false];
        }
    }

    if ($entity === 'renters') {
        $name   = tm_api_clean_str($p['full_name'] ?? ($existing['full_name'] ?? ''), 180);
        $mobile = tm_api_clean_str($p['mobile_number'] ?? ($existing['mobile_number'] ?? ''), 40);
        if ($name === '' || $mobile === '') return ['outcome' => 'error', 'code' => 'VALIDATION_ERROR', 'message' => 'full_name and mobile_number are required.'];
        $fName  = tm_api_clean_str($p['father_name'] ?? ($existing['father_name'] ?? ''), 180);
        $mName  = tm_api_clean_str($p['mother_name'] ?? ($existing['mother_name'] ?? ''), 180);
        $email  = tm_api_clean_str($p['email'] ?? ($existing['email'] ?? ''), 180);
        $gender = tm_pick_enum($p['gender'] ?? ($existing['gender'] ?? ''), ['', 'male', 'female', 'other'], '');
        $dob    = array_key_exists('date_of_birth', $p) ? ($p['date_of_birth'] ?: null) : ($existing['date_of_birth'] ?? null);
        $addr   = tm_api_clean_str($p['permanent_address'] ?? ($existing['permanent_address'] ?? ''), 1500);
        $ecName = tm_api_clean_str($p['emergency_contact_name'] ?? ($existing['emergency_contact_name'] ?? ''), 140);
        $ecPh   = tm_api_clean_str($p['emergency_contact_phone'] ?? ($existing['emergency_contact_phone'] ?? ''), 40);
        $idType = tm_api_clean_str($p['id_doc_type'] ?? ($existing['id_doc_type'] ?? 'Aadhaar'), 80);
        $idNum  = tm_api_clean_str($p['id_doc_number'] ?? ($existing['id_doc_number'] ?? ''), 100);
        $regDt  = tm_api_clean_str($p['registration_date'] ?? ($existing['registration_date'] ?? date('Y-m-d')), 10) ?: date('Y-m-d');
        $notes  = tm_api_clean_str($p['notes'] ?? ($existing['notes'] ?? ''), 2000);

        if ($op === 'create') {
            $code = 'RNT-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
            $pdo->prepare("
                INSERT INTO tenants_renters
                    (subscriber_id, client_uuid, renter_code, full_name, father_name, mother_name, mobile_number, email, gender, date_of_birth,
                     permanent_address, emergency_contact_name, emergency_contact_phone, id_doc_type, id_doc_number, registration_date, notes, sync_version, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
            ")->execute([$subscriberId, $clientUuid ?: null, $code, $name, $fName, $mName, $mobile, $email, $gender, $dob, $addr, $ecName, $ecPh, $idType, $idNum, $regDt, $notes, $now]);
            $id = (int)$pdo->lastInsertId();
            if ($clientUuid !== '') $uuidMap['renters'][$clientUuid] = $id;

            // Optional inline room assignment if room_id / room_client_uuid provided
            $rmId = tm_sync_resolve_parent_id($pdo, $subscriberId, $uuidMap, 'rooms', $p['room_id'] ?? 0, $p['room_client_uuid'] ?? '');
            if ($rmId > 0) {
                tm_require_transaction_pin($pdo,$subscriberId,(string)($p['transaction_pin']??''),(string)($p['transaction_username']??''));
                $allocRes = tm_assign_room_to_renter($pdo, $subscriberId, [
                    'renter_id'         => $id,
                    'room_id'           => $rmId,
                    'monthly_rent'      => $p['monthly_rent'] ?? null,
                    'security_deposit'  => $p['security_deposit'] ?? 0,
                    'move_in_date'      => $p['move_in_date'] ?? $regDt,
                    'settlement_until_date' => $p['settlement_until_date'] ?? '',
                    'rent_due_day'      => $p['rent_due_day'] ?? 5,
                ]);
                if (!empty($allocRes['allocation_id']) && !empty($p['allocation_client_uuid'])) {
                    $cuAl = tm_api_clean_str($p['allocation_client_uuid'], 64);
                    $pdo->prepare("UPDATE tenants_room_allocations SET client_uuid = ? WHERE id = ?")->execute([$cuAl, (int)$allocRes['allocation_id']]);
                    $uuidMap['room_allocations'][$cuAl] = (int)$allocRes['allocation_id'];
                }
            }
            return ['outcome' => 'applied', 'server_id' => $id, 'sync_version' => 1, 'deduplicated' => false];
        } else {
            $id = (int)$existing['id'];
            $pdo->prepare("
                UPDATE tenants_renters
                SET full_name=?, father_name=?, mother_name=?, mobile_number=?, email=?, gender=?, date_of_birth=?,
                    permanent_address=?, emergency_contact_name=?, emergency_contact_phone=?, id_doc_type=?, id_doc_number=?, notes=?,
                    sync_version = sync_version + 1, updated_at = ?
                WHERE id=? AND subscriber_id=?
            ")->execute([$name, $fName, $mName, $mobile, $email, $gender, $dob, $addr, $ecName, $ecPh, $idType, $idNum, $notes, $now, $id, $subscriberId]);
            return ['outcome' => 'applied', 'server_id' => $id, 'sync_version' => ((int)$existing['sync_version'] + 1), 'deduplicated' => false];
        }
    }

    if ($entity === 'rent_agreements') {
        if ($op === 'create') {
            $renterId = tm_sync_resolve_parent_id($pdo, $subscriberId, $uuidMap, 'renters', $p['renter_id'] ?? 0, $p['renter_client_uuid'] ?? '');
            $roomId   = tm_sync_resolve_parent_id($pdo, $subscriberId, $uuidMap, 'rooms', $p['room_id'] ?? 0, $p['room_client_uuid'] ?? '');
            tm_require_transaction_pin($pdo,$subscriberId,(string)($p['transaction_pin']??''),(string)($p['transaction_username']??''));
            $res = tm_assign_room_to_renter($pdo, $subscriberId, array_merge($p, ['renter_id' => $renterId, 'room_id' => $roomId]));
            if (empty($res['ok'])) return ['outcome' => 'error', 'code' => 'ALLOCATION_FAILED', 'message' => (string)($res['error'] ?? 'Agreement failed.')];
            $agId = (int)$res['agreement_id'];
            $alId = (int)$res['allocation_id'];
            if ($clientUuid !== '' && $agId > 0) {
                $pdo->prepare("UPDATE tenants_rent_agreements SET client_uuid = ?, updated_at = ? WHERE id = ?")->execute([$clientUuid, $now, $agId]);
                $uuidMap['rent_agreements'][$clientUuid] = $agId;
            }
            if (!empty($p['allocation_client_uuid']) && $alId > 0) {
                $cuAl = tm_api_clean_str($p['allocation_client_uuid'], 64);
                $pdo->prepare("UPDATE tenants_room_allocations SET client_uuid = ?, updated_at = ? WHERE id = ?")->execute([$cuAl, $now, $alId]);
                $uuidMap['room_allocations'][$cuAl] = $alId;
            }
            return ['outcome' => 'applied', 'server_id' => $agId, 'sync_version' => 1, 'deduplicated' => false];
        } else {
            tm_require_transaction_pin($pdo,$subscriberId,(string)($p['transaction_pin']??''),(string)($p['transaction_username']??''));
            $id = (int)$existing['id'];
            $rent = isset($p['monthly_rent']) ? max(0, (float)$p['monthly_rent']) : (float)$existing['monthly_rent'];
            $dep  = isset($p['security_deposit']) ? max(0, (float)$p['security_deposit']) : (float)$existing['security_deposit'];
            $due  = isset($p['rent_due_day']) ? max(1, min(28, (int)$p['rent_due_day'])) : (int)$existing['rent_due_day'];
            $notes = array_key_exists('terms_notes', $p) ? tm_api_clean_str($p['terms_notes'], 2000) : (string)$existing['terms_notes'];
            $pdo->prepare("UPDATE tenants_rent_agreements SET monthly_rent=?, security_deposit=?, rent_due_day=?, terms_notes=?, sync_version = sync_version + 1, updated_at = ? WHERE id=? AND subscriber_id=?")
                ->execute([$rent, $dep, $due, $notes, $now, $id, $subscriberId]);
            return ['outcome' => 'applied', 'server_id' => $id, 'sync_version' => ((int)$existing['sync_version'] + 1), 'deduplicated' => false];
        }
    }

    if ($entity === 'additional_charge_types') {
        $name = tm_api_clean_str($p['name'] ?? ($existing['name'] ?? ''), 120);
        if ($name === '') return ['outcome' => 'error', 'code' => 'VALIDATION_ERROR', 'message' => 'Charge type name is required.'];
        $mode = tm_pick_enum($p['charge_mode'] ?? ($existing['charge_mode'] ?? 'fixed'), ['fixed', 'variable'], 'fixed');
        $freq = tm_pick_enum($p['frequency'] ?? ($existing['frequency'] ?? 'recurring'), ['recurring', 'one_time'], 'recurring');
        $amt  = max(0, (float)($p['default_amount'] ?? ($existing['default_amount'] ?? 0)));
        if ($op === 'create') {
            $pdo->prepare("INSERT INTO tenants_additional_charge_types (subscriber_id, client_uuid, name, charge_mode, frequency, default_amount, sync_version, updated_at) VALUES (?, ?, ?, ?, ?, ?, 1, ?)")
                ->execute([$subscriberId, $clientUuid ?: null, $name, $mode, $freq, $amt, $now]);
            $id = (int)$pdo->lastInsertId();
            if ($clientUuid !== '') $uuidMap['additional_charge_types'][$clientUuid] = $id;
            return ['outcome' => 'applied', 'server_id' => $id, 'sync_version' => 1, 'deduplicated' => false];
        } else {
            $id = (int)$existing['id'];
            $pdo->prepare("UPDATE tenants_additional_charge_types SET name=?, charge_mode=?, frequency=?, default_amount=?, sync_version = sync_version + 1, updated_at = ? WHERE id=? AND subscriber_id=?")
                ->execute([$name, $mode, $freq, $amt, $now, $id, $subscriberId]);
            return ['outcome' => 'applied', 'server_id' => $id, 'sync_version' => ((int)$existing['sync_version'] + 1), 'deduplicated' => false];
        }
    }

    if ($entity === 'electricity_readings') {
        if ($op === 'update') return ['outcome' => 'error', 'code' => 'APPEND_ONLY', 'message' => 'Electricity readings are append-only; push a correction record instead.'];
        $roomId  = tm_sync_resolve_parent_id($pdo, $subscriberId, $uuidMap, 'rooms', $p['room_id'] ?? 0, $p['room_client_uuid'] ?? '');
        $rntId   = tm_sync_resolve_parent_id($pdo, $subscriberId, $uuidMap, 'renters', $p['renter_id'] ?? 0, $p['renter_client_uuid'] ?? '');
        $allocId = tm_sync_resolve_parent_id($pdo, $subscriberId, $uuidMap, 'room_allocations', $p['allocation_id'] ?? 0, $p['allocation_client_uuid'] ?? '');
        tm_require_transaction_pin($pdo,$subscriberId,(string)($p['transaction_pin']??''),(string)($p['transaction_username']??''));
        $calc = tm_record_electricity_reading($pdo, $subscriberId, array_merge($p, [
            'room_id' => $roomId, 'renter_id' => $rntId ?: null, 'allocation_id' => $allocId ?: null,
        ]));
        $id = (int)$calc['id'];
        if ($clientUuid !== '' && $id > 0) {
            $pdo->prepare("UPDATE tenants_electricity_readings SET client_uuid = ?, updated_at = ? WHERE id = ?")->execute([$clientUuid, $now, $id]);
            $uuidMap['electricity_readings'][$clientUuid] = $id;
        }
        return ['outcome' => 'applied', 'server_id' => $id, 'sync_version' => 1, 'deduplicated' => false];
    }

    if ($entity === 'additional_charges') {
        if ($op === 'update') return ['outcome' => 'error', 'code' => 'APPEND_ONLY', 'message' => 'Applied additional charges are ledger entries; add a discount/charge offset instead.'];
        tm_require_transaction_pin($pdo,$subscriberId,(string)($p['transaction_pin']??''),(string)($p['transaction_username']??''));
        $allocId = tm_sync_resolve_parent_id($pdo, $subscriberId, $uuidMap, 'room_allocations', $p['allocation_id'] ?? 0, $p['allocation_client_uuid'] ?? '');
        if ($allocId <= 0) return ['outcome' => 'error', 'code' => 'VALIDATION_ERROR', 'message' => 'allocation_id is required for additional_charges.'];
        $year  = (int)($p['billing_year'] ?? date('Y'));
        $month = (int)($p['billing_month'] ?? date('n'));
        $cName = tm_api_clean_str($p['charge_name'] ?? '', 140);
        $amt   = round(max(0, (float)($p['amount'] ?? 0)), 2);
        $kind  = tm_pick_enum($p['entry_kind'] ?? 'charge', ['charge', 'discount'], 'charge');
        if ($cName === '' || $amt <= 0) return ['outcome' => 'error', 'code' => 'VALIDATION_ERROR', 'message' => 'charge_name and positive amount required.'];

        $stAl = $pdo->prepare("SELECT * FROM tenants_room_allocations WHERE id = ? AND subscriber_id = ? LIMIT 1");
        $stAl->execute([$allocId, $subscriberId]);
        $alloc = $stAl->fetch(PDO::FETCH_ASSOC);
        if (!$alloc) return ['outcome' => 'error', 'code' => 'NOT_FOUND', 'message' => 'Allocation not found.'];
        $ledger = tm_sync_renter_ledger_for_period($pdo, $subscriberId, $allocId, $year, $month);
        $ctId = tm_sync_resolve_parent_id($pdo, $subscriberId, $uuidMap, 'additional_charge_types', $p['charge_type_id'] ?? 0, $p['charge_type_client_uuid'] ?? '') ?: null;

        $pdo->prepare("
            INSERT INTO tenants_additional_charges
                (subscriber_id, client_uuid, charge_type_id, property_id, room_id, renter_id, allocation_id, rent_history_id,
                 billing_year, billing_month, charge_name, entry_kind, amount, notes, created_by, sync_version, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
        ")->execute([
            $subscriberId, $clientUuid ?: null, $ctId, $alloc['property_id'], $alloc['room_id'], $alloc['renter_id'],
            $allocId, $ledger['id'], $year, $month, $cName, $kind, $amt, tm_api_clean_str($p['notes'] ?? '', 255), $userId, $now
        ]);
        $id = (int)$pdo->lastInsertId();
        if ($clientUuid !== '') $uuidMap['additional_charges'][$clientUuid] = $id;
        tm_sync_renter_ledger_for_period($pdo, $subscriberId, $allocId, $year, $month);
        return ['outcome' => 'applied', 'server_id' => $id, 'sync_version' => 1, 'deduplicated' => false];
    }

    if ($entity === 'rent_payments') {
        if ($op === 'update') return ['outcome' => 'error', 'code' => 'IMMUTABLE_ENTITY', 'message' => 'Rent payments are immutable receipts and cannot be overwritten.'];
        $rntId   = tm_sync_resolve_parent_id($pdo, $subscriberId, $uuidMap, 'renters', $p['renter_id'] ?? 0, $p['renter_client_uuid'] ?? '');
        $allocId = tm_sync_resolve_parent_id($pdo, $subscriberId, $uuidMap, 'room_allocations', $p['allocation_id'] ?? 0, $p['allocation_client_uuid'] ?? '');
        $idem    = tm_api_clean_str($p['idempotency_key'] ?? ($clientUuid ?: ''), 80);
        $res = tm_settle_payment($pdo, $subscriberId, array_merge($p, [
            'renter_id'       => $rntId,
            'allocation_id'   => $allocId,
            'idempotency_key' => $idem,
        ]));
        $payId = (int)($res['payment_id'] ?? 0);
        if ($clientUuid !== '' && $payId > 0) {
            $pdo->prepare("UPDATE tenants_rent_payments SET client_uuid = ?, updated_at = ? WHERE id = ? AND (client_uuid IS NULL OR client_uuid = '')")
                ->execute([$clientUuid, $now, $payId]);
            $uuidMap['rent_payments'][$clientUuid] = $payId;
        }
        return ['outcome' => 'applied', 'server_id' => $payId, 'sync_version' => 1, 'deduplicated' => !empty($res['duplicate'])];
    }

    if ($entity === 'settings') {
        $cur = tm_get_settings($pdo, $subscriberId);
        if ($hasBaseVer && isset($cur['sync_version']) && (int)$cur['sync_version'] !== $baseVer) {
            return ['outcome' => 'conflict', 'server_id' => (int)$cur['id'], 'base_version' => $baseVer, 'server_version' => (int)$cur['sync_version'], 'server_record' => $cur, 'client_payload' => $p];
        }
        $rate = isset($p['electricity_unit_rate']) ? max(0, (float)$p['electricity_unit_rate']) : (float)$cur['electricity_unit_rate'];
        $due  = isset($p['rent_due_day']) ? max(1, min(28, (int)$p['rent_due_day'])) : (int)$cur['rent_due_day'];
        $pdo->prepare("UPDATE tenants_settings SET electricity_unit_rate=?, rent_due_day=?, sync_version = sync_version + 1, updated_at = ? WHERE subscriber_id=?")
            ->execute([$rate, $due, $now, $subscriberId]);
        return ['outcome' => 'applied', 'server_id' => (int)$cur['id'], 'sync_version' => ((int)($cur['sync_version'] ?? 1) + 1), 'deduplicated' => false];
    }

    return ['outcome' => 'error', 'code' => 'UNSUPPORTED_ENTITY', 'message' => "Sync entity {$entity} cannot be pushed directly."];
}

function tm_api_handle_sync(PDO $pdo, string $method, array $segments): void
{
    $ctx = tm_api_enforce_gates($pdo, 'sync', true);
    $subscriberId = (int)$ctx['subscriber_id'];
    $userId = (string)($ctx['user']['id'] ?? '');
    $sub = (string)($segments[1] ?? '');

    if (empty($ctx['cfg']['is_sync_enabled'])) {
        tm_api_error('Offline synchronization is temporarily disabled by superadmin.', 503, 'SYNC_DISABLED');
    }

    // POST /v1/sync/register-device
    if ($method === 'POST' && $sub === 'register-device') {
        $in = tm_api_read_input();
        $deviceUuid = tm_api_clean_str($in['device_uuid'] ?? ($ctx['device_uuid'] ?? ''), 100);
        if ($deviceUuid === '') tm_api_error('device_uuid is required.', 422, 'VALIDATION_ERROR');
        $deviceName = tm_api_clean_str($in['device_name'] ?? 'Flutter Client', 120);
        $platform   = tm_pick_enum($in['platform'] ?? 'android', ['android', 'ios', 'web', 'other'], 'android');
        $appVersion = tm_api_clean_str($in['app_version'] ?? '1.0.0', 40);
        $pushToken  = tm_api_clean_str($in['push_token'] ?? '', 255);
        $now        = date('Y-m-d H:i:s');

        $stDev = $pdo->prepare("SELECT id, is_revoked FROM tenants_api_devices WHERE subscriber_id = ? AND user_id = ? AND device_uuid = ? LIMIT 1");
        $stDev->execute([$subscriberId, $userId, $deviceUuid]);
        $dev = $stDev->fetch(PDO::FETCH_ASSOC);
        if ($dev) {
            if ((int)$dev['is_revoked'] === 1) {
                tm_api_error('This device has been revoked by superadmin.', 403, 'DEVICE_REVOKED');
            }
            $devId = (int)$dev['id'];
            $pdo->prepare("UPDATE tenants_api_devices SET device_name=?, platform=?, app_version=?, push_token=?, last_seen_at=? WHERE id=?")
                ->execute([$deviceName, $platform, $appVersion, $pushToken, $now, $devId]);
        } else {
            $pdo->prepare("INSERT INTO tenants_api_devices (subscriber_id, user_id, device_uuid, device_name, platform, app_version, push_token, is_revoked, last_seen_at) VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?)")
                ->execute([$subscriberId, $userId, $deviceUuid, $deviceName, $platform, $appVersion, $pushToken, $now]);
            $devId = (int)$pdo->lastInsertId();
        }
        tm_api_ok([
            'device_id'      => $devId,
            'device_uuid'    => $deviceUuid,
            'schema_version' => $ctx['cfg']['schema_version'] ?? TM_API_SCHEMA_VERSION,
            'server_time'    => $now,
        ], 'Device registered for synchronization.');
    }

    // POST /v1/sync/push
    if ($method === 'POST' && $sub === 'push') {
        $in = tm_api_read_input();
        $ops = $in['operations'] ?? [];
        if (!is_array($ops)) tm_api_error('operations must be an array.', 422, 'VALIDATION_ERROR');
        if (count($ops) > 250) tm_api_error('Maximum 250 operations per sync batch.', 422, 'BATCH_TOO_LARGE');

        $batchId = tm_api_clean_str($in['batch_id'] ?? ('batch_' . bin2hex(random_bytes(6))), 64);
        $metaMap = tm_sync_entity_meta();
        $now     = date('Y-m-d H:i:s');

        // Normalize and dependency-sort batch items
        $indexedOps = [];
        foreach ($ops as $idx => $raw) {
            if (!is_array($raw)) continue;
            $entity = tm_sync_canonical_entity((string)($raw['entity'] ?? ''));
            $op     = strtolower(trim((string)($raw['op'] ?? 'create')));
            $prio   = isset($metaMap[$entity]) ? (int)$metaMap[$entity]['priority'] : 99;
            $indexedOps[] = ['idx' => $idx, 'prio' => $prio, 'entity' => $entity, 'op' => $op, 'raw' => $raw];
        }
        usort($indexedOps, static function ($a, $b) {
            return ($a['prio'] <=> $b['prio']) ?: ($a['idx'] <=> $b['idx']);
        });

        $uuidMap   = [];
        $applied   = [];
        $conflicts = [];
        $errors    = [];

        foreach ($indexedOps as $item) {
            $entity = $item['entity'];
            $op     = $item['op'];
            $raw    = $item['raw'];
            $cu     = tm_api_clean_str($raw['client_uuid'] ?? ($raw['payload']['client_uuid'] ?? ''), 64);

            if (!isset($metaMap[$entity])) {
                $errors[] = ['client_uuid' => $cu, 'entity' => $entity, 'code' => 'UNKNOWN_ENTITY', 'message' => "Unsupported sync entity: {$entity}"];
                continue;
            }
            if (!in_array($op, ['create', 'update', 'delete'], true)) {
                $errors[] = ['client_uuid' => $cu, 'entity' => $entity, 'code' => 'UNKNOWN_OP', 'message' => "Unsupported op: {$op}"];
                continue;
            }

            try {
                $res = tm_sync_apply_operation($pdo, $subscriberId, $userId, $entity, $op, $raw, $uuidMap, $now);
                if ($res['outcome'] === 'applied') {
                    $applied[] = [
                        'client_uuid'  => $cu,
                        'entity'       => $entity,
                        'op'           => $op,
                        'server_id'    => (int)$res['server_id'],
                        'sync_version' => (int)$res['sync_version'],
                        'deduplicated' => !empty($res['deduplicated']),
                    ];
                } elseif ($res['outcome'] === 'conflict') {
                    $conflicts[] = [
                        'client_uuid'    => $cu,
                        'entity'         => $entity,
                        'op'             => $op,
                        'server_id'      => (int)$res['server_id'],
                        'base_version'   => (int)$res['base_version'],
                        'server_version' => (int)$res['server_version'],
                        'server_record'  => $res['server_record'],
                        'client_payload' => $res['client_payload'],
                    ];
                } else {
                    $errors[] = [
                        'client_uuid' => $cu,
                        'entity'      => $entity,
                        'code'        => $res['code'] ?? 'SYNC_ERROR',
                        'message'     => $res['message'] ?? 'Operation failed.',
                    ];
                }
            } catch (Throwable $e) {
                $errors[] = ['client_uuid' => $cu, 'entity' => $entity, 'code' => 'EXCEPTION', 'message' => $e->getMessage()];
            }
        }

        // Update subscriber last_sync_at + device cursor + tenants_sync_logs
        $pdo->prepare("
            INSERT INTO tenants_api_subscriber_access (subscriber_id, is_api_enabled, last_sync_at)
            VALUES (?, 1, ?)
            ON DUPLICATE KEY UPDATE last_sync_at = VALUES(last_sync_at)
        ")->execute([$subscriberId, $now]);

        if (!empty($ctx['device_id'])) {
            $pdo->prepare("UPDATE tenants_api_devices SET last_seen_at = ?, last_sync_cursor = ? WHERE id = ?")
                ->execute([$now, $now, (int)$ctx['device_id']]);
        }

        $pdo->prepare("
            INSERT INTO tenants_sync_logs
                (subscriber_id, device_id, user_id, direction, batch_size, applied_count, conflict_count, error_count, cursor_after, details_json)
            VALUES (?, ?, ?, 'push', ?, ?, ?, ?, ?, ?)
        ")->execute([
            $subscriberId, $ctx['device_id'] ?: null, $userId, count($indexedOps),
            count($applied), count($conflicts), count($errors), $now,
            json_encode(['batch_id' => $batchId, 'conflict_count' => count($conflicts), 'error_count' => count($errors)], JSON_UNESCAPED_UNICODE)
        ]);

        tm_api_ok([
            'batch_id'    => $batchId,
            'server_time' => $now,
            'cursor'      => $now,
            'applied'     => $applied,
            'conflicts'   => $conflicts,
            'errors'      => $errors,
        ], 'Sync push batch processed.');
    }

    // GET /v1/sync/pull?since=&limit=&entities=
    if ($method === 'GET' && $sub === 'pull') {
        $sinceRaw = trim((string)($_GET['since'] ?? ''));
        $since = '';
        if ($sinceRaw !== '') {
            $ts = strtotime($sinceRaw);
            if ($ts === false) tm_api_error('Invalid since cursor timestamp.', 422, 'VALIDATION_ERROR');
            $since = date('Y-m-d H:i:s', $ts);
        }
        $limit = max(10, min(1000, (int)($_GET['limit'] ?? 200)));
        $metaMap = tm_sync_entity_meta();

        $reqEntities = array_keys($metaMap);
        if (!empty($_GET['entities'])) {
            $custom = [];
            foreach (explode(',', (string)$_GET['entities']) as $e) {
                $ce = tm_sync_canonical_entity($e);
                if (isset($metaMap[$ce])) $custom[] = $ce;
            }
            if (!empty($custom)) $reqEntities = array_values(array_unique($custom));
        }

        $changes    = [];
        $deletedIds = [];
        $counts     = [];
        $hasMore    = false;
        $maxCursor  = $since;
        $now        = date('Y-m-d H:i:s');

        foreach ($reqEntities as $entity) {
            $tbl = $metaMap[$entity]['table'];
            if ($since !== '') {
                $st = $pdo->prepare("SELECT * FROM `{$tbl}` WHERE subscriber_id = ? AND updated_at > ? ORDER BY updated_at ASC, id ASC LIMIT " . ($limit + 1));
                $st->execute([$subscriberId, $since]);
            } else {
                $st = $pdo->prepare("SELECT * FROM `{$tbl}` WHERE subscriber_id = ? ORDER BY updated_at ASC, id ASC LIMIT " . ($limit + 1));
                $st->execute([$subscriberId]);
            }
            $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if (count($rows) > $limit) {
                $hasMore = true;
                array_pop($rows);
            }
            $delList = [];
            foreach ($rows as $row) {
                if (!empty($row['deleted_at'])) {
                    $delList[] = ['id' => (int)$row['id'], 'client_uuid' => $row['client_uuid'] ?? null, 'deleted_at' => $row['deleted_at']];
                }
                if (!empty($row['updated_at']) && ($maxCursor === '' || $row['updated_at'] > $maxCursor)) {
                    $maxCursor = $row['updated_at'];
                }
            }
            $changes[$entity]    = $rows;
            $deletedIds[$entity] = $delList;
            $counts[$entity]     = count($rows);
        }

        if ($maxCursor === '') $maxCursor = $now;

        $pdo->prepare("
            INSERT INTO tenants_api_subscriber_access (subscriber_id, is_api_enabled, last_sync_at)
            VALUES (?, 1, ?)
            ON DUPLICATE KEY UPDATE last_sync_at = VALUES(last_sync_at)
        ")->execute([$subscriberId, $now]);

        if (!empty($ctx['device_id'])) {
            $pdo->prepare("UPDATE tenants_api_devices SET last_seen_at = ?, last_sync_cursor = ? WHERE id = ?")
                ->execute([$now, $maxCursor, (int)$ctx['device_id']]);
        }

        $pdo->prepare("
            INSERT INTO tenants_sync_logs
                (subscriber_id, device_id, user_id, direction, batch_size, applied_count, conflict_count, error_count, cursor_before, cursor_after)
            VALUES (?, ?, ?, 'pull', ?, ?, 0, 0, ?, ?)
        ")->execute([$subscriberId, $ctx['device_id'] ?: null, $userId, array_sum($counts), array_sum($counts), $since ?: null, $maxCursor]);

        tm_api_ok([
            'server_time' => $now,
            'since'       => $since ?: null,
            'next_cursor' => $maxCursor,
            'has_more'    => $hasMore,
            'counts'      => $counts,
            'changes'     => $changes,
            'deleted_ids' => $deletedIds,
        ], 'Incremental pull completed.');
    }

    // POST /v1/sync/resolve-conflict
    if ($method === 'POST' && $sub === 'resolve-conflict') {
        $in       = tm_api_read_input();
        $entity   = tm_sync_canonical_entity((string)($in['entity'] ?? ''));
        $strategy = tm_pick_enum($in['strategy'] ?? 'keep_server', ['keep_server', 'use_client'], 'keep_server');
        $serverId = (int)($in['server_id'] ?? 0);
        $cu       = tm_api_clean_str($in['client_uuid'] ?? '', 64);
        $payload  = is_array($in['payload'] ?? null) ? $in['payload'] : [];

        $metaMap = tm_sync_entity_meta();
        if (!isset($metaMap[$entity])) tm_api_error('Unsupported sync entity.', 422, 'VALIDATION_ERROR');
        $table = $metaMap[$entity]['table'];
        $existing = tm_sync_find_existing($pdo, $table, $subscriberId, $serverId, $cu);
        if (!$existing) tm_api_error('Record not found for conflict resolution.', 404, 'NOT_FOUND');

        if ($strategy === 'use_client' && in_array($entity, ['rent_payments', 'rent_history', 'electricity_readings', 'additional_charges'], true)) {
            tm_api_error('Financial ledger records cannot be overwritten by client snapshot; keep_server required.', 422, 'FINANCIAL_IMMUTABILITY');
        }

        $now = date('Y-m-d H:i:s');
        if ($strategy === 'keep_server') {
            $pdo->prepare("INSERT INTO tenants_sync_logs (subscriber_id, device_id, user_id, direction, batch_size, applied_count, conflict_count, cursor_after) VALUES (?, ?, ?, 'conflict_resolve', 1, 1, 0, ?)")
                ->execute([$subscriberId, $ctx['device_id'] ?: null, $userId, $now]);
            tm_api_ok(['strategy' => 'keep_server', 'entity' => $entity, 'server_record' => $existing], 'Conflict resolved keeping server snapshot.');
        }

        $uuidMap = [];
        $res = tm_sync_apply_operation($pdo, $subscriberId, $userId, $entity, 'update', [
            'server_id'    => (int)$existing['id'],
            'client_uuid'  => $existing['client_uuid'] ?? $cu,
            'base_version' => (int)$existing['sync_version'],
            'payload'      => $payload,
        ], $uuidMap, $now);

        if ($res['outcome'] !== 'applied') {
            tm_api_error((string)($res['message'] ?? 'Could not apply client resolution.'), 422, 'RESOLVE_FAILED');
        }
        $updated = tm_sync_find_existing($pdo, $table, $subscriberId, (int)$existing['id'], '');
        $pdo->prepare("INSERT INTO tenants_sync_logs (subscriber_id, device_id, user_id, direction, batch_size, applied_count, conflict_count, cursor_after) VALUES (?, ?, ?, 'conflict_resolve', 1, 1, 0, ?)")
            ->execute([$subscriberId, $ctx['device_id'] ?: null, $userId, $now]);
        tm_api_ok(['strategy' => 'use_client', 'entity' => $entity, 'server_record' => $updated], 'Conflict resolved applying client payload.');
    }

    // GET /v1/sync/status
    if ($method === 'GET' && $sub === 'status') {
        $stSub = $pdo->prepare("SELECT last_sync_at FROM tenants_api_subscriber_access WHERE subscriber_id = ? LIMIT 1");
        $stSub->execute([$subscriberId]);
        $lastSync = $stSub->fetchColumn() ?: null;

        $stDev = $pdo->prepare("SELECT id, device_uuid, device_name, platform, app_version, is_revoked, last_seen_at, last_sync_cursor FROM tenants_api_devices WHERE subscriber_id = ? ORDER BY last_seen_at DESC");
        $stDev->execute([$subscriberId]);

        $stLogs = $pdo->prepare("SELECT direction, batch_size, applied_count, conflict_count, error_count, cursor_after, created_at FROM tenants_sync_logs WHERE subscriber_id = ? ORDER BY id DESC LIMIT 10");
        $stLogs->execute([$subscriberId]);

        tm_api_ok([
            'server_time'      => date('Y-m-d H:i:s'),
            'schema_version'   => $ctx['cfg']['schema_version'] ?? TM_API_SCHEMA_VERSION,
            'api_version'      => $ctx['cfg']['api_version'] ?? TM_API_VERSION,
            'is_sync_enabled'  => (bool)($ctx['cfg']['is_sync_enabled'] ?? true),
            'last_sync_at'     => $lastSync,
            'devices'          => $stDev->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'recent_sync_logs' => $stLogs->fetchAll(PDO::FETCH_ASSOC) ?: [],
        ], 'Sync status fetched.');
    }

    // GET /v1/sync/history
    if ($method === 'GET' && $sub === 'history') {
        [$page, $perPage, $offset] = tm_api_pagination_params();
        $stCnt = $pdo->prepare("SELECT COUNT(*) FROM tenants_sync_logs WHERE subscriber_id = ?");
        $stCnt->execute([$subscriberId]);
        $total = (int)$stCnt->fetchColumn();

        $st = $pdo->prepare("SELECT * FROM tenants_sync_logs WHERE subscriber_id = ? ORDER BY id DESC LIMIT {$perPage} OFFSET {$offset}");
        $st->execute([$subscriberId]);
        tm_api_paginated($st->fetchAll(PDO::FETCH_ASSOC) ?: [], $total, $page, $perPage, 'history', 'Sync history fetched.');
    }

    tm_api_error('Sync endpoint not found.', 404, 'NOT_FOUND');
}
