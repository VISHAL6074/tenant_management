<?php
/**
 * admin/tenant_management/includes/allocation_helpers.php
 * Atomic Room Allocation, Room Transfer & Agreement Creation Helpers.
 * Guarantees at most ONE active allocation per room using row locks + active_room_lock UNIQUE constraint.
 */

if (!defined('TM_ALLOC_HELPER_LOADED')) {
    define('TM_ALLOC_HELPER_LOADED', true);

    require_once __DIR__ . '/security.php';
    require_once __DIR__ . '/finance_engine.php';

    function tm_record_opening_advance_credit(PDO $pdo, int $subscriberId, int $renterId, ?int $allocationId, float $amount, string $note='Opening advance'): void
    {
        $amount=round($amount,2);if($amount<=0.009)return;
        $st=$pdo->prepare("SELECT full_name,mobile_number,email,advance_balance FROM tenants_renters WHERE id=? AND subscriber_id=? FOR UPDATE");$st->execute([$renterId,$subscriberId]);$r=$st->fetch(PDO::FETCH_ASSOC);if(!$r)throw new RuntimeException('Renter not found while recording opening advance.');
        $new=round((float)$r['advance_balance']+$amount,2);$pdo->prepare("UPDATE tenants_renters SET advance_balance=? WHERE id=? AND subscriber_id=?")->execute([$new,$renterId,$subscriberId]);
        $key='opening_adv_'.$renterId.'_'.bin2hex(random_bytes(8));
        $pdo->prepare("INSERT INTO tenants_rent_payments (subscriber_id,renter_id,allocation_id,idempotency_key,payment_date,amount_received,advance_used,excess_to_advance,payment_method,transaction_reference,allocation_strategy,notes,received_by) VALUES (?,?,?,?,NOW(),?,0,?,'other','OPENING-ADVANCE','fifo',?,?)")->execute([$subscriberId,$renterId,$allocationId,$key,$amount,$amount,$note,tm_current_user_id()]);
        $paymentId=(int)$pdo->lastInsertId();$pdo->prepare("INSERT INTO tenants_rent_payment_allocations (subscriber_id,payment_id,rent_history_id,allocation_type,allocated_amount,notes) VALUES (?,?,NULL,'advance_credit',?,?)")->execute([$subscriberId,$paymentId,$amount,$note]);
        $settings=tm_get_settings($pdo,$subscriberId);$unit=['property'=>'','floor'=>'','room'=>''];
        if($allocationId){$u=$pdo->prepare("SELECT p.name property_name,f.floor_name,rm.room_number FROM tenants_room_allocations al JOIN tenants_properties p ON p.id=al.property_id JOIN tenants_floors f ON f.id=al.floor_id JOIN tenants_rooms rm ON rm.id=al.room_id WHERE al.id=? AND al.subscriber_id=?");$u->execute([$allocationId,$subscriberId]);$ur=$u->fetch(PDO::FETCH_ASSOC)?:[];$unit=['property'=>$ur['property_name']??'','floor'=>$ur['floor_name']??'','room'=>$ur['room_number']??''];}
        $rcptNum=($settings['receipt_prefix']?:'TM-RCPT-').date('Ymd').'-'.str_pad((string)$paymentId,5,'0',STR_PAD_LEFT);
        $snapshot=['receipt_number'=>$rcptNum,'issued_at'=>date('Y-m-d H:i:s'),'business'=>['name'=>$settings['business_name']??'','address'=>$settings['business_address']??'','phone'=>$settings['business_phone']??'','email'=>$settings['business_email']??'','currency'=>$settings['currency_symbol']??'₹'],'renter'=>['id'=>$renterId,'name'=>$r['full_name'],'mobile'=>$r['mobile_number']??'','email'=>$r['email']??''],'unit'=>$unit,'payment'=>['payment_id'=>$paymentId,'amount_received'=>$amount,'advance_used'=>0,'excess_advance'=>$amount,'new_advance_bal'=>$new,'method'=>'other','reference'=>'OPENING-ADVANCE','strategy'=>'fifo','notes'=>$note],'allocations'=>[]];
        $pdo->prepare("INSERT INTO tenants_payment_receipts (subscriber_id,payment_id,renter_id,receipt_number,receipt_snapshot_json) VALUES (?,?,?,?,?)")->execute([$subscriberId,$paymentId,$renterId,$rcptNum,json_encode($snapshot,JSON_UNESCAPED_UNICODE)]);
        tm_financial_audit($pdo,$subscriberId,$renterId,(string)$r['full_name'],'opening_advance_credit',$amount,'completed',['advance_balance'=>(float)$r['advance_balance']],['advance_balance'=>$new,'payment_id'=>$paymentId,'receipt_number'=>$rcptNum],$note);
    }

    function tm_assign_room_to_renter(PDO $pdo, int $subscriberId, array $input): array
    {
        $renterId = (int)($input['renter_id'] ?? 0);
        $roomId   = (int)($input['room_id'] ?? 0);
        $moveIn   = !empty($input['move_in_date']) ? (string)$input['move_in_date'] : date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$moveIn) || !checkdate((int)substr($moveIn,5,2),(int)substr($moveIn,8,2),(int)substr($moveIn,0,4))) throw new InvalidArgumentException('Move-in date must be a valid YYYY-MM-DD date.');
        $settlementUntil = trim((string)($input['settlement_until_date'] ?? ''));
        if ($settlementUntil !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$settlementUntil) || !checkdate((int)substr($settlementUntil,5,2),(int)substr($settlementUntil,8,2),(int)substr($settlementUntil,0,4)) || $settlementUntil < $moveIn)) { throw new InvalidArgumentException('Settlement Until Date must be a valid date on or after the move-in date.'); }
        $monthlyRent = isset($input['monthly_rent']) && $input['monthly_rent'] !== '' ? (float)$input['monthly_rent'] : null;
        if ($monthlyRent !== null && $monthlyRent < 0) throw new InvalidArgumentException('Monthly rent cannot be negative.');
        $secDeposit  = max(0.0, (float)($input['security_deposit'] ?? 0));
        $dueDay      = max(1, min(28, (int)($input['rent_due_day'] ?? 5)));
        $rawCycle    = (string)($input['billing_cycle'] ?? 'monthly');
        $cycle       = in_array($rawCycle, ['monthly', 'quarterly', 'yearly'], true) ? $rawCycle : 'monthly';
        $rawElMethod = (string)($input['electricity_billing_method'] ?? 'unit_based');
        $elMethod    = in_array($rawElMethod, ['unit_based', 'fixed', 'included'], true) ? $rawElMethod : 'unit_based';
        $initMeter   = max(0.0, (float)($input['initial_meter_reading'] ?? 0));
        $recCharges  = is_array($input['recurring_charges'] ?? null) ? $input['recurring_charges'] : [];
        $termsNotes  = trim((string)($input['terms_notes'] ?? ''));

        if ($renterId <= 0 || $roomId <= 0) {
            throw new InvalidArgumentException('Renter and Room are required for allocation.');
        }

        $startedTx = !$pdo->inTransaction();
        if ($startedTx) {
            $pdo->beginTransaction();
        }

        try {
            // 1. Verify & lock renter
            $stR = $pdo->prepare("SELECT * FROM tenants_renters WHERE id = ? AND subscriber_id = ? FOR UPDATE");
            $stR->execute([$renterId, $subscriberId]);
            $renter = $stR->fetch(PDO::FETCH_ASSOC);
            if (!$renter) {
                throw new RuntimeException('Renter not found for your account.');
            }

            // 2. Verify & lock target room
            $stRm = $pdo->prepare("SELECT * FROM tenants_rooms WHERE id = ? AND subscriber_id = ? AND is_archived = 0 FOR UPDATE");
            $stRm->execute([$roomId, $subscriberId]);
            $room = $stRm->fetch(PDO::FETCH_ASSOC);
            if (!$room) {
                throw new RuntimeException('Selected room does not exist or is archived.');
            }

            // Check if another active allocation already holds this room
            $stConflict = $pdo->prepare("
                SELECT a.id, r.full_name
                FROM tenants_room_allocations a
                INNER JOIN tenants_renters r ON r.id = a.renter_id
                WHERE a.room_id = ? AND a.is_active = 1
                FOR UPDATE
            ");
            $stConflict->execute([$roomId]);
            $conflict = $stConflict->fetch(PDO::FETCH_ASSOC);
            if ($conflict) {
                throw new RuntimeException("Room {$room['room_number']} is already occupied by {$conflict['full_name']}. Two active allocations are never allowed for the same room.");
            }
            if ($room['status'] === 'maintenance') {
                throw new RuntimeException("Room {$room['room_number']} is under maintenance and cannot be allocated.");
            }

            // 3. If renter currently holds another active allocation (room transfer), close the previous one cleanly
            $stPrev = $pdo->prepare("
                SELECT id, room_id FROM tenants_room_allocations
                WHERE renter_id = ? AND subscriber_id = ? AND is_active = 1
                FOR UPDATE
            ");
            $stPrev->execute([$renterId, $subscriberId]);
            $prevAllocs = $stPrev->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($prevAllocs as $pa) {
                $pdo->prepare("
                    UPDATE tenants_room_allocations
                    SET is_active = 0, active_room_lock = NULL, move_out_date = ?, close_reason = ?
                    WHERE id = ? AND subscriber_id = ?
                ")->execute([$moveIn, 'Transferred to room ' . $room['room_number'], (int)$pa['id'], $subscriberId]);

                $pdo->prepare("UPDATE tenants_rent_agreements SET is_active = 0, end_date = ? WHERE allocation_id = ? AND subscriber_id = ?")
                    ->execute([$moveIn, (int)$pa['id'], $subscriberId]);

                $pdo->prepare("UPDATE tenants_rooms SET status = 'vacant' WHERE id = ? AND subscriber_id = ?")
                    ->execute([(int)$pa['room_id'], $subscriberId]);
            }

            // 4. Create new allocation with `active_room_lock = room_id`
            $pdo->prepare("
                INSERT INTO tenants_room_allocations (
                    subscriber_id, renter_id, property_id, floor_id, room_id,
                    move_in_date, settlement_until_date, is_active, active_room_lock
                ) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)
            ")->execute([
                $subscriberId, $renterId, (int)$room['property_id'], (int)$room['floor_id'], $roomId,
                $moveIn, ($settlementUntil !== '' ? $settlementUntil : null), $roomId
            ]);
            $allocId = (int)$pdo->lastInsertId();

            // 5. Create corresponding rent agreement
            $effectiveRent = ($monthlyRent !== null && $monthlyRent >= 0) ? $monthlyRent : (float)$room['monthly_rent'];
            $pdo->prepare("
                INSERT INTO tenants_rent_agreements (
                    subscriber_id, allocation_id, renter_id, room_id, monthly_rent, security_deposit,
                    start_date, rent_due_day, billing_cycle, electricity_billing_method,
                    initial_meter_reading, recurring_charges_json, terms_notes, is_active
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
            ")->execute([
                $subscriberId, $allocId, $renterId, $roomId, $effectiveRent, $secDeposit,
                $moveIn, $dueDay, $cycle, $elMethod,
                $initMeter, json_encode(array_values($recCharges), JSON_UNESCAPED_UNICODE), $termsNotes
            ]);
            $agrId = (int)$pdo->lastInsertId();

            // 6. Update room status & renter status
            $pdo->prepare("UPDATE tenants_rooms SET status = 'occupied' WHERE id = ? AND subscriber_id = ?")
                ->execute([$roomId, $subscriberId]);
            $pdo->prepare("UPDATE tenants_renters SET status = 'active' WHERE id = ? AND subscriber_id = ?")
                ->execute([$renterId, $subscriberId]);

            // 7. Create current billing month invoice row cleanly if move_in <= current month
            $mvTs = strtotime($moveIn) ?: time();
            tm_sync_renter_ledger_for_period($pdo, $subscriberId, $allocId, (int)date('Y', $mvTs), (int)date('n', $mvTs));

            tm_audit_log($pdo, $subscriberId, !empty($prevAllocs) ? 'transfer_room' : 'allocate_room', 'allocation', $allocId, [
                'renter_id' => $renterId, 'amount'=>$effectiveRent, 'previous_values'=>[], 'updated_values'=>['room_id'=>$roomId,'move_in_date'=>$moveIn,'settlement_until_date'=>$settlementUntil,'monthly_rent'=>$effectiveRent,'security_deposit'=>$secDeposit]
            ]);

            if ($startedTx) {
                $pdo->commit();
            }

            return ['allocation_id' => $allocId, 'agreement_id' => $agrId, 'room_id' => $roomId];
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
