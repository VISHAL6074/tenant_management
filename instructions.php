<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/api/config.php';
require_once __DIR__ . '/api/common/route_registry.php';
$ctx = tm_page_boot(__FILE__, 'Flutter API Guide', true);
$baseUrl = tm_api_base_url();
$routes = tm_api_route_registry();
$groups = [];
foreach ($routes as $route) $groups[$route['module']][] = $route;
$moduleNames = tm_api_default_modules();
?>
<div class="space-y-4 sm:space-y-6 pb-12">
    <?php tm_render_nav('tm_instructions', $ctx); ?>
    <div class="tm-card p-4 sm:p-6 relative overflow-hidden"><div class="absolute -right-10 -top-12 w-48 h-48 rounded-full bg-indigo-500/10 blur-3xl pointer-events-none"></div><div class="relative flex flex-col lg:flex-row lg:items-center justify-between gap-4"><div class="max-w-3xl"><div class="inline-flex items-center gap-2 text-[10px] font-black tracking-widest uppercase text-indigo-500 mb-2"><i class="fas fa-mobile-screen-button"></i> Flutter Developer Documentation</div><h2 class="text-xl sm:text-2xl font-black">Flutter API Integration Guide</h2><p class="text-xs sm:text-sm text-[var(--text-secondary)] mt-2 leading-relaxed">Build the Tenant Management mobile app against the existing REST API. This guide documents the current route registry, bearer authentication, tenant isolation and offline-first sync contract.</p></div><div class="flex gap-2 flex-wrap"><a <?php echo tm_nav_href('tm_api_management'); ?> class="tm-btn-secondary !py-2 !px-3 text-xs"><i class="fas fa-sliders mr-1"></i>API Manager</a><button type="button" class="tm-btn-primary !py-2 !px-3 text-xs" onclick="window.print()"><i class="fas fa-print mr-1"></i>Print Guide</button></div></div></div>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div class="tm-card p-4"><div class="text-[10px] font-bold text-[var(--text-secondary)]">API BASE URL</div><code id="tm-guide-base" class="block text-[11px] break-all mt-2"><?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?></code><button class="tm-btn-secondary !py-1.5 !px-2.5 text-[10px] mt-2" onclick="navigator.clipboard.writeText(document.getElementById('tm-guide-base').textContent).then(()=>window.TmApp.toast('Base URL copied'))"><i class="fas fa-copy mr-1"></i>Copy</button></div>
        <div class="tm-card p-4"><div class="text-[10px] font-bold text-[var(--text-secondary)]">CURRENT API VERSION</div><div class="text-2xl font-black mt-2">v1</div><div class="text-[10px] text-[var(--text-secondary)]">All documented endpoints are under /v1</div></div>
        <div class="tm-card p-4"><div class="text-[10px] font-bold text-[var(--text-secondary)]">REGISTERED ENDPOINTS</div><div class="text-2xl font-black mt-2"><?= count($routes) ?></div><div class="text-[10px] text-[var(--text-secondary)]">Generated from api/common/route_registry.php</div></div>
    </div>
    <section class="tm-card p-4 sm:p-5"><h3 class="text-sm font-extrabold mb-3">1. API Contract &amp; Security</h3><div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs"><div class="rounded-xl bg-[var(--bg-color)] p-3"><b>Base URL</b><p class="text-[var(--text-secondary)] mt-1">Append the endpoint path to the base URL shown above. Use HTTPS in production.</p></div><div class="rounded-xl bg-[var(--bg-color)] p-3"><b>Authentication</b><p class="text-[var(--text-secondary)] mt-1">Send <code>Authorization: Bearer ACCESS_TOKEN</code> on protected routes. Never ship credentials or tokens in source control.</p></div><div class="rounded-xl bg-[var(--bg-color)] p-3"><b>JSON Headers</b><p class="text-[var(--text-secondary)] mt-1"><code>Accept: application/json</code> and <code>Content-Type: application/json</code> for JSON bodies. Multipart upload uses the platform-generated boundary.</p></div><div class="rounded-xl bg-[var(--bg-color)] p-3"><b>Subscriber Isolation</b><p class="text-[var(--text-secondary)] mt-1">The subscriber is resolved from the authenticated token. Do not trust a subscriber ID supplied by a normal tenant user.</p></div><div class="rounded-xl bg-[var(--bg-color)] p-3"><b>Token Lifecycle</b><p class="text-[var(--text-secondary)] mt-1">Access tokens expire. Refresh tokens are rotated. Store both in secure storage and replace both values after refresh.</p></div><div class="rounded-xl bg-[var(--bg-color)] p-3"><b>Version Conflicts</b><p class="text-[var(--text-secondary)] mt-1">For mutable records, persist <code>sync_version</code> and send <code>base_version</code> where supported. Handle HTTP 409 as a conflict, not a generic retry.</p></div></div>
        <div class="mt-4"><div class="text-xs font-extrabold mb-2">Standard response envelope</div><pre class="text-[10px] sm:text-xs overflow-x-auto rounded-xl bg-slate-950 text-slate-100 p-3">{
  "success": true,
  "message": "Request completed.",
  "data": { }
}</pre><p class="text-[10px] text-[var(--text-secondary)] mt-2">The login response returns its token pair inside <code>data.tokens</code>. Binary document downloads return a file stream rather than a JSON envelope.</p></div>
    </section>
    <section class="tm-card p-4 sm:p-5"><h3 class="text-sm font-extrabold mb-3">2. Screen-to-API Module Mapping</h3><p class="text-[11px] text-[var(--text-secondary)] mb-3">The existing browser dashboard keeps its current session-based AJAX workflow. Flutter uses the REST endpoints below for the same tenant business data, without changing the existing PHP page layout or login flow.</p><div class="overflow-x-auto"><table class="w-full min-w-[560px] text-left text-xs"><thead><tr class="border-b border-[var(--glass-border)] text-[10px] text-[var(--text-secondary)]"><th class="p-2">Tenant Management Screen</th><th class="p-2">Flutter REST Resources</th></tr></thead><tbody class="divide-y divide-[var(--glass-border)]"><?php foreach ([['Dashboard','/v1/dashboard, /v1/notifications'],['Properties & Floors','/v1/properties, /v1/floors'],['Rooms & Bulk Add','/v1/units, /v1/units/bulk'],['Renters & Renter Profile','/v1/tenants, /v1/documents'],['Allocations & Agreements','/v1/agreements'],['Rent Ledger & Settlement','/v1/payments/ledger, /v1/payments/preview, /v1/payments/settle'],['Electricity','/v1/payments/electricity'],['Additional Charges & Discounts','/v1/charges, /v1/charges/types, /v1/charges/rules'],['Rent History & Reports','/v1/reports, /v1/reports/rent-history'],['Subscriber Billing Settings','/v1/settings'],['Offline Queue & Device Sync','/v1/sync/*']] as $mapping): ?><tr><td class="p-2 font-bold"><?= htmlspecialchars($mapping[0]) ?></td><td class="p-2 text-[var(--text-secondary)]"><code><?= htmlspecialchars($mapping[1]) ?></code></td></tr><?php endforeach; ?></tbody></table></div><p class="text-[10px] text-[var(--text-secondary)] mt-3">Subscriber creation and destructive data-cleanup tools are superadmin portal operations; they are intentionally not exposed as tenant mobile API resources.</p><p class="text-[10px] text-[var(--text-secondary)] mt-2">Rent settlement is FIFO: missing invoices are generated from the renter’s move-in month through the selected month, and receipts are always applied to the oldest outstanding month first. The <code>settle_odd_days_first</code> setting prorates the move-in month using remaining days, then returns to full calendar-month billing.</p></section>
    <section class="tm-card p-4 sm:p-5"><h3 class="text-sm font-extrabold mb-3">3. Login &amp; Token Handling</h3><div class="flex flex-wrap items-center gap-2 mb-3"><span class="tm-badge bg-emerald-500/15 text-emerald-500">POST</span><code class="text-xs">/v1/auth/login</code><span class="text-[10px] text-[var(--text-secondary)]">Public route</span></div><p class="text-xs text-[var(--text-secondary)] mb-3">Login creates or updates the device record and issues access and refresh tokens. Actual response shape follows the current auth handler.</p>
