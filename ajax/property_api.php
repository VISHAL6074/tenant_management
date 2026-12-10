<?php
/**
 * admin/tenant_management/ajax/property_api.php
 * Subscriber-Isolated Property, Floor, Single & Bulk Room Management API.
 */

require_once __DIR__ . '/../../../db_connect.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../migrations/schema.php';
require_once __DIR__ . '/../includes/uploads.php';
require_once __DIR__ . '/../includes/finance_engine.php';

global $pdo;
tm_init_schema($pdo);
tm_enforce_post_csrf(true);
$subscriberId = tm_resolve_subscriber_id($pdo, true);
if (!$subscriberId) {
    tm_json(['ok' => false, 'error' => 'Please select a Tenant subscriber first.'], 400);
}

$action = (string)($_REQUEST['action'] ?? 'list_properties');

try {
    /* -------------------- PROPERTIES -------------------- */
    if ($action === 'list_properties') {
        $showArchived = !empty($_GET['include_archived']) ? 1 : 0;
        $st = $pdo->prepare("
            SELECT p.*,
                (SELECT COUNT(*) FROM tenants_floors f WHERE f.property_id = p.id AND f.subscriber_id = ? AND f.is_archived = 0) AS floors_count,
                (SELECT COUNT(*) FROM tenants_rooms r WHERE r.property_id = p.id AND r.subscriber_id = ? AND r.is_archived = 0) AS rooms_count,
                (SELECT COUNT(*) FROM tenants_rooms r WHERE r.property_id = p.id AND r.subscriber_id = ? AND r.is_archived = 0 AND r.status = 'occupied') AS occupied_count
            FROM tenants_properties p
            WHERE p.subscriber_id = ? " . ($showArchived ? '' : 'AND p.is_archived = 0') . "
            ORDER BY p.is_archived ASC, p.id DESC
        ");
        $st->execute([$subscriberId, $subscriberId, $subscriberId, $subscriberId]);
        tm_json(['ok' => true, 'properties' => $st->fetchAll(PDO::FETCH_ASSOC) ?: []]);
    }

    if ($action === 'save_property' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id      = (int)($_POST['id'] ?? 0);
        $name    = trim((string)($_POST['name'] ?? ''));
        $code    = trim((string)($_POST['property_code'] ?? ''));
        $addr    = trim((string)($_POST['address'] ?? ''));
        $city    = trim((string)($_POST['city'] ?? ''));
        $state   = trim((string)($_POST['state'] ?? ''));
        $postal  = trim((string)($_POST['postal_code'] ?? ''));
        $desc    = trim((string)($_POST['description'] ?? ''));
        $cperson = trim((string)($_POST['contact_person'] ?? ''));
        $cphone  = trim((string)($_POST['contact_phone'] ?? ''));
        $cemail  = trim((string)($_POST['contact_email'] ?? ''));

        if ($name === '') tm_json(['ok' => false, 'error' => 'Property name is required.'], 400);

        if ($id > 0) {
            $st = $pdo->prepare("
                UPDATE tenants_properties SET name=?, property_code=?, address=?, city=?, state=?, postal_code=?, description=?, contact_person=?, contact_phone=?, contact_email=?
                WHERE id = ? AND subscriber_id = ?
            ");
            $st->execute([$name, $code, $addr, $city, $state, $postal, $desc, $cperson, $cphone, $cemail, $id, $subscriberId]);
            if ($st->rowCount() === 0) {
                $chk = $pdo->prepare("SELECT id FROM tenants_properties WHERE id = ? AND subscriber_id = ?");
                $chk->execute([$id, $subscriberId]);
                if (!$chk->fetchColumn()) tm_json(['ok' => false, 'error' => 'Property not found for your account.'], 404);
            }
            $propId = $id;
        } else {
            $pdo->prepare("
                INSERT INTO tenants_properties (subscriber_id, name, property_code, address, city, state, postal_code, description, contact_person, contact_phone, contact_email)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ")->execute([$subscriberId, $name, $code, $addr, $city, $state, $postal, $desc, $cperson, $cphone, $cemail]);
            $propId = (int)$pdo->lastInsertId();
        }
        tm_audit_log($pdo, $subscriberId, $id > 0 ? 'update_property' : 'create_property', 'property', $propId, ['name' => $name]);
        tm_json(['ok' => true, 'property_id' => $propId]);
    }

    if ($action === 'archive_property' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        $archive = isset($_POST['is_archived']) ? (int)$_POST['is_archived'] : 1;
        // Block archiving if rooms currently occupied
        if ($archive === 1) {
            $occ = $pdo->prepare("SELECT COUNT(*) FROM tenants_room_allocations WHERE property_id = ? AND subscriber_id = ? AND is_active = 1");
            $occ->execute([$id, $subscriberId]);
            if ((int)$occ->fetchColumn() > 0) {
                tm_json(['ok' => false, 'error' => 'Cannot archive a property that still has active occupied rooms. Close allocations first.'], 409);
            }
        }
        $pdo->prepare("UPDATE tenants_properties SET is_archived = ? WHERE id = ? AND subscriber_id = ?")->execute([$archive ? 1 : 0, $id, $subscriberId]);
        tm_audit_log($pdo, $subscriberId, 'archive_property', 'property', $id, ['archived' => $archive]);
        tm_json(['ok' => true]);
    }

    /* -------------------- FLOORS -------------------- */
    if ($action === 'list_floors') {
        $propId = !empty($_GET['property_id']) ? (int)$_GET['property_id'] : 0;
        $sql = "
            SELECT f.*, p.name AS property_name,
                (SELECT COUNT(*) FROM tenants_rooms r WHERE r.floor_id = f.id AND r.subscriber_id = ? AND r.is_archived = 0) AS rooms_count,
                (SELECT COUNT(*) FROM tenants_rooms r WHERE r.floor_id = f.id AND r.subscriber_id = ? AND r.is_archived = 0 AND r.status = 'occupied') AS occupied_count
            FROM tenants_floors f
            INNER JOIN tenants_properties p ON p.id = f.property_id
            WHERE f.subscriber_id = ? AND f.is_archived = 0
        ";
        $params = [$subscriberId, $subscriberId, $subscriberId];
        if ($propId > 0) {
            $sql .= " AND f.property_id = ?";
            $params[] = $propId;
        }
        $sql .= " ORDER BY p.name ASC, f.sort_order ASC, f.id ASC";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        tm_json(['ok' => true, 'floors' => $st->fetchAll(PDO::FETCH_ASSOC) ?: []]);
    }

    if ($action === 'save_floor' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id     = (int)($_POST['id'] ?? 0);
        $propId = (int)($_POST['property_id'] ?? 0);
        $fname  = trim((string)($_POST['floor_name'] ?? ''));
        $fnum   = trim((string)($_POST['floor_number'] ?? '1'));
        $order  = (int)($_POST['sort_order'] ?? 1);
        $notes  = trim((string)($_POST['notes'] ?? ''));

        if ($propId <= 0 || $fname === '') {
            tm_json(['ok' => false, 'error' => 'Property and Floor Name are required.'], 400);
        }
        $chkP = $pdo->prepare("SELECT id FROM tenants_properties WHERE id = ? AND subscriber_id = ?");
        $chkP->execute([$propId, $subscriberId]);
        if (!$chkP->fetchColumn()) tm_json(['ok' => false, 'error' => 'Property does not belong to this subscriber.'], 403);

        if ($id > 0) {
            $pdo->prepare("UPDATE tenants_floors SET property_id=?, floor_name=?, floor_number=?, sort_order=?, notes=? WHERE id = ? AND subscriber_id = ?")
                ->execute([$propId, $fname, $fnum, $order, $notes, $id, $subscriberId]);
            $fid = $id;
        } else {
            $pdo->prepare("INSERT INTO tenants_floors (subscriber_id, property_id, floor_name, floor_number, sort_order, notes) VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([$subscriberId, $propId, $fname, $fnum, $order, $notes]);
            $fid = (int)$pdo->lastInsertId();
        }
        tm_json(['ok' => true, 'floor_id' => $fid]);
    }

    if ($action === 'archive_floor' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        $occ = $pdo->prepare("SELECT COUNT(*) FROM tenants_room_allocations WHERE floor_id = ? AND subscriber_id = ? AND is_active = 1");
        $occ->execute([$id, $subscriberId]);
        if ((int)$occ->fetchColumn() > 0) {
            tm_json(['ok' => false, 'error' => 'Cannot archive floor with active occupied rooms.'], 409);
        }
        $pdo->prepare("UPDATE tenants_floors SET is_archived = 1 WHERE id = ? AND subscriber_id = ?")->execute([$id, $subscriberId]);
        tm_json(['ok' => true]);
    }

    /* -------------------- ROOMS & BULK GENERATION -------------------- */
    if ($action === 'list_rooms') {
        $propId = !empty($_GET['property_id']) ? (int)$_GET['property_id'] : 0;
        $floorId = !empty($_GET['floor_id']) ? (int)$_GET['floor_id'] : 0;
        $statusFilter = trim((string)($_GET['status'] ?? ''));

        $sql = "
            SELECT rm.*, p.name AS property_name, f.floor_name, f.sort_order AS floor_sort,
                   al.id AS active_allocation_id, al.renter_id AS active_renter_id,
                   rnt.full_name AS renter_name, rnt.mobile_number AS renter_mobile,
                   COALESCE(dues.due_total, 0) AS room_outstanding,
                   COALESCE(dues.unpaid_invoice_count, 0) AS unpaid_invoice_count,
                   dues.oldest_due_date AS oldest_due_date
            FROM tenants_rooms rm
            INNER JOIN tenants_properties p ON p.id = rm.property_id
            INNER JOIN tenants_floors f ON f.id = rm.floor_id
            LEFT JOIN tenants_room_allocations al ON al.room_id = rm.id AND al.is_active = 1 AND al.subscriber_id = ?
            LEFT JOIN tenants_renters rnt ON rnt.id = al.renter_id AND rnt.subscriber_id = rm.subscriber_id
            LEFT JOIN (
                SELECT subscriber_id, allocation_id,
                       SUM(CASE WHEN remaining_balance > 0.009 THEN remaining_balance ELSE 0 END) AS due_total,
                       SUM(CASE WHEN remaining_balance > 0.009 THEN 1 ELSE 0 END) AS unpaid_invoice_count,
                       MIN(CASE WHEN remaining_balance > 0.009 THEN due_date ELSE NULL END) AS oldest_due_date
                FROM tenants_rent_history
                WHERE deleted_at IS NULL AND due_date <= CURDATE()
                GROUP BY subscriber_id, allocation_id
            ) dues ON dues.subscriber_id = al.subscriber_id AND dues.allocation_id = al.id
            WHERE rm.subscriber_id = ? AND rm.is_archived = 0
        ";
        $params = [$subscriberId, $subscriberId];
        if ($propId > 0) { $sql .= " AND rm.property_id = ?"; $params[] = $propId; }
        if ($floorId > 0) { $sql .= " AND rm.floor_id = ?"; $params[] = $floorId; }
        if ($statusFilter !== '') { $sql .= " AND rm.status = ?"; $params[] = $statusFilter; }
        $sql .= " ORDER BY p.name ASC, f.sort_order ASC, rm.room_number ASC";

        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rooms = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rooms as &$rm) {
            $rm['photos'] = json_decode((string)($rm['photos_json'] ?? '[]'), true) ?: [];
        }
        unset($rm);

        $settings = tm_get_settings($pdo, $subscriberId);
        tm_json(['ok' => true, 'rooms' => $rooms, 'default_rent' => (float)$settings['default_monthly_rent']]);
    }

    if ($action === 'save_room' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id      = (int)($_POST['id'] ?? 0);
        $propId  = (int)($_POST['property_id'] ?? 0);
        $floorId = (int)($_POST['floor_id'] ?? 0);
        $num     = trim((string)($_POST['room_number'] ?? ''));
        $rtype   = trim((string)($_POST['room_type'] ?? 'Single')) ?: 'Single';
        $rent    = max(0, (float)($_POST['monthly_rent'] ?? 0));
        $status  = tm_pick_enum($_POST['status'] ?? null, ['vacant', 'occupied', 'reserved', 'maintenance'], 'vacant');
        $desc    = trim((string)($_POST['description'] ?? ''));

        if ($propId <= 0 || $floorId <= 0 || $num === '') {
            tm_json(['ok' => false, 'error' => 'Property, Floor and Room Number are required.'], 400);
        }

        // Verify ownership of property & floor
        $chkF = $pdo->prepare("SELECT id FROM tenants_floors WHERE id = ? AND property_id = ? AND subscriber_id = ?");
        $chkF->execute([$floorId, $propId, $subscriberId]);
        if (!$chkF->fetchColumn()) tm_json(['ok' => false, 'error' => 'Invalid Property / Floor selection.'], 403);

        $photos = [];
        if ($id > 0) {
            $stOld = $pdo->prepare("SELECT photos_json, status FROM tenants_rooms WHERE id = ? AND subscriber_id = ?");
            $stOld->execute([$id, $subscriberId]);
            $oldRm = $stOld->fetch(PDO::FETCH_ASSOC);
            if (!$oldRm) tm_json(['ok' => false, 'error' => 'Room not found.'], 404);
            $photos = json_decode((string)($oldRm['photos_json'] ?? '[]'), true) ?: [];
        }

        if (!empty($_FILES['room_photos']['name'])) {
            $files = $_FILES['room_photos'];
            $cnt = is_array($files['name']) ? count($files['name']) : 0;
            for ($i = 0; $i < $cnt; $i++) {
                if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
                $single = [
                    'name'     => $files['name'][$i],
                    'type'     => $files['type'][$i],
                    'tmp_name' => $files['tmp_name'][$i],
                    'error'    => $files['error'][$i],
                    'size'     => $files['size'][$i],
                ];
                $up = tm_handle_upload($single, $subscriberId, 'rooms', tm_image_mimes());
                if ($up['ok']) $photos[] = $up['rel_path'];
            }
        }

        if ($id > 0) {
            $pdo->prepare("
                UPDATE tenants_rooms SET property_id=?, floor_id=?, room_number=?, room_type=?, monthly_rent=?, status=?, description=?, photos_json=?
                WHERE id = ? AND subscriber_id = ?
            ")->execute([$propId, $floorId, $num, $rtype, $rent, $status, $desc, json_encode(array_values($photos)), $id, $subscriberId]);
            $rid = $id;
        } else {
            $pdo->prepare("
                INSERT INTO tenants_rooms (subscriber_id, property_id, floor_id, room_number, room_type, monthly_rent, status, description, photos_json)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ")->execute([$subscriberId, $propId, $floorId, $num, $rtype, $rent, $status, $desc, json_encode(array_values($photos))]);
            $rid = (int)$pdo->lastInsertId();
        }
        tm_json(['ok' => true, 'room_id' => $rid]);
    }

    if ($action === 'bulk_create_rooms' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $propId   = (int)($_POST['property_id'] ?? 0);
        $floorId  = (int)($_POST['floor_id'] ?? 0);
        $prefix   = trim((string)($_POST['prefix'] ?? ''));
        $startNum = (int)($_POST['start_number'] ?? 101);
        $endNum   = (int)($_POST['end_number'] ?? 110);
        $padLen   = max(0, min(6, (int)($_POST['zero_pad'] ?? 0)));
        $rtype    = trim((string)($_POST['room_type'] ?? 'Standard')) ?: 'Standard';
        $rent     = max(0, (float)($_POST['monthly_rent'] ?? 0));
        $desc     = trim((string)($_POST['description'] ?? ''));

        if ($propId <= 0 || $floorId <= 0 || $endNum < $startNum || ($endNum - $startNum) > 250) {
            tm_json(['ok' => false, 'error' => 'Provide a valid Property, Floor, and room range (max 250 rooms per batch).'], 400);
        }

        $chkF = $pdo->prepare("SELECT id FROM tenants_floors WHERE id = ? AND property_id = ? AND subscriber_id = ?");
        $chkF->execute([$floorId, $propId, $subscriberId]);
        if (!$chkF->fetchColumn()) tm_json(['ok' => false, 'error' => 'Invalid Property / Floor selection.'], 403);

        $created = [];
        $skipped = [];
        $chkDup = $pdo->prepare("SELECT id FROM tenants_rooms WHERE subscriber_id = ? AND property_id = ? AND floor_id = ? AND room_number = ?");
        $insRm  = $pdo->prepare("INSERT INTO tenants_rooms (subscriber_id, property_id, floor_id, room_number, room_type, monthly_rent, status, description, photos_json) VALUES (?, ?, ?, ?, ?, ?, 'vacant', ?, '[]')");

        $pdo->beginTransaction();
        try {
            for ($n = $startNum; $n <= $endNum; $n++) {
                $numPart = $padLen > 0 ? str_pad((string)$n, $padLen, '0', STR_PAD_LEFT) : (string)$n;
                $roomNum = $prefix . $numPart;
                $chkDup->execute([$subscriberId, $propId, $floorId, $roomNum]);
                if ($chkDup->fetchColumn()) {
                    $skipped[] = $roomNum;
                    continue;
                }
                $insRm->execute([$subscriberId, $propId, $floorId, $roomNum, $rtype, $rent, $desc]);
                $created[] = $roomNum;
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        tm_audit_log($pdo, $subscriberId, 'bulk_create_rooms', 'room', $floorId, ['created_count' => count($created), 'range' => "$startNum-$endNum"]);
        tm_json(['ok' => true, 'created' => $created, 'skipped' => $skipped]);
    }

    if ($action === 'archive_room' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        $occ = $pdo->prepare("SELECT COUNT(*) FROM tenants_room_allocations WHERE room_id = ? AND subscriber_id = ? AND is_active = 1");
        $occ->execute([$id, $subscriberId]);
        if ((int)$occ->fetchColumn() > 0) {
            tm_json(['ok' => false, 'error' => 'Cannot archive an occupied room. Move out or transfer renter first.'], 409);
        }
        $pdo->prepare("UPDATE tenants_rooms SET is_archived = 1 WHERE id = ? AND subscriber_id = ?")->execute([$id, $subscriberId]);
        tm_json(['ok' => true]);
    }

    tm_json(['ok' => false, 'error' => 'Unsupported property action.'], 400);
} catch (Throwable $e) {
    tm_json(['ok' => false, 'error' => $e->getMessage()], 500);
}
