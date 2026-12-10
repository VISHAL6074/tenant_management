<?php
/**
 * admin/tenant_management/includes/security.php
 * Authentication, Superadmin & Strict Subscriber Isolation, CSRF, and Audit Logging.
 */

if (!defined('TM_SECURITY_LOADED')) {
    define('TM_SECURITY_LOADED', true);

    function tm_ensure_session(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
    }

    function tm_current_user_id(): string
    {
        tm_ensure_session();
        return (string)($_SESSION['id'] ?? $_SESSION['user_id'] ?? '');
    }

    function tm_current_role(): string
    {
        tm_ensure_session();
        return strtolower(trim((string)($_SESSION['role'] ?? '')));
    }

    function tm_is_superadmin(): bool
    {
        tm_ensure_session();
        $uid = tm_current_user_id();
        if ($uid === '') {
            return false;
        }
        $role = tm_current_role();
        $orgId = $_SESSION['organization_id'] ?? null;
        return ($role === 'superadmin' || ($role === 'admin' && empty($orgId)));
    }

    function tm_is_authorized_module_role(): bool
    {
        if (tm_is_superadmin()) {
            return true;
        }
        $role = tm_current_role();
        $orgId = $_SESSION['organization_id'] ?? null;
        return !empty($orgId) && in_array($role, ['tenantowner', 'admin', 'staff'], true);
    }

    function tm_pick_enum($val, array $allowed, string $default): string
    {
        $v = (string)($val ?? $default);
        return in_array($v, $allowed, true) ? $v : $default;
    }

    function tm_json(array $payload, int $statusCode = 200): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    function tm_csrf_token(): string
    {
        tm_ensure_session();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string)$_SESSION['csrf_token'];
    }

    function tm_verify_csrf(?string $token): bool
    {
        tm_ensure_session();
        $sessionTok = (string)($_SESSION['csrf_token'] ?? '');
        if ($sessionTok === '' || !$token) {
            return false;
        }
        return hash_equals($sessionTok, (string)$token);
    }

    function tm_enforce_post_csrf(bool $jsonResponse = true): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return;
        }
        $tok = (string)($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!tm_verify_csrf($tok)) {
            if ($jsonResponse) {
                tm_json(['ok' => false, 'error' => 'Invalid CSRF security token. Please refresh and try again.'], 403);
            }
            http_response_code(403);
            die('Invalid CSRF token.');
        }
    }

    function tm_require_login(bool $jsonResponse = false): void
    {
        tm_ensure_session();
        if (tm_current_user_id() === '' || !tm_is_authorized_module_role()) {
            if ($jsonResponse) {
                tm_json(['ok' => false, 'error' => 'Unauthorized access to Tenant Management module.'], 403);
            }
            echo "<div class='p-6 text-center text-rose-500 font-bold'>403 Access Denied: Tenant Management access required.</div>";
            exit;
        }
    }

    function tm_require_superadmin(bool $jsonResponse = false): void
    {
        tm_ensure_session();
        if (!tm_is_superadmin()) {
            if ($jsonResponse) {
                tm_json(['ok' => false, 'error' => 'Superadmin privileges are required for this operation.'], 403);
            }
            echo "<div class='p-6 text-center text-rose-500 font-bold'>403 Forbidden: Superadmin access only.</div>";
            exit;
        }
    }

    /**
     * Resolve effective subscriber_id with strict isolation.
     * - Org users (tenantowner/staff/org admin) are locked strictly to their own session organization_id.
     *   Any tampered ?subscriber_id= / POST subscriber_id mismatch is rejected or ignored.
     * - Superadmin can inspect/act on any selected tenant subscriber via viewing_org_id or explicit parameter.
     */
    function tm_resolve_subscriber_id(PDO $pdo, bool $jsonResponse = false): ?int
    {
        tm_require_login($jsonResponse);
        tm_ensure_session();

        if (!tm_is_superadmin()) {
            $sessionOrgId = (int)($_SESSION['organization_id'] ?? 0);
            if ($sessionOrgId <= 0) {
                if ($jsonResponse) {
                    tm_json(['ok' => false, 'error' => 'Missing subscriber organization context.'], 403);
                }
                return null;
            }
            // Reject explicit cross-tenant tampering attempts
            $requested = $_REQUEST['subscriber_id'] ?? null;
            if ($requested !== null && $requested !== '' && (int)$requested !== $sessionOrgId) {
                if ($jsonResponse) {
                    tm_json(['ok' => false, 'error' => 'Cross-subscriber access violation denied.'], 403);
                }
                return $sessionOrgId;
            }
            return $sessionOrgId;
        }

        // Superadmin resolution: explicit switch / param / viewing_org_id / first active 'tenants' subscriber
        if (!empty($_GET['switch_sub'])) {
            $sid = (int)$_GET['switch_sub'];
            if ($sid > 0) {
                $_SESSION['viewing_org_id'] = $sid;
            }
        }
        $candidate = $_REQUEST['subscriber_id'] ?? ($_SESSION['viewing_org_id'] ?? null);
        if ($candidate !== null && $candidate !== '' && (int)$candidate > 0) {
            return (int)$candidate;
        }

        // Auto-select first tenant subscriber if one exists so superadmin can immediately inspect
        try {
            $st = $pdo->query("SELECT id FROM organizations WHERE business_type = 'tenants' ORDER BY id ASC LIMIT 1");
            $firstId = $st ? $st->fetchColumn() : false;
            if ($firstId) {
                return (int)$firstId;
            }
        } catch (Throwable $e) {
            // Mock or empty fallback
        }
        return null;
    }

    /**
     * Operational audit trail stored inside tenants_audit_logs
     */
    /** Validate an operator PIN before a protected financial action. */
    function tm_require_transaction_pin(PDO $pdo, int $subscriberId, string $pin, string $username = ''): void
    {
        tm_ensure_session();
        $st=$pdo->prepare("SELECT transaction_pin_enabled FROM tenants_settings WHERE subscriber_id=? LIMIT 1");$st->execute([$subscriberId]);
        $pinEnabled=(int)$st->fetchColumn();$username=strtolower(trim($username));
        if($username===''){if($pinEnabled)throw new RuntimeException('A transaction username and four-digit PIN are required.');unset($_SESSION['tm_transaction_actor']);return;}
        if(!preg_match('/^[a-z0-9_.-]{3,80}$/',$username))throw new RuntimeException('Invalid transaction username.');
        $st=$pdo->prepare("SELECT username,display_name,pin_hash FROM tenants_transaction_users WHERE subscriber_id=? AND username=? AND is_enabled=1 LIMIT 1");$st->execute([$subscriberId,$username]);$operator=$st->fetch(PDO::FETCH_ASSOC);
        if(!$operator)throw new RuntimeException('Transaction user is not found or is disabled.');
        if($pinEnabled&&!preg_match('/^\d{4}$/',$pin))throw new RuntimeException('A valid four-digit transaction PIN is required.');
        if($pinEnabled&&!password_verify($pin,(string)$operator['pin_hash']))throw new RuntimeException('Transaction username/PIN is incorrect.');
        $_SESSION['tm_transaction_actor']=['username'=>(string)$operator['username'],'display_name'=>(string)$operator['display_name'],'verified_at'=>time(),'subscriber_id'=>$subscriberId,'pin_verified'=>(bool)$pinEnabled];
        return;
    }

    /** Append-only structured transaction audit record. */
    function tm_financial_audit(PDO $pdo, int $subscriberId, ?int $tenantId, string $tenantName, string $type, float $amount, string $status, array $before = [], array $after = [], string $notes = ''): void
    {
        $actor=$_SESSION['tm_transaction_actor']??['username'=>(string)($_SESSION['username']??$_SESSION['email']??''),'display_name'=>(string)($_SESSION['name']??$_SESSION['full_name']??$_SESSION['username']??'')];
        $uuid=sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',random_int(0,65535),random_int(0,65535),random_int(0,65535),(random_int(0,4095)|0x4000),(random_int(0,16383)|0x8000),random_int(0,65535),random_int(0,65535),random_int(0,65535));
        $st=$pdo->prepare("INSERT INTO tenants_transaction_audit (transaction_uuid,subscriber_id,tenant_id,tenant_name,transaction_type,amount,transaction_status,actor_username,actor_display_name,actor_user_id,previous_values_json,updated_values_json,notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $st->execute([$uuid,$subscriberId,$tenantId,$tenantName,$type,round($amount,2),$status,(string)($actor['username']??''),(string)($actor['display_name']??''),tm_current_user_id(),json_encode($before,JSON_UNESCAPED_UNICODE),json_encode($after,JSON_UNESCAPED_UNICODE),$notes]);
    }

    function tm_audit_log(PDO $pdo, ?int $subscriberId, string $actionType, string $entityType, $entityId = '', array $details = []): void
    {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO tenants_audit_logs (subscriber_id, actor_user_id, actor_role, action_type, entity_type, entity_id, details_json, ip_address)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $subscriberId,
                tm_current_user_id(),
                tm_current_role(),
                $actionType,
                $entityType,
                (string)$entityId,
                json_encode($details, JSON_UNESCAPED_UNICODE),
                (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            ]);
            // Mirror every operational audit event into the structured, append-only transaction register.
            if ($subscriberId !== null) {
                try {
                    $tenantId = 0; $tenantName = '';
                    if ($entityType === 'renter' && is_numeric($entityId)) $tenantId = (int)$entityId;
                    if (!$tenantId && !empty($details['renter_id'])) $tenantId = (int)$details['renter_id'];
                    if ($tenantId > 0) {
                        $qTenant=$pdo->prepare("SELECT full_name FROM tenants_renters WHERE id=? AND subscriber_id=? LIMIT 1");
                        $qTenant->execute([$tenantId,$subscriberId]); $tenantName=(string)($qTenant->fetchColumn() ?: '');
                    }
                    $actor=$_SESSION['tm_transaction_actor'] ?? ['username'=>(string)($_SESSION['username'] ?? $_SESSION['email'] ?? ''),'display_name'=>(string)($_SESSION['name'] ?? $_SESSION['full_name'] ?? $_SESSION['username'] ?? '')];
                    $amount=0.0; foreach(['amount','amount_received','total','monthly_rent','security_deposit','advance_payment'] as $ak){if(isset($details[$ak])&&is_numeric($details[$ak])){$amount=(float)$details[$ak];break;}}
                    $uuid=sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',random_int(0,65535),random_int(0,65535),random_int(0,65535),(random_int(0,4095)|0x4000),(random_int(0,16383)|0x8000),random_int(0,65535),random_int(0,65535),random_int(0,65535));
                    $qAudit=$pdo->prepare("INSERT INTO tenants_transaction_audit (transaction_uuid,subscriber_id,tenant_id,tenant_name,transaction_type,amount,transaction_status,actor_username,actor_display_name,actor_user_id,previous_values_json,updated_values_json,notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
                    $qAudit->execute([$uuid,$subscriberId,$tenantId?:null,$tenantName,$actionType,$amount,'completed',(string)($actor['username']??''),(string)($actor['display_name']??''),tm_current_user_id(),json_encode($details['previous_values']??[],JSON_UNESCAPED_UNICODE),json_encode($details['updated_values']??$details,JSON_UNESCAPED_UNICODE),'Operational audit mirror']);
                } catch (Throwable $auditMirrorError) { /* legacy audit remains authoritative if structured mirror cannot be written */ }
            }
        } catch (Throwable $e) {
            // Do not break primary workflow on non-critical audit log failure
        }
    }

    /**
     * Protected external Superadmin Audit Log outside tenants_* tables so destructive cleanups survive DB drops.
     */
    function tm_superadmin_protected_log(string $actionType, array $details = []): void
    {
        $dir = dirname(__DIR__) . '/protected_logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $htaccess = $dir . '/.htaccess';
        if (!file_exists($htaccess)) {
            @file_put_contents($htaccess, "Order allow,deny\nDeny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n");
        }
        $entry = [
            'timestamp'     => gmdate('c'),
            'actor_user_id' => tm_current_user_id(),
            'actor_email'   => (string)($_SESSION['email'] ?? ''),
            'actor_role'    => tm_current_role(),
            'ip_address'    => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            'action_type'   => $actionType,
            'details'       => $details,
        ];
        @file_put_contents(
            $dir . '/superadmin_audit.jsonl',
            json_encode($entry, JSON_UNESCAPED_UNICODE) . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
    }
}
