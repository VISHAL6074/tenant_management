<?php
/**
 * admin/tenant_management/ajax/settings_api.php
 * Subscriber-Specific Rental & Billing Settings API.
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

$action = (string)($_REQUEST['action'] ?? 'get');
if (in_array($action, ['transaction_users','save_transaction_user','toggle_transaction_pin'], true) && !in_array(tm_current_role(), ['superadmin','admin','tenantowner'], true)) tm_json(['ok'=>false,'error'=>'Administrator access is required for transaction user management.'],403);

try {
    if ($action === 'transaction_users' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $st=$pdo->prepare("SELECT id,username,display_name,is_enabled,created_at FROM tenants_transaction_users WHERE subscriber_id=? ORDER BY display_name");$st->execute([$subscriberId]);
        tm_json(['ok'=>true,'users'=>$st->fetchAll(PDO::FETCH_ASSOC)?:[]]);
    }
    if ($action === 'save_transaction_user' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id=(int)($_POST['id']??0);$username=strtolower(trim((string)($_POST['username']??'')));$display=trim((string)($_POST['display_name']??''));$pin=(string)($_POST['pin']??'');$enabled=!empty($_POST['is_enabled'])?1:0;
        if(!preg_match('/^[a-z0-9_.-]{3,80}$/',$username)||$display==='')tm_json(['ok'=>false,'error'=>'Enter a valid username and display name.'],400);
        if($id===0&&!preg_match('/^\d{4}$/',$pin))tm_json(['ok'=>false,'error'=>'A new transaction user requires a four-digit PIN.'],400);
        if($pin!==''&&!preg_match('/^\d{4}$/',$pin))tm_json(['ok'=>false,'error'=>'PIN must contain exactly four digits.'],400);
        $dup=$pdo->prepare("SELECT id FROM tenants_transaction_users WHERE subscriber_id=? AND username=? AND id<>? LIMIT 1");$dup->execute([$subscriberId,$username,$id]);if($dup->fetchColumn())tm_json(['ok'=>false,'error'=>'Username already exists.'],409);
        if($id>0){if($pin!=='')$pdo->prepare("UPDATE tenants_transaction_users SET username=?,display_name=?,pin_hash=?,is_enabled=? WHERE id=? AND subscriber_id=?")->execute([$username,$display,password_hash($pin,PASSWORD_DEFAULT),$enabled,$id,$subscriberId]);else $pdo->prepare("UPDATE tenants_transaction_users SET username=?,display_name=?,is_enabled=? WHERE id=? AND subscriber_id=?")->execute([$username,$display,$enabled,$id,$subscriberId]);}
        else $pdo->prepare("INSERT INTO tenants_transaction_users (subscriber_id,username,display_name,pin_hash,is_enabled,created_by) VALUES (?,?,?,?,?,?)")->execute([$subscriberId,$username,$display,password_hash($pin,PASSWORD_DEFAULT),$enabled,tm_current_user_id()]);
        tm_audit_log($pdo,$subscriberId,'manage_transaction_user','transaction_user',$id,['username'=>$username,'enabled'=>$enabled]);
        tm_json(['ok'=>true]);
    }
    if ($action === 'toggle_transaction_pin' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $enabled=!empty($_POST['enabled'])?1:0;
        if($enabled){$st=$pdo->prepare("SELECT COUNT(*) FROM tenants_transaction_users WHERE subscriber_id=? AND is_enabled=1");$st->execute([$subscriberId]);if((int)$st->fetchColumn()<1)tm_json(['ok'=>false,'error'=>'Create and enable at least one transaction user before enabling PIN verification.'],400);}
        $pdo->prepare("UPDATE tenants_settings SET transaction_pin_enabled=? WHERE subscriber_id=?")->execute([$enabled,$subscriberId]);
        tm_audit_log($pdo,$subscriberId,'toggle_transaction_pin','settings',$subscriberId,['enabled'=>$enabled]);tm_json(['ok'=>true,'enabled'=>$enabled]);
    }
    if ($action === 'get') {
        $settings = tm_get_settings($pdo, $subscriberId);
        tm_json(['ok' => true, 'settings' => $settings]);
    }

    if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        tm_get_settings($pdo, $subscriberId); // ensure row exists

        $currencyCode = trim((string)($_POST['currency_code'] ?? 'INR')) ?: 'INR';
        $currencySym  = trim((string)($_POST['currency_symbol'] ?? '₹')) ?: '₹';
        $bizName      = trim((string)($_POST['business_name'] ?? ''));
        $bizAddr      = trim((string)($_POST['business_address'] ?? ''));
        $bizPhone     = trim((string)($_POST['business_phone'] ?? ''));
        $bizEmail     = trim((string)($_POST['business_email'] ?? ''));
        $defRent      = max(0, (float)($_POST['default_monthly_rent'] ?? 5000));
        $dueDay       = max(1, min(28, (int)($_POST['rent_due_day'] ?? 5)));
        $graceDays    = max(0, min(30, (int)($_POST['grace_period_days'] ?? 5)));
        $lateType     = tm_pick_enum($_POST['late_fee_type'] ?? null, ['fixed', 'percent'], 'fixed');
        $lateVal      = max(0, (float)($_POST['late_fee_value'] ?? 0));
        $elecEnabled  = !empty($_POST['electricity_enabled']) ? 1 : 0;
        $elecRate     = max(0, (float)($_POST['electricity_unit_rate'] ?? 8.0));
        $elecFreq     = tm_pick_enum($_POST['electricity_frequency'] ?? null, ['monthly', 'bi_monthly', 'on_settlement'], 'monthly');
        $elecMethod   = tm_pick_enum($_POST['electricity_billing_method'] ?? null, ['unit_based', 'fixed', 'included'], 'unit_based');
        $elecPrec     = max(0, min(4, (int)($_POST['electricity_precision'] ?? 2)));
        $elecRound    = tm_pick_enum($_POST['electricity_rounding'] ?? null, ['nearest', 'up', 'down', 'none'], 'nearest');
        $invPrefix    = trim((string)($_POST['invoice_prefix'] ?? 'TM-INV-')) ?: 'TM-INV-';
        $rcptPrefix   = trim((string)($_POST['receipt_prefix'] ?? 'TM-RCPT-')) ?: 'TM-RCPT-';
        $rcptFormat   = tm_pick_enum($_POST['receipt_format'] ?? null, ['a4', 'thermal', 'compact'], 'a4');
        $defMethod    = tm_pick_enum($_POST['default_payment_method'] ?? null, ['cash', 'upi', 'bank_transfer', 'other'], 'cash');
        $advHandling  = tm_pick_enum($_POST['advance_handling'] ?? null, ['auto_apply', 'manual_apply', 'hold_credit'], 'auto_apply');
        $prorate      = !empty($_POST['prorate_partial_month']) ? 1 : 0;
        $oddDaysFirst = !empty($_POST['settle_odd_days_first']) ? 1 : 0;
        $pinEnabled = array_key_exists('transaction_pin_enabled', $_POST) ? (!empty($_POST['transaction_pin_enabled']) ? 1 : 0) : (int)(tm_get_settings($pdo, $subscriberId)['transaction_pin_enabled'] ?? 0);

        $pdo->prepare("
            UPDATE tenants_settings SET
                business_name=?, business_address=?, business_phone=?, business_email=?,
                currency_code=?, currency_symbol=?, default_monthly_rent=?, rent_due_day=?, grace_period_days=?,
                late_fee_type=?, late_fee_value=?, electricity_enabled=?, electricity_unit_rate=?,
                electricity_frequency=?, electricity_billing_method=?, electricity_precision=?, electricity_rounding=?,
                invoice_prefix=?, receipt_prefix=?, receipt_format=?, default_payment_method=?, advance_handling=?, prorate_partial_month=?, settle_odd_days_first=?, transaction_pin_enabled=?
            WHERE subscriber_id = ?
        ")->execute([
            $bizName, $bizAddr, $bizPhone, $bizEmail,
            $currencyCode, $currencySym, $defRent, $dueDay, $graceDays,
            $lateType, $lateVal, $elecEnabled, $elecRate,
            $elecFreq, $elecMethod, $elecPrec, $elecRound,
            $invPrefix, $rcptPrefix, $rcptFormat, $defMethod, $advHandling, $prorate, $oddDaysFirst, $pinEnabled,
            $subscriberId
        ]);

        tm_audit_log($pdo, $subscriberId, 'update_settings', 'settings', $subscriberId, ['currency' => $currencyCode, 'rate' => $elecRate]);
        tm_json(['ok' => true, 'settings' => tm_get_settings($pdo, $subscriberId)]);
    }

    tm_json(['ok' => false, 'error' => 'Unsupported action.'], 400);
} catch (Throwable $e) {
    tm_json(['ok' => false, 'error' => $e->getMessage()], 500);
}