<pre class="text-[10px] sm:text-xs overflow-x-auto rounded-xl bg-slate-950 text-slate-100 p-3">{
  "email": "owner@example.com",
  "password": "YOUR_PASSWORD",
  "device_uuid": "stable-installation-uuid",
  "device_name": "My Android Phone",
  "platform": "android",
  "app_version": "1.0.0"
}</pre>
<pre class="text-[10px] sm:text-xs overflow-x-auto rounded-xl bg-slate-950 text-slate-100 p-3 mt-2">{
  "success": true,
  "data": {
    "tokens": {
      "access_token": "tma_...",
      "refresh_token": "tmr_...",
      "token_type": "Bearer",
      "expires_in": 3600
    },
    "user": { "id": "...", "email": "...", "role": "tenantowner" },
    "subscriber": { "id": 2, "name": "..." },
    "device_id": 1,
    "settings": {},
    "api_config": { "api_version": "v1", "schema_version": "2026.12.1" }
  }
}</pre>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mt-3"><div class="rounded-xl bg-[var(--bg-color)] p-3"><b class="text-xs">Refresh</b><p class="text-[11px] text-[var(--text-secondary)] mt-1">POST <code>/v1/auth/refresh</code> with <code>{"refresh_token":"tmr_...","device_uuid":"..."}</code>. Replace both stored tokens with the rotated pair.</p></div><div class="rounded-xl bg-[var(--bg-color)] p-3"><b class="text-xs">Logout</b><p class="text-[11px] text-[var(--text-secondary)] mt-1">POST <code>/v1/auth/logout</code> with bearer token. Optional body <code>{"all_devices":false}</code>.</p></div><div class="rounded-xl bg-[var(--bg-color)] p-3"><b class="text-xs">Current User</b><p class="text-[11px] text-[var(--text-secondary)] mt-1">GET <code>/v1/auth/me</code> returns profile, organization, subscriber context and enabled modules.</p></div><div class="rounded-xl bg-[var(--bg-color)] p-3"><b class="text-xs">Register / Update Device</b><p class="text-[11px] text-[var(--text-secondary)] mt-1">POST <code>/v1/sync/register-device</code> with device UUID, platform, app version and optional push token.</p></div></div>
    </section>
    <section class="tm-card p-4 sm:p-5"><h3 class="text-sm font-extrabold mb-2">4. Flutter Client Foundation (Dio)</h3><p class="text-[11px] text-[var(--text-secondary)] mb-3">Example foundation: adapt package versions to your Flutter SDK. Keep API base URL in build configuration, not as an editable login-screen field.</p>
