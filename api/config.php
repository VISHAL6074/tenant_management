<?php
/**
 * admin/tenant_management/api/config.php
 * Centralized API Configuration Loader, Module Registry & Endpoint Constants.
 */

if (!defined('TM_API_CONFIG_LOADED')) {
    define('TM_API_CONFIG_LOADED', true);

    define('TM_API_VERSION', 'v1');
    define('TM_API_SCHEMA_VERSION', '2026.12.1');

    function tm_api_default_modules(): array
    {
        return [
            'auth'          => 'Authentication & Tokens',
            'dashboard'     => 'Dashboard KPIs & Charts',
            'properties'    => 'Properties & Floors',
            'units'         => 'Units / Rooms & Bulk Add',
            'tenants'       => 'Renters / Tenants & Move-Out',
            'agreements'    => 'Room Allocations & Agreements',
            'payments'      => 'Ledger, Settlement, Electricity & Receipts',
            'expenses'      => 'Additional Charges, Charge Rules & Discounts',
            'documents'     => 'Private Photos & KYC Document Uploads',
            'reports'       => 'Financial Reports & Rent History',
            'notifications' => 'Due Reminders & Activity Notifications',
            'sync'          => 'Offline-First Synchronization Engine',
            'settings'      => 'Subscriber Billing & App Settings',
        ];
    }

    function tm_api_get_config(PDO $pdo): array
    {
        $defaults = [
            'id'                        => 1,
            'is_api_enabled'            => 1,
            'is_auth_enabled'           => 1,
            'is_sync_enabled'           => 1,
            'maintenance_mode'          => 0,
            'maintenance_message'       => 'API is temporarily undergoing scheduled maintenance.',
            'api_version'               => TM_API_VERSION,
            'schema_version'            => TM_API_SCHEMA_VERSION,
            'rate_limit_per_min'        => 120,
            'access_token_ttl_sec'      => 3600,
            'refresh_token_ttl_sec'     => 2592000,
            'enabled_modules_json'      => json_encode(array_fill_keys(array_keys(tm_api_default_modules()), true)),
            'instructions_generated_at' => null,
        ];

        try {
            $row = $pdo->query("SELECT * FROM tenants_api_config WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $cfg = array_merge($defaults, $row);
                $mods = json_decode((string)($cfg['enabled_modules_json'] ?? '{}'), true);
                if (!is_array($mods)) {
                    $mods = [];
                }
                foreach (array_keys(tm_api_default_modules()) as $slug) {
                    if (!array_key_exists($slug, $mods)) {
                        $mods[$slug] = true;
                    }
                }
                $cfg['enabled_modules'] = $mods;
                return $cfg;
            }
        } catch (Throwable $e) {
            // Fall back safely before schema initializes
        }

        $defaults['enabled_modules'] = array_fill_keys(array_keys(tm_api_default_modules()), true);
        return $defaults;
    }

    function tm_api_base_url(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        if (function_exists('tm_web_base')) {
            $wb = tm_web_base();
        } else {
            $wb = '/';
            if (!empty($_SERVER['SCRIPT_NAME'])) {
                $sn = str_replace('\\', '/', (string)$_SERVER['SCRIPT_NAME']);
                if (preg_match('#^(.*?)/admin/tenant_management/#i', $sn, $m)) {
                    $wb = rtrim($m[1], '/') . '/';
                }
            }
        }
        return $scheme . '://' . $host . $wb . 'admin/tenant_management/api';
    }
}
