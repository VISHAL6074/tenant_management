<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/api/config.php';
require_once __DIR__ . '/api/common/route_registry.php';
$ctx = tm_page_boot(__FILE__, 'API & Sync Manager', true);
$pdo = $GLOBALS['pdo'] ?? $pdo;
$notice = '';
$error = '';
$cfg = tm_api_get_config($pdo);
$modules = tm_api_default_modules();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    tm_enforce_post_csrf();
    $action = (string)($_POST['tm_api_action'] ?? '');
    try {
        if ($action === 'save_config') {
            $enabled = [];
            foreach ($modules as $slug => $label) $enabled[$slug] = isset($_POST['module_' . $slug]);
            $apiOn = isset($_POST['is_api_enabled']) ? 1 : 0;
            $authOn = isset($_POST['is_auth_enabled']) ? 1 : 0;
            $syncOn = isset($_POST['is_sync_enabled']) ? 1 : 0;
            $maintenance = isset($_POST['maintenance_mode']) ? 1 : 0;
            $message = trim((string)($_POST['maintenance_message'] ?? 'API is temporarily undergoing scheduled maintenance.'));
            $rate = max(10, min(3000, (int)($_POST['rate_limit_per_min'] ?? 120)));
            $accessTtl = max(300, min(86400, (int)($_POST['access_token_ttl_sec'] ?? 3600)));
            $refreshTtl = max(3600, min(7776000, (int)($_POST['refresh_token_ttl_sec'] ?? 2592000)));
            $pdo->prepare("UPDATE tenants_api_config SET is_api_enabled=?, is_auth_enabled=?, is_sync_enabled=?, maintenance_mode=?, maintenance_message=?, rate_limit_per_min=?, access_token_ttl_sec=?, refresh_token_ttl_sec=?, enabled_modules_json=? WHERE id=1")
                ->execute([$apiOn, $authOn, $syncOn, $maintenance, $message, $rate, $accessTtl, $refreshTtl, json_encode($enabled, JSON_UNESCAPED_UNICODE)]);
            $notice = 'API configuration saved successfully.';
            $cfg = tm_api_get_config($pdo);
        } elseif ($action === 'revoke_device') {
            $deviceId = (int)($_POST['device_id'] ?? 0);
            if ($deviceId <= 0) throw new RuntimeException('Invalid device selected.');
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE tenants_api_devices SET is_revoked=1 WHERE id=?')->execute([$deviceId]);
            $pdo->prepare('UPDATE tenants_api_tokens SET is_revoked=1 WHERE device_id=?')->execute([$deviceId]);
            $pdo->commit();
            $notice = 'Device access revoked. Its active API tokens are no longer valid.';
        } elseif ($action === 'enable_subscriber') {
            $sid = (int)($_POST['subscriber_id'] ?? 0);
            if ($sid <= 0) throw new RuntimeException('Choose a valid tenant subscriber.');
            $on = isset($_POST['subscriber_api_enabled']) ? 1 : 0;
            $pdo->prepare("INSERT INTO tenants_api_subscriber_access (subscriber_id,is_api_enabled) VALUES (?,?) ON DUPLICATE KEY UPDATE is_api_enabled=VALUES(is_api_enabled)")
                ->execute([$sid, $on]);
            $notice = 'Subscriber API access updated.';
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $e->getMessage();
    }
}

