<?php
/**
 * admin/tenant_management/api/units/handler.php
 * Rooms / Units CRUD & Bulk Creation API.
 */

function tm_api_handle_units(PDO $pdo, string $method, array $segments): void
{
    $ctx   = tm_api_enforce_gates($pdo, 'units', true);
    $subId = (int)$ctx['subscriber_id'];

    $seg1 = $segments[1] ?? '';
    $unitId = ($seg1 !== '' && ctype_digit((string)$seg1)) ? (int)$seg1 : 0;

    if ($method === 'GET' && $unitId === 0) {
        [$page, $perPage, $offset] = tm_api_pagination_params();
        $propId  = !empty($_GET['property_id']) ? (int)$_GET['property_id'] : 0;
        $floorId = !empty($_GET['floor_id']) ? (int)$_GET['floor_id'] : 0;
        $status  = trim((string)($_GET['status'] ?? ''));
        $search  = tm_api_clean_str($_GET['search'] ?? '', 80);

        $where = "rm.subscriber_id = ? AND rm.is_archived = 0 AND rm.deleted_at IS NULL";
        $params = [$subId];
        if ($propId > 0)  { $where .= " AND rm.property_id = ?"; $params[] = $propId; }
        if ($floorId > 0) { $where .= " AND rm.floor_id = ?"; $params[] = $floorId; }
        if ($status !== '') { $where .= " AND rm.status = ?"; $params[] = $status; }
        if ($search !== '') {
            $where .= " AND (rm.room_number LIKE ? OR rm.room_type LIKE ?)";
            $lk = "%{$search}%";
            array_push($params, $lk, $lk);
        }

        $stCnt = $pdo->prepare("SELECT COUNT(*) FROM tenants_rooms rm WHERE {$where}");
        $stCnt->execute($params);
        $total = (int)$stCnt->fetchColumn();

        $sql = "
            SELECT rm.*, p.name AS property_name, f.floor_name, f.sort_order AS floor_sort,
                   al.id AS active_allocation_id, al.renter_id AS active_renter_id,
                   rnt.full_name AS renter_name, rnt.mobile_number AS renter_mobile
            FROM tenants_rooms rm
            INNER JOIN tenants_properties p ON p.id = rm.property_id
            INNER JOIN tenants_floors f ON f.id = rm.floor_id
            LEFT JOIN tenants_room_allocations al ON al.room_id = rm.id AND al.is_active = 1 AND al.subscriber_id = rm.subscriber_id
            LEFT JOIN tenants_renters rnt ON rnt.id = al.renter_id
            WHERE {$where}
            ORDER BY p.name ASC, f.sort_order ASC, rm.room_number ASC
            LIMIT {$perPage} OFFSET {$offset}
        ";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) {
            $r['photos'] = json_decode((string)($r['photos_json'] ?? '[]'), true) ?: [];
        }
        unset($r);
        tm_api_paginated($rows, $total, $page, $perPage, 'units', 'Units retrieved');
    }

    if ($method === 'GET' && $unitId > 0) {
        $st = $pdo->prepare("
            SELECT rm.*, p.name AS property_name, f.floor_name
            FROM tenants_rooms rm
            INNER JOIN tenants_properties p ON p.id = rm.property_id
            INNER JOIN tenants_floors f ON f.id = rm.floor_id
            WHERE rm.id = ? AND rm.subscriber_id = ? AND rm.deleted_at IS NULL LIMIT 1
        ");
        $st->execute([$unitId, $subId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) tm_api_error('Unit not found.', 404, 'NOT_FOUND');
        $row['photos'] = json_decode((string)($row['photos_json'] ?? '[]'), true) ?: [];
        tm_api_ok($row, 'Unit retrieved');
    }

    if ($method === 'POST' && $seg1 === 'bulk') {
        $in      = tm_api_read_input();
        $propId  = (int)($in['property_id'] ?? 0);
        $floorId = (int)($in['floor_id'] ?? 0);
        $prefix  = tm_api_clean_str($in['prefix'] ?? '', 12);
        $start   = (int)($in['start_number'] ?? 1);
        $end     = (int)($in['end_number'] ?? 1);
        $pad     = max(0, min(5, (int)($in['zero_pad'] ?? 0)));
        $rtype   = tm_api_clean_str($in['room_type'] ?? 'Single', 80) ?: 'Single';
        $rent    = max(0, (float)($in['monthly_rent'] ?? 0));

        if ($propId <= 0 || $floorId <= 0 || $end < $start || ($end - $start) > 200) {
            tm_api_error('Valid property_id, floor_id and range (<= 200 units) required.', 422, 'VALIDATION_ERROR');
        }
        $chkF = $pdo->prepare("SELECT id FROM tenants_floors WHERE id = ? AND property_id = ? AND subscriber_id = ?");
        $chkF->execute([$floorId, $propId, $subId]);
        if (!$chkF->fetchColumn()) tm_api_error('Floor does not belong to property/subscriber.', 403, 'OWNERSHIP_DENIED');

        $ins = $pdo->prepare("
            INSERT IGNORE INTO tenants_rooms (subscriber_id, property_id, floor_id, room_number, room_type, monthly_rent, status, photos_json, sync_version)
            VALUES (?, ?, ?, ?, ?, ?, 'vacant', '[]', 1)
        ");
        $created = 0;
        for ($i = $start; $i <= $end; $i++) {
            $numStr = $pad > 0 ? str_pad((string)$i, $pad, '0', STR_PAD_LEFT) : (string)$i;
            $ins->execute([$subId, $propId, $floorId, $prefix . $numStr, $rtype, $rent]);
            if ($ins->rowCount() > 0) $created++;
        }
        tm_api_ok(['created_count' => $created], "Created {$created} units", 201);
    }

    if ($method === 'POST' && $unitId === 0) {
        $in      = tm_api_read_input();
        $propId  = (int)($in['property_id'] ?? 0);
        $floorId = (int)($in['floor_id'] ?? 0);
        $rnum    = tm_api_clean_str($in['room_number'] ?? '', 50);
        if ($propId <= 0 || $floorId <= 0 || $rnum === '') {
            tm_api_error('property_id, floor_id and room_number are required.', 422, 'VALIDATION_ERROR');
        }

        $chkF = $pdo->prepare("SELECT id FROM tenants_floors WHERE id = ? AND property_id = ? AND subscriber_id = ?");
        $chkF->execute([$floorId, $propId, $subId]);
        if (!$chkF->fetchColumn()) tm_api_error('Invalid property/floor selection.', 403, 'OWNERSHIP_DENIED');

        $cuuid = tm_api_clean_str($in['client_uuid'] ?? '', 64) ?: null;
        if ($cuuid) {
            $dup = $pdo->prepare("SELECT * FROM tenants_rooms WHERE subscriber_id = ? AND client_uuid = ? LIMIT 1");
            $dup->execute([$subId, $cuuid]);
            if ($ex = $dup->fetch(PDO::FETCH_ASSOC)) tm_api_ok($ex, 'Unit already synced (idempotent)', 200);
        }

        $status = tm_pick_enum($in['status'] ?? null, ['vacant', 'occupied', 'reserved', 'maintenance'], 'vacant');
        $pdo->prepare("
            INSERT INTO tenants_rooms (subscriber_id, property_id, floor_id, room_number, room_type, monthly_rent, status, description, photos_json, client_uuid, sync_version)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, '[]', ?, 1)
        ")->execute([
            $subId, $propId, $floorId, $rnum,
            tm_api_clean_str($in['room_type'] ?? 'Single', 80) ?: 'Single',
            max(0, (float)($in['monthly_rent'] ?? 0)),
            $status,
            tm_api_clean_str($in['description'] ?? '', 500),
            $cuuid,
        ]);
        $nid = (int)$pdo->lastInsertId();
        $st = $pdo->prepare("SELECT * FROM tenants_rooms WHERE id = ? LIMIT 1");
        $st->execute([$nid]);
        tm_api_ok($st->fetch(PDO::FETCH_ASSOC), 'Unit created', 201);
    }

    if (($method === 'PUT' || $method === 'PATCH') && $unitId > 0) {
        $in = tm_api_read_input();
        $stEx = $pdo->prepare("SELECT * FROM tenants_rooms WHERE id = ? AND subscriber_id = ? AND deleted_at IS NULL LIMIT 1");
        $stEx->execute([$unitId, $subId]);
        $ex = $stEx->fetch(PDO::FETCH_ASSOC);
        if (!$ex) tm_api_error('Unit not found.', 404, 'NOT_FOUND');

        if (isset($in['base_version']) && (int)$in['base_version'] !== (int)$ex['sync_version']) {
            tm_api_error('Sync version conflict detected on unit.', 409, 'VERSION_CONFLICT', ['server_record' => $ex]);
        }

        $pdo->prepare("
            UPDATE tenants_rooms SET
                room_number=?, room_type=?, monthly_rent=?, status=?, description=?, sync_version = sync_version + 1
            WHERE id = ? AND subscriber_id = ?
        ")->execute([
            array_key_exists('room_number', $in) ? tm_api_clean_str($in['room_number'], 50) : $ex['room_number'],
            array_key_exists('room_type', $in) ? tm_api_clean_str($in['room_type'], 80) : $ex['room_type'],
            array_key_exists('monthly_rent', $in) ? max(0, (float)$in['monthly_rent']) : (float)$ex['monthly_rent'],
            array_key_exists('status', $in) ? tm_pick_enum($in['status'], ['vacant', 'occupied', 'reserved', 'maintenance'], $ex['status']) : $ex['status'],
            array_key_exists('description', $in) ? tm_api_clean_str($in['description'], 500) : $ex['description'],
            $unitId, $subId,
        ]);
        $stEx->execute([$unitId, $subId]);
        tm_api_ok($stEx->fetch(PDO::FETCH_ASSOC), 'Unit updated');
    }

    if ($method === 'DELETE' && $unitId > 0) {
        $occ = $pdo->prepare("SELECT COUNT(*) FROM tenants_room_allocations WHERE room_id = ? AND subscriber_id = ? AND is_active = 1");
        $occ->execute([$unitId, $subId]);
        if ((int)$occ->fetchColumn() > 0) tm_api_error('Cannot delete an occupied unit.', 409, 'UNIT_OCCUPIED');

        $pdo->prepare("UPDATE tenants_rooms SET is_archived = 1, deleted_at = NOW(), sync_version = sync_version + 1 WHERE id = ? AND subscriber_id = ?")
            ->execute([$unitId, $subId]);
        tm_api_ok(['id' => $unitId, 'deleted' => true], 'Unit archived');
    }

    tm_api_error('Unsupported units route.', 404, 'ROUTE_NOT_FOUND');
}
