<?php
require_once __DIR__ . '/includes/layout.php';
$ctx = tm_page_boot(__FILE__, 'Unpaid Rent Rooms');
$year       = (int)($_GET['year'] ?? date('Y'));
$month      = (int)($_GET['month'] ?? date('n'));
$propId     = (int)($_GET['property_id'] ?? 0);
$settleBase = $ctx['web_base'] . 'admin/tenant_management/settlement.php';
$backHref   = !empty($ctx['embedded']) ? '?page=tm_dashboard' : 'index.php';
?>

<div class="space-y-3.5 sm:space-y-4 pb-12">
    <div class="hidden md:block"><?php tm_render_nav('tm_dashboard', $ctx); ?></div>

    <!-- Top App Bar: Left = Go Back Sign | Right = Room-wise / Floor-wise / Renter-wise Toggle + Mobile EN/HI -->
    <div class="flex flex-wrap items-center justify-between gap-2">
        <a href="<?= htmlspecialchars($backHref, ENT_QUOTES, 'UTF-8') ?>" onclick="return window.TmApp.goPage('tm_dashboard', this.getAttribute('href'), event);" class="tm-btn-secondary !py-1.5 !px-3 !text-xs shrink-0" aria-label="Go Back">
            <i class="fas fa-arrow-left text-emerald-500"></i>
            <span data-tm-i18n="go_back">Go Back</span>
        </a>

        <div class="flex items-center gap-1.5">
            <div class="inline-flex items-center rounded-xl border border-[var(--glass-border)] bg-[var(--sidebar-bg)] p-0.5 text-[11px] font-black" role="group" aria-label="Listing View Mode">
                <button type="button" data-ur-mode="room" class="tm-ur-mode-btn px-2.5 py-1 rounded-lg bg-emerald-600 text-white transition" data-tm-i18n="room_wise">Room-wise</button>
                <button type="button" data-ur-mode="floor" class="tm-ur-mode-btn px-2.5 py-1 rounded-lg text-[var(--text-secondary)] transition" data-tm-i18n="floor_wise">Floor-wise</button>
                <button type="button" data-ur-mode="renter" class="tm-ur-mode-btn px-2.5 py-1 rounded-lg text-[var(--text-secondary)] transition" data-tm-i18n="renter_wise">Renter-wise</button>
            </div>
            <div class="md:hidden inline-flex items-center rounded-xl border border-[var(--glass-border)] bg-[var(--sidebar-bg)] p-0.5 text-[10px] font-black shrink-0">
                <button type="button" data-tm-lang-btn="en" onclick="window.TmApp && window.TmApp.setLang('en')" class="px-2 py-1 rounded-lg">EN</button>
                <button type="button" data-tm-lang-btn="hi" onclick="window.TmApp && window.TmApp.setLang('hi')" class="px-2 py-1 rounded-lg">हिंदी</button>
            </div>
        </div>
    </div>

    <!-- Single-Line Animated Summary & Collapsible Filters -->
    <div class="tm-card p-3 sm:p-4 space-y-2.5">
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2 min-w-0">
                <span class="tm-live-bars !h-3.5 shrink-0"><span class="bg-rose-500"></span><span class="bg-rose-500"></span><span class="bg-amber-500"></span></span>
                <div class="min-w-0">
                    <span class="text-xs sm:text-sm font-extrabold truncate" data-tm-i18n="unpaid_rooms_title">Unpaid / Pending Rent Rooms</span>
                    <span id="tm-ur-meta" class="ml-1.5 text-xs font-extrabold text-rose-500"></span>
                </div>
            </div>
            <button type="button" id="tm-ur-filter-toggle" class="md:hidden tm-btn-secondary !py-1.5 !px-2.5 !text-[11px] shrink-0">
                <i class="fas fa-sliders text-emerald-500"></i><span>Filter</span>
            </button>
        </div>

        <div id="tm-ur-filters" class="hidden md:flex flex-wrap items-center gap-2 pt-2 md:pt-0 border-t md:border-t-0 border-[var(--glass-border)]">
            <select id="tm-ur-month" class="tm-input w-[calc(50%-0.25rem)] md:!w-auto !py-1.5">
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>" <?= $m === $month ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option>
                <?php endfor; ?>
            </select>
            <select id="tm-ur-year" class="tm-input w-[calc(50%-0.25rem)] md:!w-auto !py-1.5">
                <?php for ($y = (int)date('Y') - 2; $y <= (int)date('Y') + 1; $y++): ?>
                    <option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
            <select id="tm-ur-prop" class="tm-input w-[calc(50%-0.25rem)] md:!w-auto md:min-w-[160px] !py-1.5"><option value="0">All Properties</option></select>
            <input id="tm-ur-search" type="search" class="tm-input w-[calc(50%-0.25rem)] md:!w-52 !py-1.5" placeholder="Search...">
        </div>
    </div>

    <!-- Minimal One-Line Live Animated Room Listings -->
    <div id="tm-ur-list" class="space-y-2">
        <div class="tm-card p-8 text-center text-xs text-[var(--text-secondary)]">Loading pending rooms...</div>
    </div>