<pre class="text-[10px] sm:text-xs overflow-x-auto rounded-xl bg-slate-950 text-slate-100 p-3">// pubspec.yaml dependencies (select compatible current versions)
// dio, flutter_secure_storage, sqflite, path, connectivity_plus, uuid

class ApiClient {
  ApiClient(this.baseUrl, this.storage) {
    dio = Dio(BaseOptions(
      baseUrl: baseUrl,
      connectTimeout: const Duration(seconds: 20),
      receiveTimeout: const Duration(seconds: 30),
      headers: {'Accept': 'application/json'},
    ));
    dio.interceptors.add(InterceptorsWrapper(
      onRequest: (options, handler) async {
        final token = await storage.read(key: 'access_token');
        if (token != null) {
          options.headers['Authorization'] = 'Bearer $token';
        }
        handler.next(options);
      },
      onError: (error, handler) async {
        // On 401: perform a single refresh-token rotation,
        // save both new tokens, then retry the original request once.
        // If refresh fails, clear credentials and require login.
        handler.next(error);
      },
    ));
  }
  final String baseUrl;
  final FlutterSecureStorage storage;
  late final Dio dio;

  Future&lt;Map&lt;String, dynamic&gt;&gt; getJson(String path,
      [Map&lt;String, dynamic&gt;? query]) async {
    final response = await dio.get(path, queryParameters: query);
    return Map&lt;String, dynamic&gt;.from(response.data as Map);
  }

