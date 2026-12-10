<?php
require_once __DIR__ . '/includes/layout.php';
$ctx = tm_page_boot(__FILE__, 'Room Allocation & Agreements');
$preRoomId   = (int)($_GET['room_id'] ?? 0);
$preRenterId = (int)($_GET['renter_id'] ?? 0);
?>

<div class="space-y-6 pb-12">
    <?php tm_render_nav('tm_allocations', $ctx); ?>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <!-- Workflow B: Allocate Existing Renter / Transfer Room -->
        <form id="tm-al-form" class="tm-card p-5 space-y-4">
            <h2 class="text-base font-black text-[var(--text-primary)]"><i class="fas fa-key text-emerald-500 mr-1.5"></i>Allocate / Transfer Room</h2>
            <p class="text-[11px] text-[var(--text-secondary)]">Assign an existing renter to an available room. Moving a renter automatically closes their prior allocation while keeping historical rent records intact.</p>

            <div>
                <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Select Renter *</label>
                <select id="tm-al-renter" class="tm-input" required></select>
            </div>
            <div>
                <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Select Vacant Room *</label>
                <input type="hidden" id="tm-al-room" value="">
                <div id="tm-al-room-picker"></div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Monthly Rent *</label>
                    <input id="tm-al-rent" type="number" step="0.01" class="tm-input" required>
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Security Deposit</label>
                    <input id="tm-al-dep" type="number" step="0.01" class="tm-input" value="0">
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Start Date *</label>
                    <input id="tm-al-start" type="date" class="tm-input" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Settlement Until Date</label>
                    <input id="tm-al-settlement-until" type="date" class="tm-input" title="Rent is covered through this date">
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Due Day</label>
                    <input id="tm-al-due" type="number" min="1" max="28" class="tm-input" value="5">
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Billing Cycle</label>
                    <select id="tm-al-cycle" class="tm-input">
                        <option value="monthly">Monthly</option>
                        <option value="quarterly">Quarterly</option>
                        <option value="yearly">Yearly</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Electricity Method</label>
                    <select id="tm-al-elmethod" class="tm-input">
                        <option value="unit_based">Unit Metered</option>
                        <option value="fixed">Fixed Fee</option>
                        <option value="included">Included in Rent</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Initial Meter Reading</label>
                    <input id="tm-al-initm" type="number" step="0.01" class="tm-input" value="0">
                </div>
            </div>
            <div>
                <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Recurring Additional Charges (Check to include)</label>
                <div id="tm-al-recbox" class="space-y-1.5 max-h-36 overflow-y-auto p-2.5 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)] text-xs"></div>
            </div>
            <div>
                <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Agreement Terms / Notes</label>
                <textarea id="tm-al-notes" rows="2" class="tm-input"></textarea>
            </div>
            <button type="submit" class="tm-btn-primary w-full !py-2.5">Confirm Room Allocation &amp; Agreement</button>
        </form>

        <!-- Active & Historical Allocations -->
        <div class="tm-card p-4 sm:p-5 lg:col-span-2 space-y-4">
            <h2 class="text-base font-black text-[var(--text-primary)]">Active &amp; Historical Allocations</h2>
            <div id="tm-al-cards" class="md:hidden space-y-3"></div>
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-[var(--glass-border)] text-[10px] uppercase text-[var(--text-secondary)]">
                        <tr>
                            <th class="py-2 pr-3">Renter</th>
                            <th class="py-2 pr-3">Property / Floor / Room</th>
                            <th class="py-2 pr-3">Rent &amp; Deposit</th>
                            <th class="py-2 pr-3">Term</th>
                            <th class="py-2">Status</th>
                        </tr>
                    </thead>
                    <tbody id="tm-al-tbody" class="divide-y divide-[var(--glass-border)]"></tbody>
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

        var preRoom = <?= json_encode($preRoomId) ?>;
        var preRenter = <?= json_encode($preRenterId) ?>;
        var rooms = [], chargeTypes = [], roomPicker = null;

        function mountOrUpdatePicker(vacantRooms) {
            var targetId = preRoom || 0;
            if (!roomPicker) {
                roomPicker = A.mountVisualRoomPicker({
                    container: 'tm-al-room-picker',
                    rooms: vacantRooms,
                    selectedRoomId: targetId,
                    allowEmpty: false,
                    onSelect: function (rm) {
                        A.qs('tm-al-room').value = rm ? String(rm.id) : '';
                        if (rm && rm.monthly_rent !== undefined) {
                            A.qs('tm-al-rent').value = rm.monthly_rent;
                        }
                    }
                });
            } else {
                roomPicker.setRooms(vacantRooms, targetId || Number(A.qs('tm-al-room').value || 0));
            }
            preRoom = 0;
        }

        function loadAll() {
            Promise.all([
                A.get('renter_api.php', { action: 'list_renters', status: 'all' }),
                A.get('property_api.php', { action: 'list_rooms', status: 'vacant' }),
                A.get('finance_api.php', { action: 'list_charge_types' }),
                A.get('renter_api.php', { action: 'list_allocations' })
            ]).then(function (res) {
                var renters = (res[0] && res[0].renters) || [];
                rooms = (res[1] && res[1].rooms) || [];
                chargeTypes = (res[2] && res[2].charge_types) || [];
                var allocs = (res[3] && res[3].allocations) || [];

                A.qs('tm-al-renter').innerHTML = renters.filter(function (rn) { return rn.status !== 'archived'; }).map(function (rn) {
                    return '<option value="' + rn.id + '">' + A.esc(rn.full_name + ' (' + rn.mobile_number + ')' + (rn.room_number ? ' [Curr: ' + rn.room_number + ']' : '')) + '</option>';
                }).join('') || '<option value="">Register a renter first</option>';
                if (preRenter) { A.qs('tm-al-renter').value = String(preRenter); preRenter = 0; }

                mountOrUpdatePicker(rooms);

                A.qs('tm-al-recbox').innerHTML = chargeTypes.filter(function (c) { return Number(c.is_enabled) === 1; }).map(function (c) {
                    return '<label class="flex items-center justify-between gap-2 cursor-pointer">' +
                        '<span class="flex items-center gap-2"><input type="checkbox" class="tm-rec-chk accent-emerald-500" data-id="' + c.id + '" data-name="' + A.esc(c.name) + '" data-amt="' + c.default_amount + '"><span>' + A.esc(c.name) + '</span></span>' +
                        '<span class="font-mono font-bold">' + A.fmtMoney(c.default_amount) + '</span>' +
                    '</label>';
                }).join('') || '<span class="text-[var(--text-secondary)]">No recurring charge types defined.</span>';

                A.qs('tm-al-cards').innerHTML = allocs.map(function (al) {
                    var isAct = Number(al.is_active) === 1;
                    return '<div class="tm-card px-3.5 py-2.5 flex items-center justify-between gap-2.5">' +
                        '<div class="min-w-0 flex-1">' +
                            '<div class="flex items-center gap-1.5">' +
                                '<span class="w-2 h-2 rounded-full shrink-0 ' + (isAct ? 'bg-emerald-500 tm-pulse-ring' : 'bg-slate-400') + '"></span>' +
                                '<span class="text-[13px] font-bold truncate">' + A.esc(al.renter_name) + '</span>' +
                            '</div>' +
                            '<div class="text-[11px] text-[var(--text-secondary)] truncate">' + A.esc(al.property_name + ' • Room ' + al.room_number) + ' &bull; ' + A.esc(al.move_in_date) + '</div>' +
                        '</div>' +
                        '<div class="text-right shrink-0">' +
                            '<div class="text-[13px] font-extrabold text-emerald-500">' + A.fmtMoney(al.monthly_rent || 0) + '</div>' +
                            (isAct ? '<span class="text-[10px] font-bold text-emerald-500">Active</span>' : '<span class="text-[10px] font-bold text-[var(--text-secondary)]">Closed</span>') +
                        '</div>' +
                    '</div>';
                }).join('') || '<div class="py-6 text-center text-xs text-[var(--text-secondary)]">No allocations created yet.</div>';

                A.qs('tm-al-tbody').innerHTML = allocs.map(function (al) {
                    return '<tr>' +
                        '<td class="py-2.5 pr-3 font-bold">' + A.esc(al.renter_name) + '<div class="text-[10px] text-[var(--text-secondary)] font-mono">' + A.esc(al.renter_mobile) + '</div></td>' +
                        '<td class="py-2.5 pr-3">' + A.esc(al.property_name + ' • ' + al.floor_name + ' • Room ' + al.room_number) + '</td>' +
                        '<td class="py-2.5 pr-3 font-mono font-bold">' + A.fmtMoney(al.monthly_rent || 0) + '<div class="text-[10px] text-[var(--text-secondary)]">Dep: ' + A.fmtMoney(al.security_deposit || 0) + '</div></td>' +
                        '<td class="py-2.5 pr-3">' + A.esc(al.move_in_date) + ' &rarr; ' + A.esc(al.move_out_date || 'Present') + '</td>' +
                        '<td class="py-2.5">' + (Number(al.is_active) === 1 ? A.statusBadge('active') : A.statusBadge('moved_out')) + '</td>' +
                    '</tr>';
                }).join('') || '<tr><td colspan="5" class="py-6 text-center text-[var(--text-secondary)]">No allocations created yet.</td></tr>';
            });
        }

        A.qs('tm-al-form').onsubmit = function (e) {
            e.preventDefault();
            if (!A.qs('tm-al-room').value) {
                A.toast('Please select a vacant room from the picker.', true);
                return;
            }
            var recs = [];
            document.querySelectorAll('.tm-rec-chk:checked').forEach(function (cb) {
                recs.push({ type_id: Number(cb.dataset.id), name: cb.dataset.name, amount: Number(cb.dataset.amt) });
            });
            var txUsername=prompt('Enter operator username for audit attribution (leave blank if not using transaction users):');if(txUsername===null)return;var txPin=txUsername===''?'':prompt('Enter four-digit PIN if verification is enabled (otherwise leave blank):');if(txPin===null)return;if(txPin!==''&&!/^\d{4}$/.test(txPin)){A.toast('Enter a valid four-digit PIN.',true);return;}
            A.post('renter_api.php', {
                action: 'allocate_room',
                transaction_username:txUsername, transaction_pin:txPin,
                renter_id: A.qs('tm-al-renter').value,
                room_id: A.qs('tm-al-room').value,
                monthly_rent: A.qs('tm-al-rent').value,
                security_deposit: A.qs('tm-al-dep').value,
                move_in_date: A.qs('tm-al-start').value,
                settlement_until_date: A.qs('tm-al-settlement-until').value,
                rent_due_day: A.qs('tm-al-due').value,
                billing_cycle: A.qs('tm-al-cycle').value,
                electricity_billing_method: A.qs('tm-al-elmethod').value,
                initial_meter_reading: A.qs('tm-al-initm').value,
                recurring_charges_json: JSON.stringify(recs),
                terms_notes: A.qs('tm-al-notes').value
            }).then(function (r) {
                if (!r || !r.ok) { A.toast((r && r.error) || 'Allocation failed', true); return; }
                A.toast('Room allocated & rent agreement created!');
                loadAll();
            });
        };

        loadAll();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
</script>
<?php tm_page_footer($ctx); ?>
