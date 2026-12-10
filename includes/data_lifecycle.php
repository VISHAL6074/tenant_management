<?php
/**
 * admin/tenant_management/includes/data_lifecycle.php
 * Verifiable ZIP Backup Export, Per-Subscriber Module Data Purge,
 * Entire Module Purge, and Safe `tenants_*` Table Cleanup.
 * Strictly Superadmin-only. Never touches unrelated shared tables.
 */

if (!defined('TM_LIFECYCLE_LOADED')) {
    define('TM_LIFECYCLE_LOADED', true);

    require_once __DIR__ . '/security.php';
    require_once __DIR__ . '/zip_helper.php';
    require_once __DIR__ . '/uploads.php';
    require_once dirname(__DIR__) . '/migrations/schema.php';

    function tm_export_dir(): string
    {
        $dir = dirname(__DIR__) . '/protected_exports';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $ht = $dir . '/.htaccess';
        if (!file_exists($ht)) {
            @file_put_contents($ht, "Order allow,deny\nDeny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n");
        }
        return $dir;
    }

    function tm_table_exists(PDO $pdo, string $table): bool
    {
        try {
            $st = $pdo->prepare("
                SELECT COUNT(*) FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
            ");
            $st->execute([$table]);
            return (int)$st->fetchColumn() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    function tm_table_has_column(PDO $pdo, string $table, string $column): bool
    {
        try {
            $st = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($column));
            return $st && $st->rowCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Build and verify a complete ZIP archive of one subscriber's tenant-management data + files.
     */
    function tm_export_subscriber_zip(PDO $pdo, int $subscriberId): array
    {
        $stOrg = $pdo->prepare("SELECT * FROM organizations WHERE id = ?");
        $stOrg->execute([$subscriberId]);
        $org = $stOrg->fetch(PDO::FETCH_ASSOC);
        if (!$org) {
            throw new RuntimeException('Subscriber organization not found.');
        }

        $zip = new TmZipBuilder();
        $dataset = [
            'export_version' => '1.0',
            'exported_at'    => gmdate('c'),
            'scope'          => 'subscriber',
            'subscriber'     => $org,
            'tables'         => [],
        ];

        $tables = array_reverse(array_merge(tm_list_module_tables(), ['tenants_transaction_audit'])); // include protected audit register in backups
        $rowCounts = [];
        foreach ($tables as $tbl) {
            if (!tm_table_exists($pdo, $tbl)) continue;
            if (!tm_table_has_column($pdo, $tbl, 'subscriber_id')) continue;
            $st = $pdo->prepare("SELECT * FROM `{$tbl}` WHERE subscriber_id = ?");
            $st->execute([$subscriberId]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $dataset['tables'][$tbl] = $rows;
            $rowCounts[$tbl] = count($rows);
        }

        $zip->addFromString('manifest.json', json_encode([
            'scope'         => 'subscriber',
            'subscriber_id' => $subscriberId,
            'subscriber'    => $org['name'],
            'exported_at'   => $dataset['exported_at'],
            'row_counts'    => $rowCounts,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $zip->addFromString('data/tenant_data.json', json_encode($dataset, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        // Package uploaded documents, profile photos, room photos
        $filesAdded = 0;
        $subUploadDir = tm_upload_base_dir() . '/sub_' . $subscriberId;
        if (is_dir($subUploadDir)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($subUploadDir, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $fileInfo) {
                if ($fileInfo->isFile()) {
                    $abs = $fileInfo->getPathname();
                    $rel = 'uploads/' . ltrim(str_replace('\\', '/', substr($abs, strlen($subUploadDir))), '/');
                    if ($zip->addFile($abs, $rel)) {
                        $filesAdded++;
                    }
                }
            }
        }

        $safeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string)$org['name']);
        $filename = 'tenant_backup_sub_' . $subscriberId . '_' . $safeName . '_' . date('Ymd_His') . '.zip';
        $destPath = tm_export_dir() . '/' . $filename;

        if (!$zip->saveTo($destPath) || !is_file($destPath) || filesize($destPath) < 22) {
            throw new RuntimeException('Failed to write or verify subscriber ZIP archive.');
        }

        tm_superadmin_protected_log('export_subscriber_zip', [
            'subscriber_id'   => $subscriberId,
            'subscriber_name' => $org['name'],
            'zip_file'        => $filename,
            'size_bytes'      => filesize($destPath),
            'files_included'  => $filesAdded,
            'row_counts'      => $rowCounts,
        ]);

        return [
            'filename'       => $filename,
            'filepath'       => $destPath,
            'size_bytes'     => filesize($destPath),
            'files_included' => $filesAdded,
            'row_counts'     => $rowCounts,
        ];
    }

    /**
     * Permanently delete only a single subscriber's tenant_management_* records & uploads.
     * Preserves organizations & users accounts untouched.
     */
    function tm_delete_subscriber_module_data(PDO $pdo, int $subscriberId, array $context = []): array
    {
        $stOrg = $pdo->prepare("SELECT id, name FROM organizations WHERE id = ?");
        $stOrg->execute([$subscriberId]);
        $org = $stOrg->fetch(PDO::FETCH_ASSOC);
        $orgName = $org['name'] ?? ('Subscriber #' . $subscriberId);

        $deletedCounts = [];
        $pdo->beginTransaction();
        try {
            // Child -> parent order respects FK constraints without disabling checks
            foreach (tm_list_module_tables() as $tbl) {
                if (!tm_table_exists($pdo, $tbl)) continue;
                if (!tm_table_has_column($pdo, $tbl, 'subscriber_id')) continue;
                $st = $pdo->prepare("DELETE FROM `{$tbl}` WHERE subscriber_id = ?");
                $st->execute([$subscriberId]);
                $deletedCounts[$tbl] = $st->rowCount();
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $removedFiles = tm_delete_subscriber_uploads($subscriberId);

        tm_superadmin_protected_log('delete_subscriber_module_data', [
            'subscriber_id'   => $subscriberId,
            'subscriber_name' => $orgName,
            'deleted_rows'    => $deletedCounts,
            'removed_files'   => $removedFiles,
            'export_verified' => !empty($context['export_verified']),
            'backup_file'     => (string)($context['backup_file'] ?? ''),
        ]);

        return [
            'subscriber_id'   => $subscriberId,
            'subscriber_name' => $orgName,
            'deleted_rows'    => $deletedCounts,
            'removed_files'   => $removedFiles,
        ];
    }

    /**
     * Build and verify ZIP export of the ENTIRE Tenant Management module across all subscribers.
     */
    function tm_export_entire_module_zip(PDO $pdo): array
    {
        $zip = new TmZipBuilder();

        $subs = [];
        try {
            $subs = $pdo->query("SELECT id, name, business_type, validity_date, subscriber_status FROM organizations WHERE business_type = 'tenants' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {}

        $tablesData = [];
        $rowCounts = [];
        foreach (array_reverse(array_merge(tm_list_module_tables(), ['tenants_transaction_audit'])) as $tbl) {
            if (!tm_table_exists($pdo, $tbl)) continue;
            $rows = $pdo->query("SELECT * FROM `{$tbl}`")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $tablesData[$tbl] = $rows;
            $rowCounts[$tbl] = count($rows);
        }

        $zip->addFromString('manifest.json', json_encode([
            'scope'       => 'entire_module',
            'exported_at' => gmdate('c'),
            'subscribers' => count($subs),
            'row_counts'  => $rowCounts,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $zip->addFromString('data/full_tenant_module.json', json_encode([
            'subscribers' => $subs,
            'tables'      => $tablesData,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $filesAdded = 0;
        $uploadBase = tm_upload_base_dir();
        if (is_dir($uploadBase)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($uploadBase, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $fileInfo) {
                if ($fileInfo->isFile()) {
                    $name = $fileInfo->getFilename();
                    if ($name === '.htaccess' || $name === 'index.php') continue;
                    $abs = $fileInfo->getPathname();
                    $rel = 'uploads/' . ltrim(str_replace('\\', '/', substr($abs, strlen($uploadBase))), '/');
                    if ($zip->addFile($abs, $rel)) {
                        $filesAdded++;
                    }
                }
            }
        }

        $filename = 'tenant_module_FULL_backup_' . date('Ymd_His') . '.zip';
        $destPath = tm_export_dir() . '/' . $filename;
        if (!$zip->saveTo($destPath) || !is_file($destPath) || filesize($destPath) < 22) {
            throw new RuntimeException('Failed to create or verify full module ZIP archive.');
        }

        tm_superadmin_protected_log('export_entire_module_zip', [
            'zip_file'       => $filename,
            'size_bytes'     => filesize($destPath),
            'files_included' => $filesAdded,
            'row_counts'     => $rowCounts,
        ]);

        return [
            'filename'       => $filename,
            'filepath'       => $destPath,
            'size_bytes'     => filesize($destPath),
            'files_included' => $filesAdded,
            'row_counts'     => $rowCounts,
        ];
    }

    /**
     * Clear entire Tenant Management module (records, uploads, and optionally drop `tenants_*` tables).
     * Never drops or truncates shared tables (organizations, users, settings, admin_menus, etc.).
     */
    function tm_clear_entire_module(PDO $pdo, array $options): array
    {
        $clearRecords  = !empty($options['clear_records']);
        $deleteUploads = !empty($options['delete_uploads']);
        $dropTables    = !empty($options['drop_tables']);
        $backupFile    = (string)($options['backup_file'] ?? '');

        $summary = [
            'deleted_rows'  => [],
            'dropped_tables'=> [],
            'removed_files' => 0,
        ];

        // Discover any live table literally starting with `tenants_` cleanly from schema
        $allTenantsTables = [];
        try {
            $st = $pdo->prepare("
                SELECT TABLE_NAME FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'tenants\\_%'
            ");
            $st->execute();
            $found = $st->fetchAll(PDO::FETCH_COLUMN) ?: [];
            // Prioritize ordered list first, then any additional tenants_* tables
            foreach (tm_list_module_tables() as $ordered) {
                if (in_array($ordered, $found, true)) {
                    $allTenantsTables[] = $ordered;
                }
            }
            foreach ($found as $extra) {
                // Financial transaction audit is intentionally retained even during module cleanup.
                if ($extra === 'tenants_transaction_audit') continue;
                if (!in_array($extra, $allTenantsTables, true) && strpos($extra, 'tenants_') === 0) {
                    $allTenantsTables[] = $extra;
                }
            }
        } catch (Throwable $e) {
            $allTenantsTables = tm_list_module_tables();
        }

        if ($clearRecords && !$dropTables) {
            $pdo->beginTransaction();
            try {
                foreach ($allTenantsTables as $tbl) {
                    if ($tbl === 'tenants_transaction_audit') continue;
                    if (!tm_table_exists($pdo, $tbl)) continue;
                    $cnt = $pdo->exec("DELETE FROM `{$tbl}`");
                    $summary['deleted_rows'][$tbl] = (int)$cnt;
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }

        if ($deleteUploads) {
            $base = tm_upload_base_dir();
            foreach (@scandir($base) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..' || $entry === '.htaccess' || $entry === 'index.php') continue;
                $p = $base . '/' . $entry;
                if (is_dir($p)) {
                    $summary['removed_files'] += tm_rrmdir($p);
                } elseif (is_file($p)) {
                    if (@unlink($p)) $summary['removed_files']++;
                }
            }
        }

        if ($dropTables) {
            // Double-verify every identifier strictly begins with `tenants_` and is alphanumeric/underscore
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
            try {
                foreach ($allTenantsTables as $tbl) {
                    if ($tbl === 'tenants_transaction_audit') continue;
                    if (!preg_match('/^tenants_[a-zA-Z0-9_]+$/', $tbl)) {
                        continue; // Safety belt: never touch non-tenants_ tables
                    }
                    if (tm_table_exists($pdo, $tbl)) {
                        $pdo->exec("DROP TABLE IF EXISTS `{$tbl}`");
                        $summary['dropped_tables'][] = $tbl;
                    }
                }
            } finally {
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
            }
            // Prevent admin/index.php from auto-recreating dropped tables until admin explicitly reinstalls
            @file_put_contents(dirname(__DIR__) . '/.module_cleared', gmdate('c'));
        }

        tm_superadmin_protected_log('clear_entire_module', [
            'clear_records'  => $clearRecords,
            'delete_uploads' => $deleteUploads,
            'drop_tables'    => $dropTables,
            'backup_file'    => $backupFile,
            'summary'        => $summary,
        ]);

        return $summary;
    }
}