  Future&lt;Map&lt;String, dynamic&gt;&gt; postJson(
      String path, Map&lt;String, dynamic&gt; body) async {
    final response = await dio.post(path, data: body);
    return Map&lt;String, dynamic&gt;.from(response.data as Map);
  }
}</pre>
    </section>
    <section class="tm-card p-4 sm:p-5"><h3 class="text-sm font-extrabold mb-3">5. Offline-First Local Data &amp; Sync Sequence</h3><div class="grid grid-cols-1 md:grid-cols-2 gap-3"><div class="rounded-xl bg-[var(--bg-color)] p-3"><b class="text-xs">Local database</b><ul class="list-disc pl-4 mt-2 space-y-1 text-[11px] text-[var(--text-secondary)]"><li>Store properties, floors, rooms, renters, agreements, charges and permitted finance records locally.</li><li>Keep server ID, client UUID, sync version, updated timestamp and deleted/tombstone state.</li><li>Store outbound operations in a durable queue; never rely on in-memory queues.</li><li>Use SQLite transactions when applying a downloaded batch.</li></ul></div><div class="rounded-xl bg-[var(--bg-color)] p-3"><b class="text-xs">Recommended operation order</b><ol class="list-decimal pl-4 mt-2 space-y-1 text-[11px] text-[var(--text-secondary)]"><li>Settings / property</li><li>Floors</li><li>Rooms</li><li>Renters and documents</li><li>Room allocations / agreements</li><li>Charge types, rules and charges</li><li>Electricity readings</li><li>Rent history and payments (financial append-only rules apply)</li></ol></div></div>
        <div class="mt-4 space-y-2"><div class="rounded-xl border border-[var(--glass-border)] p-3"><b class="text-xs">A. Register device</b><p class="text-[11px] text-[var(--text-secondary)] mt-1">POST <code>/v1/sync/register-device</code>. Save the returned <code>device_id</code> and schema version.</p></div><div class="rounded-xl border border-[var(--glass-border)] p-3"><b class="text-xs">B. Push local queue</b><p class="text-[11px] text-[var(--text-secondary)] mt-1">POST <code>/v1/sync/push</code> with a stable <code>batch_id</code> and ordered <code>operations</code>. Each operation has <code>entity</code>, <code>op</code>, <code>client_uuid</code>, optional <code>server_id</code>/<code>base_version</code>, and <code>payload</code>. Remove only confirmed applied operations from the local queue.</p></div><div class="rounded-xl border border-[var(--glass-border)] p-3"><b class="text-xs">C. Pull server changes</b><p class="text-[11px] text-[var(--text-secondary)] mt-1">GET <code>/v1/sync/pull?since=CURSOR&amp;limit=200</code>. Apply returned changes and deleted IDs transactionally, then persist <code>next_cursor</code>. Continue while <code>has_more</code> is true.</p></div><div class="rounded-xl border border-[var(--glass-border)] p-3"><b class="text-xs">D. Resolve conflicts</b><p class="text-[11px] text-[var(--text-secondary)] mt-1">POST <code>/v1/sync/resolve-conflict</code> with entity, server ID, strategy <code>keep_server</code> or <code>use_client</code>. Respect financial immutability restrictions; never silently overwrite ledger/payment history.</p></div><div class="rounded-xl border border-[var(--glass-border)] p-3"><b class="text-xs">E. Monitor</b><p class="text-[11px] text-[var(--text-secondary)] mt-1">GET <code>/v1/sync/status</code> and <code>/v1/sync/history</code>. Surface pending count, last successful sync, conflicts and errors in the app.</p></div></div>
