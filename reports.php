<?php
require_once __DIR__ . '/includes/layout.php';
$ctx = tm_page_boot(__FILE__, 'Financial Reports & Exports');
?>

<div class="space-y-4 sm:space-y-6 pb-12">
    <div class="tm-no-print"><?php tm_render_nav('tm_reports', $ctx); ?></div>

    <div class="tm-card p-3 sm:p-4 space-y-2.5 tm-no-print">
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2 min-w-0 flex-1">
                <span class="tm-live-bars !h-3.5 shrink-0"><span class="bg-emerald-500"></span><span class="bg-indigo-500"></span><span class="bg-amber-500"></span></span>
                <select id="tm-rep-type" class="tm-input flex-1 sm:!w-auto !py-1.5 font-bold">
                    <option value="monthly_rent">Monthly Rent History</option>
                    <option value="renter_payments">Renter-Wise Payment History</option>
                    <option value="outstanding">Outstanding Rent</option>
                    <option value="partial">Partial Payments</option>
                    <option value="advance">Advance Payments</option>
                    <option value="electricity">Electricity Collection</option>
                    <option value="additional_charges">Additional Charge Collection</option>
                    <option value="monthly_income">Monthly Income Summary</option>
                    <option value="yearly_income">Yearly Income Summary</option>
                    <option value="payment_methods">Payment Method Summary</option>
                </select>
            </div>
            <div class="flex items-center gap-1.5 shrink-0">
                <button type="button" id="tm-rep-filter-toggle" class="md:hidden tm-btn-secondary !py-1.5 !px-2.5 !text-[11px]"><i class="fas fa-sliders text-emerald-500"></i></button>
                <button type="button" id="tm-rep-csv" class="tm-btn-secondary !py-1.5 !px-2.5 !text-[11px]"><i class="fas fa-file-csv text-emerald-500"></i><span class="hidden sm:inline">CSV</span></button>
                <button type="button" id="tm-rep-pdf" class="tm-btn-primary !py-1.5 !px-3 !text-[11px] tm-progress-shimmer"><i class="fas fa-file-pdf"></i><span class="hidden sm:inline">PDF</span></button>
            </div>
        </div>
        <div id="tm-rep-filters" class="hidden md:flex flex-wrap items-center gap-2 pt-2 md:pt-0 border-t md:border-t-0 border-[var(--glass-border)]">
            <select id="tm-rep-prop" class="tm-input w-[calc(50%-0.25rem)] md:!w-auto !py-1.5"><option value="0">All Properties</option></select>
            <select id="tm-rep-rnt" class="tm-input w-[calc(50%-0.25rem)] md:!w-auto !py-1.5"><option value="0">All Renters</option></select>
            <select id="tm-rep-month" class="tm-input w-[calc(50%-0.25rem)] md:!w-auto !py-1.5">
                <option value="0">All Months</option>
                <?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>"><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option><?php endfor; ?>
            </select>
            <input id="tm-rep-year" type="number" class="tm-input w-[calc(50%-0.25rem)] md:!w-24 !py-1.5" value="<?= date('Y') ?>">
            <select id="tm-rep-method" class="tm-input w-full md:!w-auto !py-1.5">
                <option value="">All Methods</option>
                <option value="cash">Cash</option>
                <option value="upi">UPI</option>
                <option value="bank_transfer">Bank Transfer</option>
                <option value="other">Other</option>
            </select>
        </div>
    </div>

    <div class="tm-card p-4 sm:p-5 overflow-hidden">
        <div class="flex items-center justify-between mb-3">
            <h2 id="tm-rep-heading" class="text-base font-black">Report Preview</h2>
            <span id="tm-rep-cnt" class="text-xs text-[var(--text-secondary)]"></span>
        </div>
        <div id="tm-rep-cards" class="md:hidden space-y-2.5"></div>
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead id="tm-rep-thead" class="border-b border-[var(--glass-border)] text-[10px] uppercase text-[var(--text-secondary)]"></thead>
                <tbody id="tm-rep-tbody" class="divide-y divide-[var(--glass-border)]"></tbody>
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

        var currCols = [], currRows = [];
        Promise.all([
            A.get('property_api.php', { action: 'list_properties' }),
            A.get('renter_api.php', { action: 'list_renters', status: 'all' })
        ]).then(function (r) {
            A.qs('tm-rep-prop').innerHTML = '<option value="0">All Properties</option>' + ((r[0] && r[0].properties) || []).map(function (p) { return '<option value="' + p.id + '">' + A.esc(p.name) + '</option>'; }).join('');
            A.qs('tm-rep-rnt').innerHTML = '<option value="0">All Renters</option>' + ((r[1] && r[1].renters) || []).map(function (rn) { return '<option value="' + rn.id + '">' + A.esc(rn.full_name) + '</option>'; }).join('');
        });

        function loadReport() {
            var sel = A.qs('tm-rep-type');
            A.qs('tm-rep-heading').textContent = sel.options[sel.selectedIndex].text;
            A.get('reports_api.php', {
                action: 'financial_report',
                report_type: sel.value,
                property_id: A.qs('tm-rep-prop').value,
                renter_id: A.qs('tm-rep-rnt').value,
                month: A.qs('tm-rep-month').value,
                year: A.qs('tm-rep-year').value,
                payment_method: A.qs('tm-rep-method').value
            }).then(function (r) {
                if (!r || !r.ok) return;
                currCols = r.columns || [];
                currRows = r.rows || [];
                A.qs('tm-rep-cnt').textContent = currRows.length + ' row(s)';
                A.qs('tm-rep-thead').innerHTML = '<tr>' + currCols.map(function (c) { return '<th class="p-3">' + A.esc(c.replace(/_/g, ' ')) + '</th>'; }).join('') + '</tr>';
                A.qs('tm-rep-cards').innerHTML = currRows.length ? currRows.map(function (row) {
                    return '<div class="p-3 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)] space-y-1.5 text-xs">' +
                        currCols.map(function (c) {
                            return '<div class="flex items-center justify-between gap-2"><span class="text-[10px] uppercase font-bold text-[var(--text-secondary)]">' + A.esc(c.replace(/_/g, ' ')) + '</span><span class="font-semibold text-right truncate">' + A.esc(row[c] ?? '-') + '</span></div>';
                        }).join('') +
                    '</div>';
                }).join('') : '<div class="py-6 text-center text-xs text-[var(--text-secondary)]">No data matching selected filters.</div>';

                A.qs('tm-rep-tbody').innerHTML = currRows.length ? currRows.map(function (row) {
                    return '<tr>' + currCols.map(function (c) { return '<td class="p-3">' + A.esc(row[c] ?? '-') + '</td>'; }).join('') + '</tr>';
                }).join('') : '<tr><td colspan="' + Math.max(1, currCols.length) + '" class="p-8 text-center text-[var(--text-secondary)]">No data matching selected filters.</td></tr>';
            });
        }

        if (A.qs('tm-rep-filter-toggle')) {
            A.qs('tm-rep-filter-toggle').onclick = function () {
                var f = A.qs('tm-rep-filters');
                f.classList.toggle('hidden');
                f.classList.toggle('flex');
            };
        }
        ['tm-rep-type', 'tm-rep-prop', 'tm-rep-rnt', 'tm-rep-month', 'tm-rep-year', 'tm-rep-method'].forEach(function (id) { A.qs(id).onchange = loadReport; });

        A.qs('tm-rep-csv').onclick = function () {
            var headers = currCols.map(function (c) { return c.replace(/_/g, ' ').toUpperCase(); });
            var matrix = currRows.map(function (r) { return currCols.map(function (c) { return r[c] ?? ''; }); });
            A.exportTableCsv('tenant_' + A.qs('tm-rep-type').value + '.csv', headers, matrix);
        };
        A.qs('tm-rep-pdf').onclick = function () { window.print(); };

        loadReport();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
</script>
<?php tm_page_footer($ctx); ?>
