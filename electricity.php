<?php
require_once __DIR__ . '/includes/layout.php';
$ctx = tm_page_boot(__FILE__, 'Electricity Meter Management');
?>

<div class="space-y-6 pb-12">
    <?php tm_render_nav('tm_electricity', $ctx); ?>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <form id="tm-el-form" class="tm-card p-5 space-y-4">
            <h2 class="text-base font-black"><i class="fas fa-bolt text-amber-500 mr-1.5"></i>Record / Correct Meter Reading</h2>
            <input type="hidden" id="tm-el-corr-id" value="">

            <div id="tm-el-corr-banner" class="hidden p-3 rounded-xl bg-amber-500/10 border border-amber-500/30 text-xs space-y-2">
                <div class="font-bold text-amber-500">Issuing Auditable Correction (Original preserved)</div>
                <input id="tm-el-corr-reason" type="text" class="tm-input" placeholder="Mandatory correction reason...">
                <button type="button" id="tm-el-corr-cancel" class="text-[11px] font-bold text-rose-500">Cancel Correction</button>
            </div>

            <div>
                <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Room *</label>
                <select id="tm-el-room" class="tm-input" required></select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Month</label>
                    <input id="tm-el-month" type="number" min="1" max="12" class="tm-input" value="<?= date('n') ?>">
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Year</label>
                    <input id="tm-el-year" type="number" class="tm-input" value="<?= date('Y') ?>">
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Previous</label>
                    <input id="tm-el-prev" type="number" step="0.01" class="tm-input font-mono" value="0">
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Current *</label>
                    <input id="tm-el-curr" type="number" step="0.01" class="tm-input font-mono" required>
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Rate/Unit</label>
                    <input id="tm-el-rate" type="number" step="0.01" class="tm-input font-mono" value="8">
                </div>
            </div>
            <div class="flex items-center justify-between text-xs">
                <label class="flex items-center gap-1.5 font-bold cursor-pointer"><input id="tm-el-reset" type="checkbox" class="accent-amber-500">Meter Reset</label>
                <span id="tm-el-preview" class="font-mono font-bold text-emerald-500">0 units = ₹0.00</span>
            </div>
            <button type="submit" class="tm-btn-primary w-full !py-2.5 tm-progress-shimmer">Save Meter Reading</button>
        </form>

        <div class="tm-card p-3.5 sm:p-5 lg:col-span-2 space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm sm:text-base font-extrabold flex items-center gap-2"><span class="tm-live-bars !h-3.5"><span class="bg-amber-500"></span><span class="bg-emerald-500"></span><span class="bg-amber-500"></span></span><span>Electricity Reading History</span></h2>
            </div>
            <div id="tm-el-cards" class="md:hidden space-y-2"></div>
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-[var(--glass-border)] text-[10px] uppercase text-[var(--text-secondary)]">
                        <tr>
                            <th class="py-2 pr-2">Date / Period</th>
                            <th class="py-2 pr-2">Room / Renter</th>
                            <th class="py-2 pr-2 font-mono">Prev &rarr; Curr</th>
                            <th class="py-2 pr-2">Units &times; Rate</th>
                            <th class="py-2 pr-2">Charge</th>
                            <th class="py-2 text-right">Audit</th>
                        </tr>
                    </thead>
                    <tbody id="tm-el-tbody" class="divide-y divide-[var(--glass-border)]"></tbody>
                </table>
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
        function requestTxPin(){var username=prompt('Enter operator username for audit attribution (leave blank if not using transaction users):');if(username===null)return null;var pin=username===''?'':prompt('Enter four-digit PIN if verification is enabled (otherwise leave blank):');if(pin===null)return null;if(pin!==''&&!/^\d{4}$/.test(pin)){A.toast('Enter a valid four-digit PIN.',true);return null;}return {username:username,pin:pin};}

        var readings = [];
        function calcPreview() {
            var p = parseFloat(A.qs('tm-el-prev').value || '0') || 0;
            var c = parseFloat(A.qs('tm-el-curr').value || '0') || 0;
            var r = parseFloat(A.qs('tm-el-rate').value || '0') || 0;
            var rst = A.qs('tm-el-reset').checked;
            var u = rst ? Math.max(0, c) : Math.max(0, c - p);
            A.qs('tm-el-preview').textContent = u.toFixed(2) + ' units = ' + A.fmtMoney(u * r);
        }

        function loadRoomsAndReadings() {
            Promise.all([
                A.get('property_api.php', { action: 'list_rooms' }),
                A.get('finance_api.php', { action: 'list_electricity_readings' })
            ]).then(function (res) {
                var rms = (res[0] && res[0].rooms) || [];
                readings = (res[1] && res[1].readings) || [];
                var st = (res[1] && res[1].settings) || {};
                A.qs('tm-el-rate').value = st.electricity_unit_rate || 8;
                A.qs('tm-el-room').innerHTML = rms.map(function (rm) {
                    return '<option value="' + rm.id + '">' + A.esc(rm.property_name + ' / Room ' + rm.room_number + (rm.renter_name ? ' (' + rm.renter_name + ')' : '')) + '</option>';
                }).join('') || '<option value="">Create rooms first</option>';

                A.qs('tm-el-cards').innerHTML = readings.map(function (rd) {
                    var sup = Number(rd.is_superseded) === 1;
                    return '<div class="tm-card px-3 py-2.5 flex items-center justify-between gap-2.5 ' + (sup ? 'opacity-50 line-through' : '') + '">' +
                        '<div class="min-w-0 flex-1">' +
                            '<div class="flex items-center gap-1.5">' +
                                '<span class="w-2 h-2 rounded-full shrink-0 ' + (sup ? 'bg-slate-400' : 'bg-amber-500 tm-pulse-ring') + '"></span>' +
                                '<span class="text-[13px] font-bold truncate">Room ' + A.esc(rd.room_number) + ' &bull; ' + A.esc(rd.renter_name || 'Vacant') + '</span>' +
                            '</div>' +
                            '<div class="text-[11px] text-[var(--text-secondary)] truncate">' + rd.previous_reading + ' &rarr; ' + rd.current_reading + ' (' + rd.units_consumed + ' u) &bull; ' + rd.billing_month + '/' + rd.billing_year + '</div>' +
                        '</div>' +
                        '<div class="flex items-center gap-2 shrink-0">' +
                            '<span class="text-[13px] font-extrabold text-amber-500">' + A.fmtMoney(rd.charge_amount) + '</span>' +
                            (sup ? '<span class="text-[10px] font-bold text-[var(--text-secondary)]">Old</span>'
                                : '<button type="button" class="tm-el-corr tm-btn-secondary !py-1 !px-2.5 !text-[11px]" data-id="' + rd.id + '">Correct</button>') +
                        '</div>' +
                    '</div>';
                }).join('') || '<div class="py-6 text-center text-xs text-[var(--text-secondary)]">No readings recorded yet.</div>';

                A.qs('tm-el-tbody').innerHTML = readings.map(function (rd) {
                    var sup = Number(rd.is_superseded) === 1;
                    return '<tr class="' + (sup ? 'opacity-50 line-through' : '') + '">' +
                        '<td class="py-2 pr-2">' + A.esc(rd.reading_date) + '<div class="text-[10px] text-[var(--text-secondary)]">' + rd.billing_month + '/' + rd.billing_year + '</div></td>' +
                        '<td class="py-2 pr-2 font-bold">' + A.esc(rd.property_name + ' • ' + rd.room_number) + '<div class="text-[10px] text-[var(--text-secondary)]">' + A.esc(rd.renter_name || 'Vacant') + '</div></td>' +
                        '<td class="py-2 pr-2 font-mono">' + rd.previous_reading + ' &rarr; ' + rd.current_reading + '</td>' +
                        '<td class="py-2 pr-2 font-mono">' + rd.units_consumed + ' &times; ' + A.fmtMoney(rd.unit_rate) + '</td>' +
                        '<td class="py-2 pr-2 font-mono font-bold text-amber-500">' + A.fmtMoney(rd.charge_amount) + '</td>' +
                        '<td class="py-2 text-right">' +
                            (sup ? '<span class="tm-badge bg-slate-500/20">Superseded</span>' :
                                (Number(rd.is_correction) === 1 ? '<span class="tm-badge bg-amber-500/20 text-amber-500 mr-1">Corrected</span>' : '') +
                                '<button type="button" class="tm-el-corr tm-btn-secondary !py-1 !px-2 !text-[10px]" data-id="' + rd.id + '">Correct</button>') +
                        '</td>' +
                    '</tr>';
                }).join('') || '<tr><td colspan="6" class="py-6 text-center text-[var(--text-secondary)]">No readings recorded yet.</td></tr>';

                document.querySelectorAll('.tm-el-corr').forEach(function (b) {
                    b.onclick = function () {
                        var rd = readings.find(function (x) { return Number(x.id) === Number(b.dataset.id); });
                        if (!rd) return;
                        A.qs('tm-el-corr-id').value = rd.id;
                        A.qs('tm-el-room').value = rd.room_id;
                        A.qs('tm-el-prev').value = rd.previous_reading;
                        A.qs('tm-el-curr').value = rd.current_reading;
                        A.qs('tm-el-rate').value = rd.unit_rate;
                        A.qs('tm-el-corr-banner').classList.remove('hidden');
                        calcPreview();
                    };
                });
            });
        }

        ['tm-el-prev', 'tm-el-curr', 'tm-el-rate'].forEach(function (id) { A.qs(id).oninput = calcPreview; });
        A.qs('tm-el-reset').onchange = calcPreview;
        A.qs('tm-el-corr-cancel').onclick = function () { A.qs('tm-el-corr-id').value = ''; A.qs('tm-el-corr-banner').classList.add('hidden'); };

        A.qs('tm-el-form').onsubmit = function (e) {
            e.preventDefault();
            var txPin=requestTxPin();if(txPin===null)return;
            var corrId = A.qs('tm-el-corr-id').value;
            A.post('finance_api.php', {
                action: 'record_electricity_reading',
                room_id: A.qs('tm-el-room').value,
                billing_month: A.qs('tm-el-month').value,
                billing_year: A.qs('tm-el-year').value,
                previous_reading: A.qs('tm-el-prev').value,
                current_reading: A.qs('tm-el-curr').value,
                unit_rate: A.qs('tm-el-rate').value,
                is_meter_reset: A.qs('tm-el-reset').checked ? 1 : 0,
                is_correction: corrId ? 1 : 0,
                corrects_reading_id: corrId || '',
                correction_reason: A.qs('tm-el-corr-reason').value, transaction_pin:txPin.pin, transaction_username:txPin.username
            }).then(function (r) {
                if (!r || !r.ok) { A.toast((r && r.error) || 'Failed', true); return; }
                A.qs('tm-el-corr-id').value = '';
                A.qs('tm-el-corr-banner').classList.add('hidden');
                A.toast('Electricity reading saved!');
                loadRoomsAndReadings();
            });
        };

        loadRoomsAndReadings();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
</script>
<?php tm_page_footer($ctx); ?>
