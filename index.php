<?php
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/migrations/schema.php';
require_once __DIR__ . '/includes/layout.php';

// Check if Superadmin explicitly cleared all tenants_* tables cleanly
$clearedMarker = __DIR__ . '/.module_cleared';
if (file_exists($clearedMarker)) {
    tm_ensure_session();
    global $pdo;
    if (!isset($pdo)) require_once __DIR__ . '/../../db_connect.php';
    $hasPropTbl = false;
    try {
        $chk = $pdo->query("SHOW TABLES LIKE 'tenants_properties'");
        $hasPropTbl = $chk && $chk->rowCount() > 0;
    } catch (Throwable $e) {}

    if (!$hasPropTbl) {
        $ctx = [
            'embedded' => tm_is_embedded(__FILE__),
            'is_superadmin' => tm_is_superadmin(),
            'csrf' => tm_csrf_token(),
            'ajax_base' => tm_web_base() . 'admin/tenant_management/ajax/',
            'web_base' => tm_web_base(),
        ];
        if (!$ctx['embedded']) {
            echo '<!DOCTYPE html><html lang="en" class="dark"><head><meta charset="UTF-8"><title>Tenant Module Cleared</title><script src="https://cdn.tailwindcss.com"></script></head><body class="bg-slate-950 text-slate-100 p-8">';
        }
        echo '<div class="max-w-xl mx-auto mt-10 p-8 rounded-2xl border border-amber-500/30 bg-amber-500/10 text-center space-y-4">';
        echo '<h2 class="text-xl font-black text-amber-400">Tenant Management Tables Have Been Cleared</h2>';
        echo '<p class="text-xs text-slate-300">All <code class="font-mono">tenants_*</code> tables were cleanly uninstalled via Superadmin Data Management. Shared system tables remain intact.</p>';
        if ($ctx['is_superadmin']) {
            echo '<button type="button" id="tm-reinstall-btn" class="px-5 py-2.5 rounded-xl bg-emerald-600 text-white text-xs font-bold">Re-Install Module Tables</button>';
            echo '<script>document.getElementById("tm-reinstall-btn").onclick=function(){var fd=new FormData();fd.append("action","reinstall_schema");fd.append("csrf_token",' . json_encode($ctx['csrf']) . ');fetch(' . json_encode($ctx['ajax_base'] . 'superadmin_api.php') . ',{method:"POST",body:fd,credentials:"same-origin"}).then(function(r){return r.json();}).then(function(r){if(r&&r.ok)location.reload();});};</script>';
        }
        echo '</div>';
        if (!$ctx['embedded']) echo '</body></html>';
        exit;
    }
}

$ctx = tm_page_boot(__FILE__, 'Tenant Dashboard');
$settleBase = $ctx['web_base'] . 'admin/tenant_management/settlement.php';
$profileBase = !empty($ctx['embedded']) ? '?page=tm_renter_profile&renter_id=' : 'renter_profile.php?renter_id=';
$unpaidBase  = !empty($ctx['embedded']) ? '?page=tm_unpaid_rooms' : 'unpaid_rooms.php';
?>

