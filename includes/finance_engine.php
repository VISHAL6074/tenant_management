<?php
/**
 * admin/tenant_management/includes/finance_engine.php
 * Core Rent Generation, FIFO / Manual Payment Allocation, Advance Credits,
 * Electricity Metering & Auditable Correction Engine, and Receipt Generator.
 */

if (!defined('TM_FINANCE_LOADED')) {
    define('TM_FINANCE_LOADED', true);

    require_once __DIR__ . '/security.php';

    function tm_get_settings(PDO $pdo, int $subscriberId): array
    {
        $st = $pdo->prepare("SELECT * FROM tenants_settings WHERE subscriber_id = ? LIMIT 1");
        $st->execute([$subscriberId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            $orgName = '';
            try {
                $o = $pdo->prepare("SELECT name FROM organizations WHERE id = ?");
                $o->execute([$subscriberId]);
                $orgName = (string)($o->fetchColumn() ?: '');
            } catch (Throwable $e) {}

            $pdo->prepare("
                INSERT IGNORE INTO tenants_settings (subscriber_id, business_name, currency_code, currency_symbol)
                VALUES (?, ?, 'INR', '₹')
            ")->execute([$subscriberId, $orgName]);

            $st->execute([$subscriberId]);
            $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];

            // Seed reusable default additional charge types once per subscriber
            $ctCnt = $pdo->prepare("SELECT COUNT(*) FROM tenants_additional_charge_types WHERE subscriber_id = ?");
            $ctCnt->execute([$subscriberId]);
            if ((int)$ctCnt->fetchColumn() === 0) {
                $defaults = [
                    ['Cleaning', 'fixed', 'recurring', 100.00, 'Monthly common-area and room cleaning'],
                    ['Water', 'fixed', 'recurring', 150.00, 'Monthly water supply charges'],
                    ['Maintenance', 'fixed', 'recurring', 200.00, 'Property upkeep and facility maintenance'],
                    ['Parking', 'fixed', 'recurring', 500.00, 'Reserved two-wheeler / car parking'],
                    ['Internet', 'fixed', 'recurring', 100.00, 'Shared high-speed Wi-Fi access'],
                ];
                $insCt = $pdo->prepare("
                    INSERT INTO tenants_additional_charge_types (subscriber_id, name, charge_mode, frequency, default_amount, description, is_enabled)
                    VALUES (?, ?, ?, ?, ?, ?, 1)
                ");
                foreach ($defaults as $d) {
                    $insCt->execute([$subscriberId, $d[0], $d[1], $d[2], $d[3], $d[4]]);
                }
            }
        }

        return array_merge([
            'subscriber_id'              => $subscriberId,
            'business_name'              => 'Tenant Properties',
            'currency_code'              => 'INR',
            'currency_symbol'            => '₹',
            'default_monthly_rent'       => 5000.00,
            'rent_due_day'               => 5,
            'grace_period_days'          => 5,
            'late_fee_type'              => 'fixed',
            'late_fee_value'             => 0.00,
            'electricity_enabled'        => 1,
            'electricity_unit_rate'      => 8.0000,
            'electricity_frequency'      => 'monthly',
            'electricity_billing_method' => 'unit_based',
            'electricity_precision'      => 2,
            'electricity_rounding'       => 'nearest',
            'invoice_prefix'             => 'TM-INV-',
            'receipt_prefix'             => 'TM-RCPT-',
            'receipt_format'             => 'a4',
            'default_payment_method'     => 'cash',
            'advance_handling'           => 'auto_apply',
            'prorate_partial_month'      => 0,
            'settle_odd_days_first'      => 0,
        ], $row);
    }

    function tm_compute_electricity_charge(
        float $previousReading,
        float $currentReading,
        float $unitRate,
        int $precision = 2,
        string $rounding = 'nearest',
        bool $isMeterReset = false,
        bool $isCorrection = false
    ): array {
        if (!$isMeterReset && !$isCorrection && $currentReading < $previousReading) {
            throw new InvalidArgumentException(
                "Current meter reading ({$currentReading}) cannot be lower than previous reading ({$previousReading}) unless using Meter Reset or Correction."
            );
        }

        if ($isMeterReset) {
            $units = max(0.0, $currentReading);
        } else {
            $units = max(0.0, $currentReading - $previousReading);
        }
        $rawAmount = $units * $unitRate;
        $precision = max(0, min(4, $precision));

        switch ($rounding) {
            case 'up':
                $charge = ceil($rawAmount * pow(10, $precision)) / pow(10, $precision);
                break;
            case 'down':
                $charge = floor($rawAmount * pow(10, $precision)) / pow(10, $precision);
                break;
            case 'none':
                $charge = round($rawAmount, 4);
                break;
            case 'nearest':
            default:
                $charge = round($rawAmount, $precision);
                break;
        }

        return [
            'previous_reading' => round($previousReading, 2),
            'current_reading'  => round($currentReading, 2),
            'units_consumed'   => round($units, 2),
            'unit_rate'        => round($unitRate, 4),
            'charge_amount'    => round($charge, 2),
        ];
    }

    function tm_derive_invoice_status(float $totalPayable, float $paidTotal, string $dueDate, bool $usedAdvanceOnly = false): array
    {
        $remaining = max(0.0, round($totalPayable - $paidTotal, 2));
        $today = date('Y-m-d');

        if ($remaining <= 0.009) {
            return [$usedAdvanceOnly ? 'advance_paid' : 'paid', 0.00];
        }
        if ($paidTotal > 0.009) {
            return ['partially_paid', $remaining];
        }
        if ($today > $dueDate) {
            return ['overdue', $remaining];
        }
        return ['pending', $remaining];
    }

    function tm_period_label(int $year, int $month): string
    {
        return date('M Y', mktime(0, 0, 0, max(1, min(12, $month)), 1, $year));
    }

    /**
     * Ensure every calendar-month invoice exists for every historical/current allocation
     * belonging to a renter, from move-in through the requested billing period.
     * This is required for strict FIFO settlement even when an old ledger month was
     * never opened in the UI before.
     */
    function tm_ensure_renter_ledger_through_period(PDO $pdo, int $subscriberId, int $renterId, int $year, int $month): array
    {
        if ($renterId <= 0 || $year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            throw new InvalidArgumentException('A valid renter and billing period are required.');
        }

        $st = $pdo->prepare("
            SELECT id, move_in_date, move_out_date, settlement_until_date
            FROM tenants_room_allocations
            WHERE subscriber_id = ? AND renter_id = ? AND deleted_at IS NULL
            ORDER BY move_in_date ASC, id ASC
        ");
        $st->execute([$subscriberId, $renterId]);
        $allocations = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $createdOrSynced = [];
        $targetIndex = ((int)$year * 12) + (int)$month;
        // Backfill only missing invoices. Re-running the full invoice synchronizer
        // for every historical month on each settlement preview caused very slow
        // workspaces for long-running tenancies.
        $stExistingPeriods = $pdo->prepare("
            SELECT allocation_id, billing_year, billing_month, deleted_at
            FROM tenants_rent_history
            WHERE subscriber_id = ? AND renter_id = ? AND billing_year * 12 + billing_month <= ?
        ");
        $stExistingPeriods->execute([$subscriberId, $renterId, $targetIndex]);
        $existingPeriodKeys = [];
        $archivedPeriods = [];
        foreach ($stExistingPeriods->fetchAll(PDO::FETCH_ASSOC) as $existingPeriod) {
            $periodKey = (int)$existingPeriod['allocation_id'] . ':' . (int)$existingPeriod['billing_year'] . ':' . (int)$existingPeriod['billing_month'];
            $existingPeriodKeys[$periodKey] = true;
            if (!empty($existingPeriod['deleted_at'])) {
                $archivedPeriods[] = tm_period_label((int)$existingPeriod['billing_year'], (int)$existingPeriod['billing_month']);
            }
        }
        if (!empty($archivedPeriods)) {
            throw new RuntimeException('Archived rent invoice(s) require review before dues can be recalculated or settled: ' . implode(', ', array_unique($archivedPeriods)));
        }

        foreach ($allocations as $allocation) {
            $moveIn = (string)($allocation['move_in_date'] ?? '');
            $startTs = strtotime($moveIn);
            if (!$startTs) continue;
            $startYear = (int)date('Y', $startTs);
            $startMonth = (int)date('n', $startTs);
            $startIndex = ($startYear * 12) + $startMonth;
            if ($startIndex > $targetIndex) continue;

            $endYear = (int)$year;
            $endMonth = (int)$month;
            $moveOut = trim((string)($allocation['move_out_date'] ?? ''));
            if ($moveOut !== '' && $moveOut !== '0000-00-00') {
                $endTs = strtotime($moveOut);
                if ($endTs) {
                    $moveOutIndex = ((int)date('Y', $endTs) * 12) + (int)date('n', $endTs);
                    if ($moveOutIndex < $targetIndex) {
                        $endYear = (int)date('Y', $endTs);
                        $endMonth = (int)date('n', $endTs);
                    }
                }
            }

            $cursorYear = $startYear;
            $cursorMonth = $startMonth;
            while (($cursorYear * 12 + $cursorMonth) <= ($endYear * 12 + $endMonth)) {
                $periodKey = (int)$allocation['id'] . ':' . $cursorYear . ':' . $cursorMonth;
                $periodEnd = date('Y-m-t', strtotime(sprintf('%04d-%02d-01',$cursorYear,$cursorMonth)));
                $paidThrough = trim((string)($allocation['settlement_until_date'] ?? ''));
                $coveredBySettlement = ($paidThrough !== '' && $paidThrough !== '0000-00-00' && $paidThrough >= $periodEnd);
                if (empty($existingPeriodKeys[$periodKey]) && !$coveredBySettlement) {
                    $createdOrSynced[] = tm_sync_renter_ledger_for_period(
                        $pdo, $subscriberId, (int)$allocation['id'], $cursorYear, $cursorMonth
                    );
                }
                $cursorMonth++;
                if ($cursorMonth > 12) { $cursorMonth = 1; $cursorYear++; }
            }
        }
        return $createdOrSynced;
    }

    /**
     * Evaluate whether a rule-based additional charge applies to a given room allocation.
     * Supports scope (`all`, `property`, `floor`, `room`, `renter`) + multi-level exclusions.
     */
    function tm_rule_matches_allocation(array $rule, array $alloc): bool
    {
        if (isset($rule['is_active']) && (int)$rule['is_active'] === 0) {
            return false;
        }

        $propId   = (int)($alloc['property_id'] ?? 0);
        $floorId  = (int)($alloc['floor_id'] ?? 0);
        $roomId   = (int)($alloc['room_id'] ?? 0);
        $renterId = (int)($alloc['renter_id'] ?? 0);

        $decIds = static function ($json): array {
            $arr = is_array($json) ? $json : (json_decode((string)($json ?? '[]'), true) ?: []);
            return array_values(array_unique(array_filter(array_map('intval', $arr), static fn($v) => $v > 0)));
        };

        // Check Exclusions first (Property, Floor, Room, or specific Renter)
        if (in_array($propId, $decIds($rule['exclude_property_ids_json'] ?? '[]'), true)) return false;
        if (in_array($floorId, $decIds($rule['exclude_floor_ids_json'] ?? '[]'), true)) return false;
        if (in_array($roomId, $decIds($rule['exclude_room_ids_json'] ?? '[]'), true)) return false;
        if (in_array($renterId, $decIds($rule['exclude_renter_ids_json'] ?? '[]'), true)) return false;

        $scope = (string)($rule['apply_scope'] ?? 'all');
        if ($scope === 'all') {
            return true;
        }

        $targets = $decIds($rule['target_ids_json'] ?? '[]');
        if (empty($targets)) {
            return false;
        }

        switch ($scope) {
            case 'property': return in_array($propId, $targets, true);
            case 'floor':    return in_array($floorId, $targets, true);
            case 'room':     return in_array($roomId, $targets, true);
            case 'renter':   return in_array($renterId, $targets, true);
            default:         return false;
        }
    }

    function tm_apply_charge_rules_for_invoice(PDO $pdo, int $subscriberId, array $alloc, array $invoice, int $year, int $month): void
    {
        $rhId = (int)$invoice['id'];
        $isUnsettled = ((float)$invoice['amount_paid'] <= 0.009 && (float)$invoice['advance_applied'] <= 0.009);

        try {
            $stRules = $pdo->prepare("
                SELECT * FROM tenants_charge_rules
                WHERE subscriber_id = ? AND is_active = 1 AND deleted_at IS NULL
                  AND (frequency = 'recurring' OR (billing_year = ? AND billing_month = ?))
                ORDER BY id ASC
            ");
            $stRules->execute([$subscriberId, $year, $month]);
            $rules = $stRules->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return; // Graceful if table absent in custom minimal mocks
        }

        $matchedRuleIds = [];
        $chkEx = $pdo->prepare("
            SELECT id FROM tenants_additional_charges
            WHERE subscriber_id = ? AND rent_history_id = ? AND charge_rule_id = ? AND deleted_at IS NULL
            LIMIT 1
        ");
        $insAc = $pdo->prepare("
            INSERT INTO tenants_additional_charges (
                subscriber_id, charge_type_id, charge_rule_id, property_id, room_id, renter_id, allocation_id,
                rent_history_id, billing_year, billing_month, charge_name, entry_kind, amount, notes, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($rules as $rule) {
            if (!tm_rule_matches_allocation($rule, $alloc)) {
                continue;
            }
            $ruleId = (int)$rule['id'];
            $matchedRuleIds[] = $ruleId;

            $chkEx->execute([$subscriberId, $rhId, $ruleId]);
            $existingId = $chkEx->fetchColumn();
            if ($existingId) {
                if ($isUnsettled) {
                    $pdo->prepare("
                        UPDATE tenants_additional_charges
                        SET charge_name = ?, entry_kind = ?, amount = ?
                        WHERE id = ? AND subscriber_id = ?
                    ")->execute([$rule['charge_name'], $rule['entry_kind'], (float)$rule['amount'], (int)$existingId, $subscriberId]);
                }
                continue;
            }

            $insAc->execute([
                $subscriberId,
                !empty($rule['charge_type_id']) ? (int)$rule['charge_type_id'] : null,
                $ruleId,
                (int)$alloc['property_id'],
                (int)$alloc['room_id'],
                (int)$alloc['renter_id'],
                (int)$alloc['id'],
                $rhId,
                $year,
                $month,
                (string)$rule['charge_name'],
                (string)$rule['entry_kind'],
                round((float)$rule['amount'], 2),
                'Rule: ' . (string)$rule['rule_name'],
                tm_current_user_id(),
            ]);
        }

        // For unsettled invoices, remove stale rule charges that were later excluded or deactivated
        if ($isUnsettled) {
            if (empty($matchedRuleIds)) {
                $pdo->prepare("UPDATE tenants_additional_charges SET deleted_at = NOW(), sync_version = sync_version + 1 WHERE subscriber_id = ? AND rent_history_id = ? AND charge_rule_id IS NOT NULL AND deleted_at IS NULL")
                    ->execute([$subscriberId, $rhId]);
            } else {
                $phs = implode(',', array_fill(0, count($matchedRuleIds), '?'));
                $pdo->prepare("UPDATE tenants_additional_charges SET deleted_at = NOW(), sync_version = sync_version + 1 WHERE subscriber_id = ? AND rent_history_id = ? AND charge_rule_id IS NOT NULL AND deleted_at IS NULL AND charge_rule_id NOT IN ({$phs})")
                    ->execute(array_merge([$subscriberId, $rhId], $matchedRuleIds));
            }
        }
    }

    /**
     * Ensure monthly rent ledger row exists for a renter's allocation in (year, month) and synchronize totals.
     */
    function tm_sync_renter_ledger_for_period(
        PDO $pdo,
        int $subscriberId,
        int $allocationId,
        int $year,
        int $month,
        ?float $overrideElectricity = null
    ): array {
        $settings = tm_get_settings($pdo, $subscriberId);

        $stA = $pdo->prepare("
            SELECT a.*, ag.id AS agr_id, ag.monthly_rent, rm.monthly_rent AS room_monthly_rent, ag.rent_due_day, ag.start_date,
                   ag.electricity_billing_method, ag.recurring_charges_json
            FROM tenants_room_allocations a
            INNER JOIN tenants_rooms rm ON rm.id = a.room_id AND rm.subscriber_id = a.subscriber_id
            LEFT JOIN tenants_rent_agreements ag ON ag.allocation_id = a.id
            WHERE a.id = ? AND a.subscriber_id = ? AND a.deleted_at IS NULL
            ORDER BY ag.id DESC
            LIMIT 1
        ");
        $stA->execute([$allocationId, $subscriberId]);
        $alloc = $stA->fetch(PDO::FETCH_ASSOC);
        if (!$alloc) {
            throw new RuntimeException('Room allocation record not found for this subscriber.');
        }

        $renterId = (int)$alloc['renter_id'];
        $targetIndex = ($year * 12) + $month;
        $moveInTs = strtotime((string)($alloc['move_in_date'] ?? ''));
        if (!$moveInTs || $targetIndex < ((int)date('Y', $moveInTs) * 12 + (int)date('n', $moveInTs))) {
            throw new InvalidArgumentException('The selected billing period is before this room allocation began.');
        }
        $moveOutValue = trim((string)($alloc['move_out_date'] ?? ''));
        if ($moveOutValue !== '' && $moveOutValue !== '0000-00-00') {
            $moveOutTs = strtotime($moveOutValue);
            if ($moveOutTs && $targetIndex > ((int)date('Y', $moveOutTs) * 12 + (int)date('n', $moveOutTs))) {
                throw new InvalidArgumentException('The selected billing period is after this room allocation ended.');
            }
        }
        $dueDay = max(1, min(28, (int)($alloc['rent_due_day'] ?? $settings['rent_due_day'] ?? 5)));
        $settlementUntil = trim((string)($alloc['settlement_until_date'] ?? ''));
        if ($settlementUntil !== '' && $settlementUntil !== '0000-00-00' && $settlementUntil >= sprintf('%04d-%02d-%02d', $year, $month, (int)date('t', strtotime(sprintf('%04d-%02d-01', $year, $month))))) {
            // The agreed paid-through date covers this entire billing month. Do not create a rent invoice.
            $stCovered = $pdo->prepare("SELECT id, deleted_at FROM tenants_rent_history WHERE subscriber_id=? AND allocation_id=? AND billing_year=? AND billing_month=? LIMIT 1");
            $stCovered->execute([$subscriberId,$allocationId,$year,$month]); $coveredRow=$stCovered->fetch(PDO::FETCH_ASSOC);
            if ($coveredRow && empty($coveredRow['deleted_at'])) return $coveredRow;
            if ($coveredRow && !empty($coveredRow['deleted_at'])) throw new RuntimeException('This covered billing period has an archived invoice requiring review.');
            return ['id'=>0,'allocation_id'=>$allocationId,'billing_year'=>$year,'billing_month'=>$month,'period_label'=>tm_period_label($year,$month),'base_rent'=>0,'total_payable'=>0,'remaining_balance'=>0,'status'=>'settled','settlement_covered'=>1];
        }
        $dueDate = sprintf('%04d-%02d-%02d', $year, $month, $dueDay);
        $baseRent = (float)($alloc['monthly_rent'] ?? $alloc['room_monthly_rent'] ?? 0.0);
        if ($baseRent <= 0 && (float)($alloc['room_monthly_rent'] ?? 0) > 0) {
            $baseRent = (float)$alloc['room_monthly_rent'];
        }

        // Calculate a single billable-day window. If move-in and paid-through dates
        // both fall in this month, use the later boundary once (never double-prorate).
        $oddDaySettlement = !empty($settings['settle_odd_days_first']) || !empty($settings['prorate_partial_month']);
        $daysInMonth = (int)date('t', strtotime(sprintf('%04d-%02d-01',$year,$month)));
        $firstBillableDay = 1;
        if ($oddDaySettlement && !empty($alloc['move_in_date'])) {
            $mvTs = strtotime((string)$alloc['move_in_date']);
            if ($mvTs && (int)date('Y',$mvTs)===$year && (int)date('n',$mvTs)===$month) {
                $firstBillableDay=max($firstBillableDay,(int)date('j',$mvTs)+1);
            }
        }
        if ($settlementUntil !== '' && $settlementUntil !== '0000-00-00' && substr($settlementUntil,0,7)===sprintf('%04d-%02d',$year,$month)) {
            $settledDay=(int)date('j',strtotime($settlementUntil));
            $firstBillableDay=max($firstBillableDay,$settledDay+1);
            if ($dueDate <= $settlementUntil) $dueDate=date('Y-m-d',strtotime($settlementUntil.' +1 day'));
        }
        if ($firstBillableDay>1) {
            $billableDays=max(0,$daysInMonth-$firstBillableDay+1);
            $baseRent=round(($baseRent/max(1,$daysInMonth))*$billableDays,2);
        }

        // Check existing ledger row
        $stEx = $pdo->prepare("
            SELECT * FROM tenants_rent_history
            WHERE subscriber_id = ? AND allocation_id = ? AND billing_year = ? AND billing_month = ?
            LIMIT 1
        ");
        $stEx->execute([$subscriberId, $allocationId, $year, $month]);
        $existing = $stEx->fetch(PDO::FETCH_ASSOC);
        if ($existing && !empty($existing['deleted_at'])) {
            throw new RuntimeException('This billing period has an archived invoice. Restore or review that invoice before generating or settling rent; no replacement invoice was created.');
        }
        if ($existing && ((float)$existing['amount_paid'] > 0.009 || (float)$existing['advance_applied'] > 0.009)) {
            // Never retroactively alter the rent principal of an invoice with posted money.
            $baseRent = (float)$existing['base_rent'];
        }

        if (!$existing) {
            $invNum = ($settings['invoice_prefix'] ?: 'TM-INV-') . sprintf('%04d%02d-%d-%d', $year, $month, $renterId, $allocationId);
            $pdo->prepare("
                INSERT INTO tenants_rent_history (
                    subscriber_id, renter_id, allocation_id, agreement_id, property_id, room_id,
                    invoice_number, billing_year, billing_month, period_label, due_date,
                    base_rent, electricity_charge, additional_charges_total, late_fee, discount_amount,
                    total_payable, amount_paid, advance_applied, remaining_balance, status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, 0, 0, ?, 0, 0, ?, 'pending')
            ")->execute([
                $subscriberId, $renterId, $allocationId, $alloc['agr_id'] ?: null,
                (int)$alloc['property_id'], (int)$alloc['room_id'],
                $invNum, $year, $month, tm_period_label($year, $month), $dueDate,
                $baseRent, $baseRent, $baseRent
            ]);
            $rhId = (int)$pdo->lastInsertId();

            // Populate recurring agreement charges into tenants_additional_charges once when invoice is created
            $recCharges = json_decode((string)($alloc['recurring_charges_json'] ?? '[]'), true);
            if (is_array($recCharges) && !empty($recCharges)) {
                $insAc = $pdo->prepare("
                    INSERT INTO tenants_additional_charges (
                        subscriber_id, charge_type_id, property_id, room_id, renter_id, allocation_id,
                        rent_history_id, billing_year, billing_month, charge_name, entry_kind, amount, notes, created_by
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'charge', ?, 'Recurring agreement charge', ?)
                ");
                foreach ($recCharges as $rc) {
                    $cName = trim((string)($rc['name'] ?? ''));
                    $cAmt  = round((float)($rc['amount'] ?? 0), 2);
                    if ($cName !== '' && $cAmt > 0) {
                        $insAc->execute([
                            $subscriberId, !empty($rc['type_id']) ? (int)$rc['type_id'] : null,
                            (int)$alloc['property_id'], (int)$alloc['room_id'], $renterId, $allocationId,
                            $rhId, $year, $month, $cName, $cAmt, tm_current_user_id()
                        ]);
                    }
                }
            }

            $stEx->execute([$subscriberId, $allocationId, $year, $month]);
            $existing = $stEx->fetch(PDO::FETCH_ASSOC);
        }

        $rhId = (int)$existing['id'];

        // Evaluate active rule-based charges & exclusions for this allocation/period
        tm_apply_charge_rules_for_invoice($pdo, $subscriberId, $alloc, $existing, $year, $month);

        // Sum applicable charges and discounts linked to this invoice OR scoped to this room/renter for that period without an invoice yet
        $pdo->prepare("
            UPDATE tenants_additional_charges
            SET rent_history_id = ?
            WHERE subscriber_id = ? AND billing_year = ? AND billing_month = ?
              AND rent_history_id IS NULL
              AND (renter_id = ? OR room_id = ?) AND deleted_at IS NULL
        ")->execute([$rhId, $subscriberId, $year, $month, $renterId, (int)$alloc['room_id']]);

        $stSums = $pdo->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN entry_kind = 'charge' THEN amount ELSE 0 END), 0) AS charges_sum,
                COALESCE(SUM(CASE WHEN entry_kind = 'discount' THEN amount ELSE 0 END), 0) AS discounts_sum
            FROM tenants_additional_charges
            WHERE subscriber_id = ? AND rent_history_id = ? AND deleted_at IS NULL
        ");
        $stSums->execute([$subscriberId, $rhId]);
        $sums = $stSums->fetch(PDO::FETCH_ASSOC) ?: ['charges_sum' => 0, 'discounts_sum' => 0];
        $addTotal = round((float)$sums['charges_sum'], 2);
        $discTotal = round((float)$sums['discounts_sum'], 2);

        // Sum non-superseded electricity readings if override not passed
        $elecCharge = $overrideElectricity;
        if ($elecCharge === null) {
            $stEl = $pdo->prepare("
                SELECT COALESCE(SUM(charge_amount), 0)
                FROM tenants_electricity_readings
                WHERE subscriber_id = ? AND is_superseded = 0 AND deleted_at IS NULL
                  AND (rent_history_id = ? OR (room_id = ? AND billing_year = ? AND billing_month = ? AND renter_id = ?))
            ");
            $stEl->execute([$subscriberId, $rhId, (int)$alloc['room_id'], $year, $month, $renterId]);
            $elecCharge = round((float)$stEl->fetchColumn(), 2);
        } else {
            $elecCharge = round($elecCharge, 2);
        }

        // Compute late fee if unpaid after grace period (unless already settled)
        $lateFee = (float)$existing['late_fee'];
        $paidTotal = round((float)$existing['amount_paid'] + (float)$existing['advance_applied'], 2);
        $graceTs = strtotime($dueDate . ' +' . max(0, (int)$settings['grace_period_days']) . ' days');
        if ($paidTotal <= 0.009 && (float)$settings['late_fee_value'] > 0 && time() > $graceTs && $lateFee <= 0) {
            $lateFee = ($settings['late_fee_type'] === 'percent')
                ? round($baseRent * ((float)$settings['late_fee_value'] / 100.0), 2)
                : round((float)$settings['late_fee_value'], 2);
        }

        $totalPayable = max(0.0, round($baseRent + $elecCharge + $addTotal + $lateFee - $discTotal, 2));
        $usedAdvOnly = ((float)$existing['advance_applied'] > 0 && (float)$existing['amount_paid'] <= 0.009);
        [$status, $remaining] = tm_derive_invoice_status($totalPayable, $paidTotal, $dueDate, $usedAdvOnly);

        $pdo->prepare("
            UPDATE tenants_rent_history
            SET base_rent = ?, electricity_charge = ?, additional_charges_total = ?, late_fee = ?,
                discount_amount = ?, total_payable = ?, remaining_balance = ?, status = ?
            WHERE id = ? AND subscriber_id = ? AND deleted_at IS NULL
        ")->execute([
            $baseRent, $elecCharge, $addTotal, $lateFee,
            $discTotal, $totalPayable, $remaining, $status,
            $rhId, $subscriberId
        ]);

        $stEx->execute([$subscriberId, $allocationId, $year, $month]);
        return $stEx->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Get latest valid (non-superseded) electricity reading for a room (falls back to agreement initial reading).
     */
    function tm_get_previous_meter_reading(PDO $pdo, int $subscriberId, int $roomId, ?int $allocationId = null): float
    {
        $st = $pdo->prepare("
            SELECT current_reading
            FROM tenants_electricity_readings
            WHERE subscriber_id = ? AND room_id = ? AND is_superseded = 0
            ORDER BY reading_date DESC, id DESC
            LIMIT 1
        ");
        $st->execute([$subscriberId, $roomId]);
        $val = $st->fetchColumn();
        if ($val !== false) {
            return (float)$val;
        }

        if ($allocationId) {
            $stA = $pdo->prepare("
                SELECT initial_meter_reading
                FROM tenants_rent_agreements
                WHERE subscriber_id = ? AND allocation_id = ? AND is_active = 1
                ORDER BY id DESC LIMIT 1
            ");
            $stA->execute([$subscriberId, $allocationId]);
            $initVal = $stA->fetchColumn();
            if ($initVal !== false) {
                return (float)$initVal;
            }
        }
        return 0.0;
    }

    /**
     * Record electricity meter reading with immutable audit correction support.
     */
    function tm_record_electricity_reading(PDO $pdo, int $subscriberId, array $input): array
    {
        $settings = tm_get_settings($pdo, $subscriberId);
        $roomId = (int)($input['room_id'] ?? 0);
        if ($roomId <= 0) {
            throw new InvalidArgumentException('Valid room ID is required for meter reading.');
        }

        $stRm = $pdo->prepare("SELECT id, property_id FROM tenants_rooms WHERE id = ? AND subscriber_id = ?");
        $stRm->execute([$roomId, $subscriberId]);
        $room = $stRm->fetch(PDO::FETCH_ASSOC);
        if (!$room) {
            throw new RuntimeException('Room not found for subscriber.');
        }

        $year  = (int)($input['billing_year'] ?? date('Y'));
        $month = (int)($input['billing_month'] ?? date('n'));
        $readingDate = !empty($input['reading_date']) ? (string)$input['reading_date'] : date('Y-m-d');
        $allocationId = !empty($input['allocation_id']) ? (int)$input['allocation_id'] : null;
        $renterId     = !empty($input['renter_id']) ? (int)$input['renter_id'] : null;
        $rentHistoryId = !empty($input['rent_history_id']) ? (int)$input['rent_history_id'] : null;
        $isReset      = !empty($input['is_meter_reset']);
        $isCorrection = !empty($input['is_correction']);
        $correctsId   = !empty($input['corrects_reading_id']) ? (int)$input['corrects_reading_id'] : null;
        $corrReason   = trim((string)($input['correction_reason'] ?? ''));

        $unitRate = isset($input['unit_rate']) && $input['unit_rate'] !== ''
            ? (float)$input['unit_rate']
            : (float)$settings['electricity_unit_rate'];

        $prevReading = isset($input['previous_reading']) && $input['previous_reading'] !== ''
            ? (float)$input['previous_reading']
            : tm_get_previous_meter_reading($pdo, $subscriberId, $roomId, $allocationId);

        $currReading = (float)($input['current_reading'] ?? 0);

        if ($isCorrection && $correctsId) {
            if ($corrReason === '') {
                throw new InvalidArgumentException('Correction reason is required when correcting an electricity reading.');
            }
            $stOld = $pdo->prepare("SELECT * FROM tenants_electricity_readings WHERE id = ? AND subscriber_id = ?");
            $stOld->execute([$correctsId, $subscriberId]);
            $oldRow = $stOld->fetch(PDO::FETCH_ASSOC);
            if (!$oldRow) {
                throw new RuntimeException('Original reading to correct not found.');
            }
            $pdo->prepare("UPDATE tenants_electricity_readings SET is_superseded = 1 WHERE id = ? AND subscriber_id = ?")
                ->execute([$correctsId, $subscriberId]);
            if ($prevReading == 0 && !isset($input['previous_reading'])) {
                $prevReading = (float)$oldRow['previous_reading'];
            }
            $rentHistoryId = $rentHistoryId ?: ($oldRow['rent_history_id'] ? (int)$oldRow['rent_history_id'] : null);
            $allocationId  = $allocationId ?: ($oldRow['allocation_id'] ? (int)$oldRow['allocation_id'] : null);
            $renterId      = $renterId ?: ($oldRow['renter_id'] ? (int)$oldRow['renter_id'] : null);
            $year          = (int)$oldRow['billing_year'];
            $month         = (int)$oldRow['billing_month'];
        }

        $calc = tm_compute_electricity_charge(
            $prevReading,
            $currReading,
            $unitRate,
            (int)$settings['electricity_precision'],
            (string)$settings['electricity_rounding'],
            $isReset,
            $isCorrection
        );

        $pdo->prepare("
            INSERT INTO tenants_electricity_readings (
                subscriber_id, property_id, room_id, renter_id, allocation_id, rent_history_id,
                billing_year, billing_month, previous_reading, current_reading, units_consumed,
                unit_rate, charge_amount, reading_date, is_meter_reset, is_correction,
                corrects_reading_id, correction_reason, is_superseded, recorded_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)
        ")->execute([
            $subscriberId, (int)$room['property_id'], $roomId, $renterId, $allocationId, $rentHistoryId,
            $year, $month, $calc['previous_reading'], $calc['current_reading'], $calc['units_consumed'],
            $calc['unit_rate'], $calc['charge_amount'], $readingDate, $isReset ? 1 : 0, $isCorrection ? 1 : 0,
            $correctsId, $corrReason, tm_current_user_id()
        ]);
        $newReadingId = (int)$pdo->lastInsertId();

        if ($allocationId) {
            tm_sync_renter_ledger_for_period($pdo, $subscriberId, $allocationId, $year, $month);
        }

        tm_audit_log($pdo, $subscriberId, $isCorrection ? 'correct_electricity_reading' : 'record_electricity_reading', 'electricity_reading', $newReadingId, $calc);

        return array_merge($calc, ['id' => $newReadingId]);
    }

    /**
     * Settle Rent Atomically with Transaction, Idempotency Protection, FIFO or Manual Allocation,
     * Optional Electricity Reading + Additional Charges, Advance Credit Handling & Receipt Generation.
     */
    function tm_settle_payment(PDO $pdo, int $subscriberId, array $input): array
    {
        $renterId      = (int)($input['renter_id'] ?? 0);
        $allocationId  = (int)($input['allocation_id'] ?? 0);
        $year          = (int)($input['billing_year'] ?? date('Y'));
        $month         = (int)($input['billing_month'] ?? date('n'));
        $amountRecv    = round(max(0.0, (float)($input['amount_received'] ?? 0)), 2);
        $useAdvance    = !empty($input['use_advance']);
        $rawMethod     = (string)($input['payment_method'] ?? 'cash');
        $method        = in_array($rawMethod, ['cash', 'upi', 'bank_transfer', 'other', 'advance_adjustment'], true)
            ? $rawMethod : 'cash';
        $txRef         = trim((string)($input['transaction_reference'] ?? ''));
        $notes         = trim((string)($input['notes'] ?? ''));
        // Rent receipts always clear the oldest outstanding billing month first.
        // Manual targeting is intentionally disabled to protect the monthly rent cycle.
        $strategy      = 'fifo';
        $manualSplits  = [];
        $idemKey       = trim((string)($input['idempotency_key'] ?? ''));
        if ($idemKey === '') {
            $idemKey = 'pay_' . bin2hex(random_bytes(16));
        }

        if ($renterId <= 0 || $allocationId <= 0) {
            throw new InvalidArgumentException('Renter and room allocation are required.');
        }
        if (!is_finite((float)($input['amount_received'] ?? 0)) || $amountRecv < 0 || $amountRecv > 999999999.99) {
            throw new InvalidArgumentException('Enter a valid payment amount.');
        }
        if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            throw new InvalidArgumentException('A valid billing month and year are required.');
        }

        $settings = tm_get_settings($pdo, $subscriberId);
        tm_require_transaction_pin($pdo, $subscriberId, (string)($input['transaction_pin'] ?? ''), (string)($input['transaction_username'] ?? ''));

        $startedTx = !$pdo->inTransaction();
        if ($startedTx) {
            $pdo->beginTransaction();
        }

        try {
            // 1. Prevent duplicate payment from repeated clicks
            $stDup = $pdo->prepare("
                SELECT p.*, r.receipt_number
                FROM tenants_rent_payments p
                LEFT JOIN tenants_payment_receipts r ON r.payment_id = p.id
                WHERE p.subscriber_id = ? AND p.idempotency_key = ?
                LIMIT 1
            ");
            $stDup->execute([$subscriberId, $idemKey]);
            if ($dup = $stDup->fetch(PDO::FETCH_ASSOC)) {
                if ($startedTx) $pdo->commit();
                return [
                    'duplicate'      => true,
                    'payment_id'     => (int)$dup['id'],
                    'receipt_number' => (string)($dup['receipt_number'] ?? ''),
                    'message'        => 'Payment already recorded (duplicate submission safely prevented).',
                ];
            }

            // 2. Lock renter row
            $stR = $pdo->prepare("
                SELECT * FROM tenants_renters
                WHERE id = ? AND subscriber_id = ?
                FOR UPDATE
            ");
            $stR->execute([$renterId, $subscriberId]);
            $renter = $stR->fetch(PDO::FETCH_ASSOC);
            if (!$renter) {
                throw new RuntimeException('Renter not found for this subscriber.');
            }

            // 3. Lock allocation + verify ownership
            $stAl = $pdo->prepare("
                SELECT a.*, p.name AS property_name, f.floor_name, rm.room_number
                FROM tenants_room_allocations a
                INNER JOIN tenants_properties p ON p.id = a.property_id
                INNER JOIN tenants_floors f ON f.id = a.floor_id
                INNER JOIN tenants_rooms rm ON rm.id = a.room_id
                WHERE a.id = ? AND a.renter_id = ? AND a.subscriber_id = ? AND a.deleted_at IS NULL
                FOR UPDATE
            ");
            $stAl->execute([$allocationId, $renterId, $subscriberId]);
            $alloc = $stAl->fetch(PDO::FETCH_ASSOC);
            if (!$alloc) {
                throw new RuntimeException('Allocation mismatch for renter.');
            }

            // 4. Backfill every missing month first, then ensure the selected period exists.
            // This guarantees FIFO cannot skip a previous month simply because it was
            // never opened in the monthly ledger screen.
            tm_ensure_renter_ledger_through_period($pdo, $subscriberId, $renterId, $year, $month);
            $targetLedger = tm_sync_renter_ledger_for_period($pdo, $subscriberId, $allocationId, $year, $month);
            $targetRhId = (int)$targetLedger['id'];

            // 5. Optional custom charges / discounts added right during settlement
            if (!empty($input['extra_charges']) && is_array($input['extra_charges'])) {
                $insEc = $pdo->prepare("
                    INSERT INTO tenants_additional_charges (
                        subscriber_id, charge_type_id, property_id, room_id, renter_id, allocation_id,
                        rent_history_id, billing_year, billing_month, charge_name, entry_kind, amount, notes, created_by
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                foreach ($input['extra_charges'] as $ec) {
                    $ecName = trim((string)($ec['name'] ?? ''));
                    $ecKind = (($ec['entry_kind'] ?? 'charge') === 'discount') ? 'discount' : 'charge';
                    $ecAmt  = round(max(0.0, (float)($ec['amount'] ?? 0)), 2);
                    if ($ecName !== '' && $ecAmt > 0) {
                        $insEc->execute([
                            $subscriberId, !empty($ec['charge_type_id']) ? (int)$ec['charge_type_id'] : null,
                            (int)$alloc['property_id'], (int)$alloc['room_id'], $renterId, $allocationId,
                            $targetRhId, $year, $month, $ecName, $ecKind, $ecAmt,
                            trim((string)($ec['notes'] ?? 'Added at settlement')), tm_current_user_id()
                        ]);
                    }
                }
            }

            // 6. Optional electricity meter reading right during settlement
            if (isset($input['current_meter_reading']) && $input['current_meter_reading'] !== '' && $input['current_meter_reading'] !== null) {
                $currMeter = (float)$input['current_meter_reading'];
                $prevMeter = (isset($input['previous_meter_reading']) && $input['previous_meter_reading'] !== '')
                    ? (float)$input['previous_meter_reading']
                    : tm_get_previous_meter_reading($pdo, $subscriberId, (int)$alloc['room_id'], $allocationId);

                tm_record_electricity_reading($pdo, $subscriberId, [
                    'room_id'          => (int)$alloc['room_id'],
                    'renter_id'        => $renterId,
                    'allocation_id'    => $allocationId,
                    'rent_history_id'  => $targetRhId,
                    'billing_year'     => $year,
                    'billing_month'    => $month,
                    'previous_reading' => $prevMeter,
                    'current_reading'  => $currMeter,
                    'unit_rate'        => $input['electricity_unit_rate'] ?? $settings['electricity_unit_rate'],
                    'is_meter_reset'   => !empty($input['is_meter_reset']),
                    'reading_date'     => date('Y-m-d'),
                ]);
            } else {
                tm_sync_renter_ledger_for_period($pdo, $subscriberId, $allocationId, $year, $month);
            }

            // 7. Compute advance availability & validate payment sum
            $availAdvance = round((float)$renter['advance_balance'], 2);
            $advanceToConsume = 0.0;

            // Lock all unpaid invoices for this renter in chronological FIFO order (oldest unpaid first!)
            $stOpen = $pdo->prepare("
                SELECT * FROM tenants_rent_history
                WHERE subscriber_id = ? AND renter_id = ? AND deleted_at IS NULL AND remaining_balance > 0.009
                ORDER BY billing_year ASC, billing_month ASC, id ASC
                FOR UPDATE
            ");
            $stOpen->execute([$subscriberId, $renterId]);
            $openInvoices = $stOpen->fetchAll(PDO::FETCH_ASSOC);

            $totalOpenDue = 0.0;
            foreach ($openInvoices as $inv) {
                $totalOpenDue += (float)$inv['remaining_balance'];
            }
            $totalOpenDue = round($totalOpenDue, 2);

            if ($useAdvance && $availAdvance > 0 && $totalOpenDue > 0) {
                $advanceToConsume = min($availAdvance, $totalOpenDue);
            }
            $totalPool = round($amountRecv + $advanceToConsume, 2);
            if ($totalPool <= 0.009) {
                throw new InvalidArgumentException('Enter an amount received or apply available advance balance.');
            }

            // If paying purely via advance adjustment
            if ($amountRecv <= 0 && $advanceToConsume > 0) {
                $method = 'advance_adjustment';
            }

            // Create payment header first
            $pdo->prepare("
                INSERT INTO tenants_rent_payments (
                    subscriber_id, renter_id, allocation_id, idempotency_key, payment_date,
                    amount_received, advance_used, excess_to_advance, payment_method,
                    transaction_reference, allocation_strategy, notes, received_by
                ) VALUES (?, ?, ?, ?, NOW(), ?, ?, 0, ?, ?, ?, ?, ?)
            ")->execute([
                $subscriberId, $renterId, $allocationId, $idemKey,
                $amountRecv, $advanceToConsume, $method, $txRef, $strategy, $notes, tm_current_user_id()
            ]);
            $paymentId = (int)$pdo->lastInsertId();

            // 8. Allocate funds across invoices (FIFO or Manual override)
            $remainingCashPool = $amountRecv;
            $remainingAdvPool  = $advanceToConsume;
            $allocatedSummary  = [];

            $allocInsert = $pdo->prepare("
                INSERT INTO tenants_rent_payment_allocations (subscriber_id, payment_id, rent_history_id, allocation_type, allocated_amount, notes)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $invUpdate = $pdo->prepare("
                UPDATE tenants_rent_history
                SET amount_paid = ?, advance_applied = ?, remaining_balance = ?, status = ?
                WHERE id = ? AND subscriber_id = ?
            ");

            // Build ordered candidate list: manual specified IDs first, then remaining FIFO
            $orderedInvoices = $openInvoices;
            if ($strategy === 'manual' && !empty($manualSplits)) {
                $byId = [];
                foreach ($openInvoices as $inv) {
                    $byId[(int)$inv['id']] = $inv;
                }
                $priorityList = [];
                foreach ($manualSplits as $rhIdKey => $amtReq) {
                    $rhInt = (int)$rhIdKey;
                    if (isset($byId[$rhInt])) {
                        $byId[$rhInt]['_manual_cap'] = round(max(0.0, (float)$amtReq), 2);
                        $priorityList[] = $byId[$rhInt];
                        unset($byId[$rhInt]);
                    }
                }
                // Any leftover pool beyond manual amounts cascades FIFO across remaining open invoices
                foreach ($byId as $leftInv) {
                    $priorityList[] = $leftInv;
                }
                $orderedInvoices = $priorityList;
            }

            foreach ($orderedInvoices as $inv) {
                $poolLeft = round($remainingCashPool + $remainingAdvPool, 2);
                if ($poolLeft <= 0.009) {
                    break;
                }

                $invId  = (int)$inv['id'];
                $invDue = round((float)$inv['remaining_balance'], 2);
                $cap    = isset($inv['_manual_cap']) ? min($invDue, (float)$inv['_manual_cap']) : $invDue;
                $apply  = min($cap, $poolLeft);
                if ($apply <= 0.009) {
                    continue;
                }

                // Consume advance pool first if user opted in, then fresh cash
                $advAppliedHere = min($remainingAdvPool, $apply);
                $cashAppliedHere = round($apply - $advAppliedHere, 2);
                $remainingAdvPool = round($remainingAdvPool - $advAppliedHere, 2);
                $remainingCashPool = round($remainingCashPool - $cashAppliedHere, 2);

                if ($cashAppliedHere > 0) {
                    $allocInsert->execute([$subscriberId, $paymentId, $invId, 'invoice', $cashAppliedHere, 'Allocated to ' . $inv['period_label']]);
                }
                if ($advAppliedHere > 0) {
                    $allocInsert->execute([$subscriberId, $paymentId, $invId, 'advance_used', $advAppliedHere, 'Advance credit applied to ' . $inv['period_label']]);
                }

                $newPaidAmt = round((float)$inv['amount_paid'] + $cashAppliedHere, 2);
                $newAdvAmt  = round((float)$inv['advance_applied'] + $advAppliedHere, 2);
                [$newStatus, $newRem] = tm_derive_invoice_status(
                    (float)$inv['total_payable'],
                    $newPaidAmt + $newAdvAmt,
                    (string)$inv['due_date'],
                    ($newAdvAmt > 0 && $newPaidAmt <= 0.009)
                );

                $invUpdate->execute([$newPaidAmt, $newAdvAmt, $newRem, $newStatus, $invId, $subscriberId]);

                $allocatedSummary[] = [
                    'rent_history_id' => $invId,
                    'period_label'    => $inv['period_label'],
                    'invoice_number'  => $inv['invoice_number'],
                    'cash_applied'    => $cashAppliedHere,
                    'advance_applied' => $advAppliedHere,
                    'new_status'      => $newStatus,
                    'remaining_after' => $newRem,
                ];
            }

            // 9. Any unallocated excess cash after ALL open dues are cleared becomes Advance Credit!
            $excessAdvance = round(max(0.0, $remainingCashPool), 2);
            // If user had opted to use advance, actual consumed advance is $advanceToConsume - $remainingAdvPool
            $actualAdvanceConsumed = round($advanceToConsume - $remainingAdvPool, 2);
            $newAdvanceBalance = round($availAdvance - $actualAdvanceConsumed + $excessAdvance, 2);

            if ($excessAdvance > 0.009) {
                $allocInsert->execute([
                    $subscriberId, $paymentId, null, 'advance_credit', $excessAdvance,
                    'Excess payment stored as advance credit'
                ]);
            }

            $pdo->prepare("UPDATE tenants_rent_payments SET advance_used = ?, excess_to_advance = ? WHERE id = ? AND subscriber_id = ?")
                ->execute([$actualAdvanceConsumed, $excessAdvance, $paymentId, $subscriberId]);

            $pdo->prepare("UPDATE tenants_renters SET advance_balance = ? WHERE id = ? AND subscriber_id = ?")
                ->execute([$newAdvanceBalance, $renterId, $subscriberId]);

            // 10. Generate immutable Payment Receipt Snapshot
            $rcptNum = ($settings['receipt_prefix'] ?: 'TM-RCPT-') . date('Ymd') . '-' . str_pad((string)$paymentId, 5, '0', STR_PAD_LEFT);
            $snapshot = [
                'receipt_number'   => $rcptNum,
                'issued_at'        => date('Y-m-d H:i:s'),
                'business'         => [
                    'name'    => $settings['business_name'],
                    'address' => $settings['business_address'],
                    'phone'   => $settings['business_phone'],
                    'email'   => $settings['business_email'],
                    'currency'=> $settings['currency_symbol'],
                ],
                'renter'           => [
                    'id'     => $renterId,
                    'name'   => $renter['full_name'],
                    'mobile' => $renter['mobile_number'],
                    'email'  => $renter['email'],
                ],
                'unit'             => [
                    'property' => $alloc['property_name'],
                    'floor'    => $alloc['floor_name'],
                    'room'     => $alloc['room_number'],
                ],
                'payment'          => [
                    'payment_id'      => $paymentId,
                    'amount_received' => $amountRecv,
                    'advance_used'    => $actualAdvanceConsumed,
                    'excess_advance'  => $excessAdvance,
                    'new_advance_bal' => $newAdvanceBalance,
                    'method'          => $method,
                    'reference'       => $txRef,
                    'strategy'        => $strategy,
                    'notes'           => $notes,
                ],
                'allocations'      => $allocatedSummary,
            ];

            $pdo->prepare("
                INSERT INTO tenants_payment_receipts (subscriber_id, payment_id, renter_id, receipt_number, receipt_snapshot_json)
                VALUES (?, ?, ?, ?, ?)
            ")->execute([$subscriberId, $paymentId, $renterId, $rcptNum, json_encode($snapshot, JSON_UNESCAPED_UNICODE)]);

            tm_audit_log($pdo, $subscriberId, 'settle_rent_payment', 'payment', $paymentId, [
                'renter_id'       => $renterId,
                'amount_received' => $amountRecv + $actualAdvanceConsumed,
                'advance_used'    => $actualAdvanceConsumed,
                'excess_advance'  => $excessAdvance,
                'receipt_number'  => $rcptNum,
                'previous_values' => ['advance_balance'=>$availAdvance],
                'updated_values'  => ['advance_balance'=>$newAdvanceBalance,'payment_id'=>$paymentId,'receipt_number'=>$rcptNum,'allocations'=>$allocatedSummary],
                'notes' => $notes,
            ]);

            if ($startedTx) {
                $pdo->commit();
            }

            return [
                'duplicate'           => false,
                'payment_id'          => $paymentId,
                'receipt_number'      => $rcptNum,
                'receipt'             => $snapshot,
                'new_advance_balance' => $newAdvanceBalance,
            ];
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