$cfg = tm_api_get_config($pdo);
$modsEnabled = $cfg['enabled_modules'] ?? [];
$baseUrl = tm_api_base_url();
$routes = tm_api_route_registry();
$stats = ['requests'=>0,'errors'=>0,'devices'=>0,'active_devices'=>0,'sync_batches'=>0,'conflicts'=>0];
$logs = $devices = $syncLogs = $subscribers = [];
try {
    $stats['requests'] = (int)$pdo->query('SELECT COUNT(*) FROM tenants_api_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)')->fetchColumn();
    $stats['errors'] = (int)$pdo->query('SELECT COUNT(*) FROM tenants_api_logs WHERE is_error=1 AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)')->fetchColumn();
    $stats['devices'] = (int)$pdo->query('SELECT COUNT(*) FROM tenants_api_devices')->fetchColumn();
    $stats['active_devices'] = (int)$pdo->query('SELECT COUNT(*) FROM tenants_api_devices WHERE is_revoked=0')->fetchColumn();
    $stats['sync_batches'] = (int)$pdo->query('SELECT COUNT(*) FROM tenants_sync_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)')->fetchColumn();
    $stats['conflicts'] = (int)$pdo->query('SELECT COALESCE(SUM(conflict_count),0) FROM tenants_sync_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)')->fetchColumn();
    $logs = $pdo->query('SELECT l.*, o.name AS subscriber_name FROM tenants_api_logs l LEFT JOIN organizations o ON o.id=l.subscriber_id ORDER BY l.id DESC LIMIT 30')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $devices = $pdo->query('SELECT d.*, o.name AS subscriber_name FROM tenants_api_devices d LEFT JOIN organizations o ON o.id=d.subscriber_id ORDER BY d.last_seen_at DESC, d.id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $syncLogs = $pdo->query('SELECT s.*, o.name AS subscriber_name FROM tenants_sync_logs s LEFT JOIN organizations o ON o.id=s.subscriber_id ORDER BY s.id DESC LIMIT 12')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $subscribers = $pdo->query("SELECT o.id,o.name,COALESCE(a.is_api_enabled,1) AS api_enabled FROM organizations o LEFT JOIN tenants_api_subscriber_access a ON a.subscriber_id=o.id WHERE o.business_type='tenants' ORDER BY o.name")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) { $error = $error ?: 'Monitoring data is not available yet. Run the Tenant Management schema migration and reload.'; }
?>
<div class="space-y-4 sm:space-y-6 pb-12">
    <?php tm_render_nav('tm_api_management', $ctx); ?>
    <div class="tm-card p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="min-w-0"><div class="flex items-center gap-2"><span class="w-9 h-9 rounded-xl bg-indigo-500/15 text-indigo-500 grid place-items-center"><i class="fas fa-plug-circle-bolt"></i></span><div><h2 class="text-sm sm:text-base font-extrabold">API &amp; Sync Manager</h2><p class="text-[11px] sm:text-xs text-[var(--text-secondary)]">Control the REST gateway, Flutter access, devices and offline synchronization</p></div></div></div>
        <div class="flex items-center gap-2 flex-wrap"><span class="tm-badge <?= !empty($cfg['is_api_enabled']) && empty($cfg['maintenance_mode']) ? 'bg-emerald-500/15 text-emerald-500' : 'bg-rose-500/15 text-rose-500' ?>"><i class="fas fa-circle text-[7px] mr-1"></i><?= !empty($cfg['is_api_enabled']) && empty($cfg['maintenance_mode']) ? 'Gateway Enabled' : 'Gateway Paused' ?></span><a class="tm-btn-secondary !py-2 !px-3 text-xs" href="<?= htmlspecialchars($baseUrl . '/health', ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener"><i class="fas fa-heart-pulse mr-1"></i>Health Check</a><a <?php echo tm_nav_href('tm_instructions'); ?> class="tm-btn-primary !py-2 !px-3 text-xs"><i class="fas fa-book-open mr-1"></i>Flutter API Guide</a></div>
    </div>
    <?php if ($notice): ?><div class="tm-card p-3 border border-emerald-500/30 bg-emerald-500/10 text-emerald-500 text-xs font-bold"><i class="fas fa-check-circle mr-2"></i><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <?php if ($error): ?><div class="tm-card p-3 border border-rose-500/30 bg-rose-500/10 text-rose-500 text-xs font-bold"><i class="fas fa-exclamation-circle mr-2"></i><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
        <?php foreach ([['API Requests · 24h',$stats['requests'],'fa-arrow-right-arrow-left','indigo'],['API Errors · 24h',$stats['errors'],'fa-triangle-exclamation','rose'],['Registered Devices',$stats['devices'],'fa-mobile-screen-button','sky'],['Active Devices',$stats['active_devices'],'fa-signal','emerald'],['Sync Batches · 7d',$stats['sync_batches'],'fa-rotate','violet'],['Sync Conflicts · 7d',$stats['conflicts'],'fa-code-branch','amber']] as $s): ?>
        <div class="tm-card p-3.5 sm:p-4"><div class="flex items-center justify-between gap-2"><span class="text-[10px] sm:text-[11px] font-bold text-[var(--text-secondary)]"><?= htmlspecialchars($s[0]) ?></span><i class="fas <?= $s[2] ?> text-<?= $s[3] ?>-500"></i></div><div class="text-xl sm:text-2xl font-black mt-1 tabular-nums"><?= number_format((int)$s[1]) ?></div></div>
        <?php endforeach; ?>
    </div>
    <div class="grid grid-cols-1 xl:grid-cols-5 gap-4">
        <section class="tm-card p-4 sm:p-5 xl:col-span-3">
            <div class="flex items-center justify-between gap-2 mb-4"><div><h3 class="text-sm font-extrabold">Gateway Configuration</h3><p class="text-[11px] text-[var(--text-secondary)] mt-1">Changes apply to API requests immediately.</p></div><span class="tm-badge bg-indigo-500/15 text-indigo-500">API <?= htmlspecialchars((string)$cfg['api_version']) ?></span></div>
            <form method="post" class="space-y-4"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($ctx['csrf']) ?>"><input type="hidden" name="tm_api_action" value="save_config">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <?php foreach ([['is_api_enabled','Enable API Gateway','Master switch for all API endpoints.'],['is_auth_enabled','Enable Authentication','Allow login and refresh-token operations.'],['is_sync_enabled','Enable Offline Sync','Allow Flutter devices to push and pull changes.'],['maintenance_mode','Maintenance Mode','Return a maintenance response from API endpoints.']] as [$key,$label,$desc]): ?>
                    <label class="flex items-start gap-3 p-3 rounded-xl border border-[var(--glass-border)] cursor-pointer"><input type="checkbox" name="<?= $key ?>" value="1" class="mt-1 accent-emerald-500" <?= !empty($cfg[$key]) ? 'checked' : '' ?>><span><b class="block text-xs"><?= $label ?></b><small class="block text-[10px] text-[var(--text-secondary)] mt-0.5"><?= $desc ?></small></span></label>
                    <?php endforeach; ?>
                </div>
                <div><label class="block text-[11px] font-bold mb-1">Maintenance Message</label><input name="maintenance_message" maxlength="255" class="tm-input" value="<?= htmlspecialchars((string)$cfg['maintenance_message'], ENT_QUOTES, 'UTF-8') ?>"></div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div><label class="block text-[11px] font-bold mb-1">Rate Limit / Minute</label><input type="number" min="10" max="3000" name="rate_limit_per_min" class="tm-input" value="<?= (int)$cfg['rate_limit_per_min'] ?>"></div>
                    <div><label class="block text-[11px] font-bold mb-1">Access Token (Seconds)</label><input type="number" min="300" max="86400" name="access_token_ttl_sec" class="tm-input" value="<?= (int)$cfg['access_token_ttl_sec'] ?>"></div>
                    <div><label class="block text-[11px] font-bold mb-1">Refresh Token (Seconds)</label><input type="number" min="3600" max="7776000" name="refresh_token_ttl_sec" class="tm-input" value="<?= (int)$cfg['refresh_token_ttl_sec'] ?>"></div>
                </div>
                <div><div class="text-xs font-extrabold mb-2">API Module Switches</div><div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <?php foreach ($modules as $slug=>$label): ?><label class="flex items-center justify-between gap-3 p-2.5 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)]"><span class="text-xs font-semibold"><?= htmlspecialchars($label) ?><small class="block text-[10px] text-[var(--text-secondary)]">/v1/<?= htmlspecialchars($slug) ?></small></span><input type="checkbox" name="module_<?= htmlspecialchars($slug) ?>" class="accent-emerald-500" <?= !empty($modsEnabled[$slug]) ? 'checked' : '' ?>></label><?php endforeach; ?>
                </div></div>
                <div class="flex justify-end"><button class="tm-btn-primary !py-2.5 !px-4 text-xs" type="submit"><i class="fas fa-floppy-disk mr-1"></i>Save API Configuration</button></div>
            </form>
        </section>
        <section class="tm-card p-4 sm:p-5 xl:col-span-2 space-y-3">
            <div><h3 class="text-sm font-extrabold">Connection Details</h3><p class="text-[11px] text-[var(--text-secondary)] mt-1">Use this base URL in the Flutter application.</p></div>
            <div class="rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)] p-3"><div class="text-[10px] font-bold text-[var(--text-secondary)] mb-1">API BASE URL</div><code class="text-[11px] break-all" id="tm-api-base-url"><?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?></code><button type="button" class="tm-btn-secondary !py-1.5 !px-2.5 text-[10px] mt-2" onclick="navigator.clipboard.writeText(document.getElementById('tm-api-base-url').textContent).then(()=>window.TmApp.toast('API URL copied'))"><i class="fas fa-copy mr-1"></i>Copy URL</button></div>
            <div class="grid grid-cols-2 gap-2"><div class="p-3 rounded-xl bg-[var(--bg-color)]"><div class="text-[10px] text-[var(--text-secondary)]">Schema Version</div><div class="text-sm font-black mt-1"><?= htmlspecialchars((string)$cfg['schema_version']) ?></div></div><div class="p-3 rounded-xl bg-[var(--bg-color)]"><div class="text-[10px] text-[var(--text-secondary)]">Endpoints</div><div class="text-sm font-black mt-1"><?= count($routes) ?></div></div></div>
            <div class="p-3 rounded-xl border border-[var(--glass-border)]"><div class="text-xs font-bold mb-1">Authentication</div><p class="text-[11px] text-[var(--text-secondary)]">Bearer access token in the <code>Authorization</code> header. Refresh tokens are rotated on refresh. Tokens are stored as hashes on the server.</p></div>
            <div class="p-3 rounded-xl border border-[var(--glass-border)]"><div class="text-xs font-bold mb-1">Offline Sync</div><p class="text-[11px] text-[var(--text-secondary)]">Register device → push queued operations → pull incremental changes → persist the returned cursor. Resolve conflicts explicitly.</p></div>
            <a <?php echo tm_nav_href('tm_instructions'); ?> class="tm-btn-secondary w-full text-center !py-2.5 text-xs">Open Flutter Integration Guide <i class="fas fa-arrow-right ml-1"></i></a>
        </section>
    </div>
    <section class="tm-card p-4 sm:p-5"><div class="flex items-center justify-between gap-2 mb-3"><div><h3 class="text-sm font-extrabold">Subscriber API Access</h3><p class="text-[11px] text-[var(--text-secondary)]">Enable or block mobile API login for individual tenant subscribers.</p></div><span class="tm-badge">Per subscriber</span></div><div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-2"><?php foreach ($subscribers as $sub): ?><form method="post" class="flex items-center justify-between gap-3 p-3 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)]"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($ctx['csrf']) ?>"><input type="hidden" name="tm_api_action" value="enable_subscriber"><input type="hidden" name="subscriber_id" value="<?= (int)$sub['id'] ?>"><span class="min-w-0"><b class="block text-xs truncate"><?= htmlspecialchars((string)$sub['name']) ?></b><small class="text-[10px] text-[var(--text-secondary)]">Subscriber #<?= (int)$sub['id'] ?></small></span><span class="flex items-center gap-2"><label class="text-[10px] font-bold"><?= (int)$sub['api_enabled'] ? 'Enabled' : 'Blocked' ?><input type="checkbox" name="subscriber_api_enabled" value="1" class="ml-1 accent-emerald-500" <?= (int)$sub['api_enabled'] ? 'checked' : '' ?>></label><button class="tm-btn-secondary !py-1.5 !px-2 text-[10px]">Save</button></span></form><?php endforeach; ?><?php if (!$subscribers): ?><p class="text-xs text-[var(--text-secondary)]">No tenant subscribers found.</p><?php endif; ?></div></section>
    <section class="tm-card p-4 sm:p-5"><div class="flex items-center justify-between mb-3"><div><h3 class="text-sm font-extrabold">Registered Flutter Devices</h3><p class="text-[11px] text-[var(--text-secondary)]">Revoke a device to invalidate its active tokens.</p></div><span class="tm-badge"><?= count($devices) ?> shown</span></div>
        <div class="overflow-x-auto"><table class="w-full text-left text-xs min-w-[760px]"><thead><tr class="text-[10px] text-[var(--text-secondary)] border-b border-[var(--glass-border)]"><th class="p-2">Device</th><th class="p-2">Subscriber</th><th class="p-2">Platform / Version</th><th class="p-2">Last Seen</th><th class="p-2">Status</th><th class="p-2 text-right">Action</th></tr></thead><tbody class="divide-y divide-[var(--glass-border)]">
        <?php foreach ($devices as $d): ?><tr><td class="p-2"><b><?= htmlspecialchars((string)$d['device_name']) ?></b><small class="block text-[10px] text-[var(--text-secondary)]"><?= htmlspecialchars((string)$d['device_uuid']) ?></small></td><td class="p-2"><?= htmlspecialchars((string)$d['subscriber_name']) ?></td><td class="p-2"><?= htmlspecialchars((string)$d['platform']) ?> · <?= htmlspecialchars((string)$d['app_version']) ?></td><td class="p-2"><?= htmlspecialchars((string)($d['last_seen_at'] ?: 'Never')) ?></td><td class="p-2"><?= (int)$d['is_revoked'] ? '<span class="tm-badge bg-rose-500/15 text-rose-500">Revoked</span>' : '<span class="tm-badge bg-emerald-500/15 text-emerald-500">Active</span>' ?></td><td class="p-2 text-right"><?php if (!(int)$d['is_revoked']): ?><form method="post" onsubmit="return confirm('Revoke this device and all its API tokens?')"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($ctx['csrf']) ?>"><input type="hidden" name="tm_api_action" value="revoke_device"><input type="hidden" name="device_id" value="<?= (int)$d['id'] ?>"><button class="tm-btn-secondary !py-1 !px-2 text-[10px] !text-rose-500">Revoke</button></form><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?>
        <?php if (!$devices): ?><tr><td colspan="6" class="p-6 text-center text-[var(--text-secondary)]">No mobile devices registered yet.</td></tr><?php endif; ?></tbody></table></div>
    </section>
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <section class="tm-card p-4 sm:p-5"><h3 class="text-sm font-extrabold mb-3">Recent API Requests</h3><div class="space-y-2 max-h-[420px] overflow-auto"><?php foreach ($logs as $l): ?><div class="flex items-center gap-2 p-2 rounded-xl bg-[var(--bg-color)]"><span class="tm-badge <?= (int)$l['http_status'] >= 400 ? 'bg-rose-500/15 text-rose-500' : 'bg-emerald-500/15 text-emerald-500' ?>"><?= (int)$l['http_status'] ?></span><div class="min-w-0 flex-1"><div class="text-[11px] font-bold truncate"><?= htmlspecialchars((string)$l['http_method']) ?> <?= htmlspecialchars((string)$l['endpoint']) ?></div><div class="text-[10px] text-[var(--text-secondary)] truncate"><?= htmlspecialchars((string)($l['subscriber_name'] ?: 'Unknown subscriber')) ?> · <?= htmlspecialchars((string)$l['module_slug']) ?> · <?= (int)$l['duration_ms'] ?> ms</div></div><span class="text-[9px] text-[var(--text-secondary)] shrink-0"><?= htmlspecialchars((string)$l['created_at']) ?></span></div><?php endforeach; ?><?php if (!$logs): ?><p class="text-xs text-[var(--text-secondary)] py-5 text-center">No API requests recorded yet.</p><?php endif; ?></div></section>
        <section class="tm-card p-4 sm:p-5"><h3 class="text-sm font-extrabold mb-3">Recent Synchronization Batches</h3><div class="space-y-2 max-h-[420px] overflow-auto"><?php foreach ($syncLogs as $s): ?><div class="p-3 rounded-xl bg-[var(--bg-color)]"><div class="flex items-center justify-between gap-2"><b class="text-xs"><?= htmlspecialchars(ucfirst((string)$s['direction'])) ?> · <?= htmlspecialchars((string)$s['subscriber_name']) ?></b><span class="text-[10px] text-[var(--text-secondary)]"><?= htmlspecialchars((string)$s['created_at']) ?></span></div><div class="flex gap-3 mt-2 text-[10px] text-[var(--text-secondary)]"><span>Batch <?= (int)$s['batch_size'] ?></span><span class="text-emerald-500">Applied <?= (int)$s['applied_count'] ?></span><span class="text-amber-500">Conflicts <?= (int)$s['conflict_count'] ?></span><span class="text-rose-500">Errors <?= (int)$s['error_count'] ?></span></div></div><?php endforeach; ?><?php if (!$syncLogs): ?><p class="text-xs text-[var(--text-secondary)] py-5 text-center">No sync activity recorded yet.</p><?php endif; ?></div></section>
    </div>
</div>
<script>if(window.TmApp){window.TmApp.init({ajaxBase:<?= json_encode($ctx['ajax_base']) ?>,csrf:<?= json_encode($ctx['csrf']) ?>,subscriberId:<?= json_encode($ctx['subscriber_id']) ?>});}</script>
<?php tm_page_footer($ctx); ?>
