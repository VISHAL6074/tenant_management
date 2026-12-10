<?php
/**
 * admin/tenant_management/api/expenses/handler.php
 * Additional Charges, Charge Types, and Rule-Based Charges / Discounts REST API.
 * Mounted at both /v1/charges and /v1/expenses.
 */

function tm_api_handle_expenses(PDO $pdo, string $method, array $segments): void
{
    $ctx = tm_api_enforce_gates($pdo, 'expenses', true);
    $subscriberId = (int)$ctx['subscriber_id'];
    $sub = (string)($segments[1] ?? '');
    $subId = $segments[2] ?? '';

    // ---- Charge Types: /v1/charges/types or /v1/expenses/types ----
    if ($sub === 'types') {
        if ($method === 'GET' && $subId === '') {
            $st = $pdo->prepare("SELECT * FROM tenants_additional_charge_types WHERE subscriber_id = ? AND deleted_at IS NULL ORDER BY name ASC");
            $st->execute([$subscriberId]);
            tm_api_ok(['types' => $st->fetchAll(PDO::FETCH_ASSOC) ?: []], 'Charge types fetched successfully.');
        }

        if ($method === 'POST' && $subId === '') {
            $in = tm_api_read_input();
            $name = tm_api_clean_str($in['name'] ?? '', 120);
            if ($name === '') tm_api_error('Charge type name is required.', 422, 'VALIDATION_ERROR');
            $uuid = tm_api_clean_str($in['client_uuid'] ?? '', 64) ?: null;
            if ($uuid) {
                $dup = $pdo->prepare("SELECT * FROM tenants_additional_charge_types WHERE subscriber_id = ? AND client_uuid = ? LIMIT 1");
                $dup->execute([$subscriberId, $uuid]);
                if ($r = $dup->fetch(PDO::FETCH_ASSOC)) tm_api_ok(['type' => $r, 'idempotent' => true], 'Charge type already saved.');
            }
            $mode = tm_pick_enum($in['charge_mode'] ?? 'fixed', ['fixed', 'variable'], 'fixed');
            $freq = tm_pick_enum($in['frequency'] ?? 'recurring', ['recurring', 'one_time'], 'recurring');
            $amt  = max(0, (float)($in['default_amount'] ?? 0));
            $desc = tm_api_clean_str($in['description'] ?? '', 255);
            $en   = isset($in['is_enabled']) ? ((int)$in['is_enabled'] ? 1 : 0) : 1;

            $pdo->prepare("
                INSERT INTO tenants_additional_charge_types (subscriber_id, client_uuid, name, charge_mode, frequency, default_amount, description, is_enabled)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ")->execute([$subscriberId, $uuid, $name, $mode, $freq, $amt, $desc, $en]);
            $id = (int)$pdo->lastInsertId();
            $st = $pdo->prepare("SELECT * FROM tenants_additional_charge_types WHERE id = ? LIMIT 1");
            $st->execute([$id]);
            tm_api_ok(['type' => $st->fetch(PDO::FETCH_ASSOC)], 'Charge type created.', 201);
        }

        if (in_array($method, ['PUT', 'PATCH'], true) && ctype_digit((string)$subId)) {
            $id = (int)$subId;
            $in = tm_api_read_input();
            $st = $pdo->prepare("SELECT * FROM tenants_additional_charge_types WHERE id = ? AND subscriber_id = ? AND deleted_at IS NULL LIMIT 1");
            $st->execute([$id, $subscriberId]);
            $ex = $st->fetch(PDO::FETCH_ASSOC);
            if (!$ex) tm_api_error('Charge type not found.', 404, 'NOT_FOUND');

            $name = tm_api_clean_str($in['name'] ?? $ex['name'], 120);
            $mode = tm_pick_enum($in['charge_mode'] ?? $ex['charge_mode'], ['fixed', 'variable'], 'fixed');
            $freq = tm_pick_enum($in['frequency'] ?? $ex['frequency'], ['recurring', 'one_time'], 'recurring');
            $amt  = isset($in['default_amount']) ? max(0, (float)$in['default_amount']) : (float)$ex['default_amount'];
            $desc = array_key_exists('description', $in) ? tm_api_clean_str($in['description'], 255) : (string)$ex['description'];
            $en   = isset($in['is_enabled']) ? ((int)$in['is_enabled'] ? 1 : 0) : (int)$ex['is_enabled'];

            $pdo->prepare("
                UPDATE tenants_additional_charge_types
                SET name=?, charge_mode=?, frequency=?, default_amount=?, description=?, is_enabled=?, sync_version = sync_version + 1
                WHERE id=? AND subscriber_id=?
            ")->execute([$name, $mode, $freq, $amt, $desc, $en, $id, $subscriberId]);
            $st2 = $pdo->prepare("SELECT * FROM tenants_additional_charge_types WHERE id = ? LIMIT 1");
            $st2->execute([$id]);
            tm_api_ok(['type' => $st2->fetch(PDO::FETCH_ASSOC)], 'Charge type updated.');
        }

        if ($method === 'DELETE' && ctype_digit((string)$subId)) {
            $id = (int)$subId;
            $pdo->prepare("UPDATE tenants_additional_charge_types SET is_enabled = 0, deleted_at = NOW(), sync_version = sync_version + 1 WHERE id = ? AND subscriber_id = ?")
                ->execute([$id, $subscriberId]);
            tm_api_ok(['deleted_id' => $id], 'Charge type archived.');
        }
    }

    // ---- Charge Rules: /v1/charges/rules or /v1/expenses/rules ----
    if ($sub === 'rules') {
        if ($method === 'GET' && $subId === 'preview') {
            $scope   = tm_pick_enum($_GET['apply_scope'] ?? 'all', ['all', 'property', 'floor', 'room', 'renter'], 'all');
            $targets = json_decode((string)($_GET['target_ids_json'] ?? '[]'), true) ?: [];
            $exProps = json_decode((string)($_GET['exclude_property_ids_json'] ?? '[]'), true) ?: [];
            $exFlrs  = json_decode((string)($_GET['exclude_floor_ids_json'] ?? '[]'), true) ?: [];
            $exRms   = json_decode((string)($_GET['exclude_room_ids_json'] ?? '[]'), true) ?: [];
            $exRnts  = json_decode((string)($_GET['exclude_renter_ids_json'] ?? '[]'), true) ?: [];
            $ruleTmp = [
                'apply_scope'               => $scope,
                'target_ids_json'           => json_encode(array_map('intval', $targets)),
                'exclude_property_ids_json' => json_encode(array_map('intval', $exProps)),
                'exclude_floor_ids_json'    => json_encode(array_map('intval', $exFlrs)),
                'exclude_room_ids_json'     => json_encode(array_map('intval', $exRms)),
                'exclude_renter_ids_json'   => json_encode(array_map('intval', $exRnts)),
            ];
            $allocs = $pdo->prepare("
                SELECT al.id AS allocation_id, al.property_id, al.floor_id, al.room_id, al.renter_id,
                       r.full_name AS renter_name, rm.room_number, p.name AS property_name, fl.floor_name
                FROM tenants_room_allocations al
                INNER JOIN tenants_renters r ON r.id = al.renter_id
                INNER JOIN tenants_rooms rm ON rm.id = al.room_id
                INNER JOIN tenants_properties p ON p.id = al.property_id
                INNER JOIN tenants_floors fl ON fl.id = al.floor_id
                WHERE al.subscriber_id = ? AND al.is_active = 1
            ");
            $allocs->execute([$subscriberId]);
            $matched = [];
            foreach ($allocs->fetchAll(PDO::FETCH_ASSOC) ?: [] as $a) {
                if (tm_rule_matches_allocation($ruleTmp, $a)) $matched[] = $a;
            }
            tm_api_ok(['count' => count($matched), 'matched_allocations' => $matched], 'Rule preview evaluated.');
        }

        if ($method === 'GET' && $subId === '') {
            $st = $pdo->prepare("SELECT * FROM tenants_charge_rules WHERE subscriber_id = ? AND deleted_at IS NULL ORDER BY id DESC");
            $st->execute([$subscriberId]);
            tm_api_ok(['rules' => $st->fetchAll(PDO::FETCH_ASSOC) ?: []], 'Charge rules fetched.');
        }

        if ($method === 'POST' && $subId === '') {
            $in = tm_api_read_input();
            $ruleName   = tm_api_clean_str($in['rule_name'] ?? '', 160);
            $chargeName = tm_api_clean_str($in['charge_name'] ?? $ruleName, 140);
            $amount     = max(0, (float)($in['amount'] ?? 0));
            if ($ruleName === '' || $amount <= 0) tm_api_error('rule_name and positive amount are required.', 422, 'VALIDATION_ERROR');

            $uuid = tm_api_clean_str($in['client_uuid'] ?? '', 64) ?: null;
            if ($uuid) {
                $dup = $pdo->prepare("SELECT * FROM tenants_charge_rules WHERE subscriber_id = ? AND client_uuid = ? LIMIT 1");
                $dup->execute([$subscriberId, $uuid]);
                if ($r = $dup->fetch(PDO::FETCH_ASSOC)) tm_api_ok(['rule' => $r, 'idempotent' => true], 'Charge rule already exists.');
            }

            $toJson = static function ($v): string {
                if (is_string($v)) {
                    $dec = json_decode($v, true);
                    if (is_array($dec)) $v = $dec;
                    else $v = array_filter(array_map('intval', explode(',', $v)));
                }
                return json_encode(array_values(array_unique(array_map('intval', is_array($v) ? $v : []))));
            };

            $kind   = tm_pick_enum($in['entry_kind'] ?? 'charge', ['charge', 'discount'], 'charge');
            $freq   = tm_pick_enum($in['frequency'] ?? 'recurring', ['recurring', 'one_time'], 'recurring');
            $scope  = tm_pick_enum($in['apply_scope'] ?? 'all', ['all', 'property', 'floor', 'room', 'renter'], 'all');
            $bYear  = !empty($in['billing_year']) ? (int)$in['billing_year'] : null;
            $bMonth = !empty($in['billing_month']) ? (int)$in['billing_month'] : null;
            $ctId   = !empty($in['charge_type_id']) ? (int)$in['charge_type_id'] : null;
            $active = isset($in['is_active']) ? ((int)$in['is_active'] ? 1 : 0) : 1;

            $pdo->prepare("
                INSERT INTO tenants_charge_rules
                    (subscriber_id, client_uuid, charge_type_id, rule_name, charge_name, entry_kind, amount, frequency, billing_year, billing_month,
                     apply_scope, target_ids_json, exclude_property_ids_json, exclude_floor_ids_json, exclude_room_ids_json, exclude_renter_ids_json, is_active, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ")->execute([
                $subscriberId, $uuid, $ctId, $ruleName, $chargeName, $kind, $amount, $freq, $bYear, $bMonth, $scope,
                $toJson($in['target_ids'] ?? ($in['target_ids_json'] ?? [])),
                $toJson($in['exclude_property_ids'] ?? ($in['exclude_property_ids_json'] ?? [])),
                $toJson($in['exclude_floor_ids'] ?? ($in['exclude_floor_ids_json'] ?? [])),
                $toJson($in['exclude_room_ids'] ?? ($in['exclude_room_ids_json'] ?? [])),
                $toJson($in['exclude_renter_ids'] ?? ($in['exclude_renter_ids_json'] ?? [])),
                $active, (string)($ctx['user']['id'] ?? '')
            ]);
            $id = (int)$pdo->lastInsertId();
            $st = $pdo->prepare("SELECT * FROM tenants_charge_rules WHERE id = ? LIMIT 1");
            $st->execute([$id]);
            tm_api_ok(['rule' => $st->fetch(PDO::FETCH_ASSOC)], 'Charge rule created.', 201);
        }

        if ($method === 'POST' && ctype_digit((string)$subId) && ($segments[3] ?? '') === 'toggle') {
            $id = (int)$subId;
            $pdo->prepare("UPDATE tenants_charge_rules SET is_active = 1 - is_active, sync_version = sync_version + 1 WHERE id = ? AND subscriber_id = ? AND deleted_at IS NULL")
                ->execute([$id, $subscriberId]);
            $st = $pdo->prepare("SELECT * FROM tenants_charge_rules WHERE id = ? AND subscriber_id = ? LIMIT 1");
            $st->execute([$id, $subscriberId]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) tm_api_error('Charge rule not found.', 404, 'NOT_FOUND');
            tm_api_ok(['rule' => $row], 'Charge rule toggled.');
        }

        if (in_array($method, ['PUT', 'PATCH'], true) && ctype_digit((string)$subId)) {
            $id = (int)$subId;
            $in = tm_api_read_input();
            $st = $pdo->prepare("SELECT * FROM tenants_charge_rules WHERE id = ? AND subscriber_id = ? AND deleted_at IS NULL LIMIT 1");
            $st->execute([$id, $subscriberId]);
            $ex = $st->fetch(PDO::FETCH_ASSOC);
            if (!$ex) tm_api_error('Charge rule not found.', 404, 'NOT_FOUND');

            $ruleName   = tm_api_clean_str($in['rule_name'] ?? $ex['rule_name'], 160);
            $chargeName = tm_api_clean_str($in['charge_name'] ?? $ex['charge_name'], 140);
            $amount     = isset($in['amount']) ? max(0, (float)$in['amount']) : (float)$ex['amount'];
            $kind       = tm_pick_enum($in['entry_kind'] ?? $ex['entry_kind'], ['charge', 'discount'], 'charge');
            $freq       = tm_pick_enum($in['frequency'] ?? $ex['frequency'], ['recurring', 'one_time'], 'recurring');
            $scope      = tm_pick_enum($in['apply_scope'] ?? $ex['apply_scope'], ['all', 'property', 'floor', 'room', 'renter'], 'all');
            $active     = isset($in['is_active']) ? ((int)$in['is_active'] ? 1 : 0) : (int)$ex['is_active'];

            $pdo->prepare("
                UPDATE tenants_charge_rules
                SET rule_name=?, charge_name=?, amount=?, entry_kind=?, frequency=?, apply_scope=?, is_active=?, sync_version = sync_version + 1
                WHERE id=? AND subscriber_id=?
            ")->execute([$ruleName, $chargeName, $amount, $kind, $freq, $scope, $active, $id, $subscriberId]);

            $st2 = $pdo->prepare("SELECT * FROM tenants_charge_rules WHERE id = ? LIMIT 1");
            $st2->execute([$id]);
            tm_api_ok(['rule' => $st2->fetch(PDO::FETCH_ASSOC)], 'Charge rule updated.');
        }

        if ($method === 'DELETE' && ctype_digit((string)$subId)) {
            $id = (int)$subId;
            $pdo->prepare("UPDATE tenants_charge_rules SET is_active = 0, deleted_at = NOW(), sync_version = sync_version + 1 WHERE id = ? AND subscriber_id = ?")
                ->execute([$id, $subscriberId]);
            tm_api_ok(['deleted_id' => $id], 'Charge rule deleted.');
        }
    }

    // ---- One-Off Applied Additional Charges: /v1/charges or /v1/expenses ----
    if ($sub === '' && $method === 'GET') {
        [$page, $perPage, $offset] = tm_api_pagination_params();
        $year  = (int)($_GET['year'] ?? 0);
        $month = (int)($_GET['month'] ?? 0);
        $alloc = (int)($_GET['allocation_id'] ?? 0);

        $where = "ac.subscriber_id = ? AND ac.deleted_at IS NULL";
        $params = [$subscriberId];
        if ($year > 0)  { $where .= " AND ac.billing_year = ?"; $params[] = $year; }
        if ($month > 0) { $where .= " AND ac.billing_month = ?"; $params[] = $month; }
        if ($alloc > 0) { $where .= " AND ac.allocation_id = ?"; $params[] = $alloc; }

        $stCnt = $pdo->prepare("SELECT COUNT(*) FROM tenants_additional_charges ac WHERE {$where}");
        $stCnt->execute($params);
        $total = (int)$stCnt->fetchColumn();

        $st = $pdo->prepare("
            SELECT ac.*, r.full_name AS renter_name, rm.room_number
            FROM tenants_additional_charges ac
            LEFT JOIN tenants_renters r ON r.id = ac.renter_id
            LEFT JOIN tenants_rooms rm ON rm.id = ac.room_id
            WHERE {$where} ORDER BY ac.id DESC LIMIT {$perPage} OFFSET {$offset}
        ");
        $st->execute($params);
        tm_api_paginated($st->fetchAll(PDO::FETCH_ASSOC) ?: [], $total, $page, $perPage, 'charges', 'Additional charges fetched.');
    }

    if ($sub === '' && $method === 'POST') {
        $in = tm_api_read_input();
        $allocId    = (int)($in['allocation_id'] ?? 0);
        $year       = (int)($in['billing_year'] ?? date('Y'));
        $month      = (int)($in['billing_month'] ?? date('n'));
        $chargeName = tm_api_clean_str($in['charge_name'] ?? '', 140);
        $kind       = tm_pick_enum($in['entry_kind'] ?? 'charge', ['charge', 'discount'], 'charge');
        $amount     = round(max(0, (float)($in['amount'] ?? 0)), 2);
        $ctId       = !empty($in['charge_type_id']) ? (int)$in['charge_type_id'] : null;
        $notes      = tm_api_clean_str($in['notes'] ?? '', 255);
        $uuid       = tm_api_clean_str($in['client_uuid'] ?? '', 64) ?: null;

        if ($allocId <= 0 || $chargeName === '' || $amount <= 0) {
            tm_api_error('allocation_id, charge_name and positive amount are required.', 422, 'VALIDATION_ERROR');
        }

        if ($uuid) {
            $dup = $pdo->prepare("SELECT * FROM tenants_additional_charges WHERE subscriber_id = ? AND client_uuid = ? LIMIT 1");
            $dup->execute([$subscriberId, $uuid]);
            if ($r = $dup->fetch(PDO::FETCH_ASSOC)) tm_api_ok(['charge' => $r, 'idempotent' => true], 'Charge already posted.');
        }

        $stAl = $pdo->prepare("SELECT * FROM tenants_room_allocations WHERE id = ? AND subscriber_id = ? LIMIT 1");
        $stAl->execute([$allocId, $subscriberId]);
        $alloc = $stAl->fetch(PDO::FETCH_ASSOC);
        if (!$alloc) tm_api_error('Allocation not found.', 404, 'NOT_FOUND');

        $ledger = tm_sync_renter_ledger_for_period($pdo, $subscriberId, $allocId, $year, $month);

        $pdo->prepare("
            INSERT INTO tenants_additional_charges
                (subscriber_id, client_uuid, charge_type_id, property_id, room_id, renter_id, allocation_id, rent_history_id,
                 billing_year, billing_month, charge_name, entry_kind, amount, notes, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            $subscriberId, $uuid, $ctId, $alloc['property_id'], $alloc['room_id'], $alloc['renter_id'],
            $allocId, $ledger['id'], $year, $month, $chargeName, $kind, $amount, $notes, (string)($ctx['user']['id'] ?? '')
        ]);
        $chargeId = (int)$pdo->lastInsertId();

        // Re-sync ledger totals
        $updatedLedger = tm_sync_renter_ledger_for_period($pdo, $subscriberId, $allocId, $year, $month);
        $stNew = $pdo->prepare("SELECT * FROM tenants_additional_charges WHERE id = ? LIMIT 1");
        $stNew->execute([$chargeId]);
        tm_api_ok(['charge' => $stNew->fetch(PDO::FETCH_ASSOC), 'ledger' => $updatedLedger], 'Additional charge applied.', 201);
    }

    tm_api_error('Charges endpoint not found.', 404, 'NOT_FOUND');
}
