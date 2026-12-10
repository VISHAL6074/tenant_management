<?php
require_once __DIR__ . '/includes/layout.php';
$ctx = tm_page_boot(__FILE__, 'Monthly Rent Management');
$settleBase  = $ctx['web_base'] . 'admin/tenant_management/settlement.php';
$profileBase = !empty($ctx['embedded']) ? '?page=tm_renter_profile&renter_id=' : 'renter_profile.php?renter_id=';
?>

<div class="space-y-4 sm:space-y-6 pb-12">
    <?php tm_render_nav('tm_rent_management', $ctx); ?>

    <div class="tm-card p-3 sm:p-4 space-y-2.5">
        <div class="flex items-center justify-between gap-2">
            <div id="tm-rmgt-totals" class="flex items-center gap-1.5 sm:gap-2 text-[11px] sm:text-xs font-bold min-w-0 overflow-x-auto tm-scroll"></div>
            <button type="button" id="tm-rmgt-filter-toggle" class="md:hidden tm-btn-secondary !py-1.5 !px-2.5 !text-[11px] shrink-0">
                <i class="fas fa-sliders text-emerald-500"></i><span>Filter</span>
            </button>
        </div>

        <div id="tm-rmgt-filters" class="hidden md:flex flex-wrap items-center gap-2 pt-1 md:pt-0 border-t md:border-t-0 border-[var(--glass-border)]">
            <select id="tm-rmgt-month" class="tm-input w-[calc(50%-0.25rem)] md:!w-auto !py-1.5">
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>" <?= $m === (int)date('n') ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option>
                <?php endfor; ?>
            </select>
            <select id="tm-rmgt-year" class="tm-input w-[calc(50%-0.25rem)] md:!w-auto !py-1.5">
                <?php for ($y = (int)date('Y') - 2; $y <= (int)date('Y') + 1; $y++): ?>
                    <option value="<?= $y ?>" <?= $y === (int)date('Y') ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
            <select id="tm-rmgt-prop" class="tm-input w-[calc(50%-0.25rem)] md:!w-auto md:min-w-[160px] !py-1.5"><option value="0">All Properties</option></select>
            <select id="tm-rmgt-status" class="tm-input w-[calc(50%-0.25rem)] md:!w-auto !py-1.5">
                <option value="">All Statuses</option>
                <option value="pending">Pending</option>
                <option value="partially_paid">Partially Paid</option>
                <option value="overdue">Overdue</option>
                <option value="paid">Paid</option>
                <option value="advance_paid">Advance Paid</option>
            </select>
        </div>
    </div>

    <!-- Mobile Minimal One-Line Live Animated List -->
    <div id="tm-rmgt-cards" class="md:hidden space-y-2"></div>

    <!-- Desktop Table View -->
    <div class="tm-card overflow-hidden hidden md:block">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-[var(--glass-border)] text-[10px] uppercase text-[var(--text-secondary)]">
                    <tr>
                        <th class="p-3.5">Renter</th>
                        <th class="p-3.5">Property / Room</th>
                        <th class="p-3.5 text-right">Monthly Rent</th>
                        <th class="p-3.5 text-right">Prev Due</th>
                        <th class="p-3.5 text-right">Electricity</th>
                        <th class="p-3.5 text-right">Addl. Charges</th>
                        <th class="p-3.5 text-right">Total Payable</th>
                        <th class="p-3.5 text-right">Received</th>
                        <th class="p-3.5 text-right">Remaining</th>
                        <th class="p-3.5">Status</th>
                        <th class="p-3.5 text-right">Action</th>
                    </tr>
                </thead>
                <tbody id="tm-rmgt-tbody" class="divide-y divide-[var(--glass-border)]"></tbody>
            </table>
        </div>
    </div>
</div>