<div class="space-y-4 sm:space-y-6 pb-12">
    <?php tm_render_nav('tm_dashboard', $ctx); ?>

    <!-- MOBILE-FIRST MINIMAL DASHBOARD (<768px): Top ~20% Animated Charts + Clickable Unpaid Rooms + Highlighted Settle & Register -->
    <div class="md:hidden space-y-3">
        <div class="grid grid-cols-2 gap-2.5">
            <!-- Mobile Animated Chart 1: Expected vs Received -->
            <div class="tm-card p-3 space-y-1">
                <div class="flex items-center justify-between gap-1 text-[10px] font-bold uppercase text-[var(--text-secondary)]">
                    <span class="flex items-center gap-1 truncate">
                        <span class="tm-live-bars !h-3"><span class="bg-emerald-500"></span><span class="bg-emerald-500"></span><span class="bg-emerald-500"></span></span>
                        <span data-tm-i18n="collection_overview" class="truncate">Collection Pulse</span>
                    </span>
                    <span id="tm-m-col-val" class="text-emerald-500 font-mono font-black shrink-0">—</span>
                </div>
                <div class="h-20"><canvas id="tm-m-chart-col"></canvas></div>
            </div>

            <!-- Mobile Animated Chart 2: Clickable Unpaid Rent Rooms Graph -->
            <div id="tm-m-unpaid-card" role="button" tabindex="0" class="tm-card p-3 space-y-1 cursor-pointer hover:border-rose-500/60 active:scale-[0.98] transition relative">
                <div class="flex items-center justify-between gap-1 text-[10px] font-bold uppercase text-[var(--text-secondary)]">
                    <span class="flex items-center gap-1.5 truncate">
                        <span class="w-2 h-2 rounded-full bg-rose-500 tm-pulse-ring shrink-0"></span>
                        <span data-tm-i18n="unpaid_rooms_short" class="truncate">Unpaid Rooms</span>
                    </span>
                    <span id="tm-m-unpaid-cnt" class="text-rose-500 font-mono font-black shrink-0">0 &rarr;</span>
                </div>
                <div class="h-20"><canvas id="tm-m-chart-unpaid"></canvas></div>
            </div>
        </div>

        <!-- Two Highlighted Primary Actions -->
        <div class="grid grid-cols-2 gap-3">
            <a <?= tm_nav_href('tm_rent_management') ?> class="rounded-2xl p-3.5 bg-gradient-to-br from-emerald-500 to-teal-600 text-white shadow-lg shadow-emerald-600/30 flex items-center justify-center gap-2 font-black text-sm active:scale-95 transition">
                <i class="fas fa-cash-register"></i>
                <span data-tm-i18n="settle_rent">Settle Rent</span>
            </a>
            <a <?= tm_nav_href('tm_renters', ['new' => 1]) ?> class="rounded-2xl p-3.5 bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-lg shadow-indigo-600/30 flex items-center justify-center gap-2 font-black text-sm active:scale-95 transition">
                <i class="fas fa-user-plus"></i>
                <span data-tm-i18n="register_renter">Register Renter</span>
            </a>
        </div>

        <!-- Minimal 4-Tile Overview -->
        <div id="tm-m-kpis" class="grid grid-cols-2 gap-2.5"></div>

        <!-- Quick Tap Pending Dues -->
        <div class="tm-card p-3.5 space-y-2.5">
            <div class="flex items-center justify-between">
                <h3 class="text-xs font-black"><i class="fas fa-calendar-exclamation text-rose-500 mr-1.5"></i><span data-tm-i18n="upcoming_dues">Upcoming / Pending Dues</span></h3>
            </div>
            <div id="tm-m-dues" class="space-y-2 text-xs"></div>
        </div>

        <!-- Collapsible Period / Property Filter on Mobile -->
        <details class="tm-card p-3">
            <summary class="text-xs font-bold text-[var(--text-secondary)] cursor-pointer select-none flex items-center justify-between">
                <span><i class="fas fa-sliders mr-1.5 text-emerald-500"></i><span data-tm-i18n="mobile_quick_filters">Filter Period / Property</span></span>
                <i class="fas fa-chevron-down text-[10px]"></i>
            </summary>
            <div class="grid grid-cols-2 gap-2 pt-3">
                <select id="tm-dm-month" class="tm-input w-full" onchange="document.getElementById('tm-d-month').value=this.value;document.getElementById('tm-d-month').dispatchEvent(new Event('change'));">
                    <?php for ($m = 1; $m <= 12; $m++): ?>
                        <option value="<?= $m ?>" <?= $m === (int)date('n') ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option>
                    <?php endfor; ?>
                </select>
                <select id="tm-dm-year" class="tm-input w-full" onchange="document.getElementById('tm-d-year').value=this.value;document.getElementById('tm-d-year').dispatchEvent(new Event('change'));">
                    <?php for ($y = (int)date('Y') - 2; $y <= (int)date('Y') + 1; $y++): ?>
                        <option value="<?= $y ?>" <?= $y === (int)date('Y') ? 'selected' : '' ?>><?= $y ?></option>
                    <?php endfor; ?>
                </select>
                <select id="tm-dm-prop" class="tm-input col-span-2 w-full" onchange="document.getElementById('tm-d-prop').value=this.value;document.getElementById('tm-d-prop').dispatchEvent(new Event('change'));"><option value="0">All Properties</option></select>
            </div>
        </details>
    </div>

    <!-- DESKTOP FULL DASHBOARD (>=768px) -->
    <div class="hidden md:block space-y-6">
    <!-- Dashboard Filters -->
    <div class="tm-card p-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <select id="tm-d-month" class="tm-input !w-auto">
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>" <?= $m === (int)date('n') ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option>
                <?php endfor; ?>
            </select>
            <select id="tm-d-year" class="tm-input !w-auto">
                <?php for ($y = (int)date('Y') - 2; $y <= (int)date('Y') + 1; $y++): ?>
                    <option value="<?= $y ?>" <?= $y === (int)date('Y') ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
            <select id="tm-d-prop" class="tm-input !w-auto min-w-[200px]"><option value="0" data-tm-i18n="all_properties">All Properties</option></select>
        </div>
        <div class="flex items-center gap-2">
            <a <?= tm_nav_href('tm_rent_management') ?> class="tm-btn-primary"><i class="fas fa-cash-register"></i><span data-tm-i18n="settle_rent">Settle Rent</span></a>
            <a <?= tm_nav_href('tm_renters', ['new' => 1]) ?> class="tm-btn-secondary !border-indigo-500/40 !text-indigo-400"><i class="fas fa-user-plus"></i><span data-tm-i18n="register_renter">Register Renter</span></a>
            <a <?= tm_nav_href('tm_rooms') ?> class="tm-btn-secondary"><i class="fas fa-door-open"></i><span data-tm-i18n="rooms">Rooms</span></a>
        </div>
    </div>

    <!-- KPI Grid (12 Live DB Metrics) -->
    <div id="tm-d-kpis" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3.5"></div>

    <!-- Charts Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="tm-card p-5 lg:col-span-2 space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-black" data-tm-i18n="monthly_collection">Monthly Rent Collection Summary</h2>
                <span id="tm-d-year-badge" class="text-[11px] font-bold text-emerald-500"></span>
            </div>
            <div class="h-64"><canvas id="tm-chart-monthly"></canvas></div>
        </div>
        <div class="tm-card p-5 space-y-4">
            <div>
                <h2 class="text-sm font-black mb-2" data-tm-i18n="room_occupancy">Room Occupancy</h2>
                <div class="h-24"><canvas id="tm-chart-occ"></canvas></div>
            </div>
            <div>
                <h2 class="text-sm font-black mb-2" data-tm-i18n="received_vs_pending">Current Month: Received vs Pending</h2>
                <div class="h-24"><canvas id="tm-chart-rec"></canvas></div>
            </div>
            <div id="tm-d-unpaid-card" role="button" tabindex="0" class="p-3 rounded-xl bg-[var(--bg-color)] border border-rose-500/30 hover:border-rose-500 cursor-pointer transition space-y-1.5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-black flex items-center gap-1.5">
                        <span class="w-2.5 h-2.5 rounded-full bg-rose-500 tm-pulse-ring"></span>
                        <span data-tm-i18n="unpaid_rooms_short">Unpaid Rooms</span>
                    </span>
                    <span id="tm-d-unpaid-badge" class="text-[11px] font-black text-rose-500">0 &rarr;</span>
                </div>
                <div class="h-24"><canvas id="tm-chart-unpaid"></canvas></div>
                <div class="text-[10px] text-[var(--text-secondary)] text-center font-bold" data-tm-i18n="tap_to_view_rooms">Tap to view all pending rooms</div>
            </div>
        </div>
    </div>

    <!-- Activity Lists -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="tm-card p-5 space-y-3">
            <h3 class="text-sm font-black"><i class="fas fa-calendar-exclamation text-rose-500 mr-1.5"></i><span data-tm-i18n="upcoming_dues">Upcoming / Pending Dues</span></h3>
            <div id="tm-d-dues" class="space-y-2 text-xs"></div>
        </div>
        <div class="tm-card p-5 space-y-3">
            <h3 class="text-sm font-black"><i class="fas fa-receipt text-emerald-500 mr-1.5"></i><span data-tm-i18n="recent_payments">Recent Payments</span></h3>
            <div id="tm-d-pays" class="space-y-2 text-xs"></div>
        </div>
        <div class="tm-card p-5 space-y-3">
            <h3 class="text-sm font-black"><i class="fas fa-user-check text-indigo-400 mr-1.5"></i><span data-tm-i18n="recent_regs">Recent Renter Registrations</span></h3>
            <div id="tm-d-regs" class="space-y-2 text-xs"></div>
        </div>
    </div>
    </div>
