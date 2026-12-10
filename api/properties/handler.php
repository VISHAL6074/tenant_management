<?php
/**
 * admin/tenant_management/api/properties/handler.php
 * Properties & Floors REST CRUD with Pagination, Search, Sorting, Client UUID & Sync Versioning.
 */

function tm_api_handle_properties(PDO $pdo, string $method, array $segments): void
{
    $ctx   = tm_api_enforce_gates($pdo, 'properties', true);
    $subId = (int)$ctx['subscriber_id'];

    // Dispatch nested or root `/v1/floors` and `/v1/properties/{id}/floors`
    $root = $segments[0] ?? 'properties';
    if ($root === 'floors' || (($segments[2] ?? '') === 'floors')) {
        tm_api_handle_floors_internal($pdo, $subId, $method, $segments);
        return;
    }

    $propId = (!empty($segments[1]) && ctype_digit((string)$segments[1])) ? (int)$segments[1] : 0;

    if ($method === 'GET' && $propId === 0) {
        [$page, $perPage, $offset] = tm_api_pagination_params();
        $q = tm_api_clean_str($_GET['search'] ?? '', 120);
        $incArch = !empty($_GET['include_archived']) ? 1 : 0;

        $where = "p.subscriber_id = ? AND p.deleted_at IS NULL" . ($incArch ? '' : " AND p.is_archived = 0");
        $params = [$subId];
        if ($q !== '') {
            $where .= " AND (p.name LIKE ? OR p.property_code LIKE ? OR p.city LIKE ?)";
            $lk = "%{$q}%";
            array_push($params, $lk, $lk, $lk);
        }

        $stCnt = $pdo->prepare("SELECT COUNT(*) FROM tenants_properties p WHERE {$where}");
        $stCnt->execute($params);
        $total = (int)$stCnt->fetchColumn();

        $sql = "
            SELECT p.*,
                (SELECT COUNT(*) FROM tenants_floors f WHERE f.property_id = p.id AND f.subscriber_id = p.subscriber_id AND f.is_archived = 0 AND f.deleted_at IS NULL) AS floors_count,
                (SELECT COUNT(*) FROM tenants_rooms r WHERE r.property_id = p.id AND r.subscriber_id = p.subscriber_id AND r.is_archived = 0 AND r.deleted_at IS NULL) AS rooms_count,
                (SELECT COUNT(*) FROM tenants_rooms r WHERE r.property_id = p.id AND r.subscriber_id = p.subscriber_id AND r.is_archived = 0 AND r.deleted_at IS NULL AND r.status = 'occupied') AS occupied_count
            FROM tenants_properties p
            WHERE {$where}
            ORDER BY p.is_archived ASC, p.id DESC
            LIMIT {$perPage} OFFSET {$offset}
        ";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        tm_api_paginated($st->fetchAll(PDO::FETCH_ASSOC) ?: [], $total, $page, $perPage, 'properties', 'Properties retrieved');
    }

    if ($method === 'GET' && $propId > 0) {
        $st = $pdo->prepare("SELECT * FROM tenants_properties WHERE id = ? AND subscriber_id = ? AND deleted_at IS NULL LIMIT 1");
        $st->execute([$propId, $subId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) tm_api_error('Property not found.', 404, 'NOT_FOUND');
        tm_api_ok($row, 'Property retrieved');
    }

    if ($method === 'POST' && $propId === 0) {
        $in   = tm_api_read_input();
        $name = tm_api_clean_str($in['name'] ?? '', 180);
        if ($name === '') tm_api_error('Property name is required.', 422, 'VALIDATION_ERROR');
        $cuuid = tm_api_clean_str($in['client_uuid'] ?? '', 64) ?: null;

        if ($cuuid) {
            $dup = $pdo->prepare("SELECT * FROM tenants_properties WHERE subscriber_id = ? AND client_uuid = ? LIMIT 1");
            $dup->execute([$subId, $cuuid]);
            if ($ex = $dup->fetch(PDO::FETCH_ASSOC)) {
                tm_api_ok($ex, 'Property already created (idempotent retry)', 200);
            }
        }

        $pdo->prepare("
            INSERT INTO tenants_properties (
                subscriber_id, name, property_code, address, city, state, postal_code, description, contact_person, contact_phone, contact_email, client_uuid, sync_version
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
        ")->execute([
            $subId,
            $name,
            tm_api_clean_str($in['property_code'] ?? '', 40),
            tm_api_clean_str($in['address'] ?? '', 500),
            tm_api_clean_str($in['city'] ?? '', 100),
            tm_api_clean_str($in['state'] ?? '', 100),
            tm_api_clean_str($in['postal_code'] ?? '', 25),
            tm_api_clean_str($in['description'] ?? '', 500),
            tm_api_clean_str($in['contact_person'] ?? '', 140),
            tm_api_clean_str($in['contact_phone'] ?? '', 50),
            tm_api_clean_str($in['contact_email'] ?? '', 160),
            $cuuid,
        ]);
        $newId = (int)$pdo->lastInsertId();
        $st = $pdo->prepare("SELECT * FROM tenants_properties WHERE id = ? LIMIT 1");
        $st->execute([$newId]);
        tm_audit_log($pdo, $subId, 'api_create_property', 'property', $newId, ['name' => $name]);
        tm_api_ok($st->fetch(PDO::FETCH_ASSOC), 'Property created', 201);
    }

    if (($method === 'PUT' || $method === 'PATCH') && $propId > 0) {
        $in = tm_api_read_input();
        $stEx = $pdo->prepare("SELECT * FROM tenants_properties WHERE id = ? AND subscriber_id = ? AND deleted_at IS NULL LIMIT 1");
        $stEx->execute([$propId, $subId]);
        $ex = $stEx->fetch(PDO::FETCH_ASSOC);
        if (!$ex) tm_api_error('Property not found.', 404, 'NOT_FOUND');

        if (isset($in['base_version']) && (int)$in['base_version'] !== (int)$ex['sync_version']) {
            tm_api_error('Sync version conflict detected on property.', 409, 'VERSION_CONFLICT', ['server_record' => $ex]);
        }

        $name = array_key_exists('name', $in) ? tm_api_clean_str($in['name'], 180) : $ex['name'];
        if ($name === '') tm_api_error('Property name cannot be empty.', 422, 'VALIDATION_ERROR');

        $pdo->prepare("
            UPDATE tenants_properties SET
                name=?, property_code=?, address=?, city=?, state=?, postal_code=?, description=?,
                contact_person=?, contact_phone=?, contact_email=?, sync_version = sync_version + 1
            WHERE id = ? AND subscriber_id = ?
        ")->execute([
            $name,
            array_key_exists('property_code', $in) ? tm_api_clean_str($in['property_code'], 40) : $ex['property_code'],
            array_key_exists('address', $in) ? tm_api_clean_str($in['address'], 500) : $ex['address'],
            array_key_exists('city', $in) ? tm_api_clean_str($in['city'], 100) : $ex['city'],
            array_key_exists('state', $in) ? tm_api_clean_str($in['state'], 100) : $ex['state'],
            array_key_exists('postal_code', $in) ? tm_api_clean_str($in['postal_code'], 25) : $ex['postal_code'],
            array_key_exists('description', $in) ? tm_api_clean_str($in['description'], 500) : $ex['description'],
            array_key_exists('contact_person', $in) ? tm_api_clean_str($in['contact_person'], 140) : $ex['contact_person'],
            array_key_exists('contact_phone', $in) ? tm_api_clean_str($in['contact_phone'], 50) : $ex['contact_phone'],
            array_key_exists('contact_email', $in) ? tm_api_clean_str($in['contact_email'], 160) : $ex['contact_email'],
            $propId, $subId,
        ]);
        $stEx->execute([$propId, $subId]);
        tm_api_ok($stEx->fetch(PDO::FETCH_ASSOC), 'Property updated');
    }

    if ($method === 'DELETE' && $propId > 0) {
        $occ = $pdo->prepare("SELECT COUNT(*) FROM tenants_room_allocations WHERE property_id = ? AND subscriber_id = ? AND is_active = 1");
        $occ->execute([$propId, $subId]);
        if ((int)$occ->fetchColumn() > 0) {
            tm_api_error('Cannot archive property with active occupied rooms.', 409, 'PROPERTY_HAS_ACTIVE_ALLOCATIONS');
        }
        $pdo->prepare("UPDATE tenants_properties SET is_archived = 1, deleted_at = NOW(), sync_version = sync_version + 1 WHERE id = ? AND subscriber_id = ?")
            ->execute([$propId, $subId]);
        tm_api_ok(['id' => $propId, 'deleted' => true], 'Property archived');
    }

    tm_api_error('Unsupported properties endpoint.', 404, 'ROUTE_NOT_FOUND');
}

