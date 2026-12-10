<?php
/**
 * admin/tenant_management/api/common/settings_handler.php
 * Subscriber Rental & Billing Configuration REST API.
 */

function tm_api_handle_settings(PDO $pdo, string $method, array $segments): void
{
    $ctx = tm_api_enforce_gates($pdo, 'settings', true);
    $subscriberId = (int)$ctx['subscriber_id'];

    if ($method === 'GET') {
        $settings = tm_get_settings($pdo, $subscriberId);
        tm_api_ok(['settings' => $settings], 'Settings fetched successfully.');
    }

    if (in_array($method, ['PUT', 'PATCH', 'POST'], true)) {
        $cur = tm_get_settings($pdo, $subscriberId);
        $in  = tm_api_read_input();

        if (isset($in['base_version'], $cur['sync_version']) && (int)$in['base_version'] !== (int)$cur['sync_version']) {
            tm_api_error('Settings version conflict detected.', 409, 'VERSION_CONFLICT', ['server_record' => $cur]);
        }

        $currencyCode = tm_api_clean_str($in['currency_code'] ?? $cur['currency_code'], 10) ?: 'INR';
        $currencySym  = tm_api_clean_str($in['currency_symbol'] ?? $cur['currency_symbol'], 10) ?: '₹';
        $bizName      = array_key_exists('business_name', $in) ? tm_api_clean_str($in['business_name'], 255) : (string)$cur['business_name'];
        $bizAddr      = array_key_exists('business_address', $in) ? tm_api_clean_str($in['business_address'], 1000) : (string)$cur['business_address'];
        $bizPhone     = array_key_exists('business_phone', $in) ? tm_api_clean_str($in['business_phone'], 60) : (string)$cur['business_phone'];
        $bizEmail     = array_key_exists('business_email', $in) ? tm_api_clean_str($in['business_email'], 180) : (string)$cur['business_email'];
        $defRent      = isset($in['default_monthly_rent']) ? max(0, (float)$in['default_monthly_rent']) : (float)$cur['default_monthly_rent'];
        $dueDay       = isset($in['rent_due_day']) ? max(1, min(28, (int)$in['rent_due_day'])) : (int)$cur['rent_due_day'];
        $graceDays    = isset($in['grace_period_days']) ? max(0, min(30, (int)$in['grace_period_days'])) : (int)$cur['grace_period_days'];
        $lateType     = tm_pick_enum($in['late_fee_type'] ?? $cur['late_fee_type'], ['fixed', 'percent'], 'fixed');
        $lateVal      = isset($in['late_fee_value']) ? max(0, (float)$in['late_fee_value']) : (float)$cur['late_fee_value'];
        $elecEnabled  = isset($in['electricity_enabled']) ? ((int)$in['electricity_enabled'] ? 1 : 0) : (int)$cur['electricity_enabled'];
        $elecRate     = isset($in['electricity_unit_rate']) ? max(0, (float)$in['electricity_unit_rate']) : (float)$cur['electricity_unit_rate'];
        $elecFreq     = tm_pick_enum($in['electricity_frequency'] ?? $cur['electricity_frequency'], ['monthly', 'bi_monthly', 'on_settlement'], 'monthly');
        $elecMethod   = tm_pick_enum($in['electricity_billing_method'] ?? $cur['electricity_billing_method'], ['unit_based', 'fixed', 'included'], 'unit_based');
        $elecPrec     = isset($in['electricity_precision']) ? max(0, min(4, (int)$in['electricity_precision'])) : (int)$cur['electricity_precision'];
        $elecRound    = tm_pick_enum($in['electricity_rounding'] ?? $cur['electricity_rounding'], ['nearest', 'up', 'down', 'none'], 'nearest');
        $invPrefix    = tm_api_clean_str($in['invoice_prefix'] ?? $cur['invoice_prefix'], 30) ?: 'TM-INV-';
        $rcptPrefix   = tm_api_clean_str($in['receipt_prefix'] ?? $cur['receipt_prefix'], 30) ?: 'TM-RCPT-';
        $rcptFormat   = tm_pick_enum($in['receipt_format'] ?? $cur['receipt_format'], ['a4', 'thermal', 'compact'], 'a4');
        $defMethod    = tm_pick_enum($in['default_payment_method'] ?? $cur['default_payment_method'], ['cash', 'upi', 'bank_transfer', 'other'], 'cash');
        $advHandling  = tm_pick_enum($in['advance_handling'] ?? $cur['advance_handling'], ['auto_apply', 'manual_apply', 'hold_credit'], 'auto_apply');
        $oddDaysFirst = isset($in['settle_odd_days_first']) ? ((int)$in['settle_odd_days_first'] ? 1 : 0) : (int)($cur['settle_odd_days_first'] ?? 0);
        $prorate      = isset($in['settle_odd_days_first']) ? $oddDaysFirst : (isset($in['prorate_partial_month']) ? ((int)$in['prorate_partial_month'] ? 1 : 0) : (int)$cur['prorate_partial_month']);

        $pdo->prepare("
            UPDATE tenants_settings SET
                business_name=?, business_address=?, business_phone=?, business_email=?,
                currency_code=?, currency_symbol=?, default_monthly_rent=?, rent_due_day=?, grace_period_days=?,
                late_fee_type=?, late_fee_value=?, electricity_enabled=?, electricity_unit_rate=?,
                electricity_frequency=?, electricity_billing_method=?, electricity_precision=?, electricity_rounding=?,
                invoice_prefix=?, receipt_prefix=?, receipt_format=?, default_payment_method=?, advance_handling=?, prorate_partial_month=?, settle_odd_days_first=?,
                sync_version = sync_version + 1
            WHERE subscriber_id = ?
        ")->execute([
            $bizName, $bizAddr, $bizPhone, $bizEmail,
            $currencyCode, $currencySym, $defRent, $dueDay, $graceDays,
            $lateType, $lateVal, $elecEnabled, $elecRate,
            $elecFreq, $elecMethod, $elecPrec, $elecRound,
            $invPrefix, $rcptPrefix, $rcptFormat, $defMethod, $advHandling, $prorate, $oddDaysFirst,
            $subscriberId
        ]);

        tm_api_ok(['settings' => tm_get_settings($pdo, $subscriberId)], 'Settings saved successfully.');
    }

    tm_api_error('Method not allowed on settings.', 405, 'METHOD_NOT_ALLOWED');
}
