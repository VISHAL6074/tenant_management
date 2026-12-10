<?php
/**
 * admin/tenant_management/ajax/reports_api.php
 * Subscriber-Isolated Dashboard Analytics, Charts, Historical Ledger & 10 Financial Reports API.
 */

require_once __DIR__ . '/../../../db_connect.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../migrations/schema.php';
require_once __DIR__ . '/../includes/finance_engine.php';

global $pdo;
tm_init_schema($pdo);
$subscriberId = tm_resolve_subscriber_id($pdo, true);
if (!$subscriberId) {
    tm_json(['ok' => false, 'error' => 'Select or create a Tenant subscriber first.'], 400);
}

$action = (string)($_REQUEST['action'] ?? 'dashboard_overview');

try {
    $settings = tm_get_settings($pdo, $subscriberId);

    if ($action === 'dashboard_overview') {
        $year   = (int)($_GET['year'] ?? date('Y'));
        $month  = (int)($_GET['month'] ?? date('n'));
        $propId = !empty($_GET['property_id']) ? (int)$_GET['property_id'] : 0;

        $propFilterRm = $propId > 0 ? " AND property_id = ?" : "";
        $propParams   = $propId > 0 ? [$subscriberId, $propId] : [$subscriberId];

        // Auto-sync monthly invoices for active allocations so dashboard & unpaid rooms stay 100% accurate
        $periodEnd = sprintf('%04d-%02d-%02d', $year, $month, (int)date('t', mktime(0, 0, 0, max(1, min(12, $month)), 1, $year)));
        $stAct = $pdo->prepare("
            SELECT id FROM tenants_room_allocations
            WHERE subscriber_id = ? AND is_active = 1 AND deleted_at IS NULL AND move_in_date <= ? {$propFilterRm}
        ");
        $stAct->execute($propId > 0 ? [$subscriberId, $periodEnd, $propId] : [$subscriberId, $periodEnd]);
        foreach ($stAct->fetchAll(PDO::FETCH_COLUMN) as $allocId) {
            tm_sync_renter_ledger_for_period($pdo, $subscriberId, (int)$allocId, $year, $month);
        }

        // Infrastructure KPIs
        $stP = $pdo->prepare("SELECT COUNT(*) FROM tenants_properties WHERE subscriber_id = ? AND is_archived = 0");
        $stP->execute([$subscriberId]);
        $totProps = (int)$stP->fetchColumn();

        $stF = $pdo->prepare("SELECT COUNT(*) FROM tenants_floors WHERE subscriber_id = ? AND is_archived = 0 {$propFilterRm}");
        $stF->execute($propParams);
        $totFloors = (int)$stF->fetchColumn();

        $stRm = $pdo->prepare("
            SELECT status, COUNT(*) AS cnt
            FROM tenants_rooms
            WHERE subscriber_id = ? AND is_archived = 0 {$propFilterRm}
            GROUP BY status
        ");
        $stRm->execute($propParams);
        $occMap = ['vacant' => 0, 'occupied' => 0, 'reserved' => 0, 'maintenance' => 0];
        foreach ($stRm->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $occMap[$r['status']] = (int)$r['cnt'];
        }
        $totRooms = array_sum($occMap);

        $stRnt = $pdo->prepare("
            SELECT COUNT(DISTINCT r.id)
            FROM tenants_renters r
            " . ($propId > 0 ? "INNER JOIN tenants_room_allocations al ON al.renter_id = r.id AND al.is_active = 1 AND al.property_id = ?" : "") . "
            WHERE r.subscriber_id = ? AND r.status = 'active'
        ");
        $stRnt->execute($propId > 0 ? [$propId, $subscriberId] : [$subscriberId]);
        $activeRenters = (int)$stRnt->fetchColumn();

        // Period Financials (Pending & Unpaid Rooms scoped to active renters)
        $stFin = $pdo->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN r.status = 'active' THEN rh.total_payable ELSE (rh.amount_paid + rh.advance_applied) END), 0) AS expected_rent,
                COALESCE(SUM(rh.amount_paid + rh.advance_applied), 0) AS received_rent,
                COALESCE(SUM(CASE WHEN r.status = 'active' AND rh.due_date <= CURDATE() THEN rh.remaining_balance ELSE 0 END), 0) AS pending_rent,
                COALESCE(SUM(rh.electricity_charge), 0) AS electricity_charges,
                COALESCE(SUM(rh.additional_charges_total + rh.late_fee - rh.discount_amount), 0) AS additional_charges,
                COUNT(DISTINCT CASE WHEN r.status = 'active' AND rh.remaining_balance > 0.009 AND rh.due_date <= CURDATE() THEN rh.room_id END) AS unpaid_rooms,
                COUNT(DISTINCT CASE WHEN r.status = 'active' AND (rh.remaining_balance <= 0.009 OR rh.due_date > CURDATE()) THEN rh.room_id END) AS paid_rooms
            FROM tenants_rent_history rh
            INNER JOIN tenants_renters r ON r.id = rh.renter_id
            WHERE rh.subscriber_id = ? AND rh.deleted_at IS NULL AND rh.billing_year = ? AND rh.billing_month = ? " . ($propId > 0 ? "AND rh.property_id = ?" : "") . "
        ");
        $finParams = [$subscriberId, $year, $month];
        if ($propId > 0) $finParams[] = $propId;
        $stFin->execute($finParams);
        $periodFin = $stFin->fetch(PDO::FETCH_ASSOC) ?: [];

        $stTotOut = $pdo->prepare("
            SELECT COALESCE(SUM(rh.remaining_balance), 0)
            FROM tenants_rent_history rh
            INNER JOIN tenants_renters r ON r.id = rh.renter_id
            WHERE rh.subscriber_id = ? AND rh.deleted_at IS NULL AND r.status = 'active' AND rh.remaining_balance > 0 AND rh.due_date <= CURDATE()
              AND (rh.billing_year < ? OR (rh.billing_year = ? AND rh.billing_month <= ?)) " . ($propId > 0 ? "AND rh.property_id = ?" : "") . "
        ");
        $totOutParams = [$subscriberId, $year, $year, $month];
        if ($propId > 0) $totOutParams[] = $propId;
        $stTotOut->execute($totOutParams);
        $totalOutstanding = round((float)$stTotOut->fetchColumn(), 2);

        // 12-Month Collection Series for selected Year
        $stSeries = $pdo->prepare("
            SELECT billing_month,
                   COALESCE(SUM(total_payable), 0) AS expected_amt,
                   COALESCE(SUM(amount_paid + advance_applied), 0) AS collected_amt,
                   COALESCE(SUM(remaining_balance), 0) AS pending_amt
            FROM tenants_rent_history
            WHERE subscriber_id = ? AND deleted_at IS NULL AND billing_year = ? " . ($propId > 0 ? "AND property_id = ?" : "") . "
            GROUP BY billing_month
            ORDER BY billing_month ASC
        ");
        $serParams = [$subscriberId, $year];
        if ($propId > 0) $serParams[] = $propId;
        $stSeries->execute($serParams);
        $byM = [];
        foreach ($stSeries->fetchAll(PDO::FETCH_ASSOC) as $sr) {
            $byM[(int)$sr['billing_month']] = $sr;
        }
        $monthlyChart = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthlyChart[] = [
                'label'     => date('M', mktime(0, 0, 0, $m, 1)),
                'expected'  => round((float)($byM[$m]['expected_amt'] ?? 0), 2),
                'collected' => round((float)($byM[$m]['collected_amt'] ?? 0), 2),
                'pending'   => round((float)($byM[$m]['pending_amt'] ?? 0), 2),
            ];
        }

        // Recent Payments
        $stRecPay = $pdo->prepare("
            SELECT py.id, py.amount_received, py.advance_used, py.payment_method, py.payment_date,
                   r.full_name AS renter_name, rc.receipt_number
            FROM tenants_rent_payments py
            INNER JOIN tenants_renters r ON r.id = py.renter_id
            LEFT JOIN tenants_payment_receipts rc ON rc.payment_id = py.id
            WHERE py.subscriber_id = ?
            ORDER BY py.id DESC LIMIT 6
        ");
        $stRecPay->execute([$subscriberId]);

        // Recent Renter Registrations
        $stRecRnt = $pdo->prepare("
            SELECT id, full_name, mobile_number, registration_date, status
            FROM tenants_renters
            WHERE subscriber_id = ?
            ORDER BY id DESC LIMIT 6
        ");
        $stRecRnt->execute([$subscriberId]);

        // Upcoming Rent Due Dates (Active Renters Only, up to selected period)
        $stDue = $pdo->prepare("
            SELECT rh.id, rh.renter_id, rh.allocation_id, rh.period_label, rh.due_date, rh.remaining_balance, rh.status,
                   r.full_name AS renter_name, rm.room_number
            FROM tenants_rent_history rh
            INNER JOIN tenants_renters r ON r.id = rh.renter_id
            INNER JOIN tenants_rooms rm ON rm.id = rh.room_id
            WHERE rh.subscriber_id = ? AND rh.deleted_at IS NULL AND r.status = 'active' AND rh.remaining_balance > 0
              AND (rh.billing_year < ? OR (rh.billing_year = ? AND rh.billing_month <= ?))
            ORDER BY rh.due_date ASC LIMIT 6
        ");
        $stDue->execute([$subscriberId, $year, $year, $month]);

        tm_json([
            'ok'       => true,
            'currency' => $settings['currency_symbol'],
            'kpis'     => [
                'properties'          => $totProps,
                'floors'              => $totFloors,
                'rooms'               => $totRooms,
                'occupied'            => $occMap['occupied'],
                'vacant'              => $occMap['vacant'],
                'reserved'            => $occMap['reserved'],
                'maintenance'         => $occMap['maintenance'],
                'active_renters'      => $activeRenters,
                'expected_rent'       => round((float)($periodFin['expected_rent'] ?? 0), 2),
                'received_rent'       => round((float)($periodFin['received_rent'] ?? 0), 2),
                'pending_rent'        => round((float)($periodFin['pending_rent'] ?? 0), 2),
                'electricity_charges' => round((float)($periodFin['electricity_charges'] ?? 0), 2),
                'additional_charges'  => round((float)($periodFin['additional_charges'] ?? 0), 2),
                'total_outstanding'   => $totalOutstanding,
                'unpaid_rooms'        => (int)($periodFin['unpaid_rooms'] ?? 0),
                'paid_rooms'          => (int)($periodFin['paid_rooms'] ?? 0),
            ],
            'monthly_chart'        => $monthlyChart,
            'occupancy'            => $occMap,
            'recent_payments'      => $stRecPay->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'recent_registrations' => $stRecRnt->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'upcoming_dues'        => $stDue->fetchAll(PDO::FETCH_ASSOC) ?: [],
        ]);
    }

    if ($action === 'unpaid_rooms_list') {
        $year   = (int)($_GET['year'] ?? date('Y'));
        $month  = (int)($_GET['month'] ?? date('n'));
        $propId = !empty($_GET['property_id']) ? (int)$_GET['property_id'] : 0;

        $periodEnd = sprintf('%04d-%02d-%02d', $year, $month, (int)date('t', mktime(0, 0, 0, max(1, min(12, $month)), 1, $year)));
        $stAct = $pdo->prepare("
            SELECT id FROM tenants_room_allocations
            WHERE subscriber_id = ? AND is_active = 1 AND deleted_at IS NULL AND move_in_date <= ? " . ($propId > 0 ? "AND property_id = ?" : "")
        );
        $stAct->execute($propId > 0 ? [$subscriberId, $periodEnd, $propId] : [$subscriberId, $periodEnd]);
        foreach ($stAct->fetchAll(PDO::FETCH_COLUMN) as $allocId) {
            tm_sync_renter_ledger_for_period($pdo, $subscriberId, (int)$allocId, $year, $month);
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
            WHERE rh.subscriber_id = ? AND rh.deleted_at IS NULL AND rh.billing_year = ? AND rh.billing_month = ?
              AND r.status = 'active' AND rh.remaining_balance > 0.009 AND rh.due_date <= CURDATE()
        ";
        $params = [$subscriberId, $year, $month];
        if ($propId > 0) {
            $sql .= " AND rh.property_id = ?";
            $params[] = $propId;
        }
        $sql .= " ORDER BY p.name ASC, f.sort_order ASC, rm.room_number ASC";

        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $totalPending = 0.0;
        foreach ($rows as $row) {
            $totalPending += (float)$row['remaining_balance'];
        }

        tm_json([
            'ok'            => true,
            'year'          => $year,
            'month'         => $month,
            'count'         => count($rows),
            'total_pending' => round($totalPending, 2),
            'rooms'         => $rows,
        ]);
    }

    if ($action === 'rent_history') {
        $propId = !empty($_GET['property_id']) ? (int)$_GET['property_id'] : 0;
        $roomId = !empty($_GET['room_id']) ? (int)$_GET['room_id'] : 0;
        $rntId  = !empty($_GET['renter_id']) ? (int)$_GET['renter_id'] : 0;
        $year   = !empty($_GET['year']) ? (int)$_GET['year'] : 0;
        $month  = !empty($_GET['month']) ? (int)$_GET['month'] : 0;
        $status = trim((string)($_GET['status'] ?? ''));
        $page   = max(1, (int)($_GET['p'] ?? 1));
        $limit  = 25;
        $offset = ($page - 1) * $limit;

        $where = "rh.subscriber_id = ? AND rh.deleted_at IS NULL";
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
            LIMIT {$limit} OFFSET {$offset}
        ";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        tm_json(['ok' => true, 'rows' => $st->fetchAll(PDO::FETCH_ASSOC) ?: [], 'total' => $total, 'page' => $page, 'limit' => $limit]);
    }

    if ($action === 'financial_report') {
        $type   = (string)($_GET['report_type'] ?? 'monthly_rent');
        $propId = !empty($_GET['property_id']) ? (int)$_GET['property_id'] : 0;
        $rntId  = !empty($_GET['renter_id']) ? (int)$_GET['renter_id'] : 0;
        $year   = !empty($_GET['year']) ? (int)$_GET['year'] : 0;
        $month  = !empty($_GET['month']) ? (int)$_GET['month'] : 0;
        $method = trim((string)($_GET['payment_method'] ?? ''));

        $columns = [];
        $rows = [];

        if (in_array($type, ['monthly_rent', 'outstanding', 'partial'], true)) {
            $where = "rh.subscriber_id = ? AND rh.deleted_at IS NULL";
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
            $where = "py.subscriber_id = ?";
            $params = [$subscriberId];
            if ($rntId > 0)  { $where .= " AND py.renter_id = ?"; $params[] = $rntId; }
            if ($method !== '') { $where .= " AND py.payment_method = ?"; $params[] = $method; }
            if ($year > 0)   { $where .= " AND YEAR(py.payment_date) = ?"; $params[] = $year; }
            if ($month > 0)  { $where .= " AND MONTH(py.payment_date) = ?"; $params[] = $month; }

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
                LEFT JOIN tenants_rent_payments py ON py.renter_id = r.id AND py.subscriber_id = ?
                WHERE r.subscriber_id = ? AND (r.advance_balance > 0 OR py.excess_to_advance > 0 OR py.advance_used > 0)
                GROUP BY r.id ORDER BY r.advance_balance DESC
            ");
            $st->execute([$subscriberId, $subscriberId]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $columns = ['renter_name', 'mobile_number', 'total_credited', 'total_used', 'advance_balance'];
        } elseif ($type === 'electricity') {
            $where = "el.subscriber_id = ? AND el.is_superseded = 0";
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
            $where = "ac.subscriber_id = ?";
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
                WHERE subscriber_id = ? " . ($year > 0 && $type === 'monthly_income' ? "AND YEAR(payment_date) = ?" : "") . "
                GROUP BY {$grp} ORDER BY period DESC
            ");
            $st->execute($year > 0 && $type === 'monthly_income' ? [$subscriberId, $year] : [$subscriberId]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $columns = ['period', 'payment_count', 'cash_received', 'advance_applied', 'new_advance'];
        } elseif ($type === 'payment_methods') {
            $st = $pdo->prepare("
                SELECT payment_method, COUNT(*) AS transactions, COALESCE(SUM(amount_received), 0) AS total_received
                FROM tenants_rent_payments
                WHERE subscriber_id = ? " . ($year > 0 ? "AND YEAR(payment_date) = ?" : "") . "
                GROUP BY payment_method ORDER BY total_received DESC
            ");
            $st->execute($year > 0 ? [$subscriberId, $year] : [$subscriberId]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $columns = ['payment_method', 'transactions', 'total_received'];
        }

        tm_json(['ok' => true, 'report_type' => $type, 'columns' => $columns, 'rows' => $rows, 'currency' => $settings['currency_symbol']]);
    }

    tm_json(['ok' => false, 'error' => 'Unsupported report action.'], 400);
} catch (Throwable $e) {
    tm_json(['ok' => false, 'error' => $e->getMessage()], 500);
}
