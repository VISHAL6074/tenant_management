<?php
/**
 * admin/tenant_management/api/reports/handler.php
 * Financial & Operational Reports + Rent History Ledger Endpoints.
 */

function tm_api_handle_reports(PDO $pdo, string $method, array $segments): void
{
    $ctx = tm_api_enforce_gates($pdo, 'reports', true);
    $subscriberId = (int)$ctx['subscriber_id'];

    if ($method !== 'GET') {
        tm_api_error('Method not allowed on reports endpoint.', 405, 'METHOD_NOT_ALLOWED');
    }

    $sub = (string)($segments[1] ?? '');

    // GET /v1/reports/rent-history
    if ($sub === 'rent-history') {
        [$page, $perPage, $offset] = tm_api_pagination_params();
        $propId = !empty($_GET['property_id']) ? (int)$_GET['property_id'] : 0;
        $roomId = !empty($_GET['room_id']) ? (int)$_GET['room_id'] : 0;
        $rntId  = !empty($_GET['renter_id']) ? (int)$_GET['renter_id'] : 0;
        $year   = !empty($_GET['year']) ? (int)$_GET['year'] : 0;
        $month  = !empty($_GET['month']) ? (int)$_GET['month'] : 0;
        $status = tm_api_clean_str($_GET['status'] ?? '', 30);

        $where  = "rh.subscriber_id = ? AND rh.deleted_at IS NULL";
        $params = [$subscriberId];
        if ($propId > 0) { $where .= " AND rh.property_id = ?"; $params[] = $propId; }
        if ($roomId > 0) { $where .= " AND rh.room_id = ?"; $params[] = $roomId; }
        if ($rntId > 0)  { $where .= " AND rh.renter_id = ?"; $params[] = $rntId; }
        if ($year > 0)   { $where .= " AND rh.billing_year = ?"; $params[] = $year; }
        if ($month > 0)  { $where .= " AND rh.billing_month = ?"; $params[] = $month; }
        if ($status !== '') { $where .= " AND rh.status = ?"; $params[] = $status; }

        $stCnt = $pdo->prepare("SELECT COUNT(*) FROM tenants_rent_history rh WHERE {$where}");
        $stCnt->execute($params);
        $total = (int)$stCnt->fetchColumn();

        $sql = "
            SELECT rh.*, r.full_name AS renter_name, r.mobile_number, p.name AS property_name, rm.room_number
            FROM tenants_rent_history rh
            INNER JOIN tenants_renters r ON r.id = rh.renter_id
            INNER JOIN tenants_properties p ON p.id = rh.property_id
            INNER JOIN tenants_rooms rm ON rm.id = rh.room_id
            WHERE {$where}
            ORDER BY rh.billing_year DESC, rh.billing_month DESC, rh.id DESC
            LIMIT {$perPage} OFFSET {$offset}
        ";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        tm_api_paginated($st->fetchAll(PDO::FETCH_ASSOC) ?: [], $total, $page, $perPage, 'rows', 'Rent history fetched successfully.');
    }

    // GET /v1/reports?type=monthly_rent|outstanding|partial|renter_payments|advance|electricity|additional_charges|monthly_income|yearly_income|payment_methods
    if ($sub !== '' && $sub !== 'summary') {
        tm_api_error('Report endpoint not found.', 404, 'NOT_FOUND');
    }

    $settings = tm_get_settings($pdo, $subscriberId);
    $type   = tm_api_clean_str($_GET['report_type'] ?? ($_GET['type'] ?? 'monthly_rent'), 40);
    $propId = !empty($_GET['property_id']) ? (int)$_GET['property_id'] : 0;
    $rntId  = !empty($_GET['renter_id']) ? (int)$_GET['renter_id'] : 0;
    $year   = !empty($_GET['year']) ? (int)$_GET['year'] : 0;
    $month  = !empty($_GET['month']) ? (int)$_GET['month'] : 0;
    $methodFilter = tm_api_clean_str($_GET['payment_method'] ?? '', 40);

    $allowedTypes = ['monthly_rent', 'outstanding', 'partial', 'renter_payments', 'advance', 'electricity', 'additional_charges', 'monthly_income', 'yearly_income', 'payment_methods'];
    if (!in_array($type, $allowedTypes, true)) {
        tm_api_error('Invalid report_type. Supported: ' . implode(', ', $allowedTypes), 422, 'VALIDATION_ERROR');
    }

    $columns = [];
    $rows = [];

    if (in_array($type, ['monthly_rent', 'outstanding', 'partial'], true)) {
        $where  = "rh.subscriber_id = ? AND rh.deleted_at IS NULL";
        $params = [$subscriberId];
        if ($propId > 0) { $where .= " AND rh.property_id = ?"; $params[] = $propId; }
        if ($rntId > 0)  { $where .= " AND rh.renter_id = ?"; $params[] = $rntId; }
        if ($year > 0)   { $where .= " AND rh.billing_year = ?"; $params[] = $year; }
        if ($month > 0)  { $where .= " AND rh.billing_month = ?"; $params[] = $month; }
        if ($type === 'outstanding') $where .= " AND rh.remaining_balance > 0";
        if ($type === 'partial')     $where .= " AND rh.status = 'partially_paid'";

        $st = $pdo->prepare("
            SELECT rh.invoice_number, rh.period_label, r.full_name AS renter_name, p.name AS property_name, rm.room_number,
                   rh.base_rent, rh.electricity_charge, rh.additional_charges_total, rh.total_payable,
                   (rh.amount_paid + rh.advance_applied) AS total_received, rh.remaining_balance, rh.status
            FROM tenants_rent_history rh
            INNER JOIN tenants_renters r ON r.id = rh.renter_id
            INNER JOIN tenants_properties p ON p.id = rh.property_id
            INNER JOIN tenants_rooms rm ON rm.id = rh.room_id
            WHERE {$where}
            ORDER BY rh.billing_year DESC, rh.billing_month DESC, rh.id DESC LIMIT 300
        ");
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $columns = ['invoice_number', 'period_label', 'renter_name', 'property_name', 'room_number', 'base_rent', 'electricity_charge', 'additional_charges_total', 'total_payable', 'total_received', 'remaining_balance', 'status'];
    } elseif ($type === 'renter_payments') {
        $where  = "py.subscriber_id = ? AND py.deleted_at IS NULL";
        $params = [$subscriberId];
        if ($rntId > 0)        { $where .= " AND py.renter_id = ?"; $params[] = $rntId; }
        if ($methodFilter !== '') { $where .= " AND py.payment_method = ?"; $params[] = $methodFilter; }
        if ($year > 0)         { $where .= " AND YEAR(py.payment_date) = ?"; $params[] = $year; }
        if ($month > 0)        { $where .= " AND MONTH(py.payment_date) = ?"; $params[] = $month; }
        $st = $pdo->prepare("
            SELECT py.id, rc.receipt_number, DATE_FORMAT(py.payment_date, '%Y-%m-%d %H:%i') AS paid_on,
                   r.full_name AS renter_name, py.payment_method, py.transaction_reference,
                   py.amount_received, py.advance_used, py.excess_to_advance
            FROM tenants_rent_payments py
            INNER JOIN tenants_renters r ON r.id = py.renter_id
            LEFT JOIN tenants_payment_receipts rc ON rc.payment_id = py.id
            WHERE {$where} ORDER BY py.id DESC LIMIT 300
        ");
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $columns = ['receipt_number', 'paid_on', 'renter_name', 'payment_method', 'transaction_reference', 'amount_received', 'advance_used', 'excess_to_advance'];
    } elseif ($type === 'advance') {
        $st = $pdo->prepare("
            SELECT r.full_name AS renter_name, r.mobile_number, r.advance_balance,
                   COALESCE(SUM(py.excess_to_advance), 0) AS total_credited,
                   COALESCE(SUM(py.advance_used), 0) AS total_used
            FROM tenants_renters r
            LEFT JOIN tenants_rent_payments py ON py.renter_id = r.id AND py.subscriber_id = ? AND py.deleted_at IS NULL
            WHERE r.subscriber_id = ? AND r.deleted_at IS NULL AND (r.advance_balance > 0 OR py.excess_to_advance > 0 OR py.advance_used > 0)
            GROUP BY r.id ORDER BY r.advance_balance DESC
        ");
        $st->execute([$subscriberId, $subscriberId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $columns = ['renter_name', 'mobile_number', 'total_credited', 'total_used', 'advance_balance'];
    } elseif ($type === 'electricity') {
        $where  = "el.subscriber_id = ? AND el.is_superseded = 0 AND el.deleted_at IS NULL";
        $params = [$subscriberId];
        if ($propId > 0) { $where .= " AND el.property_id = ?"; $params[] = $propId; }
        if ($year > 0)   { $where .= " AND el.billing_year = ?"; $params[] = $year; }
        if ($month > 0)  { $where .= " AND el.billing_month = ?"; $params[] = $month; }
        $st = $pdo->prepare("
            SELECT el.reading_date, el.billing_year, el.billing_month, p.name AS property_name, rm.room_number,
                   COALESCE(r.full_name, '-') AS renter_name, el.previous_reading, el.current_reading, el.units_consumed, el.unit_rate, el.charge_amount
            FROM tenants_electricity_readings el
            INNER JOIN tenants_properties p ON p.id = el.property_id
            INNER JOIN tenants_rooms rm ON rm.id = el.room_id
            LEFT JOIN tenants_renters r ON r.id = el.renter_id
            WHERE {$where} ORDER BY el.id DESC LIMIT 300
        ");
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $columns = ['reading_date', 'billing_month', 'billing_year', 'property_name', 'room_number', 'renter_name', 'previous_reading', 'current_reading', 'units_consumed', 'unit_rate', 'charge_amount'];
    } elseif ($type === 'additional_charges') {
        $where  = "ac.subscriber_id = ? AND ac.deleted_at IS NULL";
        $params = [$subscriberId];
        if ($propId > 0) { $where .= " AND ac.property_id = ?"; $params[] = $propId; }
        if ($year > 0)   { $where .= " AND ac.billing_year = ?"; $params[] = $year; }
        if ($month > 0)  { $where .= " AND ac.billing_month = ?"; $params[] = $month; }
        $st = $pdo->prepare("
            SELECT ac.billing_month, ac.billing_year, ac.charge_name, ac.entry_kind, ac.amount,
                   COALESCE(r.full_name, '-') AS renter_name, COALESCE(rm.room_number, '-') AS room_number
            FROM tenants_additional_charges ac
            LEFT JOIN tenants_renters r ON r.id = ac.renter_id
            LEFT JOIN tenants_rooms rm ON rm.id = ac.room_id
            WHERE {$where} ORDER BY ac.id DESC LIMIT 300
        ");
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $columns = ['billing_month', 'billing_year', 'charge_name', 'entry_kind', 'renter_name', 'room_number', 'amount'];
    } elseif ($type === 'monthly_income' || $type === 'yearly_income') {
        $grp = $type === 'yearly_income' ? "YEAR(payment_date)" : "DATE_FORMAT(payment_date, '%Y-%m')";
        $st = $pdo->prepare("
            SELECT {$grp} AS period, COUNT(*) AS payment_count,
                   COALESCE(SUM(amount_received), 0) AS cash_received,
                   COALESCE(SUM(advance_used), 0) AS advance_applied,
                   COALESCE(SUM(excess_to_advance), 0) AS new_advance
            FROM tenants_rent_payments
            WHERE subscriber_id = ? AND deleted_at IS NULL " . ($year > 0 && $type === 'monthly_income' ? "AND YEAR(payment_date) = ?" : "") . "
            GROUP BY {$grp} ORDER BY period DESC
        ");
        $st->execute($year > 0 && $type === 'monthly_income' ? [$subscriberId, $year] : [$subscriberId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $columns = ['period', 'payment_count', 'cash_received', 'advance_applied', 'new_advance'];
    } elseif ($type === 'payment_methods') {
        $st = $pdo->prepare("
            SELECT payment_method, COUNT(*) AS transactions, COALESCE(SUM(amount_received), 0) AS total_received
            FROM tenants_rent_payments
            WHERE subscriber_id = ? AND deleted_at IS NULL " . ($year > 0 ? "AND YEAR(payment_date) = ?" : "") . "
            GROUP BY payment_method ORDER BY total_received DESC
        ");
        $st->execute($year > 0 ? [$subscriberId, $year] : [$subscriberId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $columns = ['payment_method', 'transactions', 'total_received'];
    }

    tm_api_ok([
        'report_type' => $type,
        'columns'     => $columns,
        'rows'        => $rows,
        'currency'    => $settings['currency_symbol'] ?? '₹',
    ], 'Report generated successfully.');
}
