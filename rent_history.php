<?php
require_once __DIR__ . '/includes/layout.php';
$ctx = tm_page_boot(__FILE__, 'Rent History Ledger');
?>

<div class="space-y-4 sm:space-y-6 pb-12">
    <?php tm_render_nav('tm_rent_history', $ctx); ?>

    <div class="tm-card p-3 sm:p-4 space-y-2.5">
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2 min-w-0">
                <span class="tm-live-bars !h-3.5 shrink-0"><span class="bg-emerald-500"></span><span class="bg-indigo-500"></span><span class="bg-amber-500"></span></span>
                <span class="text-xs sm:text-sm font-extrabold truncate">Rent History</span>
            </div>
            <button type="button" id="tm-rh-filter-toggle" class="md:hidden tm-btn-secondary !py-1.5 !px-2.5 !text-[11px] shrink-0">
                <i class="fas fa-sliders text-emerald-500"></i><span>Filter</span>
            </button>
        </div>
        <div id="tm-rh-filters" class="hidden md:flex flex-wrap items-center gap-2 pt-2 md:pt-0 border-t md:border-t-0 border-[var(--glass-border)]">
            <select id="tm-rh-prop" class="tm-input w-[calc(50%-0.25rem)] md:!w-auto md:min-w-[160px] !py-1.5"><option value="0">All Properties</option></select>
            <select id="tm-rh-rnt" class="tm-input w-[calc(50%-0.25rem)] md:!w-auto md:min-w-[160px] !py-1.5"><option value="0">All Renters</option></select>
            <select id="tm-rh-month" class="tm-input w-[calc(50%-0.25rem)] md:!w-auto !py-1.5">
                <option value="0">All Months</option>
                <?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>"><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option><?php endfor; ?>
            </select>
            <input id="tm-rh-year" type="number" class="tm-input w-[calc(50%-0.25rem)] md:!w-24 !py-1.5" placeholder="Year">
            <select id="tm-rh-status" class="tm-input w-full md:!w-auto !py-1.5">
                <option value="">All Statuses</option>
                <option value="paid">Paid</option>
                <option value="partially_paid">Partially Paid</option>
                <option value="pending">Pending</option>
                <option value="overdue">Overdue</option>
                <option value="advance_paid">Advance Paid</option>
            </select>
        </div>
    </div>

    <div id="tm-rh-cards" class="md:hidden space-y-2"></div>

    <div class="tm-card overflow-hidden hidden md:block">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-[var(--glass-border)] text-[10px] uppercase text-[var(--text-secondary)]">
                    <tr>
                        <th class="p-3.5">Invoice #</th>
                        <th class="p-3.5">Period</th>
                        <th class="p-3.5">Renter</th>
                        <th class="p-3.5">Property / Room</th>
                        <th class="p-3.5 text-right">Rent</th>
                        <th class="p-3.5 text-right">Electricity</th>
                        <th class="p-3.5 text-right">Charges</th>
                        <th class="p-3.5 text-right">Payable</th>
                        <th class="p-3.5 text-right">Received</th>
                        <th class="p-3.5 text-right">Balance</th>
                        <th class="p-3.5">Status</th>
                    </tr>
                </thead>
                <tbody id="tm-rh-tbody" class="divide-y divide-[var(--glass-border)]"></tbody>
            </table>
    </div>
    <div class="tm-card p-3.5 sm:p-4 flex items-center justify-between text-xs">
        <span id="tm-rh-pageinfo" class="text-[var(--text-secondary)]"></span>
        <div class="flex gap-2">
            <button type="button" id="tm-rh-prev" class="tm-btn-secondary !py-1.5 !px-3">Prev</button>
            <button type="button" id="tm-rh-next" class="tm-btn-secondary !py-1.5 !px-3">Next</button>
        </div>
    </div>
</div>

