<?php
/**
 * admin/tenant_management/migrations/schema.php
 * Self-healing schema runner executing 001_initial_schema.sql idempotently.
 */

if (!defined('TM_SCHEMA_LOADED')) {
    define('TM_SCHEMA_LOADED', true);

    function tm_init_schema(PDO $pdo, bool $force = false): void
    {
        static $initialized = false;
        if ($initialized && !$force) {
            return;
        }
        $initialized = true;

        $sqlFile = __DIR__ . '/001_initial_schema.sql';
        if (!file_exists($sqlFile)) {
            throw new RuntimeException('Tenant Management migration file not found: 001_initial_schema.sql');
        }

        $sqlRaw = (string)file_get_contents($sqlFile);
        // Strip single-line `--` comments cleanly before splitting statements
        $lines = preg_split("/\r\n|\n|\r/", $sqlRaw);
        $cleanLines = [];
        foreach ($lines as $ln) {
            if (preg_match('/^\s*--/', $ln)) {
                continue;
            }
            $cleanLines[] = $ln;
        }
        $cleanSql = implode("\n", $cleanLines);

        // Execute CREATE TABLE statements individually
        $statements = array_filter(array_map('trim', explode(';', $cleanSql)));
        foreach ($statements as $stmtSql) {
            if ($stmtSql === '' || stripos($stmtSql, 'SET NAMES') === 0) {
                continue;
            }
            $pdo->exec($stmtSql);
        }

        // Ensure organizations.subscriber_status and tenants_additional_charges.charge_rule_id columns exist
        try {
            $cols = $pdo->query("SHOW COLUMNS FROM organizations LIKE 'subscriber_status'")->fetchAll();
            if (empty($cols)) {
                $pdo->exec("ALTER TABLE organizations ADD COLUMN subscriber_status VARCHAR(20) NOT NULL DEFAULT 'active'");
            }
            $acCols = $pdo->query("SHOW COLUMNS FROM tenants_additional_charges LIKE 'charge_rule_id'")->fetchAll();
            if (empty($acCols)) {
                $pdo->exec("ALTER TABLE tenants_additional_charges ADD COLUMN charge_rule_id INT NULL AFTER charge_type_id");
            }
            $rntColsF = $pdo->query("SHOW COLUMNS FROM tenants_renters LIKE 'father_name'")->fetchAll();
            if (empty($rntColsF)) {
                $pdo->exec("ALTER TABLE tenants_renters ADD COLUMN father_name VARCHAR(180) NOT NULL DEFAULT '' AFTER full_name");
            }
            $rntColsM = $pdo->query("SHOW COLUMNS FROM tenants_renters LIKE 'mother_name'")->fetchAll();
            if (empty($rntColsM)) {
                $pdo->exec("ALTER TABLE tenants_renters ADD COLUMN mother_name VARCHAR(180) NOT NULL DEFAULT '' AFTER father_name");
            }

            // Rent-cycle alignment: optional first-month odd-day settlement toggle.
            if (empty($pdo->query("SHOW COLUMNS FROM tenants_settings LIKE 'settle_odd_days_first'")->fetchAll())) {
                $pdo->exec("ALTER TABLE tenants_settings ADD COLUMN settle_odd_days_first TINYINT(1) NOT NULL DEFAULT 0 AFTER prorate_partial_month");
            }

            // Offline-first synchronization metadata across syncable entity tables
            $syncTables = [
                'tenants_properties',
                'tenants_floors',
                'tenants_rooms',
                'tenants_renters',
                'tenants_renter_documents',
                'tenants_room_allocations',
                'tenants_rent_agreements',
                'tenants_additional_charge_types',
                'tenants_additional_charges',
                'tenants_charge_rules',
                'tenants_rent_history',
                'tenants_electricity_readings',
                'tenants_rent_payments',
                'tenants_settings',
            ];
            foreach ($syncTables as $tbl) {
                if (empty($pdo->query("SHOW COLUMNS FROM `{$tbl}` LIKE 'client_uuid'")->fetchAll())) {
                    $pdo->exec("ALTER TABLE `{$tbl}` ADD COLUMN client_uuid VARCHAR(64) NULL, ADD INDEX `idx_{$tbl}_cuuid` (subscriber_id, client_uuid)");
                }
                if (empty($pdo->query("SHOW COLUMNS FROM `{$tbl}` LIKE 'sync_version'")->fetchAll())) {
                    $pdo->exec("ALTER TABLE `{$tbl}` ADD COLUMN sync_version INT NOT NULL DEFAULT 1");
                }
                if (empty($pdo->query("SHOW COLUMNS FROM `{$tbl}` LIKE 'deleted_at'")->fetchAll())) {
                    $pdo->exec("ALTER TABLE `{$tbl}` ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL");
                }
                if (empty($pdo->query("SHOW COLUMNS FROM `{$tbl}` LIKE 'updated_at'")->fetchAll())) {
                    $pdo->exec("ALTER TABLE `{$tbl}` ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
                }
            }

            // Additive financial controls schema (safe for existing tenants).
            $allocSettlementCols = $pdo->query("SHOW COLUMNS FROM tenants_room_allocations LIKE 'settlement_until_date'")->fetchAll();
            if (empty($allocSettlementCols)) {
                $pdo->exec("ALTER TABLE tenants_room_allocations ADD COLUMN settlement_until_date DATE NULL AFTER move_in_date");
            }
            $pinSettingCols = $pdo->query("SHOW COLUMNS FROM tenants_settings LIKE 'transaction_pin_enabled'")->fetchAll();
            if (empty($pinSettingCols)) {
                $pdo->exec("ALTER TABLE tenants_settings ADD COLUMN transaction_pin_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER settle_odd_days_first");
            }
            $pdo->exec("CREATE TABLE IF NOT EXISTS tenants_transaction_users (
                id BIGINT AUTO_INCREMENT PRIMARY KEY, subscriber_id INT NOT NULL, username VARCHAR(80) NOT NULL,
                display_name VARCHAR(160) NOT NULL, pin_hash VARCHAR(255) NOT NULL, is_enabled TINYINT(1) NOT NULL DEFAULT 1,
                created_by VARCHAR(64) DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_tm_tx_user (subscriber_id, username), INDEX idx_tm_tx_user_enabled (subscriber_id,is_enabled),
                CONSTRAINT fk_tm_tx_user_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $pdo->exec("CREATE TABLE IF NOT EXISTS tenants_transaction_audit (
                id BIGINT AUTO_INCREMENT PRIMARY KEY, transaction_uuid CHAR(36) NOT NULL, subscriber_id INT NOT NULL,
                tenant_id INT NULL, tenant_name VARCHAR(180) DEFAULT '', transaction_type VARCHAR(80) NOT NULL,
                amount DECIMAL(14,2) NOT NULL DEFAULT 0, transaction_status VARCHAR(40) NOT NULL DEFAULT 'completed',
                actor_username VARCHAR(80) DEFAULT '', actor_display_name VARCHAR(160) DEFAULT '', actor_user_id VARCHAR(64) DEFAULT '',
                previous_values_json LONGTEXT NULL, updated_values_json LONGTEXT NULL, notes TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_tm_tx_audit_sub_date (subscriber_id,created_at),
                INDEX idx_tm_tx_audit_tenant (subscriber_id,tenant_id), INDEX idx_tm_tx_audit_type (subscriber_id,transaction_type),
                INDEX idx_tm_tx_audit_actor (subscriber_id,actor_username), UNIQUE KEY uq_tm_tx_audit_uuid (transaction_uuid)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            // Renter portal credentials (username + PIN) — one per renter.
            $pdo->exec("CREATE TABLE IF NOT EXISTS tenants_renter_users (
                id BIGINT AUTO_INCREMENT PRIMARY KEY, subscriber_id INT NOT NULL, renter_id INT NOT NULL,
                username VARCHAR(80) NOT NULL, display_name VARCHAR(160) NOT NULL DEFAULT '',
                pin_hash VARCHAR(255) NOT NULL, is_enabled TINYINT(1) NOT NULL DEFAULT 1,
                created_by VARCHAR(64) DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_tm_renter_user_renter (subscriber_id, renter_id),
                UNIQUE KEY uq_tm_renter_user_uname (subscriber_id, username),
                INDEX idx_tm_renter_user_enabled (subscriber_id,is_enabled),
                CONSTRAINT fk_tm_renter_user_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE,
                CONSTRAINT fk_tm_renter_user_renter FOREIGN KEY (renter_id) REFERENCES tenants_renters(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            // Best-effort database-level protection for the structured audit register.
            try { $pdo->exec("CREATE TRIGGER trg_tm_tx_audit_no_update BEFORE UPDATE ON tenants_transaction_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Transaction audit records are immutable'"); } catch (Throwable $ignored) {}
            try { $pdo->exec("CREATE TRIGGER trg_tm_tx_audit_no_delete BEFORE DELETE ON tenants_transaction_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Transaction audit records are immutable'"); } catch (Throwable $ignored) {}

            // Ensure global API config singleton row exists
            $defaultMods = json_encode([
                'auth' => true, 'dashboard' => true, 'properties' => true, 'units' => true,
                'tenants' => true, 'agreements' => true, 'payments' => true, 'expenses' => true,
                'documents' => true, 'reports' => true, 'notifications' => true, 'sync' => true, 'settings' => true
            ]);
            $pdo->prepare("
                INSERT IGNORE INTO tenants_api_config (
                    id, is_api_enabled, is_auth_enabled, is_sync_enabled, maintenance_mode,
                    api_version, schema_version, rate_limit_per_min, enabled_modules_json
                ) VALUES (1, 1, 1, 1, 0, 'v1', '2026.12.1', 120, ?)
            ")->execute([$defaultMods]);
        } catch (Throwable $e) {
            // Ignore in mock or restricted metadata environments
        }

        tm_register_admin_menus($pdo);
    }

    function tm_register_admin_menus(PDO $pdo): void
    {
        try {
            $menus = [
                ['tm_parent', 'Tenant Management', 'fa-city', 'tenant_management/index.php', null, '["superadmin","admin","tenantowner","staff"]', 70, 1],
                ['tm_dashboard', 'Tenant Dashboard', 'fa-chart-pie', 'tenant_management/index.php', 'tm_parent', '["superadmin","admin","tenantowner","staff"]', 1, 1],
                ['tm_subscribers', 'Tenant Subscribers', 'fa-users-gear', 'tenant_management/subscribers.php', 'tm_parent', '["superadmin"]', 2, 1],
                ['tm_properties', 'Properties', 'fa-building', 'tenant_management/properties.php', 'tm_parent', '["superadmin","admin","tenantowner","staff"]', 3, 1],
                ['tm_floors', 'Floors', 'fa-layer-group', 'tenant_management/floors.php', 'tm_parent', '["superadmin","admin","tenantowner","staff"]', 4, 1],
                ['tm_rooms', 'Rooms & Bulk Add', 'fa-door-open', 'tenant_management/rooms.php', 'tm_parent', '["superadmin","admin","tenantowner","staff"]', 5, 1],
                ['tm_renters', 'Renters', 'fa-users', 'tenant_management/renters.php', 'tm_parent', '["superadmin","admin","tenantowner","staff"]', 6, 1],
                ['tm_allocations', 'Allocations & Agreements', 'fa-key', 'tenant_management/allocations.php', 'tm_parent', '["superadmin","admin","tenantowner","staff"]', 7, 1],
                ['tm_rent_management', 'Monthly Rent Ledger', 'fa-file-invoice-dollar', 'tenant_management/rent_management.php', 'tm_parent', '["superadmin","admin","tenantowner","staff"]', 8, 1],
                ['tm_electricity', 'Electricity Meters', 'fa-bolt', 'tenant_management/electricity.php', 'tm_parent', '["superadmin","admin","tenantowner","staff"]', 9, 1],
                ['tm_charges', 'Additional Charges', 'fa-receipt', 'tenant_management/additional_charges.php', 'tm_parent', '["superadmin","admin","tenantowner","staff"]', 10, 1],
                ['tm_rent_history', 'Rent History', 'fa-clock-rotate-left', 'tenant_management/rent_history.php', 'tm_parent', '["superadmin","admin","tenantowner","staff"]', 11, 1],
                ['tm_reports', 'Financial Reports', 'fa-chart-bar', 'tenant_management/reports.php', 'tm_parent', '["superadmin","admin","tenantowner","staff"]', 12, 1],
                ['tm_settings', 'Settings', 'fa-sliders', 'tenant_management/settings.php', 'tm_parent', '["superadmin","admin","tenantowner"]', 13, 1],
                ['tm_audit_logs', 'Transaction Audit Logs', 'fa-shield-halved', 'tenant_management/audit_logs.php', 'tm_parent', '["superadmin","admin","tenantowner"]', 17, 1],
                ['tm_api_management', 'API & Sync Manager', 'fa-plug-circle-bolt', 'tenant_management/api_management.php', 'tm_parent', '["superadmin"]', 14, 1],
                ['tm_instructions', 'Flutter API Guide', 'fa-book-open', 'tenant_management/instructions.php', 'tm_parent', '["superadmin"]', 15, 1],
                ['tm_data_management', 'Module Data Cleanup', 'fa-database', 'tenant_management/data_management.php', 'tm_parent', '["superadmin"]', 16, 1],
            ];
            $chk = $pdo->prepare("SELECT COUNT(*) FROM admin_menus WHERE slug = ? AND organization_id IS NULL");
            $ins = $pdo->prepare("INSERT INTO admin_menus (id, slug, label, icon, file_path, parent_slug, roles, sort_order, is_active, organization_id, is_system) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, 0)");
            foreach ($menus as $m) {
                $chk->execute([$m[0]]);
                if ((int)$chk->fetchColumn() === 0) {
                    $id = bin2hex(random_bytes(8));
                    $ins->execute([$id, $m[0], $m[1], $m[2], $m[3], $m[4], $m[5], $m[6], $m[7]]);
                }
            }
        } catch (Throwable $e) {
            // Safe ignore if admin_menus absent in unit test DB
        }
    }

    function tm_list_module_tables(): array
    {
        // Ordered child -> parent for safe FK-aware inspection/cleanup
        return [
            'tenants_sync_logs',
            'tenants_transaction_users',
            'tenants_api_rate_limits',
            'tenants_api_logs',
            'tenants_api_tokens',
            'tenants_api_devices',
            'tenants_api_subscriber_access',
            'tenants_api_config',
            'tenants_audit_logs',
            'tenants_payment_receipts',
            'tenants_rent_payment_allocations',
            'tenants_rent_payments',
            'tenants_additional_charges',
            'tenants_charge_rules',
            'tenants_electricity_readings',
            'tenants_rent_history',
            'tenants_additional_charge_types',
            'tenants_rent_agreements',
            'tenants_room_allocations',
            'tenants_renter_documents',
            'tenants_renters',
            'tenants_rooms',
            'tenants_floors',
            'tenants_properties',
            'tenants_settings',
        ];
    }
}
