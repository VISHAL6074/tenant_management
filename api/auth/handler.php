<?php
/**
 * admin/tenant_management/api/auth/handler.php
 * Flutter Mobile Authentication: Login, Token Refresh, Logout & Profile.
 */

function tm_api_issue_token_pair(PDO $pdo, array $cfg, int $subscriberId, array $user, ?int $deviceId): array
{
    $accessToken  = 'tma_' . bin2hex(random_bytes(28));
    $refreshToken = 'tmr_' . bin2hex(random_bytes(32));
    $now = time();
    $accTtl = max(300, (int)($cfg['access_token_ttl_sec'] ?? 3600));
    $refTtl = max(3600, (int)($cfg['refresh_token_ttl_sec'] ?? 2592000));

    $expSql    = date('Y-m-d H:i:s', $now + $accTtl);
    $refExpSql = date('Y-m-d H:i:s', $now + $refTtl);

    $pdo->prepare("
        INSERT INTO tenants_api_tokens (
            subscriber_id, user_id, user_role, device_id, token_hash, refresh_token_hash, expires_at, refresh_expires_at, ip_address
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ")->execute([
        $subscriberId,
        (string)$user['id'],
        (string)$user['role'],
        $deviceId,
        hash('sha256', $accessToken),
        hash('sha256', $refreshToken),
        $expSql,
        $refExpSql,
        (string)($_SERVER['REMOTE_ADDR'] ?? ''),
    ]);

    return [
        'access_token'             => $accessToken,
        'refresh_token'            => $refreshToken,
        'token_type'               => 'Bearer',
        'expires_in'               => $accTtl,
        'expires_at'               => gmdate('c', $now + $accTtl),
        'refresh_expires_at'       => gmdate('c', $now + $refTtl),
    ];
}