<pre class="text-[10px] sm:text-xs overflow-x-auto rounded-xl bg-slate-950 text-slate-100 p-3 mt-3">// Example push body
{
  "batch_id": "stable-batch-uuid",
  "operations": [
    {
      "entity": "properties",
      "op": "create",
      "client_uuid": "stable-property-uuid",
      "payload": { "name": "Offline Villa", "city": "Delhi" }
    }
  ]
}</pre>
    </section>
    <section class="tm-card p-4 sm:p-5"><h3 class="text-sm font-extrabold mb-3">6. Error Handling Reference</h3><div class="overflow-x-auto"><table class="w-full min-w-[560px] text-left text-xs"><thead><tr class="border-b border-[var(--glass-border)] text-[10px] text-[var(--text-secondary)]"><th class="p-2">HTTP</th><th class="p-2">Meaning</th><th class="p-2">Flutter action</th></tr></thead><tbody class="divide-y divide-[var(--glass-border)]"><?php foreach ([['400','Bad request','Correct malformed input; do not retry unchanged.'],['401','Missing / expired / invalid token','Attempt one refresh; otherwise return to login.'],['403','Role, subscriber, device or module restriction','Show access message; do not retry.'],['404','Record or route not found','Refresh local record state or report missing item.'],['409','Version conflict / business rule conflict','Fetch server record and show conflict resolution.'],['422','Validation / unsupported operation','Show field or operation error; fix before retry.'],['429','Rate limit exceeded','Respect Retry-After and back off.'],['500','Unexpected server error','Retry with capped exponential backoff; log request ID if available.'],['503','API or sync disabled / maintenance','Keep changes in local queue and retry later.']] as $row): ?><tr><td class="p-2 font-black"><?= $row[0] ?></td><td class="p-2 font-bold"><?= $row[1] ?></td><td class="p-2 text-[var(--text-secondary)]"><?= $row[2] ?></td></tr><?php endforeach; ?></tbody></table></div><p class="text-[10px] text-[var(--text-secondary)] mt-2">Never retry a non-idempotent financial action blindly. Use client UUIDs and the server's idempotency/version mechanisms.</p></section>
    <section class="tm-card p-4 sm:p-5"><div class="flex items-center justify-between gap-2 mb-3"><div><h3 class="text-sm font-extrabold">7. Complete Endpoint Reference</h3><p class="text-[11px] text-[var(--text-secondary)]">Generated from the same registry used by the API router.</p></div><span class="tm-badge"><?= count($routes) ?> endpoints</span></div>
        <?php foreach ($groups as $module=>$items): ?><details class="border border-[var(--glass-border)] rounded-xl mb-2 overflow-hidden" <?= in_array($module,['auth','sync','properties','units','tenants','payments'],true) ? 'open' : '' ?>><summary class="cursor-pointer list-none p-3 bg-[var(--bg-color)] flex items-center justify-between gap-2"><span class="text-xs font-extrabold"><?= htmlspecialchars($moduleNames[$module] ?? ucfirst($module)) ?></span><span class="text-[10px] text-[var(--text-secondary)]"><?= count($items) ?> routes <i class="fas fa-chevron-down ml-1"></i></span></summary><div class="p-3 space-y-3"><?php foreach ($items as $r): ?><div class="border-b border-[var(--glass-border)] last:border-0 pb-3 last:pb-0"><div class="flex flex-wrap items-center gap-2"><span class="tm-badge <?= $r['method']==='GET'?'bg-sky-500/15 text-sky-500':($r['method']==='DELETE'?'bg-rose-500/15 text-rose-500':'bg-emerald-500/15 text-emerald-500') ?>"><?= htmlspecialchars($r['method']) ?></span><code class="text-[11px] font-bold break-all"><?= htmlspecialchars($r['path']) ?></code><span class="text-[9px] text-[var(--text-secondary)]"><?= !empty($r['auth'])?'Bearer required':'Public' ?></span></div><div class="text-xs font-bold mt-1"><?= htmlspecialchars($r['title']) ?></div><?php if (!empty($r['params'])): ?><div class="text-[10px] text-[var(--text-secondary)] mt-1"><?= htmlspecialchars($r['params']) ?></div><?php endif; ?><?php if (!empty($r['sample_req'])): ?><details class="mt-2"><summary class="text-[10px] text-indigo-500 cursor-pointer font-bold">Show request example</summary><pre class="text-[10px] overflow-x-auto rounded-lg bg-slate-950 text-slate-100 p-2 mt-1"><?= htmlspecialchars($r['sample_req']) ?></pre></details><?php endif; ?><details class="mt-1"><summary class="text-[10px] text-indigo-500 cursor-pointer font-bold">Show response &amp; possible errors</summary><pre class="text-[10px] overflow-x-auto rounded-lg bg-slate-950 text-slate-100 p-2 mt-1"><?= htmlspecialchars($r['sample_res']) ?></pre><p class="text-[10px] text-[var(--text-secondary)] mt-1">Possible errors: <?= htmlspecialchars(implode(', ', $r['errors'] ?? [])) ?></p></details></div><?php endforeach; ?></div></details><?php endforeach; ?>
    </section>
    <section class="tm-card p-4 sm:p-5"><h3 class="text-sm font-extrabold mb-2">8. Release Checklist</h3><div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-[11px]"><?php foreach (['Use HTTPS and a production API base URL.','Confirm API, auth, sync and required modules are enabled.','Run database migrations before connecting the app.','Generate a stable per-installation device UUID.','Store access and refresh tokens in secure storage.','Create a durable SQLite operation queue with client UUIDs.','Implement refresh-token rotation and single retry on 401.','Implement push, pull cursor persistence and conflict UI.','Test offline mode, reconnect, duplicate batches and app restart.','Test tenant isolation, device revocation and logout.'] as $item): ?><label class="flex items-start gap-2 p-2 rounded-lg bg-[var(--bg-color)]"><input type="checkbox" class="mt-0.5 accent-emerald-500"><span><?= htmlspecialchars($item) ?></span></label><?php endforeach; ?></div></section>
</div>
<style>@media print{.tm-nav-strip,#tm-lang-toggle,.tm-no-print,button,a.tm-btn-primary,a.tm-btn-secondary{display:none!important}body{background:#fff!important}.tm-card{break-inside:avoid;box-shadow:none!important}}</style>
<script>if(window.TmApp){window.TmApp.init({ajaxBase:<?= json_encode($ctx['ajax_base']) ?>,csrf:<?= json_encode($ctx['csrf']) ?>,subscriberId:<?= json_encode($ctx['subscriber_id']) ?>});}</script>
<?php tm_page_footer($ctx); ?>