<script>
(function () {
    function boot() {
        var A = window.TmApp;
        if (!A) return;
        A.init({ ajaxBase: <?= json_encode($ctx['ajax_base']) ?>, csrf: <?= json_encode($ctx['csrf']) ?>, subscriberId: <?= json_encode($ctx['subscriber_id']) ?> });

        A.get('property_api.php', { action: 'list_properties' }).then(function (r) {
            var opts = ((r && r.properties) || []).map(function (p) { return '<option value="' + p.id + '">' + A.esc(p.name) + '</option>'; }).join('');
            A.qs('tm-rmgt-prop').innerHTML = '<option value="0">All Properties</option>' + opts;
        });

        function loadLedger() {
            var y = A.qs('tm-rmgt-year').value, m = A.qs('tm-rmgt-month').value;
            A.get('finance_api.php', {
                action: 'monthly_ledger',
                year: y, month: m,
                property_id: A.qs('tm-rmgt-prop').value,
                status: A.qs('tm-rmgt-status').value
            }).then(function (r) {
                var rows = (r && r.ledger) || [];
                var tb = A.qs('tm-rmgt-tbody');
                var cards = A.qs('tm-rmgt-cards');
                var totPay = 0, totRec = 0, totRem = 0;

                cards.innerHTML = rows.length ? rows.map(function (row, index) {
                    var remAmt = Number(row.remaining_balance || 0);
                    var prevDue = Number(row.previous_outstanding || 0);
                    var combinedDue = remAmt + prevDue;
                    var isUnpaid = combinedDue > 0.009;
                    var curM = Number(row.billing_month), curY = Number(row.billing_year);
                    var nxtM = curM === 12 ? 1 : curM + 1;
                    var nxtY = curM === 12 ? curY + 1 : curY;
                    var sHref = <?= json_encode($settleBase) ?> + '?' +
                        'renter_id=' + row.renter_id + '&allocation_id=' + row.allocation_id +
                        '&year=' + (isUnpaid ? curY : nxtY) + '&month=' + (isUnpaid ? curM : nxtM);
                    var dotCls = isUnpaid ? 'bg-rose-500 tm-pulse-ring' : 'bg-emerald-500';
                    var av = row.profile_photo
                        ? '<img loading="lazy" decoding="async" src="' + A.cfg.ajaxBase + 'download_document.php?inline=1&thumb=1&size=128&rel=' + encodeURIComponent(row.profile_photo) + '" class="w-9 h-9 rounded-full object-cover shrink-0 border border-[var(--glass-border)]">'
                        : '<div class="w-9 h-9 rounded-full bg-emerald-500/15 text-emerald-500 flex items-center justify-center font-black text-xs shrink-0">' + A.esc((row.renter_name || 'R').slice(0, 1).toUpperCase()) + '</div>';

                    return '<a href="' + sHref + '" style="--tm-enter-delay:' + Math.min(index, 10) * 35 + 'ms" class="tm-card tm-ledger-enter px-3 py-2.5 flex items-center justify-between gap-2.5 active:scale-[0.99] transition">' +
                        '<div class="flex items-center gap-2.5 min-w-0 flex-1">' + av +
                            '<div class="min-w-0 flex-1">' +
                                '<div class="flex items-center gap-1.5">' +
                                    '<span class="w-2 h-2 rounded-full shrink-0 ' + dotCls + '"></span>' +
                                    '<span class="text-[13px] font-bold truncate">' + A.esc(row.renter_name) + '</span>' +
                                '</div>' +
                                '<div class="flex items-center gap-1.5 text-[11px] text-[var(--text-secondary)] truncate">' +
                                    '<span class="truncate">Room ' + A.esc(row.room_number) + ' &bull; ' + A.esc(row.property_name) + '</span>' +
                                '</div>' +
                            '</div>' +
                        '</div>' +
                        '<div class="flex items-center gap-2 shrink-0">' +
                            '<div class="text-right">' +
                                '<div class="text-[13px] font-extrabold ' + (isUnpaid ? 'text-rose-500' : 'text-emerald-500') + '">' + A.fmtMoney(isUnpaid ? combinedDue : row.total_payable) + '</div>' +
                                (prevDue > 0.009 ? '<div class="text-[9px] font-bold text-rose-500">Prev due: ' + A.fmtMoney(prevDue) + '</div>' : '') +
                                (remAmt > 0.009 ? '<div class="text-[9px] text-[var(--text-secondary)]">This month: ' + A.fmtMoney(remAmt) + '</div>' : '') +
                            '</div>' +
                            (isUnpaid
                                ? '<span class="tm-btn-primary !py-1.5 !px-3 !text-[11px] tm-progress-shimmer">' + A.esc(A.t('settle_rent')) + '</span>'
                                : '<span class="px-2.5 py-1.5 rounded-xl bg-emerald-500/15 text-emerald-500 text-[10px] font-extrabold">Paid &bull; ' + A.esc(A.t('next_month_short')) + ' &rarr;</span>') +
                        '</div>' +
                    '</a>';
                }).join('') : '<div class="tm-card p-6 text-center text-xs text-[var(--text-secondary)]">No rent invoices for this month yet. Allocate renters to rooms first.</div>';

                tb.innerHTML = rows.length ? rows.map(function (row, index) {
                    var recAmt = Number(row.amount_paid || 0) + Number(row.advance_applied || 0);
                    totPay += Number(row.total_payable || 0);
                    totRec += recAmt;
                    totRem += Number(row.remaining_balance || 0) + Number(row.previous_outstanding || 0);

                    var av = row.profile_photo
                        ? '<img loading="lazy" decoding="async" src="' + A.cfg.ajaxBase + 'download_document.php?inline=1&thumb=1&size=128&rel=' + encodeURIComponent(row.profile_photo) + '" class="w-8 h-8 rounded-full object-cover shrink-0">'
                        : '<div class="w-8 h-8 rounded-full bg-emerald-500/15 text-emerald-500 flex items-center justify-center font-black shrink-0">' + A.esc((row.renter_name || 'R').slice(0, 1).toUpperCase()) + '</div>';

                    var curMDesk = Number(row.billing_month), curYDesk = Number(row.billing_year);
                    var isUnpaidDesk = (Number(row.remaining_balance || 0) + Number(row.previous_outstanding || 0)) > 0.009;
                    var nxtMDesk = curMDesk === 12 ? 1 : curMDesk + 1;
                    var nxtYDesk = curMDesk === 12 ? curYDesk + 1 : curYDesk;
                    var sHrefDesk = <?= json_encode($settleBase) ?> + '?' +
                        'renter_id=' + row.renter_id + '&allocation_id=' + row.allocation_id +
                        '&year=' + (isUnpaidDesk ? curYDesk : nxtYDesk) + '&month=' + (isUnpaidDesk ? curMDesk : nxtMDesk);

                    return '<tr style="--tm-enter-delay:' + Math.min(index, 10) * 25 + 'ms" class="tm-ledger-row-enter hover:bg-[var(--bg-color)]/50 transition">' +
                        '<td class="p-3.5"><div class="flex items-center gap-2.5">' + av +
                            '<div><a href="' + <?= json_encode($profileBase) ?> + row.renter_id + '" class="font-bold hover:text-emerald-500">' + A.esc(row.renter_name) + '</a>' +
                            '<div class="text-[10px] font-mono text-[var(--text-secondary)]">' + A.esc(row.mobile_number) + '</div></div></div></td>' +
                        '<td class="p-3.5"><div class="font-bold">' + A.esc(row.property_name) + '</div><div class="text-[10px] text-[var(--text-secondary)]">Room ' + A.esc(row.room_number) + '</div></td>' +
                        '<td class="p-3.5 text-right font-mono">' + A.fmtMoney(row.base_rent) + '</td>' +
                        '<td class="p-3.5 text-right font-mono ' + (Number(row.previous_outstanding) > 0 ? 'text-rose-500 font-bold' : 'text-[var(--text-secondary)]') + '">' + A.fmtMoney(row.previous_outstanding) + '</td>' +
                        '<td class="p-3.5 text-right font-mono">' + A.fmtMoney(row.electricity_charge) + '</td>' +
                        '<td class="p-3.5 text-right font-mono">' + A.fmtMoney(Number(row.additional_charges_total) + Number(row.late_fee) - Number(row.discount_amount)) + '</td>' +
                        '<td class="p-3.5 text-right font-mono font-bold">' + A.fmtMoney(row.total_payable) + '</td>' +
                        '<td class="p-3.5 text-right font-mono text-emerald-500 font-bold">' + A.fmtMoney(recAmt) + '</td>' +
                        '<td class="p-3.5 text-right font-mono font-black ' + (Number(row.remaining_balance) > 0 ? 'text-rose-500' : 'text-emerald-500') + '">' + A.fmtMoney(row.remaining_balance) + '</td>' +
                        '<td class="p-3.5">' + A.statusBadge(row.status) + '</td>' +
                        '<td class="p-3.5 text-right"><a href="' + sHrefDesk + '" class="tm-btn-primary !py-1.5 !px-3 !text-[11px] whitespace-nowrap"><i class="fas fa-cash-register"></i>' + A.esc(isUnpaidDesk ? A.t('settle_rent') : (A.t('pay_next_month') + ' →')) + '</a></td>' +
                    '</tr>';
                }).join('') : '<tr><td colspan="11" class="p-8 text-center text-[var(--text-secondary)]">No rent invoices for this month yet. Allocate renters to rooms first.</td></tr>';

                A.qs('tm-rmgt-totals').innerHTML =
                    '<span class="tm-live-bars !h-3.5 mr-1"><span class="bg-emerald-500"></span><span class="bg-emerald-500"></span><span class="bg-rose-500"></span></span>' +
                    '<span class="px-2.5 py-1 rounded-lg bg-[var(--bg-color)] truncate">' + A.fmtMoney(totPay) + '</span>' +
                    '<span class="px-2.5 py-1 rounded-lg bg-emerald-500/15 text-emerald-500 truncate">+' + A.fmtMoney(totRec) + '</span>' +
                    '<span class="px-2.5 py-1 rounded-lg bg-rose-500/15 text-rose-500 truncate">Due ' + A.fmtMoney(totRem) + '</span>';
            });
        }

        if (A.qs('tm-rmgt-filter-toggle')) {
            A.qs('tm-rmgt-filter-toggle').onclick = function () {
                var f = A.qs('tm-rmgt-filters');
                f.classList.toggle('hidden');
                f.classList.toggle('flex');
            };
        }
        var prevFilterM = Number(A.qs('tm-rmgt-month').value || 1);
        A.qs('tm-rmgt-month').onchange = function () {
            var nm = Number(this.value);
            if (prevFilterM === 12 && nm === 1) A.qs('tm-rmgt-year').value = String(Number(A.qs('tm-rmgt-year').value) + 1);
            else if (prevFilterM === 1 && nm === 12) A.qs('tm-rmgt-year').value = String(Number(A.qs('tm-rmgt-year').value) - 1);
            prevFilterM = nm;
            loadLedger();
        };
        ['tm-rmgt-year', 'tm-rmgt-prop', 'tm-rmgt-status'].forEach(function (id) { A.qs(id).onchange = loadLedger; });
        window.addEventListener('tm:langchange', loadLedger);
        loadLedger();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
</script>
<?php tm_page_footer($ctx); ?>