function tm_api_upsert_device(PDO $pdo, int $subscriberId, string $userId, array $input): ?int
{
    $devUuid = tm_api_clean_str($input['device_uuid'] ?? ($_SERVER['HTTP_X_DEVICE_ID'] ?? ''), 100);
    if ($devUuid === '') {
        $devUuid = 'dev_' . sha1((string)($_SERVER['HTTP_USER_AGENT'] ?? 'flutter') . '|' . $userId);
    }
    $devName = tm_api_clean_str($input['device_name'] ?? 'Mobile Device', 120) ?: 'Mobile Device';
    $plat    = tm_pick_enum($input['platform'] ?? null, ['android', 'ios', 'web', 'other'], 'android');
    $appVer  = tm_api_clean_str($input['app_version'] ?? ($_SERVER['HTTP_X_APP_VERSION'] ?? '1.0.0'), 40);
    $pushTok = tm_api_clean_str($input['push_token'] ?? '', 255);
    $nowSql  = date('Y-m-d H:i:s');

    $st = $pdo->prepare("SELECT id, is_revoked FROM tenants_api_devices WHERE subscriber_id = ? AND user_id = ? AND device_uuid = ? LIMIT 1");
    $st->execute([$subscriberId, $userId, $devUuid]);
    $ex = $st->fetch(PDO::FETCH_ASSOC);

    if ($ex) {
        if ((int)$ex['is_revoked'] === 1) {
            tm_api_error('This device has been revoked by administrator.', 403, 'DEVICE_REVOKED');
        }
        $pdo->prepare("UPDATE tenants_api_devices SET device_name=?, platform=?, app_version=?, push_token=?, last_seen_at=? WHERE id=?")
            ->execute([$devName, $plat, $appVer, $pushTok ?: null, $nowSql, (int)$ex['id']]);
        return (int)$ex['id'];
    }

    $pdo->prepare("
        INSERT INTO tenants_api_devices (subscriber_id, user_id, device_uuid, device_name, platform, app_version, push_token, last_seen_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ")->execute([$subscriberId, $userId, $devUuid, $devName, $plat, $appVer, $pushTok, $nowSql]);
    return (int)$pdo->lastInsertId();
}

function tm_api_handle_auth(PDO $pdo, string $method, array $segments): void
{
    $action = $segments[1] ?? '';

    if ($action === 'login' && $method === 'POST') {
        $ctx = tm_api_enforce_gates($pdo, 'auth', false);
        $in  = tm_api_read_input();

        $email    = strtolower(trim((string)($in['email'] ?? '')));
        $password = (string)($in['password'] ?? '');
        if ($email === '' || $password === '') {
            tm_api_error('Email and password are required.', 422, 'VALIDATION_ERROR');
        }

        // Brute-force gate by email
        tm_api_rate_check($pdo, 'login_email_' . sha1($email), 12);

        $st = $pdo->prepare("SELECT * FROM users WHERE LOWER(email) = ? LIMIT 1");
        $st->execute([$email]);
        $user = $st->fetch(PDO::FETCH_ASSOC);

        if (!$user || !password_verify($password, (string)$user['password_hash'])) {
            tm_api_error('Invalid email or password.', 401, 'INVALID_CREDENTIALS');
        }
        if (strtolower((string)$user['status']) !== 'active') {
            tm_api_error('User account is suspended.', 403, 'USER_INACTIVE');
        }

        $role = strtolower(trim((string)$user['role']));
        $isSuper = ($role === 'superadmin' || ($role === 'admin' && empty($user['organization_id'])));

        if (!$isSuper && !in_array($role, ['tenantowner', 'admin', 'staff'], true)) {
            tm_api_error('Your role does not have Tenant Management access.', 403, 'ROLE_FORBIDDEN');
        }

        $subscriberId = (int)($user['organization_id'] ?? 0);
        if ($isSuper && !empty($in['subscriber_id'])) {
            $subscriberId = (int)$in['subscriber_id'];
        } elseif ($isSuper && $subscriberId <= 0) {
            $firstSub = $pdo->query("SELECT id FROM organizations WHERE business_type = 'tenants' ORDER BY id ASC LIMIT 1")->fetchColumn();
            $subscriberId = (int)($firstSub ?: 0);
        }

        if ($subscriberId <= 0) {
            tm_api_error('No Tenant subscriber organization assigned to this account.', 403, 'SUBSCRIBER_MISSING');
        }

        $stOrg = $pdo->prepare("SELECT id, name, business_type, subscriber_status, validity_date FROM organizations WHERE id = ? LIMIT 1");
        $stOrg->execute([$subscriberId]);
        $org = $stOrg->fetch(PDO::FETCH_ASSOC);
        if (!$org) {
            tm_api_error('Subscriber organization not found.', 404, 'SUBSCRIBER_NOT_FOUND');
        }
        $subSt = strtolower((string)($org['subscriber_status'] ?? 'active'));
        if ($subSt === 'suspended' || $subSt === 'on_hold') {
            tm_api_error('Subscriber account is currently ' . str_replace('_', ' ', $subSt) . '.', 403, 'SUBSCRIBER_SUSPENDED');
        }

        // Check per-subscriber API gate
        $stGate = $pdo->prepare("SELECT is_api_enabled FROM tenants_api_subscriber_access WHERE subscriber_id = ? LIMIT 1");
        $stGate->execute([$subscriberId]);
        $gateVal = $stGate->fetchColumn();
        if ($gateVal !== false && (int)$gateVal === 0) {
            tm_api_error('Mobile API access is disabled for this subscriber.', 403, 'SUBSCRIBER_API_DISABLED');
        }

        $deviceId = tm_api_upsert_device($pdo, $subscriberId, (string)$user['id'], $in);
        $tokens   = tm_api_issue_token_pair($pdo, $ctx['cfg'], $subscriberId, $user, $deviceId);
        $settings = tm_get_settings($pdo, $subscriberId);

        $_SESSION['id']              = (string)$user['id'];
        $_SESSION['role']            = (string)$user['role'];
        $_SESSION['organization_id'] = $subscriberId;
        tm_audit_log($pdo, $subscriberId, 'api_login', 'device', (string)$deviceId, ['platform' => $in['platform'] ?? 'android']);

        tm_api_ok([
            'tokens' => $tokens,
            'user' => [
                'id'        => (string)$user['id'],
                'email'     => (string)$user['email'],
                'full_name' => (string)$user['full_name'],
                'role'      => $role,
                'is_superadmin' => $isSuper,
            ],
            'subscriber' => [
                'id'            => (int)$org['id'],
                'name'          => (string)$org['name'],
                'business_type' => (string)$org['business_type'],
                'status'        => $subSt,
                'validity_date' => $org['validity_date'] ?? null,
            ],
            'device_id' => $deviceId,
            'settings'  => $settings,
            'api_config' => [
                'api_version'     => $ctx['cfg']['api_version'],
                'schema_version'  => $ctx['cfg']['schema_version'],
                'is_sync_enabled' => (bool)$ctx['cfg']['is_sync_enabled'],
                'enabled_modules' => $ctx['cfg']['enabled_modules'],
            ],
        ], 'Authenticated successfully', 200);
    }

    if ($action === 'refresh' && $method === 'POST') {
        $ctx = tm_api_enforce_gates($pdo, 'auth', false);
        $in  = tm_api_read_input();
        $ref = trim((string)($in['refresh_token'] ?? ''));
        if ($ref === '') {
            tm_api_error('refresh_token is required.', 422, 'VALIDATION_ERROR');
        }

        $st = $pdo->prepare("
            SELECT t.*, d.is_revoked AS dev_revoked
            FROM tenants_api_tokens t
            LEFT JOIN tenants_api_devices d ON d.id = t.device_id
            WHERE t.refresh_token_hash = ? LIMIT 1
        ");
        $st->execute([hash('sha256', $ref)]);
        $oldTok = $st->fetch(PDO::FETCH_ASSOC);

        if (!$oldTok || (int)$oldTok['is_revoked'] === 1 || (!empty($oldTok['device_id']) && (int)$oldTok['dev_revoked'] === 1)) {
            tm_api_error('Invalid or revoked refresh token.', 401, 'REFRESH_TOKEN_INVALID');
        }
        if (strtotime((string)$oldTok['refresh_expires_at']) < time()) {
            tm_api_error('Refresh token expired. Please log in again.', 401, 'REFRESH_TOKEN_EXPIRED');
        }

        $stU = $pdo->prepare("SELECT * FROM users WHERE id = ? AND status = 'active' LIMIT 1");
        $stU->execute([(string)$oldTok['user_id']]);
        $user = $stU->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            tm_api_error('User account inactive.', 403, 'USER_INACTIVE');
        }

        // Rotate token pair cleanly (revoke old token row, issue fresh pair)
        $pdo->prepare("UPDATE tenants_api_tokens SET is_revoked = 1 WHERE id = ?")->execute([(int)$oldTok['id']]);
        $tokens = tm_api_issue_token_pair($pdo, $ctx['cfg'], (int)$oldTok['subscriber_id'], $user, $oldTok['device_id'] ? (int)$oldTok['device_id'] : null);

        tm_api_ok(['tokens' => $tokens], 'Token refreshed successfully');
    }

    if ($action === 'logout' && $method === 'POST') {
        $ctx = tm_api_enforce_gates($pdo, 'auth', true);
        $pdo->prepare("UPDATE tenants_api_tokens SET is_revoked = 1 WHERE id = ?")->execute([(int)$ctx['token_id']]);
        tm_audit_log($pdo, (int)$ctx['subscriber_id'], 'api_logout', 'token', (string)$ctx['token_id']);
        tm_api_ok(['logged_out' => true], 'Logged out cleanly');
    }

    if ($action === 'me' && $method === 'GET') {
        $ctx = tm_api_enforce_gates($pdo, 'auth', true);
        $subId = (int)$ctx['subscriber_id'];
        $settings = tm_get_settings($pdo, $subId);
        tm_api_ok([
            'user' => [
                'id'            => (string)$ctx['user']['id'],
                'email'         => (string)$ctx['user']['email'],
                'full_name'     => (string)$ctx['user']['full_name'],
                'role'          => (string)$ctx['user']['role'],
                'is_superadmin' => $ctx['is_superadmin'],
            ],
            'subscriber' => $ctx['organization'],
            'device_id'  => $ctx['device_id'],
            'settings'   => $settings,
            'api_config' => [
                'api_version'     => $ctx['cfg']['api_version'],
                'schema_version'  => $ctx['cfg']['schema_version'],
                'is_sync_enabled' => (bool)$ctx['cfg']['is_sync_enabled'],
                'enabled_modules' => $ctx['cfg']['enabled_modules'],
            ],
        ], 'Profile retrieved');
    }

    tm_api_error('Unsupported auth route.', 404, 'ROUTE_NOT_FOUND');
}
