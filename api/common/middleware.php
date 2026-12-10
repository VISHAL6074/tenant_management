<?php
/**
 * admin/tenant_management/api/common/middleware.php
 * Bearer Token Auth, Rate Limiting, Brute-Force Protection,
 * Global/Module/Subscriber Gates, and API Request Logging.
 */

if (!defined('TM_API_MIDDLEWARE_LOADED')) {
    define('TM_API_MIDDLEWARE_LOADED', true);

    require_once __DIR__ . '/../config.php';
    require_once __DIR__ . '/response.php';

    function tm_api_get_bearer_token(): string
    {
        $hdr = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if ($hdr === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $k => $v) {
                if (strcasecmp((string)$k, 'Authorization') === 0) {
                    $hdr = (string)$v;
                    break;
                }
            }
        }
        if (preg_match('/^\s*Bearer\s+(.+)$/i', $hdr, $m)) {
            return trim($m[1]);
        }
        return trim((string)($_GET['token'] ?? ''));
    }

    function tm_api_rate_check(PDO $pdo, string $bucketKey, int $limitPerMin): void
    {
        if ($limitPerMin <= 0) {
            return;
        }
        $now = time();
        $winStart = (int)(floor($now / 60) * 60);
        try {
            $st = $pdo->prepare("SELECT window_start, hit_count FROM tenants_api_rate_limits WHERE rate_key = ? LIMIT 1");
            $st->execute([$bucketKey]);
            $row = $st->fetch(PDO::FETCH_ASSOC);

            if (!$row || (int)$row['window_start'] < $winStart) {
                $pdo->prepare("
                    INSERT INTO tenants_api_rate_limits (rate_key, window_start, hit_count)
                    VALUES (?, ?, 1)
                    ON DUPLICATE KEY UPDATE window_start = ?, hit_count = 1
                ")->execute([$bucketKey, $winStart, $winStart]);
                return;
            }

            $hits = (int)$row['hit_count'] + 1;
            $pdo->prepare("UPDATE tenants_api_rate_limits SET hit_count = ? WHERE rate_key = ?")
                ->execute([$hits, $bucketKey]);

            if ($hits > $limitPerMin) {
                if (!headers_sent()) {
                    header('Retry-After: ' . max(1, ($winStart + 60) - $now));
                }
                tm_api_error('API rate limit exceeded. Try again shortly.', 429, 'RATE_LIMIT_EXCEEDED');
            }
        } catch (TmApiHaltedException $e) {
            throw $e;
        } catch (Throwable $e) {
            // SQLite shim compatibility for ON DUPLICATE KEY UPDATE
            try {
                $st = $pdo->prepare("SELECT window_start, hit_count FROM tenants_api_rate_limits WHERE rate_key = ? LIMIT 1");
                $st->execute([$bucketKey]);
                $row = $st->fetch(PDO::FETCH_ASSOC);
                if (!$row) {
                    $pdo->prepare("INSERT INTO tenants_api_rate_limits (rate_key, window_start, hit_count) VALUES (?, ?, 1)")
                        ->execute([$bucketKey, $winStart]);
                } elseif ((int)$row['window_start'] < $winStart) {
                    $pdo->prepare("UPDATE tenants_api_rate_limits SET window_start = ?, hit_count = 1 WHERE rate_key = ?")
                        ->execute([$winStart, $bucketKey]);
                } else {
                    $hits = (int)$row['hit_count'] + 1;
                    $pdo->prepare("UPDATE tenants_api_rate_limits SET hit_count = ? WHERE rate_key = ?")
                        ->execute([$hits, $bucketKey]);
                    if ($hits > $limitPerMin) {
                        tm_api_error('API rate limit exceeded. Try again shortly.', 429, 'RATE_LIMIT_EXCEEDED');
                    }
                }
            } catch (TmApiHaltedException $ex) {
                throw $ex;
            } catch (Throwable $ignored) {}
        }
    }

    function tm_api_enforce_gates(PDO $pdo, string $moduleSlug, bool $requireAuth = true): array
    {
        $startedAt = microtime(true);
        $cfg = tm_api_get_config($pdo);

        $logCtx = [
            'subscriber_id' => null,
            'user_id'       => '',
            'device_id'     => null,
            'module_slug'   => $moduleSlug,
        ];

        $GLOBALS['tm_api_log_cb'] = static function (int $status, string $errCode = '') use ($pdo, &$logCtx, $startedAt): void {
            try {
                $dur = (int)round((microtime(true) - $startedAt) * 1000);
                $ep  = (string)($_GET['route'] ?? $_SERVER['PATH_INFO'] ?? $_SERVER['REQUEST_URI'] ?? '');
                $pdo->prepare("
                    INSERT INTO tenants_api_logs (
                        subscriber_id, user_id, device_id, module_slug, endpoint, http_method, http_status, duration_ms, is_error, error_code, ip_address
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ")->execute([
                    $logCtx['subscriber_id'],
                    $logCtx['user_id'],
                    $logCtx['device_id'],
                    $logCtx['module_slug'],
                    mb_substr($ep, 0, 175),
                    strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')),
                    $status,
                    $dur,
                    $status >= 400 ? 1 : 0,
                    mb_substr($errCode, 0, 58),
                    (string)($_SERVER['REMOTE_ADDR'] ?? ''),
                ]);
            } catch (Throwable $e) {
            }
        };

        // 1. Global API Switch & Maintenance Mode
        if (empty($cfg['is_api_enabled'])) {
            tm_api_error('Tenant Management API is currently disabled by administrator.', 503, 'API_DISABLED');
        }
        if (!empty($cfg['maintenance_mode'])) {
            tm_api_error((string)($cfg['maintenance_message'] ?: 'API is in maintenance mode.'), 503, 'MAINTENANCE_MODE');
        }
        if ($moduleSlug === 'auth' && empty($cfg['is_auth_enabled'])) {
            tm_api_error('API authentication is temporarily disabled.', 503, 'AUTH_DISABLED');
        }
        if ($moduleSlug === 'sync' && empty($cfg['is_sync_enabled'])) {
            tm_api_error('Offline synchronization endpoint is currently disabled.', 503, 'SYNC_DISABLED');
        }

        // 2. Module-level permission check
        $mods = $cfg['enabled_modules'] ?? [];
        if ($moduleSlug !== '' && isset($mods[$moduleSlug]) && !$mods[$moduleSlug]) {
            tm_api_error("The '{$moduleSlug}' API module is disabled.", 403, 'MODULE_DISABLED');
        }

        // 3. IP-level Rate Limit Check
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $limit = (int)($cfg['rate_limit_per_min'] ?? 120);
        if ($moduleSlug === 'auth') {
            tm_api_rate_check($pdo, 'auth_ip_' . sha1($ip), min(30, max(10, $limit)));
        }

        if (!$requireAuth) {
            return ['cfg' => $cfg, 'subscriber_id' => null, 'user' => null, 'device' => null, 'token' => null];
        }

        // 4. Bearer Token Validation
        $rawToken = tm_api_get_bearer_token();
        if ($rawToken === '') {
            tm_api_error('Authentication token is required (Authorization: Bearer <token>).', 401, 'TOKEN_MISSING');
        }
        $tokenHash = hash('sha256', $rawToken);

        $st = $pdo->prepare("
            SELECT t.*, d.id AS dev_row_id, d.device_uuid, d.device_name, d.platform, d.is_revoked AS device_revoked
            FROM tenants_api_tokens t
            LEFT JOIN tenants_api_devices d ON d.id = t.device_id
            WHERE t.token_hash = ?
            LIMIT 1
        ");
        $st->execute([$tokenHash]);
        $tok = $st->fetch(PDO::FETCH_ASSOC);

        if (!$tok) {
            tm_api_error('Invalid API access token.', 401, 'TOKEN_INVALID');
        }
        if ((int)$tok['is_revoked'] === 1 || (!empty($tok['dev_row_id']) && (int)$tok['device_revoked'] === 1)) {
            tm_api_error('Access token or device session has been revoked.', 401, 'TOKEN_REVOKED');
        }
        if (strtotime((string)$tok['expires_at']) < time()) {
            tm_api_error('Access token has expired. Use refresh token.', 401, 'TOKEN_EXPIRED');
        }

        // Verify User & Role still active
        $stU = $pdo->prepare("SELECT id, email, full_name, role, organization_id, status FROM users WHERE id = ? LIMIT 1");
        $stU->execute([(string)$tok['user_id']]);
        $user = $stU->fetch(PDO::FETCH_ASSOC);
        if (!$user || strtolower((string)$user['status']) !== 'active') {
            tm_api_error('User account is suspended or does not exist.', 403, 'USER_INACTIVE');
        }

        $role = strtolower(trim((string)$user['role']));
        $isSuper = ($role === 'superadmin' || ($role === 'admin' && empty($user['organization_id'])));

        // Resolve Subscriber strictly from Token / Organization
        $subscriberId = (int)$tok['subscriber_id'];
        if ($isSuper && !empty($_SERVER['HTTP_X_SUBSCRIBER_ID'])) {
            $subscriberId = (int)$_SERVER['HTTP_X_SUBSCRIBER_ID'];
        }
        if ($subscriberId <= 0) {
            tm_api_error('No active tenant subscriber context associated with token.', 403, 'SUBSCRIBER_MISSING');
        }

        // Prevent subscriber user tampering with subscriber_id param or header
        if (!$isSuper) {
            $suppliedSub = $_SERVER['HTTP_X_SUBSCRIBER_ID'] ?? $_GET['subscriber_id'] ?? null;
            if ($suppliedSub !== null && $suppliedSub !== '' && (int)$suppliedSub !== $subscriberId) {
                tm_api_error('Cross-subscriber access violation denied.', 403, 'CROSS_SUBSCRIBER_DENIED');
            }
        }

        // Verify Organization active status & Per-Subscriber API Gate
        $stO = $pdo->prepare("SELECT id, name, business_type, subscriber_status FROM organizations WHERE id = ? LIMIT 1");
        $stO->execute([$subscriberId]);
        $org = $stO->fetch(PDO::FETCH_ASSOC);
        if (!$org) {
            tm_api_error('Subscriber organization not found.', 404, 'SUBSCRIBER_NOT_FOUND');
        }
        $subStatus = strtolower((string)($org['subscriber_status'] ?? 'active'));
        if ($subStatus === 'suspended' || $subStatus === 'on_hold') {
            tm_api_error('Subscriber account is ' . str_replace('_', ' ', $subStatus) . '.', 403, 'SUBSCRIBER_SUSPENDED');
        }

        $stSubGate = $pdo->prepare("SELECT * FROM tenants_api_subscriber_access WHERE subscriber_id = ? LIMIT 1");
        $stSubGate->execute([$subscriberId]);
        $subGate = $stSubGate->fetch(PDO::FETCH_ASSOC);
        if ($subGate) {
            if ((int)$subGate['is_api_enabled'] === 0) {
                tm_api_error('API access is disabled for this subscriber.', 403, 'SUBSCRIBER_API_DISABLED');
            }
            if (!empty($subGate['rate_limit_override'])) {
                $limit = (int)$subGate['rate_limit_override'];
            }
            if (!empty($subGate['allowed_modules_json'])) {
                $subMods = json_decode((string)$subGate['allowed_modules_json'], true);
                if (is_array($subMods) && isset($subMods[$moduleSlug]) && !$subMods[$moduleSlug]) {
                    tm_api_error("Module '{$moduleSlug}' is disabled for this subscriber.", 403, 'SUBSCRIBER_MODULE_DISABLED');
                }
            }
        }

        // Apply per-subscriber rate limit
        tm_api_rate_check($pdo, 'sub_' . $subscriberId, $limit);

        // Update token & device last-seen timestamps
        $nowSql = date('Y-m-d H:i:s');
        try {
            $pdo->prepare("UPDATE tenants_api_tokens SET last_used_at = ? WHERE id = ?")->execute([$nowSql, (int)$tok['id']]);
            if (!empty($tok['dev_row_id'])) {
                $pdo->prepare("UPDATE tenants_api_devices SET last_seen_at = ? WHERE id = ?")->execute([$nowSql, (int)$tok['dev_row_id']]);
            }
        } catch (Throwable $e) {}

        // Populate PHP session context minimally for reused core helpers (`tm_current_user_id()`, `tm_current_role()`)
        $_SESSION['id']              = (string)$user['id'];
        $_SESSION['user_id']         = (string)$user['id'];
        $_SESSION['role']            = (string)$user['role'];
        $_SESSION['email']           = (string)$user['email'];
        $_SESSION['organization_id'] = $subscriberId;

        $logCtx['subscriber_id'] = $subscriberId;
        $logCtx['user_id']       = (string)$user['id'];
        $logCtx['device_id']     = !empty($tok['dev_row_id']) ? (int)$tok['dev_row_id'] : null;

        return [
            'cfg'           => $cfg,
            'subscriber_id' => $subscriberId,
            'organization'  => $org,
            'user'          => $user,
            'is_superadmin' => $isSuper,
            'device_id'     => $logCtx['device_id'],
            'device_uuid'   => (string)($tok['device_uuid'] ?? ''),
            'token_id'      => (int)$tok['id'],
        ];
    }
}