</div>

<script>
(function () {
    function boot() {
        var A = window.TmApp;
        if (!A) return;
        A.init({ ajaxBase: <?= json_encode($ctx['ajax_base']) ?>, csrf: <?= json_encode($ctx['csrf']) ?>, subscriberId: <?= json_encode($ctx['subscriber_id']) ?> });

        var initPropId = <?= json_encode($propId) ?>;
        var mode = 'room';
        var roomsCache = [];

        A.get('property_api.php', { action: 'list_properties' }).then(function (r) {
            var opts = '<option value="0">' + A.esc(A.t('all_properties')) + '</option>' +
                ((r && r.properties) || []).map(function (p) { return '<option value="' + p.id + '">' + A.esc(p.name) + '</option>'; }).join('');
            A.qs('tm-ur-prop').innerHTML = opts;
            if (initPropId > 0) A.qs('tm-ur-prop').value = String(initPropId);
        });

        function buildRow(rm) {
            var sHref = <?= json_encode($settleBase) ?> + '?' +
                'renter_id=' + rm.renter_id + '&allocation_id=' + rm.allocation_id + '&year=' + rm.billing_year + '&month=' + rm.billing_month;

            var av = (mode === 'renter')
                ? (rm.profile_photo
                    ? '<img loading="lazy" decoding="async" src="' + A.cfg.ajaxBase + 'download_document.php?inline=1&thumb=1&size=128&rel=' + encodeURIComponent(rm.profile_photo) + '" class="w-9 h-9 rounded-full object-cover shrink-0 border border-[var(--glass-border)]">'
                    : '<div class="w-9 h-9 rounded-full bg-rose-500/15 text-rose-500 flex items-center justify-center font-black text-xs shrink-0">' + A.esc((rm.renter_name || 'R').slice(0, 1).toUpperCase()) + '</div>')
                : '<div class="px-2.5 py-1.5 rounded-xl bg-rose-500/12 border border-rose-500/25 text-rose-500 font-extrabold text-xs shrink-0">' + A.esc(rm.room_number) + '</div>';

            var primaryTitle = (mode === 'renter')
                ? A.esc(rm.renter_name)
                : (A.esc(rm.renter_name) + ' <span class="font-medium text-[var(--text-secondary)]">(' + A.esc(rm.floor_name) + ')</span>');

            var subLine = (mode === 'renter')
                ? ('Room ' + A.esc(rm.room_number) + ' &bull; ' + A.esc(rm.floor_name) + ' &bull; ' + A.esc(rm.property_name))
                : A.esc(rm.property_name);

            return '<a href="' + sHref + '" class="tm-card px-3 py-2.5 flex items-center justify-between gap-2.5 active:scale-[0.99] transition hover:border-rose-500/40">' +
                '<div class="flex items-center gap-2.5 min-w-0 flex-1">' + av +
                    '<div class="min-w-0 flex-1">' +
                        '<div class="flex items-center gap-1.5">' +
                            '<span class="w-2 h-2 rounded-full bg-rose-500 tm-pulse-ring shrink-0"></span>' +
                            '<span class="text-[13px] font-bold truncate">' + primaryTitle + '</span>' +
                        '</div>' +
                        '<div class="text-[11px] text-[var(--text-secondary)] truncate">' + subLine + '</div>' +
                    '</div>' +
                '</div>' +
                '<div class="flex items-center gap-2 shrink-0">' +
                    '<span class="text-[13px] font-extrabold text-rose-500">' + A.fmtMoney(rm.remaining_balance) + '</span>' +
                    '<span class="tm-btn-primary !py-1.5 !px-3 !text-[11px] tm-progress-shimmer">' + A.esc(A.t('settle_rent')) + '</span>' +
                '</div>' +
            '</a>';
        }

        function render() {
            var q = (A.qs('tm-ur-search').value || '').trim().toLowerCase();
            var list = roomsCache.filter(function (rm) {
                if (!q) return true;
                var hay = [rm.room_number, rm.floor_name, rm.property_name, rm.renter_name, rm.mobile_number].join(' ').toLowerCase();
                return hay.indexOf(q) !== -1;
            });

            var sumRem = list.reduce(function (s, x) { return s + Number(x.remaining_balance || 0); }, 0);
            A.qs('tm-ur-meta').textContent = '(' + list.length + ' • ' + A.fmtMoney(sumRem) + ')';

            var host = A.qs('tm-ur-list');
            if (!list.length) {
                host.innerHTML = '<div class="tm-card p-8 text-center text-sm font-bold text-emerald-500"><i class="fas fa-check-circle text-2xl mb-2 block"></i>' + A.esc(A.t('all_rooms_settled')) + '</div>';
                return;
            }

            if (mode === 'floor') {
                var groups = {};
                var order = [];
                list.forEach(function (rm) {
                    var key = rm.property_id + '_' + rm.floor_id;
                    if (!groups[key]) {
                        groups[key] = { title: rm.floor_name + ' • ' + rm.property_name, items: [], sum: 0 };
                        order.push(key);
                    }
                    groups[key].items.push(rm);
                    groups[key].sum += Number(rm.remaining_balance || 0);
                });
                host.innerHTML = order.map(function (k) {
                    var g = groups[k];
                    return '<div class="space-y-1.5 pt-1">' +
                        '<div class="flex items-center justify-between px-2 py-1 text-xs font-extrabold text-[var(--text-secondary)]">' +
                            '<span class="flex items-center gap-1.5"><i class="fas fa-layer-group text-indigo-400"></i>' + A.esc(g.title) + ' (' + g.items.length + ')</span>' +
                            '<span class="text-rose-500">' + A.fmtMoney(g.sum) + '</span>' +
                        '</div>' +
                        '<div class="space-y-2">' + g.items.map(buildRow).join('') + '</div>' +
                    '</div>';
                }).join('');
                return;
            }

            var sorted = list.slice();
            if (mode === 'renter') {
                sorted.sort(function (a, b) {
                    return String(a.renter_name || '').localeCompare(String(b.renter_name || ''));
                });
            } else {
                sorted.sort(function (a, b) {
                    return String(a.room_number || '').localeCompare(String(b.room_number || ''), undefined, { numeric: true });
                });
            }
            host.innerHTML = '<div class="grid grid-cols-1 md:grid-cols-2 gap-2">' + sorted.map(buildRow).join('') + '</div>';
        }

        function loadUnpaid() {
            A.get('reports_api.php', {
                action: 'unpaid_rooms_list',
                year: A.qs('tm-ur-year').value,
                month: A.qs('tm-ur-month').value,
                property_id: A.qs('tm-ur-prop').value
            }).then(function (r) {
                roomsCache = (r && r.rooms) || [];
                render();
            });
        }

        if (A.qs('tm-ur-filter-toggle')) {
            A.qs('tm-ur-filter-toggle').onclick = function () {
                var f = A.qs('tm-ur-filters');
                f.classList.toggle('hidden');
                f.classList.toggle('flex');
            };
        }

        document.querySelectorAll('.tm-ur-mode-btn').forEach(function (btn) {
            btn.onclick = function () {
                mode = btn.getAttribute('data-ur-mode') || 'room';
                document.querySelectorAll('.tm-ur-mode-btn').forEach(function (b) {
                    var on = (b.getAttribute('data-ur-mode') === mode);
                    b.className = 'tm-ur-mode-btn px-2.5 py-1 rounded-lg transition cursor-pointer ' +
                        (on ? 'bg-emerald-600 text-white shadow-sm' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]');
                });
                render();
            };
        });

        ['tm-ur-month', 'tm-ur-year', 'tm-ur-prop'].forEach(function (id) { A.qs(id).onchange = loadUnpaid; });
        A.qs('tm-ur-search').oninput = render;
        window.addEventListener('tm:langchange', render);
        loadUnpaid();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
</script>
<?php tm_page_footer($ctx); ?>
