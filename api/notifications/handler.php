<?php
/**
 * admin/tenant_management/api/notifications/handler.php
 * Derived Real-Time Alerts & Reminders for Flutter App (Overdue Rent, Expiring Agreements, Missing Readings).
 */

function tm_api_handle_notifications(PDO $pdo, string $method, array $segments): void
{
    $ctx = tm_api_enforce_gates($pdo, 'notifications', true);
    $subscriberId = (int)$ctx['subscriber_id'];

    if ($method !== 'GET') {
        tm_api_error('Method not allowed on notifications endpoint.', 405, 'METHOD_NOT_ALLOWED');
    }

    $year  = (int)($_GET['year'] ?? date('Y'));
    $month = (int)($_GET['month'] ?? date('n'));
    $today = date('Y-m-d');
    $alerts = [];

    // 1. Overdue & pending bills for current/past months
    $stDue = $pdo->prepare("
        SELECT rh.id, rh.renter_id, rh.room_id, rh.invoice_number, rh.period_label, rh.due_date, rh.remaining_balance,
               r.full_name AS renter_name, r.mobile_number, rm.room_number, p.name AS property_name
        FROM tenants_rent_history rh
        INNER JOIN tenants_renters r ON r.id = rh.renter_id
        INNER JOIN tenants_rooms rm ON rm.id = rh.room_id
        INNER JOIN tenants_properties p ON p.id = rh.property_id
        INNER JOIN tenants_room_allocations al ON al.id = rh.allocation_id AND al.is_active = 1
        WHERE rh.subscriber_id = ? AND rh.deleted_at IS NULL AND rh.remaining_balance > 0.009 AND rh.due_date <= CURDATE()
        ORDER BY rh.due_date ASC, rh.remaining_balance DESC
        LIMIT 50
    ");
    $stDue->execute([$subscriberId]);
    foreach ($stDue->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $isOverdue = $row['due_date'] < $today;
        $alerts[] = [
            'id'        => 'due_' . $row['id'],
            'type'      => $isOverdue ? 'rent_overdue' : 'rent_pending',
            'severity'  => $isOverdue ? 'high' : 'medium',
            'title'     => ($isOverdue ? 'Overdue Rent: ' : 'Pending Rent: ') . $row['renter_name'],
            'body'      => sprintf('%s • Room %s (%s) — Due %s', $row['property_name'], $row['room_number'], $row['period_label'], number_format((float)$row['remaining_balance'], 2)),
            'entity'    => 'rent_history',
            'entity_id' => (int)$row['id'],
            'renter_id' => (int)$row['renter_id'],
            'room_id'   => (int)$row['room_id'],
            'due_date'  => $row['due_date'],
        ];
    }

    // 2. Agreements expiring within 30 days
    $stExp = $pdo->prepare("
        SELECT ag.id, ag.renter_id, ag.room_id, ag.end_date, r.full_name AS renter_name, rm.room_number, p.name AS property_name
        FROM tenants_rent_agreements ag
        INNER JOIN tenants_renters r ON r.id = ag.renter_id
        INNER JOIN tenants_rooms rm ON rm.id = ag.room_id
        INNER JOIN tenants_properties p ON p.id = rm.property_id
        WHERE ag.subscriber_id = ? AND ag.is_active = 1 AND ag.deleted_at IS NULL
          AND ag.end_date IS NOT NULL AND ag.end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
        ORDER BY ag.end_date ASC
        LIMIT 25
    ");
    $stExp->execute([$subscriberId]);
    foreach ($stExp->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $alerts[] = [
            'id'        => 'exp_' . $row['id'],
            'type'      => 'agreement_expiring',
            'severity'  => 'medium',
            'title'     => 'Agreement Expiring: ' . $row['renter_name'],
            'body'      => sprintf('%s • Room %s ends on %s', $row['property_name'], $row['room_number'], $row['end_date']),
            'entity'    => 'rent_agreements',
            'entity_id' => (int)$row['id'],
            'renter_id' => (int)$row['renter_id'],
            'room_id'   => (int)$row['room_id'],
            'due_date'  => $row['end_date'],
        ];
    }

    // 3. Active unit-based rooms missing electricity reading for selected period
    $stElec = $pdo->prepare("
        SELECT rm.id AS room_id, rm.room_number, p.name AS property_name, r.id AS renter_id, r.full_name AS renter_name
        FROM tenants_room_allocations al
        INNER JOIN tenants_rooms rm ON rm.id = al.room_id
        INNER JOIN tenants_properties p ON p.id = al.property_id
        INNER JOIN tenants_renters r ON r.id = al.renter_id
        LEFT JOIN tenants_rent_agreements ag ON ag.allocation_id = al.id AND ag.is_active = 1
        WHERE al.subscriber_id = ? AND al.is_active = 1 AND al.deleted_at IS NULL
          AND COALESCE(ag.electricity_billing_method, 'unit_based') = 'unit_based'
          AND NOT EXISTS (
              SELECT 1 FROM tenants_electricity_readings el
              WHERE el.subscriber_id = al.subscriber_id AND el.room_id = al.room_id
                AND el.billing_year = ? AND el.billing_month = ? AND el.is_superseded = 0 AND el.deleted_at IS NULL
          )
        ORDER BY p.name ASC, rm.room_number ASC
        LIMIT 30
    ");
    $stElec->execute([$subscriberId, $year, $month]);
    foreach ($stElec->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $alerts[] = [
            'id'        => 'elec_' . $row['room_id'] . '_' . $year . '_' . $month,
            'type'      => 'meter_reading_pending',
            'severity'  => 'low',
            'title'     => 'Meter Reading Needed: Room ' . $row['room_number'],
            'body'      => sprintf('%s • %s (%02d/%04d)', $row['property_name'], $row['renter_name'], $month, $year),
            'entity'    => 'rooms',
            'entity_id' => (int)$row['room_id'],
            'renter_id' => (int)$row['renter_id'],
            'room_id'   => (int)$row['room_id'],
            'due_date'  => sprintf('%04d-%02d-01', $year, $month),
        ];
    }

    tm_api_ok([
        'count'         => count($alerts),
        'billing_year'  => $year,
        'billing_month' => $month,
        'notifications' => $alerts,
    ], 'Notifications fetched successfully.');
}