<script>
(function () {
    function boot() {
        var A = window.TmApp;
        if (!A) return;
        A.init({ ajaxBase: <?= json_encode($ctx['ajax_base']) ?>, csrf: <?= json_encode($ctx['csrf']) ?>, subscriberId: <?= json_encode($ctx['subscriber_id']) ?> });

        var page = 1, total = 0;
        Promise.all([
            A.get('property_api.php', { action: 'list_properties' }),
            A.get('renter_api.php', { action: 'list_renters', status: 'all' })
        ]).then(function (r) {
            A.qs('tm-rh-prop').innerHTML = '<option value="0">All Properties</option>' + ((r[0] && r[0].properties) || []).map(function (p) { return '<option value="' + p.id + '">' + A.esc(p.name) + '</option>'; }).join('');
            A.qs('tm-rh-rnt').innerHTML = '<option value="0">All Renters</option>' + ((r[1] && r[1].renters) || []).map(function (rn) { return '<option value="' + rn.id + '">' + A.esc(rn.full_name) + '</option>'; }).join('');
        });

        function load() {
            A.get('reports_api.php', {
                action: 'rent_history',
                property_id: A.qs('tm-rh-prop').value,
                renter_id: A.qs('tm-rh-rnt').value,
                month: A.qs('tm-rh-month').value,
                year: A.qs('tm-rh-year').value,
                status: A.qs('tm-rh-status').value,
                p: page
            }).then(function (r) {
                var rows = (r && r.rows) || [];
                total = (r && r.total) || 0;
                A.qs('tm-rh-cards').innerHTML = rows.map(function (row) {
                    var rec = Number(row.amount_paid || 0) + Number(row.advance_applied || 0);
                    var rem = Number(row.remaining_balance || 0);
                    var isUnpaid = rem > 0.009;
                    return '<div class="tm-card px-3 py-2.5 flex items-center justify-between gap-2.5">' +
                        '<div class="min-w-0 flex-1">' +
                            '<div class="flex items-center gap-1.5">' +
                                '<span class="w-2 h-2 rounded-full shrink-0 ' + (isUnpaid ? 'bg-rose-500 tm-pulse-ring' : 'bg-emerald-500') + '"></span>' +
                                '<span class="text-[13px] font-bold truncate">' + A.esc(row.renter_name) + '</span>' +
                                '<span class="text-[10px] font-bold text-[var(--text-secondary)] shrink-0">' + A.esc(row.period_label) + '</span>' +
                            '</div>' +
                            '<div class="text-[11px] text-[var(--text-secondary)] truncate">Room ' + A.esc(row.room_number) + ' &bull; ' + A.esc(row.property_name) + ' &bull; Paid ' + A.fmtMoney(rec) + '</div>' +
                        '</div>' +
                        '<div class="text-right shrink-0">' +
                            '<div class="text-[13px] font-extrabold ' + (isUnpaid ? 'text-rose-500' : 'text-emerald-500') + '">' + A.fmtMoney(isUnpaid ? rem : row.total_payable) + '</div>' +
                            '<span class="text-[10px] font-bold text-[var(--text-secondary)]">' + A.esc(String(row.status || '').replace(/_/g, ' ')) + '</span>' +
                        '</div>' +
                    '</div>';
                }).join('') || '<div class="tm-card p-6 text-center text-xs text-[var(--text-secondary)]">No historical rent records match your filter.</div>';

                A.qs('tm-rh-tbody').innerHTML = rows.map(function (row) {
                    var rec = Number(row.amount_paid || 0) + Number(row.advance_applied || 0);
                    return '<tr>' +
                        '<td class="p-3.5 font-mono font-bold">' + A.esc(row.invoice_number) + '</td>' +
                        '<td class="p-3.5 font-bold">' + A.esc(row.period_label) + '</td>' +
                        '<td class="p-3.5 font-bold">' + A.esc(row.renter_name) + '</td>' +
                        '<td class="p-3.5">' + A.esc(row.property_name + ' • ' + row.room_number) + '</td>' +
                        '<td class="p-3.5 text-right font-mono">' + A.fmtMoney(row.base_rent) + '</td>' +
                        '<td class="p-3.5 text-right font-mono">' + A.fmtMoney(row.electricity_charge) + '</td>' +
                        '<td class="p-3.5 text-right font-mono">' + A.fmtMoney(Number(row.additional_charges_total) + Number(row.late_fee) - Number(row.discount_amount)) + '</td>' +
                        '<td class="p-3.5 text-right font-mono font-bold">' + A.fmtMoney(row.total_payable) + '</td>' +
                        '<td class="p-3.5 text-right font-mono text-emerald-500 font-bold">' + A.fmtMoney(rec) + '</td>' +
                        '<td class="p-3.5 text-right font-mono font-black ' + (Number(row.remaining_balance) > 0 ? 'text-rose-500' : 'text-emerald-500') + '">' + A.fmtMoney(row.remaining_balance) + '</td>' +
                        '<td class="p-3.5">' + A.statusBadge(row.status) + '</td>' +
                    '</tr>';
                }).join('') || '<tr><td colspan="11" class="p-8 text-center text-[var(--text-secondary)]">No historical rent records match your filter.</td></tr>';
                A.qs('tm-rh-pageinfo').textContent = 'Page ' + page + ' • ' + total + ' total records';
            });
        }

        if (A.qs('tm-rh-filter-toggle')) {
            A.qs('tm-rh-filter-toggle').onclick = function () {
                var f = A.qs('tm-rh-filters');
                f.classList.toggle('hidden');
                f.classList.toggle('flex');
            };
        }
        ['tm-rh-prop', 'tm-rh-rnt', 'tm-rh-month', 'tm-rh-year', 'tm-rh-status'].forEach(function (id) { A.qs(id).onchange = function () { page = 1; load(); }; });
        A.qs('tm-rh-prev').onclick = function () { if (page > 1) { page--; load(); } };
        A.qs('tm-rh-next').onclick = function () { if (page * 25 < total) { page++; load(); } };
        load();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
</script>
<?php tm_page_footer($ctx); ?>