function tm_api_handle_floors_internal(PDO $pdo, int $subId, string $method, array $segments): void
{
    $floorId = (($segments[0] ?? '') === 'floors' && !empty($segments[1]) && ctype_digit((string)$segments[1]))
        ? (int)$segments[1]
        : ((!empty($segments[3]) && ctype_digit((string)$segments[3])) ? (int)$segments[3] : 0);

    $nestedPropId = (($segments[0] ?? '') === 'properties' && !empty($segments[1]) && ctype_digit((string)$segments[1]))
        ? (int)$segments[1] : 0;

    if ($method === 'GET' && $floorId === 0) {
        [$page, $perPage, $offset] = tm_api_pagination_params();
        $propId = $nestedPropId ?: (!empty($_GET['property_id']) ? (int)$_GET['property_id'] : 0);
        $where = "f.subscriber_id = ? AND f.is_archived = 0 AND f.deleted_at IS NULL";
        $params = [$subId];
        if ($propId > 0) { $where .= " AND f.property_id = ?"; $params[] = $propId; }

        $stCnt = $pdo->prepare("SELECT COUNT(*) FROM tenants_floors f WHERE {$where}");
        $stCnt->execute($params);
        $total = (int)$stCnt->fetchColumn();

        $st = $pdo->prepare("
            SELECT f.*, p.name AS property_name,
                (SELECT COUNT(*) FROM tenants_rooms r WHERE r.floor_id = f.id AND r.subscriber_id = f.subscriber_id AND r.is_archived = 0) AS rooms_count,
                (SELECT COUNT(*) FROM tenants_rooms r WHERE r.floor_id = f.id AND r.subscriber_id = f.subscriber_id AND r.is_archived = 0 AND r.status = 'occupied') AS occupied_count
            FROM tenants_floors f
            INNER JOIN tenants_properties p ON p.id = f.property_id
            WHERE {$where}
            ORDER BY p.name ASC, f.sort_order ASC, f.id ASC
            LIMIT {$perPage} OFFSET {$offset}
        ");
        $st->execute($params);
        tm_api_paginated($st->fetchAll(PDO::FETCH_ASSOC) ?: [], $total, $page, $perPage, 'floors', 'Floors retrieved');
    }

    if ($method === 'POST' && $floorId === 0) {
        $in = tm_api_read_input();
        $propId = $nestedPropId ?: (int)($in['property_id'] ?? 0);
        $fname  = tm_api_clean_str($in['floor_name'] ?? '', 100);
        if ($propId <= 0 || $fname === '') tm_api_error('property_id and floor_name are required.', 422, 'VALIDATION_ERROR');

        $chk = $pdo->prepare("SELECT id FROM tenants_properties WHERE id = ? AND subscriber_id = ? AND deleted_at IS NULL");
        $chk->execute([$propId, $subId]);
        if (!$chk->fetchColumn()) tm_api_error('Property not found for subscriber.', 403, 'OWNERSHIP_DENIED');

        $cuuid = tm_api_clean_str($in['client_uuid'] ?? '', 64) ?: null;
        if ($cuuid) {
            $dup = $pdo->prepare("SELECT * FROM tenants_floors WHERE subscriber_id = ? AND client_uuid = ? LIMIT 1");
            $dup->execute([$subId, $cuuid]);
            if ($ex = $dup->fetch(PDO::FETCH_ASSOC)) tm_api_ok($ex, 'Floor already synced (idempotent)', 200);
        }

        $pdo->prepare("
            INSERT INTO tenants_floors (subscriber_id, property_id, floor_name, floor_number, sort_order, notes, client_uuid, sync_version)
            VALUES (?, ?, ?, ?, ?, ?, ?, 1)
        ")->execute([
            $subId, $propId, $fname,
            tm_api_clean_str($in['floor_number'] ?? '1', 30) ?: '1',
            (int)($in['sort_order'] ?? 1),
            tm_api_clean_str($in['notes'] ?? '', 255),
            $cuuid,
        ]);
        $fid = (int)$pdo->lastInsertId();
        $st = $pdo->prepare("SELECT * FROM tenants_floors WHERE id = ? LIMIT 1");
        $st->execute([$fid]);
        tm_api_ok($st->fetch(PDO::FETCH_ASSOC), 'Floor created', 201);
    }

    if (($method === 'PUT' || $method === 'PATCH') && $floorId > 0) {
        $in = tm_api_read_input();
        $stEx = $pdo->prepare("SELECT * FROM tenants_floors WHERE id = ? AND subscriber_id = ? AND deleted_at IS NULL LIMIT 1");
        $stEx->execute([$floorId, $subId]);
        $ex = $stEx->fetch(PDO::FETCH_ASSOC);
        if (!$ex) tm_api_error('Floor not found.', 404, 'NOT_FOUND');

        if (isset($in['base_version']) && (int)$in['base_version'] !== (int)$ex['sync_version']) {
            tm_api_error('Sync version conflict detected on floor.', 409, 'VERSION_CONFLICT', ['server_record' => $ex]);
        }
        $pdo->prepare("
            UPDATE tenants_floors SET floor_name=?, floor_number=?, sort_order=?, notes=?, sync_version = sync_version + 1
            WHERE id = ? AND subscriber_id = ?
        ")->execute([
            array_key_exists('floor_name', $in) ? tm_api_clean_str($in['floor_name'], 100) : $ex['floor_name'],
            array_key_exists('floor_number', $in) ? tm_api_clean_str($in['floor_number'], 30) : $ex['floor_number'],
            array_key_exists('sort_order', $in) ? (int)$in['sort_order'] : (int)$ex['sort_order'],
            array_key_exists('notes', $in) ? tm_api_clean_str($in['notes'], 255) : $ex['notes'],
            $floorId, $subId,
        ]);
        $stEx->execute([$floorId, $subId]);
        tm_api_ok($stEx->fetch(PDO::FETCH_ASSOC), 'Floor updated');
    }

    if ($method === 'DELETE' && $floorId > 0) {
        $occ = $pdo->prepare("SELECT COUNT(*) FROM tenants_room_allocations WHERE floor_id = ? AND subscriber_id = ? AND is_active = 1");
        $occ->execute([$floorId, $subId]);
        if ((int)$occ->fetchColumn() > 0) tm_api_error('Cannot archive floor with active occupied rooms.', 409, 'FLOOR_HAS_ACTIVE_ALLOCATIONS');

        $pdo->prepare("UPDATE tenants_floors SET is_archived = 1, deleted_at = NOW(), sync_version = sync_version + 1 WHERE id = ? AND subscriber_id = ?")
            ->execute([$floorId, $subId]);
        tm_api_ok(['id' => $floorId, 'deleted' => true], 'Floor archived');
    }

    tm_api_error('Unsupported floors endpoint.', 404, 'ROUTE_NOT_FOUND');
}
