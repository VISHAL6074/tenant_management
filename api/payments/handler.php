<?php
/**
 * admin/tenant_management/api/payments/handler.php
 * Monthly Rent Ledger, Unpaid Rooms, Settlement Preview, FIFO/Manual Settlement, Receipts & Electricity API.
 */

function tm_api_handle_payments(PDO $pdo, string $method, array $segments): void
{
    $ctx = tm_api_enforce_gates($pdo, 'payments', true);
    $subscriberId = (int)$ctx['subscriber_id'];
    $sub  = (string)($segments[1] ?? '');
    $sub2 = (string)($segments[2] ?? '');

    // GET /v1/payments/ledger?year=&month=&property_id=&status=
    if ($method === 'GET' && $sub === 'ledger') {
        $year   = (int)($_GET['year'] ?? date('Y'));
        $month  = (int)($_GET['month'] ?? date('n'));
        $propId = !empty($_GET['property_id']) ? (int)$_GET['property_id'] : 0;
        $statusFilter = tm_api_clean_str($_GET['status'] ?? '', 30);

        $settings = tm_get_settings($pdo, $subscriberId);
        $periodEnd = sprintf('%04d-%02d-%02d', $year, $month, (int)date('t', mktime(0, 0, 0, max(1, min(12, $month)), 1, $year)));
        $stAct = $pdo->prepare("SELECT DISTINCT renter_id FROM tenants_room_allocations WHERE subscriber_id = ? AND is_active = 1 AND deleted_at IS NULL AND move_in_date <= ?");
        $stAct->execute([$subscriberId, $periodEnd]);
        foreach ($stAct->fetchAll(PDO::FETCH_COLUMN) as $ledgerRenterId) {
            tm_ensure_renter_ledger_through_period($pdo, $subscriberId, (int)$ledgerRenterId, $year, $month);
        }

        $sql = "
            SELECT rh.*,
                   r.full_name AS renter_name, r.profile_photo, r.mobile_number, r.email, r.advance_balance,
                   p.name AS property_name, f.floor_name, rm.room_number,
                   COALESCE((
                       SELECT SUM(prev.remaining_balance)
                       FROM tenants_rent_history prev
                       WHERE prev.subscriber_id = rh.subscriber_id
                         AND prev.renter_id = rh.renter_id
                         AND prev.remaining_balance > 0
                         AND prev.deleted_at IS NULL
                         AND (prev.billing_year < rh.billing_year OR (prev.billing_year = rh.billing_year AND prev.billing_month < rh.billing_month))
                   ), 0) AS previous_outstanding
            FROM tenants_rent_history rh
            INNER JOIN tenants_renters r ON r.id = rh.renter_id
            INNER JOIN tenants_properties p ON p.id = rh.property_id
            INNER JOIN tenants_rooms rm ON rm.id = rh.room_id
            LEFT JOIN tenants_floors f ON f.id = rm.floor_id
            WHERE rh.subscriber_id = ? AND rh.billing_year = ? AND rh.billing_month = ?
              AND rh.deleted_at IS NULL AND r.status = 'active'
        ";
        $params = [$subscriberId, $year, $month];
        if ($propId > 0) { $sql .= " AND rh.property_id = ?"; $params[] = $propId; }
        if ($statusFilter !== '') { $sql .= " AND rh.status = ?"; $params[] = $statusFilter; }
        $sql .= " ORDER BY p.name ASC, rm.room_number ASC, rh.id DESC";

        $st = $pdo->prepare($sql);
        $st->execute($params);
        tm_api_ok([
            'year'     => $year,
            'month'    => $month,
            'currency' => $settings['currency_symbol'] ?? '₹',
            'ledger'   => $st->fetchAll(PDO::FETCH_ASSOC) ?: [],
        ], 'Monthly rent ledger fetched.');
    }

    // GET /v1/payments/unpaid-rooms?year=&month=&property_id=
    if ($method === 'GET' && $sub === 'unpaid-rooms') {
        $year   = (int)($_GET['year'] ?? date('Y'));
        $month  = (int)($_GET['month'] ?? date('n'));
        $propId = !empty($_GET['property_id']) ? (int)$_GET['property_id'] : 0;

        $periodEnd = sprintf('%04d-%02d-%02d', $year, $month, (int)date('t', mktime(0, 0, 0, max(1, min(12, $month)), 1, $year)));
        $stAct = $pdo->prepare("
            SELECT id FROM tenants_room_allocations
            WHERE subscriber_id = ? AND is_active = 1 AND deleted_at IS NULL AND move_in_date <= ? " . ($propId > 0 ? "AND property_id = ?" : "")
        );
        $stAct->execute($propId > 0 ? [$subscriberId, $periodEnd, $propId] : [$subscriberId, $periodEnd]);
        $activeAllocIds = $stAct->fetchAll(PDO::FETCH_COLUMN);
        $renterIds = [];
        if ($activeAllocIds) {
            $in = implode(',', array_fill(0, count($activeAllocIds), '?'));
            $stRenters = $pdo->prepare("SELECT DISTINCT renter_id FROM tenants_room_allocations WHERE subscriber_id = ? AND id IN ($in)");
            $stRenters->execute(array_merge([$subscriberId], array_map('intval', $activeAllocIds)));
            $renterIds = $stRenters->fetchAll(PDO::FETCH_COLUMN) ?: [];
        }
        foreach ($renterIds as $ledgerRenterId) {
            tm_ensure_renter_ledger_through_period($pdo, $subscriberId, (int)$ledgerRenterId, $year, $month);
        }

        $sql = "
            SELECT rh.id AS rent_history_id, rh.renter_id, rh.allocation_id, rh.property_id, rh.room_id,
                   rh.billing_year, rh.billing_month, rh.period_label, rh.due_date, rh.base_rent,
                   rh.electricity_charge, rh.additional_charges_total, rh.late_fee, rh.discount_amount,
                   rh.total_payable, rh.amount_paid, rh.advance_applied, rh.remaining_balance, rh.status,
                   rm.room_number, rm.floor_id, f.floor_name, f.sort_order AS floor_sort,
                   p.name AS property_name,
                   r.full_name AS renter_name, r.profile_photo, r.mobile_number, r.advance_balance
            FROM tenants_rent_history rh
            INNER JOIN tenants_room_allocations al ON al.id = rh.allocation_id AND al.is_active = 1
            INNER JOIN tenants_rooms rm ON rm.id = rh.room_id
            INNER JOIN tenants_floors f ON f.id = rm.floor_id
            INNER JOIN tenants_properties p ON p.id = rh.property_id
            INNER JOIN tenants_renters r ON r.id = rh.renter_id
            WHERE rh.subscriber_id = ? AND rh.billing_year = ? AND rh.billing_month = ?
              AND rh.deleted_at IS NULL AND r.status = 'active' AND rh.remaining_balance > 0.009
        ";
        $params = [$subscriberId, $year, $month];
        if ($propId > 0) { $sql .= " AND rh.property_id = ?"; $params[] = $propId; }
        $sql .= " ORDER BY p.name ASC, f.sort_order ASC, rm.room_number ASC";

        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $totalPending = 0.0;
        foreach ($rows as $row) {
            $totalPending += (float)$row['remaining_balance'];
        }
        tm_api_ok([
            'year'          => $year,
            'month'         => $month,
            'count'         => count($rows),
            'total_pending' => round($totalPending, 2),
            'rooms'         => $rows,
        ], 'Unpaid rooms fetched.');
    }

    // GET /v1/payments/preview?renter_id=&allocation_id=&year=&month=
    if ($method === 'GET' && $sub === 'preview') {
        $renterId     = (int)($_GET['renter_id'] ?? 0);
        $allocationId = (int)($_GET['allocation_id'] ?? 0);
        $year         = (int)($_GET['year'] ?? date('Y'));
        $month        = (int)($_GET['month'] ?? date('n'));
        if ($renterId <= 0) tm_api_error('renter_id is required.', 422, 'VALIDATION_ERROR');

        $stR = $pdo->prepare("SELECT * FROM tenants_renters WHERE id = ? AND subscriber_id = ? AND deleted_at IS NULL LIMIT 1");
        $stR->execute([$renterId, $subscriberId]);
        $renter = $stR->fetch(PDO::FETCH_ASSOC);
        if (!$renter) tm_api_error('Renter not found.', 404, 'NOT_FOUND');

        if ($allocationId <= 0) {
            $stAlId = $pdo->prepare("SELECT id FROM tenants_room_allocations WHERE renter_id = ? AND subscriber_id = ? AND deleted_at IS NULL ORDER BY is_active DESC, id DESC LIMIT 1");
            $stAlId->execute([$renterId, $subscriberId]);
            $allocationId = (int)$stAlId->fetchColumn();
        }
        if ($allocationId <= 0) tm_api_error('No room allocation found for renter.', 404, 'NOT_FOUND');

        $stAl = $pdo->prepare("
            SELECT al.*, p.name AS property_name, f.floor_name, rm.room_number, rm.monthly_rent AS room_rent,
                   ag.monthly_rent AS agreed_rent, ag.electricity_billing_method
            FROM tenants_room_allocations al
            INNER JOIN tenants_properties p ON p.id = al.property_id
            INNER JOIN tenants_floors f ON f.id = al.floor_id
            INNER JOIN tenants_rooms rm ON rm.id = al.room_id
            LEFT JOIN tenants_rent_agreements ag ON ag.allocation_id = al.id AND ag.is_active = 1
            WHERE al.id = ? AND al.subscriber_id = ? AND al.renter_id = ? AND al.deleted_at IS NULL
        ");
        $stAl->execute([$allocationId, $subscriberId, $renterId]);
        $alloc = $stAl->fetch(PDO::FETCH_ASSOC);
        if (!$alloc) tm_api_error('The selected room allocation does not belong to this renter or is unavailable.', 404, 'NOT_FOUND');

        $settings = tm_get_settings($pdo, $subscriberId);
        tm_ensure_renter_ledger_through_period($pdo, $subscriberId, $renterId, $year, $month);
        $targetInvoice = tm_sync_renter_ledger_for_period($pdo, $subscriberId, $allocationId, $year, $month);

        $stOpen = $pdo->prepare("
            SELECT * FROM tenants_rent_history
            WHERE subscriber_id = ? AND renter_id = ? AND deleted_at IS NULL AND remaining_balance > 0.009
            ORDER BY billing_year ASC, billing_month ASC, id ASC
        ");
        $stOpen->execute([$subscriberId, $renterId]);
        $openInvoices = $stOpen->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $prevOutstanding = 0.0;
        foreach ($openInvoices as $inv) {
            if ((int)$inv['billing_year'] < $year || ((int)$inv['billing_year'] === $year && (int)$inv['billing_month'] < $month)) {
                $prevOutstanding += (float)$inv['remaining_balance'];
            }
        }

        $prevMeter = tm_get_previous_meter_reading($pdo, $subscriberId, (int)$alloc['room_id'], $allocationId);

        $stAc = $pdo->prepare("SELECT * FROM tenants_additional_charges WHERE subscriber_id = ? AND rent_history_id = ? AND deleted_at IS NULL ORDER BY id ASC");
        $stAc->execute([$subscriberId, (int)$targetInvoice['id']]);
        $appliedCharges = $stAc->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $stCt = $pdo->prepare("SELECT * FROM tenants_additional_charge_types WHERE subscriber_id = ? AND is_enabled = 1 AND deleted_at IS NULL ORDER BY name ASC");
        $stCt->execute([$subscriberId]);

        tm_api_ok([
            'renter'               => $renter,
            'allocation'           => $alloc,
            'settings'             => $settings,
            'target_invoice'       => $targetInvoice,
            'open_invoices'        => $openInvoices,
            'previous_outstanding' => round($prevOutstanding, 2),
            'previous_meter'       => $prevMeter,
            'applied_charges'      => $appliedCharges,
            'charge_types'         => $stCt->fetchAll(PDO::FETCH_ASSOC) ?: [],
        ], 'Settlement preview computed.');
    }

    // POST /v1/payments/settle
    if ($method === 'POST' && ($sub === 'settle' || $sub === '')) {
        $in = tm_api_read_input();
        $uuid = tm_api_clean_str($in['client_uuid'] ?? '', 64);
        $idem = tm_api_clean_str($in['idempotency_key'] ?? ($uuid ?: ''), 80);

        $extraCharges = $in['extra_charges'] ?? [];
        if (is_string($extraCharges)) $extraCharges = json_decode($extraCharges, true) ?: [];
        $manualSplits = $in['manual_allocations'] ?? [];
        if (is_string($manualSplits)) $manualSplits = json_decode($manualSplits, true) ?: [];

        try {
            $res = tm_settle_payment($pdo, $subscriberId, [
                'renter_id'              => (int)($in['renter_id'] ?? 0),
                'allocation_id'          => (int)($in['allocation_id'] ?? 0),
                'billing_year'           => (int)($in['billing_year'] ?? date('Y')),
                'billing_month'          => (int)($in['billing_month'] ?? date('n')),
                'amount_received'        => (float)($in['amount_received'] ?? 0),
                'use_advance'            => !empty($in['use_advance']),
                'payment_method'         => $in['payment_method'] ?? 'cash',
                'transaction_reference'  => $in['transaction_reference'] ?? '',
                'notes'                  => $in['notes'] ?? '',
                'allocation_strategy'    => $in['allocation_strategy'] ?? 'fifo',
                'manual_allocations'     => $manualSplits,
                'extra_charges'          => $extraCharges,
                'current_meter_reading'  => $in['current_meter_reading'] ?? null,
                'previous_meter_reading' => $in['previous_meter_reading'] ?? null,
                'electricity_unit_rate'  => $in['electricity_unit_rate'] ?? null,
                'is_meter_reset'         => !empty($in['is_meter_reset']),
                'idempotency_key'        => $idem,
                'transaction_pin'        => (string)($in['transaction_pin'] ?? ''),
                'transaction_username'    => (string)($in['transaction_username'] ?? ''),
            ]);
            if ($uuid !== '' && !empty($res['payment_id'])) {
                $pdo->prepare("UPDATE tenants_rent_payments SET client_uuid = ? WHERE id = ? AND subscriber_id = ? AND (client_uuid IS NULL OR client_uuid = '')")
                    ->execute([$uuid, (int)$res['payment_id'], $subscriberId]);
            }
            $statusCode = !empty($res['duplicate']) ? 200 : 201;
            tm_api_ok($res, (string)($res['message'] ?? 'Rent settlement recorded.'), $statusCode);
        } catch (InvalidArgumentException $e) {
            tm_api_error($e->getMessage(), 422, 'VALIDATION_ERROR');
        } catch (RuntimeException $e) {
            tm_api_error($e->getMessage(), 400, 'SETTLEMENT_FAILED');
        }
    }

    // GET|POST /v1/payments/electricity
    if ($sub === 'electricity') {
        if ($method === 'GET') {
            [$page, $perPage, $offset] = tm_api_pagination_params();
            $roomId = (int)($_GET['room_id'] ?? 0);
            $year   = (int)($_GET['year'] ?? 0);
            $month  = (int)($_GET['month'] ?? 0);

            $where  = "el.subscriber_id = ? AND el.deleted_at IS NULL";
            $params = [$subscriberId];
            if ($roomId > 0) { $where .= " AND el.room_id = ?"; $params[] = $roomId; }
            if ($year > 0)   { $where .= " AND el.billing_year = ?"; $params[] = $year; }
            if ($month > 0)  { $where .= " AND el.billing_month = ?"; $params[] = $month; }

            $stCnt = $pdo->prepare("SELECT COUNT(*) FROM tenants_electricity_readings el WHERE {$where}");
            $stCnt->execute($params);
            $total = (int)$stCnt->fetchColumn();

            $st = $pdo->prepare("
                SELECT el.*, p.name AS property_name, rm.room_number, r.full_name AS renter_name
                FROM tenants_electricity_readings el
                INNER JOIN tenants_properties p ON p.id = el.property_id
                INNER JOIN tenants_rooms rm ON rm.id = el.room_id
                LEFT JOIN tenants_renters r ON r.id = el.renter_id
                WHERE {$where}
                ORDER BY el.id DESC
                LIMIT {$perPage} OFFSET {$offset}
            ");
            $st->execute($params);
            tm_api_paginated($st->fetchAll(PDO::FETCH_ASSOC) ?: [], $total, $page, $perPage, 'readings', 'Electricity readings fetched.');
        }

        if ($method === 'POST') {
            $in = tm_api_read_input();
            tm_require_transaction_pin($pdo,$subscriberId,(string)($in['transaction_pin']??''),(string)($in['transaction_username']??''));
            $uuid = tm_api_clean_str($in['client_uuid'] ?? '', 64) ?: null;
            if ($uuid) {
                $dup = $pdo->prepare("SELECT * FROM tenants_electricity_readings WHERE subscriber_id = ? AND client_uuid = ? LIMIT 1");
                $dup->execute([$subscriberId, $uuid]);
                if ($r = $dup->fetch(PDO::FETCH_ASSOC)) tm_api_ok(['reading' => $r, 'idempotent' => true], 'Electricity reading already saved.');
            }
            try {
                $calc = tm_record_electricity_reading($pdo, $subscriberId, $in);
                if ($uuid && !empty($calc['id'])) {
                    $pdo->prepare("UPDATE tenants_electricity_readings SET client_uuid = ? WHERE id = ? AND subscriber_id = ?")
                        ->execute([$uuid, (int)$calc['id'], $subscriberId]);
                }
                tm_api_ok(['reading' => $calc], 'Electricity reading recorded.', 201);
            } catch (Throwable $e) {
                tm_api_error($e->getMessage(), 422, 'ELECTRICITY_ERROR');
            }
        }
    }

    // GET /v1/payments/{id}/receipt
    if ($method === 'GET' && ctype_digit($sub) && $sub2 === 'receipt') {
        $pid = (int)$sub;
        $st = $pdo->prepare("SELECT * FROM tenants_payment_receipts WHERE payment_id = ? AND subscriber_id = ? LIMIT 1");
        $st->execute([$pid, $subscriberId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) tm_api_error('Receipt not found.', 404, 'NOT_FOUND');
        tm_api_ok([
            'receipt_number' => $row['receipt_number'],
            'issued_at'      => $row['issued_at'],
            'receipt'        => json_decode((string)$row['receipt_snapshot_json'], true),
        ], 'Receipt fetched.');
    }

    // GET /v1/payments (paginated payment history)
    if ($method === 'GET' && $sub === '') {
        [$page, $perPage, $offset] = tm_api_pagination_params();
        $renterId = (int)($_GET['renter_id'] ?? 0);
        $methodF  = tm_api_clean_str($_GET['payment_method'] ?? '', 40);

        $where  = "py.subscriber_id = ? AND py.deleted_at IS NULL";
        $params = [$subscriberId];
        if ($renterId > 0) { $where .= " AND py.renter_id = ?"; $params[] = $renterId; }
        if ($methodF !== '') { $where .= " AND py.payment_method = ?"; $params[] = $methodF; }

        $stCnt = $pdo->prepare("SELECT COUNT(*) FROM tenants_rent_payments py WHERE {$where}");
        $stCnt->execute($params);
        $total = (int)$stCnt->fetchColumn();

        $st = $pdo->prepare("
            SELECT py.*, rc.receipt_number, r.full_name AS renter_name, r.mobile_number
            FROM tenants_rent_payments py
            INNER JOIN tenants_renters r ON r.id = py.renter_id
            LEFT JOIN tenants_payment_receipts rc ON rc.payment_id = py.id
            WHERE {$where}
            ORDER BY py.payment_date DESC, py.id DESC
            LIMIT {$perPage} OFFSET {$offset}
        ");
        $st->execute($params);
        tm_api_paginated($st->fetchAll(PDO::FETCH_ASSOC) ?: [], $total, $page, $perPage, 'payments', 'Payments fetched.');
    }

    tm_api_error('Payment endpoint not found.', 404, 'NOT_FOUND');
}
