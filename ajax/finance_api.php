<?php
/**
 * admin/tenant_management/ajax/finance_api.php
 * Monthly Rent Ledger, FIFO / Manual Settlement, Electricity Meter & Corrections,
 * Additional Charge Types & Applied Charges, and Receipt Snapshot API.
 */

require_once __DIR__ . '/../../../db_connect.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../migrations/schema.php';
require_once __DIR__ . '/../includes/finance_engine.php';

global $pdo;
tm_init_schema($pdo);
tm_enforce_post_csrf(true);
$subscriberId = tm_resolve_subscriber_id($pdo, true);
if (!$subscriberId) {
    tm_json(['ok' => false, 'error' => 'Select a Tenant subscriber first.'], 400);
}

$action = (string)($_REQUEST['action'] ?? 'monthly_ledger');

try {
    /* -------------------- RECEIPT REGISTER -------------------- */
    if ($action === 'list_receipts') {
        $q = trim((string)($_GET['search'] ?? ''));
        $from = trim((string)($_GET['from'] ?? ''));
        $to = trim((string)($_GET['to'] ?? ''));
        $sql = "SELECT rc.id AS receipt_id, rc.payment_id, rc.receipt_number, rc.issued_at, rc.receipt_snapshot_json,
                       pay.payment_date, pay.amount_received, pay.advance_used, pay.payment_method, pay.transaction_reference,
                       r.id AS renter_id, r.full_name AS renter_name, r.mobile_number,
                       rm.room_number, p.name AS property_name
                FROM tenants_payment_receipts rc
                INNER JOIN tenants_rent_payments pay ON pay.id = rc.payment_id AND pay.subscriber_id = rc.subscriber_id
                INNER JOIN tenants_renters r ON r.id = rc.renter_id AND r.subscriber_id = rc.subscriber_id
                LEFT JOIN tenants_room_allocations al ON al.id = pay.allocation_id AND al.subscriber_id = rc.subscriber_id
                LEFT JOIN tenants_rooms rm ON rm.id = al.room_id
                LEFT JOIN tenants_properties p ON p.id = al.property_id
                WHERE rc.subscriber_id = ?";
        $params = [$subscriberId];
        if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $sql .= ' AND DATE(pay.payment_date) >= ?'; $params[] = $from; }
        if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $sql .= ' AND DATE(pay.payment_date) <= ?'; $params[] = $to; }
        if ($q !== '') { $sql .= ' AND (rc.receipt_number LIKE ? OR r.full_name LIKE ? OR r.mobile_number LIKE ? OR rm.room_number LIKE ?)'; $like = '%' . $q . '%'; array_push($params,$like,$like,$like,$like); }
        $summarySql = "SELECT COUNT(*) AS receipt_count, COALESCE(SUM(pay.amount_received),0) AS cash_received, COALESCE(SUM(pay.advance_used),0) AS advance_used FROM tenants_payment_receipts rc INNER JOIN tenants_rent_payments pay ON pay.id = rc.payment_id AND pay.subscriber_id = rc.subscriber_id INNER JOIN tenants_renters r ON r.id = rc.renter_id AND r.subscriber_id = rc.subscriber_id LEFT JOIN tenants_room_allocations al ON al.id = pay.allocation_id AND al.subscriber_id = rc.subscriber_id LEFT JOIN tenants_rooms rm ON rm.id = al.room_id WHERE rc.subscriber_id = ?";
        $summaryParams = [$subscriberId];
        if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $summarySql .= ' AND DATE(pay.payment_date) >= ?'; $summaryParams[] = $from; }
        if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $summarySql .= ' AND DATE(pay.payment_date) <= ?'; $summaryParams[] = $to; }
        if ($q !== '') { $summarySql .= ' AND (rc.receipt_number LIKE ? OR r.full_name LIKE ? OR r.mobile_number LIKE ? OR rm.room_number LIKE ?)'; $like = '%' . $q . '%'; array_push($summaryParams,$like,$like,$like,$like); }
        $stSum = $pdo->prepare($summarySql); $stSum->execute($summaryParams); $summaryRow = $stSum->fetch(PDO::FETCH_ASSOC) ?: [];
        $trendSql = "SELECT DATE_FORMAT(pay.payment_date,'%Y-%m') AS month_key, SUM(pay.amount_received) AS cash, COUNT(*) AS receipt_count FROM tenants_payment_receipts rc INNER JOIN tenants_rent_payments pay ON pay.id = rc.payment_id AND pay.subscriber_id = rc.subscriber_id INNER JOIN tenants_renters r ON r.id = rc.renter_id AND r.subscriber_id = rc.subscriber_id LEFT JOIN tenants_room_allocations al ON al.id = pay.allocation_id AND al.subscriber_id = rc.subscriber_id LEFT JOIN tenants_rooms rm ON rm.id = al.room_id WHERE rc.subscriber_id = ?";
        $trendParams = [$subscriberId];
        if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $trendSql .= ' AND DATE(pay.payment_date) >= ?'; $trendParams[] = $from; }
        if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $trendSql .= ' AND DATE(pay.payment_date) <= ?'; $trendParams[] = $to; }
        if ($q !== '') { $trendSql .= ' AND (rc.receipt_number LIKE ? OR r.full_name LIKE ? OR r.mobile_number LIKE ? OR rm.room_number LIKE ?)'; $like = '%' . $q . '%'; array_push($trendParams,$like,$like,$like,$like); }
        $trendSql .= " GROUP BY DATE_FORMAT(pay.payment_date,'%Y-%m') ORDER BY month_key ASC";
        $stTrend = $pdo->prepare($trendSql); $stTrend->execute($trendParams); $monthly = [];
        foreach (($stTrend->fetchAll(PDO::FETCH_ASSOC) ?: []) as $tr) $monthly[] = ['month' => date('M Y', strtotime($tr['month_key'].'-01')), 'cash' => (float)$tr['cash'], 'count' => (int)$tr['receipt_count']];
        $sql .= ' ORDER BY pay.payment_date DESC, rc.id DESC LIMIT 250';
        $st = $pdo->prepare($sql); $st->execute($params); $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) { $row['receipt'] = json_decode((string)$row['receipt_snapshot_json'], true) ?: []; unset($row['receipt_snapshot_json']); }
        unset($row);
        $cash = (float)($summaryRow['cash_received'] ?? 0); $advance = (float)($summaryRow['advance_used'] ?? 0);
        tm_json(['ok' => true, 'receipts' => $rows, 'summary' => ['count' => (int)($summaryRow['receipt_count'] ?? 0), 'cash_received' => round($cash,2), 'advance_used' => round($advance,2), 'total_applied' => round($cash+$advance,2)], 'monthly' => $monthly]);
    }

    /* -------------------- MONTHLY RENT LEDGER -------------------- */
    if ($action === 'monthly_ledger') {
        $year   = (int)($_GET['year'] ?? date('Y'));
        $month  = (int)($_GET['month'] ?? date('n'));
        $propId = !empty($_GET['property_id']) ? (int)$_GET['property_id'] : 0;
        $statusFilter = trim((string)($_GET['status'] ?? ''));

        $settings = tm_get_settings($pdo, $subscriberId);

        // Backfill all missing calendar months for current renters before listing.
        $periodEnd = sprintf('%04d-%02d-%02d', $year, $month, (int)date('t', mktime(0, 0, 0, $month, 1, $year)));
        $stAct = $pdo->prepare("
            SELECT DISTINCT renter_id FROM tenants_room_allocations
            WHERE subscriber_id = ? AND is_active = 1 AND deleted_at IS NULL AND move_in_date <= ?
        ");
        $stAct->execute([$subscriberId, $periodEnd]);
        foreach ($stAct->fetchAll(PDO::FETCH_COLUMN) as $ledgerRenterId) {
            tm_ensure_renter_ledger_through_period($pdo, $subscriberId, (int)$ledgerRenterId, $year, $month);
        }

        // Fetch ledger rows joined with renter, unit & strictly earlier outstanding dues
        $sql = "
            SELECT rh.*,
                   r.full_name AS renter_name, r.profile_photo, r.mobile_number, r.email, r.advance_balance,
                   p.name AS property_name, f.floor_name, rm.room_number,
                   COALESCE((
                       SELECT SUM(prev.remaining_balance)
                       FROM tenants_rent_history prev
                       WHERE prev.subscriber_id = rh.subscriber_id
                         AND prev.renter_id = rh.renter_id
                         AND prev.remaining_balance > 0 AND prev.deleted_at IS NULL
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
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        tm_json(['ok' => true, 'ledger' => $rows, 'currency' => $settings['currency_symbol'], 'year' => $year, 'month' => $month]);
    }

    /* -------------------- SETTLEMENT WORKSPACE PREVIEW -------------------- */
    if ($action === 'settlement_preview') {
        $renterId     = (int)($_GET['renter_id'] ?? 0);
        $allocationId = (int)($_GET['allocation_id'] ?? 0);
        $year         = (int)($_GET['year'] ?? date('Y'));
        $month        = (int)($_GET['month'] ?? date('n'));
        if ($renterId <= 0 || $year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            tm_json(['ok' => false, 'error' => 'A valid renter and billing period are required.'], 400);
        }

        $stR = $pdo->prepare("SELECT * FROM tenants_renters WHERE id = ? AND subscriber_id = ?");
        $stR->execute([$renterId, $subscriberId]);
        $renter = $stR->fetch(PDO::FETCH_ASSOC);
        if (!$renter) tm_json(['ok' => false, 'error' => 'Renter not found.'], 404);

        if ($allocationId <= 0) {
            $stAlId = $pdo->prepare("SELECT id FROM tenants_room_allocations WHERE renter_id = ? AND subscriber_id = ? ORDER BY is_active DESC, id DESC LIMIT 1");
            $stAlId->execute([$renterId, $subscriberId]);
            $allocationId = (int)$stAlId->fetchColumn();
        }
        if ($allocationId <= 0) tm_json(['ok' => false, 'error' => 'No room allocation found for renter.'], 404);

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
        if (!$alloc) tm_json(['ok' => false, 'error' => 'The selected room allocation does not belong to this renter or is unavailable.'], 404);

        $settings = tm_get_settings($pdo, $subscriberId);
        tm_ensure_renter_ledger_through_period($pdo, $subscriberId, $renterId, $year, $month);
        $targetInvoice = tm_sync_renter_ledger_for_period($pdo, $subscriberId, $allocationId, $year, $month);

        // Fetch all open invoices for this renter in chronological FIFO order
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

        $stCt = $pdo->prepare("SELECT * FROM tenants_additional_charge_types WHERE subscriber_id = ? AND is_enabled = 1 ORDER BY name ASC");
        $stCt->execute([$subscriberId]);

        tm_json([
            'ok'                   => true,
            'renter'               => $renter,
            'allocation'           => $alloc,
            'settings'             => $settings,
            'target_invoice'       => $targetInvoice,
            'open_invoices'        => $openInvoices,
            'previous_outstanding' => round($prevOutstanding, 2),
            'previous_meter'       => $prevMeter,
            'applied_charges'      => $appliedCharges,
            'charge_types'         => $stCt->fetchAll(PDO::FETCH_ASSOC) ?: [],
        ]);
    }

    /* -------------------- SETTLE RENT PAYMENT -------------------- */
    if ($action === 'settle_payment' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $extraCharges = json_decode((string)($_POST['extra_charges_json'] ?? '[]'), true) ?: [];
        $manualSplits = json_decode((string)($_POST['manual_allocations_json'] ?? '{}'), true) ?: [];

        $res = tm_settle_payment($pdo, $subscriberId, [
            'renter_id'               => (int)($_POST['renter_id'] ?? 0),
            'allocation_id'           => (int)($_POST['allocation_id'] ?? 0),
            'billing_year'            => (int)($_POST['billing_year'] ?? date('Y')),
            'billing_month'           => (int)($_POST['billing_month'] ?? date('n')),
            'amount_received'         => (float)($_POST['amount_received'] ?? 0),
            'use_advance'             => !empty($_POST['use_advance']),
            'payment_method'          => $_POST['payment_method'] ?? 'cash',
            'transaction_reference'   => $_POST['transaction_reference'] ?? '',
            'notes'                   => $_POST['notes'] ?? '',
            'allocation_strategy'     => $_POST['allocation_strategy'] ?? 'fifo',
            'manual_allocations'      => $manualSplits,
            'extra_charges'           => $extraCharges,
            'current_meter_reading'   => $_POST['current_meter_reading'] ?? null,
            'previous_meter_reading'  => $_POST['previous_meter_reading'] ?? null,
            'electricity_unit_rate'   => $_POST['electricity_unit_rate'] ?? null,
            'is_meter_reset'          => !empty($_POST['is_meter_reset']),
            'idempotency_key'         => $_POST['idempotency_key'] ?? '',
            'transaction_pin'         => $_POST['transaction_pin'] ?? '',
            'transaction_username'     => $_POST['transaction_username'] ?? '',
        ]);

        tm_json(array_merge(['ok' => true], $res));
    }

    if ($action === 'get_receipt') {
        $pid = (int)($_GET['payment_id'] ?? 0);
        $st = $pdo->prepare("SELECT * FROM tenants_payment_receipts WHERE payment_id = ? AND subscriber_id = ? LIMIT 1");
        $st->execute([$pid, $subscriberId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) tm_json(['ok' => false, 'error' => 'Receipt not found.'], 404);
        tm_json(['ok' => true, 'receipt' => json_decode((string)$row['receipt_snapshot_json'], true)]);
    }

    /* -------------------- ELECTRICITY METER -------------------- */
    if ($action === 'list_electricity_readings') {
        $roomId = !empty($_GET['room_id']) ? (int)$_GET['room_id'] : 0;
        $sql = "
            SELECT el.*, p.name AS property_name, rm.room_number, r.full_name AS renter_name
            FROM tenants_electricity_readings el
            INNER JOIN tenants_properties p ON p.id = el.property_id
            INNER JOIN tenants_rooms rm ON rm.id = el.room_id
            LEFT JOIN tenants_renters r ON r.id = el.renter_id
            WHERE el.subscriber_id = ?
        ";
        $params = [$subscriberId];
        if ($roomId > 0) { $sql .= " AND el.room_id = ?"; $params[] = $roomId; }
        $sql .= " ORDER BY el.id DESC LIMIT 120";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $settings = tm_get_settings($pdo, $subscriberId);
        tm_json(['ok' => true, 'readings' => $st->fetchAll(PDO::FETCH_ASSOC) ?: [], 'settings' => $settings]);
    }

    if ($action === 'record_electricity_reading' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        tm_require_transaction_pin($pdo, $subscriberId, (string)($_POST['transaction_pin'] ?? ''), (string)($_POST['transaction_username'] ?? ''));
        $roomId = (int)($_POST['room_id'] ?? 0);
        // Find active allocation/renter for room if any
        $stAl = $pdo->prepare("SELECT id, renter_id FROM tenants_room_allocations WHERE room_id = ? AND subscriber_id = ? AND is_active = 1 LIMIT 1");
        $stAl->execute([$roomId, $subscriberId]);
        $al = $stAl->fetch(PDO::FETCH_ASSOC);

        $res = tm_record_electricity_reading($pdo, $subscriberId, [
            'room_id'             => $roomId,
            'allocation_id'       => $al['id'] ?? null,
            'renter_id'           => $al['renter_id'] ?? null,
            'billing_year'        => (int)($_POST['billing_year'] ?? date('Y')),
            'billing_month'       => (int)($_POST['billing_month'] ?? date('n')),
            'previous_reading'    => $_POST['previous_reading'] ?? null,
            'current_reading'     => (float)($_POST['current_reading'] ?? 0),
            'unit_rate'           => $_POST['unit_rate'] ?? null,
            'reading_date'        => $_POST['reading_date'] ?? date('Y-m-d'),
            'is_meter_reset'      => !empty($_POST['is_meter_reset']),
            'is_correction'       => !empty($_POST['is_correction']),
            'corrects_reading_id' => !empty($_POST['corrects_reading_id']) ? (int)$_POST['corrects_reading_id'] : null,
            'correction_reason'   => $_POST['correction_reason'] ?? '',
        ]);
        tm_json(['ok' => true, 'reading' => $res]);
    }

    /* -------------------- ADDITIONAL CHARGES -------------------- */
    if ($action === 'list_charge_types') {
        $st = $pdo->prepare("SELECT * FROM tenants_additional_charge_types WHERE subscriber_id = ? ORDER BY id DESC");
        $st->execute([$subscriberId]);
        $stA = $pdo->prepare("
            SELECT ac.*, p.name AS property_name, rm.room_number, r.full_name AS renter_name
            FROM tenants_additional_charges ac
            LEFT JOIN tenants_properties p ON p.id = ac.property_id
            LEFT JOIN tenants_rooms rm ON rm.id = ac.room_id
            LEFT JOIN tenants_renters r ON r.id = ac.renter_id
            WHERE ac.subscriber_id = ?
            ORDER BY ac.id DESC LIMIT 100
        ");
        $stA->execute([$subscriberId]);
        tm_json([
            'ok'              => true,
            'charge_types'    => $st->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'applied_charges' => $stA->fetchAll(PDO::FETCH_ASSOC) ?: [],
        ]);
    }

    if ($action === 'save_charge_type' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id   = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $mode = ($_POST['charge_mode'] ?? 'fixed') === 'variable' ? 'variable' : 'fixed';
        $freq = ($_POST['frequency'] ?? 'recurring') === 'one_time' ? 'one_time' : 'recurring';
        $amt  = max(0, (float)($_POST['default_amount'] ?? 0));
        $desc = trim((string)($_POST['description'] ?? ''));
        $en   = !empty($_POST['is_enabled']) ? 1 : 0;

        if ($name === '') tm_json(['ok' => false, 'error' => 'Charge type name required.'], 400);

        if ($id > 0) {
            $pdo->prepare("UPDATE tenants_additional_charge_types SET name=?, charge_mode=?, frequency=?, default_amount=?, description=?, is_enabled=? WHERE id=? AND subscriber_id=?")
                ->execute([$name, $mode, $freq, $amt, $desc, $en, $id, $subscriberId]);
        } else {
            $pdo->prepare("INSERT INTO tenants_additional_charge_types (subscriber_id, name, charge_mode, frequency, default_amount, description, is_enabled) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([$subscriberId, $name, $mode, $freq, $amt, $desc, $en]);
        }
        tm_json(['ok' => true]);
    }

    if ($action === 'toggle_charge_type' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        $en = !empty($_POST['is_enabled']) ? 1 : 0;
        $pdo->prepare("UPDATE tenants_additional_charge_types SET is_enabled = ? WHERE id = ? AND subscriber_id = ?")->execute([$en, $id, $subscriberId]);
        tm_json(['ok' => true]);
    }

    if ($action === 'apply_additional_charge' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        tm_require_transaction_pin($pdo, $subscriberId, (string)($_POST['transaction_pin'] ?? ''), (string)($_POST['transaction_username'] ?? ''));
        $typeId   = !empty($_POST['charge_type_id']) ? (int)$_POST['charge_type_id'] : null;
        $renterId = !empty($_POST['renter_id']) ? (int)$_POST['renter_id'] : null;
        $roomId   = !empty($_POST['room_id']) ? (int)$_POST['room_id'] : null;
        $year     = (int)($_POST['billing_year'] ?? date('Y'));
        $month    = (int)($_POST['billing_month'] ?? date('n'));
        $name     = trim((string)($_POST['charge_name'] ?? ''));
        $kind     = ($_POST['entry_kind'] ?? 'charge') === 'discount' ? 'discount' : 'charge';
        $amt      = round(max(0.0, (float)($_POST['amount'] ?? 0)), 2);
        $notes    = trim((string)($_POST['notes'] ?? ''));

        if ($name === '' || $amt <= 0 || (!$renterId && !$roomId)) {
            tm_json(['ok' => false, 'error' => 'Select a renter or room, charge name, and amount > 0.'], 400);
        }

        // Resolve active allocation if possible so invoice updates immediately
        $alloc = null;
        if ($renterId) {
            $stAl = $pdo->prepare("SELECT id, property_id, room_id, renter_id FROM tenants_room_allocations WHERE renter_id = ? AND subscriber_id = ? AND is_active = 1 LIMIT 1");
            $stAl->execute([$renterId, $subscriberId]);
            $alloc = $stAl->fetch(PDO::FETCH_ASSOC);
        } elseif ($roomId) {
            $stAl = $pdo->prepare("SELECT id, property_id, room_id, renter_id FROM tenants_room_allocations WHERE room_id = ? AND subscriber_id = ? AND is_active = 1 LIMIT 1");
            $stAl->execute([$roomId, $subscriberId]);
            $alloc = $stAl->fetch(PDO::FETCH_ASSOC);
        }

        $propId = $alloc ? (int)$alloc['property_id'] : null;
        if (!$propId && $roomId) {
            $stP = $pdo->prepare("SELECT property_id FROM tenants_rooms WHERE id = ? AND subscriber_id = ?");
            $stP->execute([$roomId, $subscriberId]);
            $propId = $stP->fetchColumn() ?: null;
        }

        $pdo->prepare("
            INSERT INTO tenants_additional_charges (
                subscriber_id, charge_type_id, property_id, room_id, renter_id, allocation_id,
                billing_year, billing_month, charge_name, entry_kind, amount, notes, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            $subscriberId, $typeId, $propId, $roomId ?: ($alloc['room_id'] ?? null),
            $renterId ?: ($alloc['renter_id'] ?? null), $alloc['id'] ?? null,
            $year, $month, $name, $kind, $amt, $notes, tm_current_user_id()
        ]);

        if ($alloc) {
            tm_sync_renter_ledger_for_period($pdo, $subscriberId, (int)$alloc['id'], $year, $month);
        }
        tm_json(['ok' => true]);
    }

    /* -------------------- RULE-BASED CHARGE & EXCLUDE ENGINE -------------------- */
    if ($action === 'list_charge_rules') {
        $st = $pdo->prepare("SELECT * FROM tenants_charge_rules WHERE subscriber_id = ? ORDER BY id DESC");
        $st->execute([$subscriberId]);
        $rules = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $stActive = $pdo->prepare("
            SELECT al.id, al.property_id, al.floor_id, al.room_id, al.renter_id,
                   p.name AS property_name, f.floor_name, rm.room_number, r.full_name AS renter_name
            FROM tenants_room_allocations al
            INNER JOIN tenants_properties p ON p.id = al.property_id
            INNER JOIN tenants_floors f ON f.id = al.floor_id
            INNER JOIN tenants_rooms rm ON rm.id = al.room_id
            INNER JOIN tenants_renters r ON r.id = al.renter_id
            WHERE al.subscriber_id = ? AND al.is_active = 1
        ");
        $stActive->execute([$subscriberId]);
        $activeAllocs = $stActive->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($rules as &$rl) {
            $rl['target_ids']         = json_decode((string)($rl['target_ids_json'] ?? '[]'), true) ?: [];
            $rl['exclude_properties'] = json_decode((string)($rl['exclude_property_ids_json'] ?? '[]'), true) ?: [];
            $rl['exclude_floors']     = json_decode((string)($rl['exclude_floor_ids_json'] ?? '[]'), true) ?: [];
            $rl['exclude_rooms']      = json_decode((string)($rl['exclude_room_ids_json'] ?? '[]'), true) ?: [];
            $rl['exclude_renters']    = json_decode((string)($rl['exclude_renter_ids_json'] ?? '[]'), true) ?: [];

            $matched = 0;
            foreach ($activeAllocs as $al) {
                if (tm_rule_matches_allocation($rl, $al)) $matched++;
            }
            $rl['matched_active_count'] = $matched;
            $rl['total_active_count']   = count($activeAllocs);
        }
        unset($rl);

        tm_json(['ok' => true, 'rules' => $rules]);
    }

    if ($action === 'preview_charge_rule' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $ruleProbe = [
            'is_active'                 => 1,
            'apply_scope'               => tm_pick_enum($_POST['apply_scope'] ?? null, ['all', 'property', 'floor', 'room', 'renter'], 'all'),
            'target_ids_json'           => (string)($_POST['target_ids_json'] ?? '[]'),
            'exclude_property_ids_json' => (string)($_POST['exclude_property_ids_json'] ?? '[]'),
            'exclude_floor_ids_json'    => (string)($_POST['exclude_floor_ids_json'] ?? '[]'),
            'exclude_room_ids_json'     => (string)($_POST['exclude_room_ids_json'] ?? '[]'),
            'exclude_renter_ids_json'   => (string)($_POST['exclude_renter_ids_json'] ?? '[]'),
        ];

        $stActive = $pdo->prepare("
            SELECT al.id, al.property_id, al.floor_id, al.room_id, al.renter_id,
                   p.name AS property_name, f.floor_name, rm.room_number, r.full_name AS renter_name
            FROM tenants_room_allocations al
            INNER JOIN tenants_properties p ON p.id = al.property_id
            INNER JOIN tenants_floors f ON f.id = al.floor_id
            INNER JOIN tenants_rooms rm ON rm.id = al.room_id
            INNER JOIN tenants_renters r ON r.id = al.renter_id
            WHERE al.subscriber_id = ? AND al.is_active = 1
            ORDER BY p.name ASC, f.sort_order ASC, rm.room_number ASC
        ");
        $stActive->execute([$subscriberId]);
        $all = $stActive->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $matched = [];
        $excludedCount = 0;
        foreach ($all as $al) {
            if (tm_rule_matches_allocation($ruleProbe, $al)) {
                $matched[] = [
                    'renter_name' => $al['renter_name'],
                    'unit'        => $al['property_name'] . ' • ' . $al['floor_name'] . ' • ' . $al['room_number'],
                ];
            } else {
                $excludedCount++;
            }
        }
        tm_json(['ok' => true, 'matched' => $matched, 'matched_count' => count($matched), 'skipped_count' => $excludedCount]);
    }

    if ($action === 'save_charge_rule' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        tm_require_transaction_pin($pdo, $subscriberId, (string)($_POST['transaction_pin'] ?? ''), (string)($_POST['transaction_username'] ?? ''));
        $id       = (int)($_POST['id'] ?? 0);
        $ruleName = trim((string)($_POST['rule_name'] ?? ''));
        $cName    = trim((string)($_POST['charge_name'] ?? ''));
        $ctId     = !empty($_POST['charge_type_id']) ? (int)$_POST['charge_type_id'] : null;
        $kind     = tm_pick_enum($_POST['entry_kind'] ?? null, ['charge', 'discount'], 'charge');
        $amt      = round(max(0.0, (float)($_POST['amount'] ?? 0)), 2);
        $freq     = tm_pick_enum($_POST['frequency'] ?? null, ['recurring', 'one_time'], 'recurring');
        $year     = !empty($_POST['billing_year']) ? (int)$_POST['billing_year'] : (int)date('Y');
        $month    = !empty($_POST['billing_month']) ? (int)$_POST['billing_month'] : (int)date('n');
        $scope    = tm_pick_enum($_POST['apply_scope'] ?? null, ['all', 'property', 'floor', 'room', 'renter'], 'all');
        $isAct    = isset($_POST['is_active']) ? (!empty($_POST['is_active']) ? 1 : 0) : 1;

        $normIntJson = static function ($raw): string {
            $arr = json_decode((string)($raw ?? '[]'), true);
            if (!is_array($arr)) return '[]';
            return json_encode(array_values(array_unique(array_filter(array_map('intval', $arr), static fn($v) => $v > 0))));
        };

        $tJson  = $normIntJson($_POST['target_ids_json'] ?? '[]');
        $epJson = $normIntJson($_POST['exclude_property_ids_json'] ?? '[]');
        $efJson = $normIntJson($_POST['exclude_floor_ids_json'] ?? '[]');
        $erJson = $normIntJson($_POST['exclude_room_ids_json'] ?? '[]');
        $euJson = $normIntJson($_POST['exclude_renter_ids_json'] ?? '[]');

        if ($ruleName === '') $ruleName = $cName ?: 'Charge Rule';
        if ($cName === '' || $amt <= 0) {
            tm_json(['ok' => false, 'error' => 'Charge name and amount > 0 are required.'], 400);
        }

        if ($id > 0) {
            $pdo->prepare("
                UPDATE tenants_charge_rules SET
                    charge_type_id=?, rule_name=?, charge_name=?, entry_kind=?, amount=?, frequency=?,
                    billing_year=?, billing_month=?, apply_scope=?, target_ids_json=?,
                    exclude_property_ids_json=?, exclude_floor_ids_json=?, exclude_room_ids_json=?, exclude_renter_ids_json=?, is_active=?
                WHERE id = ? AND subscriber_id = ?
            ")->execute([
                $ctId, $ruleName, $cName, $kind, $amt, $freq,
                $year, $month, $scope, $tJson,
                $epJson, $efJson, $erJson, $euJson, $isAct,
                $id, $subscriberId
            ]);
            $ruleId = $id;
        } else {
            $pdo->prepare("
                INSERT INTO tenants_charge_rules (
                    subscriber_id, charge_type_id, rule_name, charge_name, entry_kind, amount, frequency,
                    billing_year, billing_month, apply_scope, target_ids_json,
                    exclude_property_ids_json, exclude_floor_ids_json, exclude_room_ids_json, exclude_renter_ids_json, is_active, created_by
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ")->execute([
                $subscriberId, $ctId, $ruleName, $cName, $kind, $amt, $freq,
                $year, $month, $scope, $tJson,
                $epJson, $efJson, $erJson, $euJson, $isAct, tm_current_user_id()
            ]);
            $ruleId = (int)$pdo->lastInsertId();
        }

        // Immediately sync active allocations for the target month so dashboard/ledger reflect the rule right away
        $syncCount = 0;
        if (!empty($_POST['apply_now'])) {
            $stAl = $pdo->prepare("SELECT id FROM tenants_room_allocations WHERE subscriber_id = ? AND is_active = 1");
            $stAl->execute([$subscriberId]);
            foreach ($stAl->fetchAll(PDO::FETCH_COLUMN) as $alId) {
                tm_sync_renter_ledger_for_period($pdo, $subscriberId, (int)$alId, $year, $month);
                $syncCount++;
            }
        }

        tm_audit_log($pdo, $subscriberId, 'save_charge_rule', 'charge_rule', $ruleId, ['scope' => $scope, 'synced_allocations' => $syncCount]);
        tm_json(['ok' => true, 'rule_id' => $ruleId, 'synced_allocations' => $syncCount]);
    }

    if ($action === 'toggle_charge_rule' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        tm_require_transaction_pin($pdo, $subscriberId, (string)($_POST['transaction_pin'] ?? ''), (string)($_POST['transaction_username'] ?? ''));
        $id    = (int)($_POST['id'] ?? 0);
        $isAct = !empty($_POST['is_active']) ? 1 : 0;
        $pdo->prepare("UPDATE tenants_charge_rules SET is_active = ? WHERE id = ? AND subscriber_id = ?")->execute([$isAct, $id, $subscriberId]);
        $year = (int)date('Y'); $month = (int)date('n');
        $stAl = $pdo->prepare("SELECT id FROM tenants_room_allocations WHERE subscriber_id = ? AND is_active = 1");
        $stAl->execute([$subscriberId]);
        foreach ($stAl->fetchAll(PDO::FETCH_COLUMN) as $alId) {
            tm_sync_renter_ledger_for_period($pdo, $subscriberId, (int)$alId, $year, $month);
        }
        tm_json(['ok' => true]);
    }

    if ($action === 'delete_charge_rule' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        tm_require_transaction_pin($pdo, $subscriberId, (string)($_POST['transaction_pin'] ?? ''), (string)($_POST['transaction_username'] ?? ''));
        $id = (int)($_POST['id'] ?? 0);
        // Clean unsettled ledger rows generated by this rule; settled history remains untouched
        $pdo->prepare("
            DELETE ac FROM tenants_additional_charges ac
            INNER JOIN tenants_rent_history rh ON rh.id = ac.rent_history_id
            WHERE ac.subscriber_id = ? AND ac.charge_rule_id = ? AND rh.amount_paid <= 0 AND rh.advance_applied <= 0
        ")->execute([$subscriberId, $id]);
        $pdo->prepare("DELETE FROM tenants_charge_rules WHERE id = ? AND subscriber_id = ?")->execute([$id, $subscriberId]);
        $year = (int)date('Y'); $month = (int)date('n');
        $stAl = $pdo->prepare("SELECT id FROM tenants_room_allocations WHERE subscriber_id = ? AND is_active = 1");
        $stAl->execute([$subscriberId]);
        foreach ($stAl->fetchAll(PDO::FETCH_COLUMN) as $alId) {
            tm_sync_renter_ledger_for_period($pdo, $subscriberId, (int)$alId, $year, $month);
        }
        tm_json(['ok' => true]);
    }

    tm_json(['ok' => false, 'error' => 'Unsupported finance action.'], 400);
} catch (Throwable $e) {
    tm_json(['ok' => false, 'error' => $e->getMessage()], 400);
}