</div>

<script>
(function () {
    function boot() {
        var A = window.TmApp;
        if (!A) return;
        A.init({ ajaxBase: <?= json_encode($ctx['ajax_base']) ?>, csrf: <?= json_encode($ctx['csrf']) ?>, subscriberId: <?= json_encode($ctx['subscriber_id']) ?> });

        var chMonthly = null, chOcc = null, chRec = null, chUnpaid = null, chMobCol = null, chMobUnpaid = null, lastData = null;

        function goUnpaidRooms() {
            var y = A.qs('tm-d-year').value, m = A.qs('tm-d-month').value, p = A.qs('tm-d-prop').value;
            var isEmb = <?= json_encode(!empty($ctx['embedded'])) ?>;
            var url = <?= json_encode($unpaidBase) ?> + (isEmb ? '&' : '?') + 'year=' + encodeURIComponent(y) + '&month=' + encodeURIComponent(m) + '&property_id=' + encodeURIComponent(p);
            if (isEmb && window.loadAjaxContent) {
                window.loadAjaxContent('tm_unpaid_rooms', url);
            } else {
                window.location.href = url;
            }
        }
        ['tm-m-unpaid-card', 'tm-d-unpaid-card'].forEach(function (cid) {
            var el = A.qs(cid);
            if (el) {
                el.onclick = goUnpaidRooms;
                el.onkeydown = function (ev) { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); goUnpaidRooms(); } };
            }
        });

        A.get('property_api.php', { action: 'list_properties' }).then(function (r) {
            var opts = '<option value="0">' + A.esc(A.t('all_properties')) + '</option>' +
                ((r && r.properties) || []).map(function (p) { return '<option value="' + p.id + '">' + A.esc(p.name) + '</option>'; }).join('');
            A.qs('tm-d-prop').innerHTML = opts;
            if (A.qs('tm-dm-prop')) A.qs('tm-dm-prop').innerHTML = opts;
        });

        function renderCharts(d) {
            if (typeof window.Chart === 'undefined') {
                setTimeout(function () { renderCharts(d); }, 250);
                return;
            }
            var mc = d.monthly_chart || [];
            if (chMonthly) chMonthly.destroy();
            chMonthly = new Chart(A.qs('tm-chart-monthly'), {
                type: 'bar',
                data: {
                    labels: mc.map(function (x) { return x.label; }),
                    datasets: [
                        { label: A.t('collected'), data: mc.map(function (x) { return x.collected; }), backgroundColor: '#10b981', borderRadius: 6 },
                        { label: A.t('pending'),   data: mc.map(function (x) { return x.pending; }),   backgroundColor: '#f43f5e', borderRadius: 6 }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: { duration: 850, easing: 'easeOutQuart' },
                    scales: { x: { grid: { display: false } }, y: { beginAtZero: true } }
                }
            });

            var occ = d.occupancy || {};
            if (chOcc) chOcc.destroy();
            chOcc = new Chart(A.qs('tm-chart-occ'), {
                type: 'doughnut',
                data: {
                    labels: [A.t('occupied'), A.t('vacant'), A.t('reserved'), A.t('maint')],
                    datasets: [{ data: [occ.occupied || 0, occ.vacant || 0, occ.reserved || 0, occ.maintenance || 0], backgroundColor: ['#6366f1', '#10b981', '#f59e0b', '#f43f5e'], borderWidth: 0 }]
                },
                options: { responsive: true, maintainAspectRatio: false, animation: { duration: 900, animateRotate: true, animateScale: true }, cutout: '68%', plugins: { legend: { position: 'right', labels: { boxWidth: 10, font: { size: 10 } } } } }
            });

            var k = d.kpis || {};
            if (chRec) chRec.destroy();
            chRec = new Chart(A.qs('tm-chart-rec'), {
                type: 'doughnut',
                data: {
                    labels: [A.t('received'), A.t('pending')],
                    datasets: [{ data: [k.received_rent || 0, k.pending_rent || 0], backgroundColor: ['#10b981', '#fb7185'], borderWidth: 0 }]
                },
                options: { responsive: true, maintainAspectRatio: false, animation: { duration: 900, animateRotate: true, animateScale: true }, cutout: '68%', plugins: { legend: { position: 'right', labels: { boxWidth: 10, font: { size: 10 } } } } }
            });

            if (A.qs('tm-chart-unpaid')) {
                if (chUnpaid) chUnpaid.destroy();
                chUnpaid = new Chart(A.qs('tm-chart-unpaid'), {
                    type: 'doughnut',
                    data: {
                        labels: [A.t('unpaid_rooms_lbl'), A.t('paid_rooms')],
                        datasets: [{ data: [k.unpaid_rooms || 0, k.paid_rooms || 0], backgroundColor: ['#f43f5e', '#10b981'], borderWidth: 0 }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        onClick: goUnpaidRooms,
                        animation: { duration: 950, animateRotate: true, animateScale: true },
                        cutout: '66%',
                        plugins: { legend: { position: 'right', labels: { boxWidth: 10, font: { size: 10 } } } }
                    }
                });
            }

            // Mobile Compact Animated Charts (~20% top strip)
            if (A.qs('tm-m-chart-col')) {
                var mcRecent = mc.slice(-6);
                if (chMobCol) chMobCol.destroy();
                chMobCol = new Chart(A.qs('tm-m-chart-col'), {
                    type: 'bar',
                    data: {
                        labels: mcRecent.map(function (x) { return x.label; }),
                        datasets: [
                            { label: A.t('collected'), data: mcRecent.map(function (x) { return x.collected; }), backgroundColor: '#10b981', borderRadius: 4 },
                            { label: A.t('pending'),   data: mcRecent.map(function (x) { return x.pending; }),   backgroundColor: '#f43f5e', borderRadius: 4 }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: { duration: 900, easing: 'easeOutQuart' },
                        plugins: { legend: { display: false } },
                        scales: { x: { grid: { display: false }, ticks: { font: { size: 8 } } }, y: { display: false, beginAtZero: true } }
                    }
                });
            }
            if (A.qs('tm-m-chart-unpaid')) {
                if (chMobUnpaid) chMobUnpaid.destroy();
                chMobUnpaid = new Chart(A.qs('tm-m-chart-unpaid'), {
                    type: 'doughnut',
                    data: {
                        labels: [A.t('unpaid_rooms_lbl'), A.t('paid_rooms')],
                        datasets: [{ data: [k.unpaid_rooms || 0, k.paid_rooms || 0], backgroundColor: ['#f43f5e', '#10b981'], borderWidth: 0 }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        onClick: goUnpaidRooms,
                        animation: { duration: 950, animateRotate: true, animateScale: true },
                        cutout: '62%',
                        plugins: { legend: { display: false } }
                    }
                });
            }
        }

        function waveSvg(colorHex) {
            return '<div class="tm-live-wave-wrap mt-1.5"><svg class="tm-live-wave-svg" viewBox="0 0 200 24" preserveAspectRatio="none">' +
                '<path d="M0,14 Q25,4 50,14 T100,14 T150,14 T200,14" fill="none" stroke="' + colorHex + '" stroke-width="2" stroke-opacity="0.75"/>' +
                '<path d="M0,18 Q25,8 50,18 T100,18 T150,18 T200,18" fill="none" stroke="' + colorHex + '" stroke-width="1.2" stroke-opacity="0.35"/>' +
                '</svg></div>';
        }
        function liveBarsHtml(barCls) {
            return '<div class="tm-live-bars mt-1.5">' +
                '<span class="' + barCls + '"></span><span class="' + barCls + '"></span><span class="' + barCls + '"></span><span class="' + barCls + '"></span><span class="' + barCls + '"></span>' +
                '</div>';
        }
        function shimmerBarHtml(pct, barCls) {
            return '<div class="w-full h-1.5 rounded-full bg-[var(--bg-color)] overflow-hidden mt-2"><div class="h-full rounded-full tm-progress-shimmer ' + barCls + '" style="width:' + Math.max(8, Math.min(100, Math.round(pct))) + '%"></div></div>';
        }

        function renderDashboardData(r) {
            lastData = r;
            var k = r.kpis || {};
            if (A.qs('tm-m-col-val')) A.qs('tm-m-col-val').textContent = A.fmtMoney(k.received_rent || 0);
            if (A.qs('tm-m-unpaid-cnt')) A.qs('tm-m-unpaid-cnt').textContent = (k.unpaid_rooms || 0) + ' →';
            if (A.qs('tm-d-unpaid-badge')) A.qs('tm-d-unpaid-badge').textContent = (k.unpaid_rooms || 0) + ' / ' + ((k.unpaid_rooms || 0) + (k.paid_rooms || 0)) + ' →';

            var expAmt = Number(k.expected_rent || 0);
            var recAmt = Number(k.received_rent || 0);
            var recPct = expAmt > 0 ? (recAmt / expAmt) * 100 : 0;
            var occPct = Number(k.rooms || 0) > 0 ? (Number(k.occupied || 0) / Number(k.rooms || 1)) * 100 : 0;

            var mobileCards = [
                [A.t('kpi_expected'), A.fmtMoney(expAmt), 'text-[var(--text-primary)]', waveSvg('#6366f1')],
                [A.t('kpi_received'), A.fmtMoney(recAmt), 'text-emerald-500', shimmerBarHtml(recPct, 'bg-emerald-500')],
                [A.t('kpi_pending'), A.fmtMoney(k.pending_rent || 0), 'text-rose-500', liveBarsHtml('bg-rose-500')],
                [A.t('kpi_occupied'), (k.occupied || 0) + ' / ' + (k.rooms || 0), 'text-indigo-400', shimmerBarHtml(occPct, 'bg-indigo-500')]
            ];
            if (A.qs('tm-m-kpis')) {
                A.qs('tm-m-kpis').innerHTML = mobileCards.map(function (c) {
                    return '<div class="tm-card p-3"><div class="text-[10px] font-bold uppercase text-[var(--text-secondary)] truncate">' + A.esc(c[0]) + '</div><div class="text-base font-black mt-0.5 ' + c[2] + '">' + c[1] + '</div>' + (c[3] || '') + '</div>';
                }).join('');
            }

            var cards = [
                [A.t('kpi_properties'), k.properties, 'text-emerald-500', ''],
                [A.t('kpi_floors'), k.floors, 'text-sky-400', ''],
                [A.t('kpi_total_rooms'), k.rooms, 'text-[var(--text-primary)]', ''],
                [A.t('kpi_occupied'), k.occupied, 'text-indigo-400', shimmerBarHtml(occPct, 'bg-indigo-500')],
                [A.t('kpi_vacant'), k.vacant, 'text-emerald-500', ''],
                [A.t('kpi_active_renters'), k.active_renters, 'text-teal-400', ''],
                [A.t('kpi_expected'), A.fmtMoney(expAmt), 'text-[var(--text-primary)]', waveSvg('#6366f1')],
                [A.t('kpi_received'), A.fmtMoney(recAmt), 'text-emerald-500', shimmerBarHtml(recPct, 'bg-emerald-500')],
                [A.t('kpi_pending'), A.fmtMoney(k.pending_rent), 'text-rose-500', liveBarsHtml('bg-rose-500')],
                [A.t('kpi_electricity'), A.fmtMoney(k.electricity_charges), 'text-amber-500', liveBarsHtml('bg-amber-500')],
                [A.t('kpi_addl'), A.fmtMoney(k.additional_charges), 'text-sky-400', ''],
                [A.t('kpi_outstanding'), A.fmtMoney(k.total_outstanding), 'text-rose-500', waveSvg('#f43f5e')]
            ];
            A.qs('tm-d-kpis').innerHTML = cards.map(function (c) {
                return '<div class="tm-kpi"><div class="text-[10px] font-bold uppercase text-[var(--text-secondary)]">' + A.esc(c[0]) + '</div><div class="text-lg font-black mt-1 ' + c[2] + '">' + c[1] + '</div>' + (c[3] || '') + '</div>';
            }).join('');

            renderCharts(r);

            var duesHtml = (r.upcoming_dues || []).map(function (u) {
                var shref = <?= json_encode($settleBase) ?> + '?' + 'renter_id=' + u.renter_id + '&allocation_id=' + u.allocation_id;
                return '<a href="' + shref + '" class="flex items-center justify-between p-2.5 rounded-xl bg-[var(--bg-color)] hover:border hover:border-emerald-500/40">' +
                    '<div class="min-w-0 pr-2"><strong class="block truncate">' + A.esc(u.renter_name) + ' (' + A.esc(u.room_number) + ')</strong><div class="text-[10px] text-[var(--text-secondary)]">' + A.esc(u.period_label) + ' &bull; ' + A.esc(u.due_date) + '</div></div>' +
                    '<span class="font-mono font-black text-rose-500 shrink-0">' + A.fmtMoney(u.remaining_balance) + '</span>' +
                '</a>';
            }).join('') || '<div class="text-[var(--text-secondary)]">' + A.esc(A.t('no_pending_dues')) + '</div>';
            A.qs('tm-d-dues').innerHTML = duesHtml;
            if (A.qs('tm-m-dues')) {
                A.qs('tm-m-dues').innerHTML = (r.upcoming_dues || []).slice(0, 4).map(function (u) {
                    var shref = <?= json_encode($settleBase) ?> + '?' + 'renter_id=' + u.renter_id + '&allocation_id=' + u.allocation_id;
                    return '<a href="' + shref + '" class="flex items-center justify-between p-2.5 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)] active:scale-[0.99] transition">' +
                        '<div class="min-w-0 pr-2"><strong class="block truncate">' + A.esc(u.renter_name) + ' • ' + A.esc(u.room_number) + '</strong><div class="text-[10px] text-[var(--text-secondary)]">' + A.esc(u.period_label) + '</div></div>' +
                        '<span class="font-mono font-black text-rose-500 shrink-0">' + A.fmtMoney(u.remaining_balance) + ' &rarr;</span>' +
                    '</a>';
                }).join('') || '<div class="text-[var(--text-secondary)]">' + A.esc(A.t('no_pending_dues')) + '</div>';
            }

            A.qs('tm-d-pays').innerHTML = (r.recent_payments || []).map(function (py) {
                return '<div class="flex items-center justify-between p-2.5 rounded-xl bg-[var(--bg-color)]">' +
                    '<div><strong>' + A.esc(py.renter_name) + '</strong><div class="text-[10px] font-mono text-[var(--text-secondary)]">' + A.esc(py.receipt_number || '') + ' &bull; ' + A.esc(py.payment_method) + '</div></div>' +
                    '<span class="font-mono font-black text-emerald-500">' + A.fmtMoney(py.amount_received) + '</span>' +
                '</div>';
            }).join('') || '<div class="text-[var(--text-secondary)]">' + A.esc(A.t('no_payments_yet')) + '</div>';

            A.qs('tm-d-regs').innerHTML = (r.recent_registrations || []).map(function (rn) {
                return '<a href="' + <?= json_encode($profileBase) ?> + rn.id + '" class="flex items-center justify-between p-2.5 rounded-xl bg-[var(--bg-color)] hover:border hover:border-emerald-500/40">' +
                    '<div><strong>' + A.esc(rn.full_name) + '</strong><div class="text-[10px] font-mono text-[var(--text-secondary)]">' + A.esc(rn.mobile_number) + '</div></div>' +
                    '<span class="text-[10px] text-[var(--text-secondary)]">' + A.esc(rn.registration_date) + '</span>' +
                '</a>';
            }).join('') || '<div class="text-[var(--text-secondary)]">' + A.esc(A.t('no_renters_yet')) + '</div>';
        }

        function loadDashboard() {
            var y = A.qs('tm-d-year').value, m = A.qs('tm-d-month').value, p = A.qs('tm-d-prop').value;
            if (A.qs('tm-dm-month')) A.qs('tm-dm-month').value = m;
            if (A.qs('tm-dm-year')) A.qs('tm-dm-year').value = y;
            if (A.qs('tm-dm-prop')) A.qs('tm-dm-prop').value = p;
            A.qs('tm-d-year-badge').textContent = y;
            A.get('reports_api.php', { action: 'dashboard_overview', year: y, month: m, property_id: p }).then(function (r) {
                if (!r || !r.ok) {
                    var errHtml = '<div class="tm-card p-6 text-xs text-amber-500 col-span-full">' + A.esc((r && r.error) || 'Select a tenant subscriber or add properties first.') + '</div>';
                    A.qs('tm-d-kpis').innerHTML = errHtml;
                    if (A.qs('tm-m-kpis')) A.qs('tm-m-kpis').innerHTML = errHtml;
                    return;
                }
                renderDashboardData(r);
            });
        }

        window.addEventListener('tm:langchange', function () {
            if (lastData) renderDashboardData(lastData);
        });
        ['tm-d-month', 'tm-d-year', 'tm-d-prop'].forEach(function (id) { A.qs(id).onchange = loadDashboard; });
        loadDashboard();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
</script>
<?php tm_page_footer($ctx); ?>
