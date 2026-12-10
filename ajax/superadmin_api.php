<?php
/**
 * admin/tenant_management/ajax/superadmin_api.php
 * Superadmin-Only Tenant Subscriber Lifecycle, Stats & Module Data Management API.
 */

require_once __DIR__ . '/../../../db_connect.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../migrations/schema.php';
require_once __DIR__ . '/../includes/data_lifecycle.php';

global $pdo, $conn;
tm_require_superadmin(true);
tm_enforce_post_csrf(true);

$action = (string)($_REQUEST['action'] ?? 'list_subscribers');

try {
    if ($action === 'reinstall_schema' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $flag = dirname(__DIR__) . '/.module_cleared';
        if (file_exists($flag)) @unlink($flag);
        tm_init_schema($pdo, true);
        tm_superadmin_protected_log('reinstall_module_schema', []);
        tm_json(['ok' => true, 'message' => 'Tenant Management database tables and menus initialized.']);
    }

    if ($action === 'list_subscribers') {
        $hasTables = tm_table_exists($pdo, 'tenants_properties');
        $rows = $pdo->query("
            SELECT o.id, o.name, o.description, o.validity_date, o.business_type,
                   COALESCE(o.subscriber_status, 'active') AS subscriber_status,
                   o.created_at,
                   u.id AS admin_user_id, u.email AS admin_email, u.phone AS admin_phone, u.full_name AS admin_name, u.status AS user_status
            FROM organizations o
            LEFT JOIN users u ON u.id = o.admin_user_id OR (o.admin_user_id IS NULL AND u.organization_id = o.id AND u.role = 'tenantowner')
            WHERE o.business_type = 'tenants'
            ORDER BY o.id DESC
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Attach subscriber-specific operational & financial stats
        foreach ($rows as &$r) {
            $sid = (int)$r['id'];
            if ($hasTables) {
                $st = $pdo->prepare("
                    SELECT
                        (SELECT COUNT(*) FROM tenants_properties WHERE subscriber_id = ? AND is_archived = 0) AS properties_cnt,
                        (SELECT COUNT(*) FROM tenants_floors WHERE subscriber_id = ? AND is_archived = 0) AS floors_cnt,
                        (SELECT COUNT(*) FROM tenants_rooms WHERE subscriber_id = ? AND is_archived = 0) AS rooms_cnt,
                        (SELECT COUNT(*) FROM tenants_renters WHERE subscriber_id = ? AND status = 'active') AS renters_cnt,
                        (SELECT COALESCE(SUM(remaining_balance),0) FROM tenants_rent_history WHERE subscriber_id = ? AND deleted_at IS NULL AND remaining_balance > 0) AS outstanding_rent,
                        (SELECT COALESCE(SUM(amount_received),0) FROM tenants_rent_payments WHERE subscriber_id = ?) AS total_received
                ");
                $st->execute([$sid, $sid, $sid, $sid, $sid, $sid]);
                $stats = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            } else {
                $stats = ['properties_cnt'=>0,'floors_cnt'=>0,'rooms_cnt'=>0,'renters_cnt'=>0,'outstanding_rent'=>0,'total_received'=>0];
            }
            $r['stats'] = $stats;
        }
        unset($r);

        // Overall module stats for data management screen
        $modStats = [
            'tables_present' => $hasTables,
            'subscribers'    => count($rows),
            'properties'     => $hasTables ? (int)$pdo->query("SELECT COUNT(*) FROM tenants_properties")->fetchColumn() : 0,
            'rooms'          => $hasTables ? (int)$pdo->query("SELECT COUNT(*) FROM tenants_rooms")->fetchColumn() : 0,
            'renters'        => $hasTables ? (int)$pdo->query("SELECT COUNT(*) FROM tenants_renters")->fetchColumn() : 0,
            'payments'       => $hasTables ? (int)$pdo->query("SELECT COUNT(*) FROM tenants_rent_payments")->fetchColumn() : 0,
        ];

        tm_json(['ok' => true, 'subscribers' => $rows, 'module_stats' => $modStats]);
    }

    if ($action === 'create_subscriber' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        tm_init_schema($pdo);
        $orgName  = trim((string)($_POST['org_name'] ?? ''));
        $desc     = trim((string)($_POST['description'] ?? ''));
        $email    = trim((string)($_POST['admin_email'] ?? ''));
        $phone    = trim((string)($_POST['admin_phone'] ?? ''));
        $password = (string)($_POST['admin_password'] ?? '');
        $validity = !empty($_POST['validity_date']) ? trim((string)$_POST['validity_date']) : null;

        if ($orgName === '' || $email === '' || strlen($password) < 6) {
            tm_json(['ok' => false, 'error' => 'Organization Name, Admin Email, and Password (min 6 chars) are required.'], 400);
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare("INSERT INTO organizations (name, description, validity_date, business_type, subscriber_status) VALUES (?, ?, ?, 'tenants', 'active')")
                ->execute([$orgName, $desc, $validity]);
            $orgId = (int)$pdo->lastInsertId();

            $uid = sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x', mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0x0fff) | 0x4000, mt_rand(0, 0x3fff) | 0x8000, mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff));
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $fullName = $orgName . ' Admin';

            $pdo->prepare("INSERT INTO users (id, organization_id, email, phone, password_hash, full_name, role, status) VALUES (?, ?, ?, ?, ?, ?, 'tenantowner', 'active')")
                ->execute([$uid, $orgId, $email, $phone ?: null, $hash, $fullName]);

            $pdo->prepare("UPDATE organizations SET admin_user_id = ? WHERE id = ?")->execute([$uid, $orgId]);
            $pdo->prepare("INSERT IGNORE INTO tenants_settings (subscriber_id, business_name, business_phone, business_email) VALUES (?, ?, ?, ?)")
                ->execute([$orgId, $orgName, $phone, $email]);

            $pdo->commit();
            tm_superadmin_protected_log('create_tenant_subscriber', ['subscriber_id' => $orgId, 'name' => $orgName, 'email' => $email]);
            tm_json(['ok' => true, 'subscriber_id' => $orgId]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    if ($action === 'update_subscriber' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $orgId    = (int)($_POST['id'] ?? 0);
        $orgName  = trim((string)($_POST['org_name'] ?? ''));
        $desc     = trim((string)($_POST['description'] ?? ''));
        $email    = trim((string)($_POST['admin_email'] ?? ''));
        $phone    = trim((string)($_POST['admin_phone'] ?? ''));
        $validity = !empty($_POST['validity_date']) ? trim((string)$_POST['validity_date']) : null;
        if ($orgId <= 0 || $orgName === '') tm_json(['ok' => false, 'error' => 'Valid subscriber & name required.'], 400);

        $pdo->prepare("UPDATE organizations SET name = ?, description = ?, validity_date = ? WHERE id = ? AND business_type = 'tenants'")
            ->execute([$orgName, $desc, $validity, $orgId]);

        if ($email !== '') {
            $pdo->prepare("UPDATE users SET email = ?, phone = ? WHERE organization_id = ? AND role = 'tenantowner'")
                ->execute([$email, $phone ?: null, $orgId]);
        }
        tm_json(['ok' => true]);
    }

    if ($action === 'toggle_subscriber_status' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $orgId = (int)($_POST['id'] ?? 0);
        $state = tm_pick_enum($_POST['subscriber_status'] ?? null, ['active', 'on_hold', 'suspended'], 'active');
        $userStatus = ($state === 'active') ? 'active' : 'suspended';

        $pdo->prepare("UPDATE organizations SET subscriber_status = ? WHERE id = ? AND business_type = 'tenants'")
            ->execute([$state, $orgId]);
        $pdo->prepare("UPDATE users SET status = ? WHERE organization_id = ?")
            ->execute([$userStatus, $orgId]);

        tm_superadmin_protected_log('toggle_subscriber_status', ['subscriber_id' => $orgId, 'state' => $state]);
        tm_json(['ok' => true]);
    }

    if ($action === 'reset_credentials' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $orgId = (int)($_POST['id'] ?? 0);
        $pass  = (string)($_POST['new_password'] ?? '');
        if ($orgId <= 0 || strlen($pass) < 6) {
            tm_json(['ok' => false, 'error' => 'New password must be at least 6 characters.'], 400);
        }
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE users SET password_hash = ? WHERE organization_id = ? AND role IN ('tenantowner', 'admin')")
            ->execute([$hash, $orgId]);

        tm_superadmin_protected_log('reset_subscriber_credentials', ['subscriber_id' => $orgId]);
        tm_json(['ok' => true]);
    }

    if ($action === 'delete_subscriber_account' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $orgId = (int)($_POST['id'] ?? 0);
        if ($orgId <= 0) tm_json(['ok' => false, 'error' => 'Subscriber ID required.'], 400);

        // Automatically export ZIP backup before account removal
        $backup = tm_export_subscriber_zip($pdo, $orgId);
        tm_delete_subscriber_module_data($pdo, $orgId, ['export_verified' => true, 'backup_file' => $backup['filename']]);

        $pdo->prepare("UPDATE organizations SET admin_user_id = NULL WHERE id = ?")->execute([$orgId]);
        $pdo->prepare("DELETE FROM users WHERE organization_id = ?")->execute([$orgId]);
        $pdo->prepare("DELETE FROM organizations WHERE id = ? AND business_type = 'tenants'")->execute([$orgId]);

        tm_superadmin_protected_log('delete_subscriber_account', ['subscriber_id' => $orgId, 'backup_file' => $backup['filename']]);
        tm_json(['ok' => true, 'backup_file' => $backup['filename']]);
    }

    if ($action === 'export_subscriber_zip' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $orgId = (int)($_POST['id'] ?? 0);
        if ($orgId <= 0) tm_json(['ok' => false, 'error' => 'Select a subscriber first.'], 400);
        $exp = tm_export_subscriber_zip($pdo, $orgId);
        tm_json([
            'ok'             => true,
            'filename'       => $exp['filename'],
            'size_bytes'     => $exp['size_bytes'],
            'files_included' => $exp['files_included'],
            'row_counts'     => $exp['row_counts'],
        ]);
    }

    if ($action === 'delete_subscriber_module_data' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $orgId = (int)($_POST['id'] ?? 0);
        $mode  = (string)($_POST['mode'] ?? 'export_and_delete');
        $confirmPhrase = trim((string)($_POST['confirm_phrase'] ?? ''));

        if ($orgId <= 0) tm_json(['ok' => false, 'error' => 'Select a subscriber.'], 400);
        if ($mode === 'delete_only' && $confirmPhrase !== 'DELETE SUBSCRIBER DATA') {
            tm_json(['ok' => false, 'error' => "Type exact confirmation phrase: DELETE SUBSCRIBER DATA"], 400);
        }

        $backupFile = '';
        $verified = false;
        if ($mode === 'export_and_delete') {
            $exp = tm_export_subscriber_zip($pdo, $orgId);
            $backupFile = $exp['filename'];
            $verified = true;
        }

        $del = tm_delete_subscriber_module_data($pdo, $orgId, [
            'export_verified' => $verified,
            'backup_file'     => $backupFile,
        ]);

        tm_json(['ok' => true, 'backup_file' => $backupFile, 'deleted' => $del]);
    }

    if ($action === 'export_entire_module_zip' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $exp = tm_export_entire_module_zip($pdo);
        tm_json([
            'ok'             => true,
            'filename'       => $exp['filename'],
            'size_bytes'     => $exp['size_bytes'],
            'files_included' => $exp['files_included'],
            'row_counts'     => $exp['row_counts'],
        ]);
    }

    if ($action === 'clear_entire_module' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $mode          = (string)($_POST['mode'] ?? 'export_and_delete');
        $confirmPhrase = trim((string)($_POST['confirm_phrase'] ?? ''));
        $dropTables    = !empty($_POST['drop_tables']);
        $deleteUploads = !empty($_POST['delete_uploads']);

        if ($confirmPhrase !== 'CLEAR TENANT MODULE') {
            tm_json(['ok' => false, 'error' => "Type exact confirmation phrase: CLEAR TENANT MODULE"], 400);
        }

        $backupFile = '';
        if ($mode === 'export_and_delete') {
            $exp = tm_export_entire_module_zip($pdo);
            $backupFile = $exp['filename'];
        }

        $res = tm_clear_entire_module($pdo, [
            'clear_records'  => true,
            'delete_uploads' => $deleteUploads,
            'drop_tables'    => $dropTables,
            'backup_file'    => $backupFile,
        ]);

        if ($dropTables) {
            // Remove tm_* menus safely (only module menus)
            try {
                $pdo->exec("DELETE FROM admin_menus WHERE slug LIKE 'tm\\_%'");
            } catch (Throwable $e) {}
        }

        tm_json(['ok' => true, 'backup_file' => $backupFile, 'summary' => $res]);
    }

    if ($action === 'list_audit_logs') {
        $logFile = dirname(__DIR__) . '/protected_logs/superadmin_audit.jsonl';
        $entries = [];
        if (is_file($logFile)) {
            $lines = @file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach (array_reverse(array_slice($lines, -40)) as $ln) {
                $dec = json_decode($ln, true);
                if (is_array($dec)) $entries[] = $dec;
            }
        }
        tm_json(['ok' => true, 'logs' => $entries]);
    }

    tm_json(['ok' => false, 'error' => 'Unsupported superadmin action.'], 400);
} catch (Throwable $e) {
    tm_json(['ok' => false, 'error' => $e->getMessage()], 500);
}
