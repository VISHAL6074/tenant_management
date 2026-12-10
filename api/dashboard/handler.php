<?php
/**
 * admin/tenant_management/api/dashboard/handler.php
 * Dashboard KPIs, Charts & Activity Feeds REST Handler.
 */

function tm_api_handle_dashboard(PDO $pdo, string $method, array $segments): void
{
    if ($method !== 'GET') {
        tm_api_error('Method not allowed.', 405, 'METHOD_NOT_ALLOWED');
    }
    $ctx   = tm_api_enforce_gates($pdo, 'dashboard', true);
    $subId = (int)$ctx['subscriber_id'];

    $year   = max(2000, min(2100, (int)($_GET['year'] ?? date('Y'))));
    $month  = max(1, min(12, (int)($_GET['month'] ?? date('n'))));
    $propId = !empty($_GET['property_id']) ? (int)$_GET['property_id'] : 0;

    $propFilter = $propId > 0 ? " AND property_id = ?" : "";
    $propParams = $propId > 0 ? [$subId, $propId] : [$subId];

    // Auto-sync monthly ledger rows for active allocations
    $periodEnd = sprintf('%04d-%02d-%02d', $year, $month, (int)date('t', mktime(0, 0, 0, $month, 1, $year)));
    $stAct = $pdo->prepare("
        SELECT id FROM tenants_room_allocations
        WHERE subscriber_id = ? AND is_active = 1 AND (deleted_at IS NULL) AND move_in_date <= ? {$propFilter}
    ");
    $stAct->execute($propId > 0 ? [$subId, $periodEnd, $propId] : [$subId, $periodEnd]);
    foreach ($stAct->fetchAll(PDO::FETCH_COLUMN) as $allocId) {
        tm_sync_renter_ledger_for_period($pdo, $subId, (int)$allocId, $year, $month);
    }

    $stP = $pdo->prepare("SELECT COUNT(*) FROM tenants_properties WHERE subscriber_id = ? AND is_archived = 0 AND deleted_at IS NULL");
    $stP->execute([$subId]);
    $totProps = (int)$stP->fetchColumn();

    $stF = $pdo->prepare("SELECT COUNT(*) FROM tenants_floors WHERE subscriber_id = ? AND is_archived = 0 AND deleted_at IS NULL {$propFilter}");
    $stF->execute($propParams);
    $totFloors = (int)$stF->fetchColumn();

    $stRm = $pdo->prepare("SELECT status, COUNT(*) AS cnt FROM tenants_rooms WHERE subscriber_id = ? AND is_archived = 0 AND deleted_at IS NULL {$propFilter} GROUP BY status");
    $stRm->execute($propParams);
    $occMap = ['vacant' => 0, 'occupied' => 0, 'reserved' => 0, 'maintenance' => 0];
    foreach ($stRm->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $occMap[$r['status']] = (int)$r['cnt'];
    }

    $stRnt = $pdo->prepare("
        SELECT COUNT(DISTINCT r.id) FROM tenants_renters r
        " . ($propId > 0 ? "INNER JOIN tenants_room_allocations al ON al.renter_id = r.id AND al.is_active = 1 AND al.property_id = ?" : "") . "
        WHERE r.subscriber_id = ? AND r.status = 'active' AND r.deleted_at IS NULL
    ");
    $stRnt->execute($propId > 0 ? [$propId, $subId] : [$subId]);
    $activeRenters = (int)$stRnt->fetchColumn();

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
    $fp = [$subId, $year, $month];
    if ($propId > 0) $fp[] = $propId;
    $stFin->execute($fp);
    $pf = $stFin->fetch(PDO::FETCH_ASSOC) ?: [];

    $stTotOut = $pdo->prepare("
        SELECT COALESCE(SUM(rh.remaining_balance), 0)
        FROM tenants_rent_history rh
        INNER JOIN tenants_renters r ON r.id = rh.renter_id
        WHERE rh.subscriber_id = ? AND rh.deleted_at IS NULL AND r.status = 'active' AND rh.remaining_balance > 0.009 AND rh.due_date <= CURDATE()
          AND (rh.billing_year < ? OR (rh.billing_year = ? AND rh.billing_month <= ?)) " . ($propId > 0 ? "AND rh.property_id = ?" : "") . "
    ");
    $op = [$subId, $year, $year, $month];
    if ($propId > 0) $op[] = $propId;
    $stTotOut->execute($op);
    $totalOutstanding = round((float)$stTotOut->fetchColumn(), 2);

    $stSer = $pdo->prepare("
        SELECT billing_month,
               COALESCE(SUM(total_payable), 0) AS expected_amt,
               COALESCE(SUM(amount_paid + advance_applied), 0) AS collected_amt,
               COALESCE(SUM(remaining_balance), 0) AS pending_amt
        FROM tenants_rent_history
        WHERE subscriber_id = ? AND deleted_at IS NULL AND billing_year = ? " . ($propId > 0 ? "AND property_id = ?" : "") . "
        GROUP BY billing_month ORDER BY billing_month ASC
    ");
    $sp = [$subId, $year];
    if ($propId > 0) $sp[] = $propId;
    $stSer->execute($sp);
    $byM = [];
    foreach ($stSer->fetchAll(PDO::FETCH_ASSOC) as $sr) {
        $byM[(int)$sr['billing_month']] = $sr;
    }
    $chart = [];
    for ($m = 1; $m <= 12; $m++) {
        $chart[] = [
            'month'     => $m,
            'label'     => date('M', mktime(0, 0, 0, $m, 1)),
            'expected'  => round((float)($byM[$m]['expected_amt'] ?? 0), 2),
            'collected' => round((float)($byM[$m]['collected_amt'] ?? 0), 2),
            'pending'   => round((float)($byM[$m]['pending_amt'] ?? 0), 2),
        ];
    }

    $stPay = $pdo->prepare("
        SELECT py.id, py.renter_id, py.amount_received, py.advance_used, py.payment_method, py.payment_date,
               r.full_name AS renter_name, rc.receipt_number
        FROM tenants_rent_payments py
        INNER JOIN tenants_renters r ON r.id = py.renter_id
        LEFT JOIN tenants_payment_receipts rc ON rc.payment_id = py.id
        WHERE py.subscriber_id = ? ORDER BY py.id DESC LIMIT 6
    ");
    $stPay->execute([$subId]);

    $stDue = $pdo->prepare("
        SELECT rh.id, rh.renter_id, rh.allocation_id, rh.room_id, rh.period_label, rh.due_date, rh.remaining_balance, rh.status,
               r.full_name AS renter_name, rm.room_number
        FROM tenants_rent_history rh
        INNER JOIN tenants_renters r ON r.id = rh.renter_id
        INNER JOIN tenants_rooms rm ON rm.id = rh.room_id
        WHERE rh.subscriber_id = ? AND rh.deleted_at IS NULL AND r.status = 'active' AND rh.remaining_balance > 0
          AND (rh.billing_year < ? OR (rh.billing_year = ? AND rh.billing_month <= ?))
        ORDER BY rh.due_date ASC LIMIT 8
    ");
    $stDue->execute([$subId, $year, $year, $month]);

    $settings = tm_get_settings($pdo, $subId);

    tm_api_ok([
        'year'     => $year,
        'month'    => $month,
        'currency' => $settings['currency_symbol'],
        'kpis'     => [
            'properties'          => $totProps,
            'floors'              => $totFloors,
            'rooms'               => array_sum($occMap),
            'occupied'            => $occMap['occupied'],
            'vacant'              => $occMap['vacant'],
            'reserved'            => $occMap['reserved'],
            'maintenance'         => $occMap['maintenance'],
            'active_renters'      => $activeRenters,
            'expected_rent'       => round((float)($pf['expected_rent'] ?? 0), 2),
            'received_rent'       => round((float)($pf['received_rent'] ?? 0), 2),
            'pending_rent'        => round((float)($pf['pending_rent'] ?? 0), 2),
            'electricity_charges' => round((float)($pf['electricity_charges'] ?? 0), 2),
            'additional_charges'  => round((float)($pf['additional_charges'] ?? 0), 2),
            'total_outstanding'   => $totalOutstanding,
            'unpaid_rooms'        => (int)($pf['unpaid_rooms'] ?? 0),
            'paid_rooms'          => (int)($pf['paid_rooms'] ?? 0),
        ],
        'monthly_chart'   => $chart,
        'occupancy'       => $occMap,
        'recent_payments' => $stPay->fetchAll(PDO::FETCH_ASSOC) ?: [],
        'upcoming_dues'   => $stDue->fetchAll(PDO::FETCH_ASSOC) ?: [],
    ], 'Dashboard analytics loaded');
}
