<?php
require_once __DIR__ . '/includes/layout.php';
$ctx = tm_page_boot(__FILE__, 'Additional Charges & Rules');
?>

<div class="space-y-6 pb-12">
    <?php tm_render_nav('tm_charges', $ctx); ?>

    <!-- RULE-BASED CHARGE & EXCLUSION ENGINE -->
    <div class="tm-card p-3.5 sm:p-6 space-y-4 border-emerald-500/25">
        <div class="flex items-center justify-between gap-2 border-b border-[var(--glass-border)] pb-3">
            <div class="flex items-center gap-2 min-w-0">
                <span class="tm-live-bars !h-3.5 shrink-0"><span class="bg-emerald-500"></span><span class="bg-sky-500"></span><span class="bg-amber-500"></span></span>
                <div class="min-w-0">
                    <h2 class="text-sm sm:text-base font-extrabold text-[var(--text-primary)] truncate">Rule-Based Charges &amp; Exclusions</h2>
                    <p class="hidden sm:block text-xs text-[var(--text-secondary)]">Auto-apply recurring or monthly charges by Property/Floor/Room while skipping specific exclusions.</p>
                </div>
            </div>
            <button type="button" id="tm-cr-reset" class="tm-btn-secondary !py-1.5 !px-3 !text-xs shrink-0">New Rule</button>
        </div>

        <form id="tm-cr-form" class="space-y-4">
            <input type="hidden" id="tm-cr-id" value="0">

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
                <div class="lg:col-span-2">
                    <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Preset Charge Type (Optional)</label>
                    <select id="tm-cr-type" class="tm-input"></select>
                </div>
                <div class="lg:col-span-2">
                    <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Rule / Charge Name *</label>
                    <input id="tm-cr-name" type="text" class="tm-input" placeholder="e.g. Monthly Cleaning Fee" required>
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Amount *</label>
                    <input id="tm-cr-amt" type="number" step="0.01" class="tm-input font-mono font-bold" placeholder="100" required>
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Kind</label>
                    <select id="tm-cr-kind" class="tm-input"><option value="charge">+ Charge</option><option value="discount">- Discount</option></select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <div>
                    <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Frequency</label>
                    <select id="tm-cr-freq" class="tm-input">
                        <option value="recurring">Recurring Every Month</option>
                        <option value="one_time">One-Time (Selected Month)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Target Billing Month</label>
                    <div class="grid grid-cols-2 gap-2">
                        <input id="tm-cr-month" type="number" min="1" max="12" class="tm-input" value="<?= date('n') ?>">
                        <input id="tm-cr-year" type="number" class="tm-input" value="<?= date('Y') ?>">
                    </div>
                </div>
                <div class="lg:col-span-2">
                    <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Apply Scope *</label>
                    <select id="tm-cr-scope" class="tm-input font-bold">
                        <option value="all">All Active Renters (Across All Properties)</option>
                        <option value="property">Selected Properties (All Floors/Rooms Inside)</option>
                        <option value="floor">Selected Floors Only</option>
                        <option value="room">Specific Rooms Only</option>
                        <option value="renter">Specific Renters Only</option>
                    </select>
                </div>
            </div>

            <!-- Include Scope Multi-Selector -->
            <div id="tm-cr-targets-wrap" class="hidden p-4 rounded-xl bg-[var(--bg-color)] border border-emerald-500/25 space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span id="tm-cr-targets-lbl" class="text-xs font-black text-emerald-500">Select Targets</span>
                    <input id="tm-cr-target-search" type="search" class="tm-input !w-full sm:!w-56 !py-1.5 !text-xs" placeholder="Filter items...">
                </div>
                <div id="tm-cr-targets-list" class="flex flex-wrap gap-2 max-h-44 overflow-y-auto tm-scroll"></div>
            </div>

            <!-- Exclusions Builder (Multi-Level) -->
            <details class="p-3 sm:p-4 rounded-xl bg-[var(--bg-color)] border border-rose-500/20 space-y-3" open>
                <summary class="flex flex-wrap items-center justify-between gap-2 cursor-pointer select-none">
                    <span class="text-xs font-extrabold text-rose-400"><i class="fas fa-ban mr-1.5"></i>Exclude Rules (Skip Properties / Floors / Rooms / Renters)</span>
                    <span class="text-[10px] font-bold text-[var(--text-secondary)]"><i class="fas fa-chevron-down"></i></span>
                </summary>
                <div class="flex justify-end pt-2">
                    <input id="tm-cr-excl-search" type="search" class="tm-input !w-full sm:!w-52 !py-1.5 !text-xs" placeholder="Filter exclusions...">
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3 text-xs">
                    <div class="space-y-1.5">
                        <div class="text-[10px] font-bold uppercase text-[var(--text-secondary)]">Exclude Properties</div>
                        <div id="tm-ex-props" class="space-y-1 max-h-32 overflow-y-auto tm-scroll p-2 rounded-lg border border-[var(--glass-border)]"></div>
                    </div>
                    <div class="space-y-1.5">
                        <div class="text-[10px] font-bold uppercase text-[var(--text-secondary)]">Exclude Floors</div>
                        <div id="tm-ex-floors" class="space-y-1 max-h-32 overflow-y-auto tm-scroll p-2 rounded-lg border border-[var(--glass-border)]"></div>
                    </div>
                    <div class="space-y-1.5">
                        <div class="text-[10px] font-bold uppercase text-[var(--text-secondary)]">Exclude Rooms</div>
                        <div id="tm-ex-rooms" class="space-y-1 max-h-32 overflow-y-auto tm-scroll p-2 rounded-lg border border-[var(--glass-border)]"></div>
                    </div>
                    <div class="space-y-1.5">
                        <div class="text-[10px] font-bold uppercase text-[var(--text-secondary)]">Exclude Renters</div>
                        <div id="tm-ex-renters" class="space-y-1 max-h-32 overflow-y-auto tm-scroll p-2 rounded-lg border border-[var(--glass-border)]"></div>
                    </div>
                </div>
            </details>

            <div id="tm-cr-preview-box" class="hidden p-3 rounded-xl bg-indigo-500/10 border border-indigo-500/25 text-xs"></div>

            <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
                <button type="button" id="tm-cr-preview-btn" class="tm-btn-secondary"><i class="fas fa-eye text-sky-400"></i>Preview Matching Renters</button>
                <div class="flex flex-wrap gap-2 w-full sm:w-auto">
                    <label class="flex items-center gap-2 text-xs font-bold px-3 py-2 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)] cursor-pointer">
                        <input id="tm-cr-apply-now" type="checkbox" checked class="accent-emerald-500 w-4 h-4">
                        <span>Sync Active Month Ledger Now</span>
                    </label>
                    <button type="submit" class="tm-btn-primary flex-1 sm:flex-none !px-6">Save Charge Rule</button>
                </div>
            </div>
        </form>

        <!-- Saved Charge Rules List -->
        <div class="pt-3 border-t border-[var(--glass-border)] space-y-2.5">
            <h3 class="text-xs font-black uppercase text-[var(--text-secondary)]">Active &amp; Saved Charge Rules</h3>
            <div id="tm-cr-list" class="grid grid-cols-1 md:grid-cols-2 gap-3"></div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
        <!-- Reusable Charge Types Catalog -->
        <div class="tm-card p-5 space-y-4">
            <h2 class="text-base font-black"><i class="fas fa-tags text-emerald-500 mr-1.5"></i>Reusable Additional Charge Types</h2>
            <form id="tm-ct-form" class="grid grid-cols-1 sm:grid-cols-4 gap-2">
                <input type="hidden" id="tm-ct-id" value="0">
                <input id="tm-ct-name" type="text" class="tm-input sm:col-span-2" placeholder="Name (e.g. Cleaning, Wi-Fi)" required>
                <input id="tm-ct-amt" type="number" step="0.01" class="tm-input" placeholder="Default Amt" required>
                <select id="tm-ct-freq" class="tm-input"><option value="recurring">Recurring</option><option value="one_time">One-Time</option></select>
                <select id="tm-ct-mode" class="tm-input"><option value="fixed">Fixed</option><option value="variable">Variable</option></select>
                <input id="tm-ct-desc" type="text" class="tm-input sm:col-span-2" placeholder="Description">
                <button type="submit" class="tm-btn-primary">Save Type</button>
            </form>
            <div id="tm-ct-list" class="space-y-2"></div>
        </div>

        <!-- Quick One-Off Charge + Recent Applied Charges Ledger -->
        <div class="tm-card p-5 space-y-4">
            <h2 class="text-base font-black"><i class="fas fa-plus-circle text-sky-400 mr-1.5"></i>Quick Single Charge &amp; Applied Log</h2>
            <form id="tm-ac-form" class="space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Target Renter</label>
                        <select id="tm-ac-renter" class="tm-input"><option value="">-- Optional --</option></select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Or Target Room</label>
                        <select id="tm-ac-room" class="tm-input"><option value="">-- Optional --</option></select>
                    </div>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    <select id="tm-ac-type" class="tm-input sm:col-span-2"></select>
                    <select id="tm-ac-kind" class="tm-input"><option value="charge">+ Charge</option><option value="discount">- Discount</option></select>
                    <input id="tm-ac-amt" type="number" step="0.01" class="tm-input" placeholder="Amount *" required>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <input id="tm-ac-name" type="text" class="tm-input" placeholder="Label *" required>
                    <input id="tm-ac-month" type="number" min="1" max="12" class="tm-input" value="<?= date('n') ?>">
                    <input id="tm-ac-year" type="number" class="tm-input" value="<?= date('Y') ?>">
                </div>
                <button type="submit" class="tm-btn-primary w-full">Post One-Off Entry</button>
            </form>

            <h3 class="text-xs font-black uppercase text-[var(--text-secondary)] pt-2">Recent Applied Charges</h3>
            <div id="tm-ac-list" class="space-y-2 max-h-72 overflow-y-auto tm-scroll text-xs"></div>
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

        var props = [], floors = [], rooms = [], renters = [], types = [], rulesCache = [];
        var selectedTargets = new Set();

        function renderChecklist(hostId, items, labelFn, cls, searchVal) {
            var q = (searchVal || '').toLowerCase();
            var filtered = items.filter(function (it) { return !q || labelFn(it).toLowerCase().indexOf(q) !== -1; });
            A.qs(hostId).innerHTML = filtered.map(function (it) {
                return '<label class="flex items-center gap-2 cursor-pointer truncate">' +
                    '<input type="checkbox" class="' + cls + ' accent-rose-500 shrink-0" value="' + it.id + '">' +
                    '<span class="truncate">' + A.esc(labelFn(it)) + '</span>' +
                '</label>';
            }).join('') || '<span class="text-[11px] text-[var(--text-secondary)]">None</span>';
        }

        function renderExclusions(searchVal) {
            renderChecklist('tm-ex-props', props, function (p) { return p.name; }, 'tm-ex-prop-cb', searchVal);
            renderChecklist('tm-ex-floors', floors, function (f) { return f.property_name + ' • ' + f.floor_name; }, 'tm-ex-floor-cb', searchVal);
            renderChecklist('tm-ex-rooms', rooms, function (rm) { return rm.room_number + ' (' + rm.property_name + ')'; }, 'tm-ex-room-cb', searchVal);
            renderChecklist('tm-ex-renters', renters, function (r) { return r.full_name + (r.room_number ? ' (' + r.room_number + ')' : ''); }, 'tm-ex-renter-cb', searchVal);
        }

        function renderTargets() {
            var scope = A.qs('tm-cr-scope').value;
            var wrap = A.qs('tm-cr-targets-wrap');
            if (scope === 'all') { wrap.classList.add('hidden'); return; }
            wrap.classList.remove('hidden');

            var q = (A.qs('tm-cr-target-search').value || '').toLowerCase();
            var items = [], lbl = 'Select Targets', getLbl = function (x) { return x.name; };
            if (scope === 'property') { items = props; lbl = 'Include Properties'; getLbl = function (p) { return p.name; }; }
            else if (scope === 'floor') { items = floors; lbl = 'Include Floors'; getLbl = function (f) { return f.property_name + ' • ' + f.floor_name; }; }
            else if (scope === 'room') { items = rooms; lbl = 'Include Rooms'; getLbl = function (r) { return r.room_number + ' (' + r.property_name + ')'; }; }
            else if (scope === 'renter') { items = renters; lbl = 'Include Renters'; getLbl = function (r) { return r.full_name + (r.room_number ? ' • ' + r.room_number : ''); }; }

            A.qs('tm-cr-targets-lbl').textContent = lbl;
            var list = items.filter(function (it) { return !q || getLbl(it).toLowerCase().indexOf(q) !== -1; });
            A.qs('tm-cr-targets-list').innerHTML = list.map(function (it) {
                var chk = selectedTargets.has(Number(it.id));
                return '<button type="button" class="tm-tgt-chip px-3 py-1.5 rounded-xl border text-xs font-bold transition ' +
                    (chk ? 'bg-emerald-600 text-white border-emerald-600' : 'border-[var(--glass-border)] text-[var(--text-primary)]') + '" data-id="' + it.id + '">' +
                    (chk ? '<i class="fas fa-check mr-1"></i>' : '') + A.esc(getLbl(it)) + '</button>';
            }).join('') || '<span class="text-xs text-[var(--text-secondary)]">No matching items.</span>';

            A.qs('tm-cr-targets-list').querySelectorAll('.tm-tgt-chip').forEach(function (btn) {
                btn.onclick = function () {
                    var id = Number(btn.dataset.id);
                    if (selectedTargets.has(id)) selectedTargets.delete(id); else selectedTargets.add(id);
                    renderTargets();
                };
            });
        }

        function collectChecked(cls) {
            var arr = [];
            document.querySelectorAll('.' + cls + ':checked').forEach(function (c) { arr.push(Number(c.value)); });
            return arr;
        }

        function setChecked(cls, ids) {
            var set = new Set((ids || []).map(Number));
            document.querySelectorAll('.' + cls).forEach(function (c) { c.checked = set.has(Number(c.value)); });
        }

        function loadAll() {
            Promise.all([
                A.get('finance_api.php', { action: 'list_charge_types' }),
                A.get('finance_api.php', { action: 'list_charge_rules' }),
                A.get('property_api.php', { action: 'list_properties' }),
                A.get('property_api.php', { action: 'list_floors' }),
                A.get('property_api.php', { action: 'list_rooms' }),
                A.get('renter_api.php', { action: 'list_renters', status: 'active' })
            ]).then(function (res) {
                types = (res[0] && res[0].charge_types) || [];
                var applied = (res[0] && res[0].applied_charges) || [];
                rulesCache = (res[1] && res[1].rules) || [];
                props = (res[2] && res[2].properties) || [];
                floors = (res[3] && res[3].floors) || [];
                rooms = (res[4] && res[4].rooms) || [];
                renters = (res[5] && res[5].renters) || [];

                var typeOpts = '<option value="">Custom Charge / Discount</option>' +
                    types.filter(function (c) { return Number(c.is_enabled) === 1; }).map(function (c) {
                        return '<option value="' + c.id + '" data-name="' + A.esc(c.name) + '" data-amt="' + c.default_amount + '">' + A.esc(c.name + ' (' + A.fmtMoney(c.default_amount) + ')') + '</option>';
                    }).join('');
                A.qs('tm-cr-type').innerHTML = typeOpts;
                A.qs('tm-ac-type').innerHTML = typeOpts;

                renderTargets();
                renderExclusions(A.qs('tm-cr-excl-search').value);

                // Rules List
                A.qs('tm-cr-list').innerHTML = rulesCache.length ? rulesCache.map(function (rl) {
                    var active = Number(rl.is_active) === 1;
                    var exCount = (rl.exclude_properties || []).length + (rl.exclude_floors || []).length + (rl.exclude_rooms || []).length + (rl.exclude_renters || []).length;
                    return '<div class="p-4 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)] space-y-2 text-xs">' +
                        '<div class="flex items-start justify-between gap-2">' +
                            '<div><div class="font-black text-sm">' + A.esc(rl.rule_name) + '</div>' +
                            '<div class="text-[11px] text-[var(--text-secondary)]">Scope: <strong class="uppercase text-emerald-500">' + A.esc(rl.apply_scope) + '</strong> &bull; ' + A.esc(rl.frequency) + (exCount ? ' &bull; <span class="text-rose-400">' + exCount + ' exclusion(s)</span>' : '') + '</div></div>' +
                            '<span class="font-mono font-black ' + (rl.entry_kind === 'discount' ? 'text-emerald-500' : 'text-amber-500') + '">' + (rl.entry_kind === 'discount' ? '-' : '+') + A.fmtMoney(rl.amount) + '</span>' +
                        '</div>' +
                        '<div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-[var(--glass-border)]">' +
                            '<span class="tm-badge bg-indigo-500/15 text-indigo-400">Matches ' + (rl.matched_active_count || 0) + ' / ' + (rl.total_active_count || 0) + ' renters</span>' +
                            '<div class="flex gap-1.5">' +
                                '<button type="button" class="tm-rl-edit tm-btn-secondary !py-1 !px-2.5 !text-[10px]" data-id="' + rl.id + '">Edit</button>' +
                                '<button type="button" class="tm-rl-tog tm-btn-secondary !py-1 !px-2.5 !text-[10px]" data-id="' + rl.id + '" data-next="' + (active ? 0 : 1) + '">' + (active ? 'Active' : 'Paused') + '</button>' +
                                '<button type="button" class="tm-rl-del tm-btn-secondary !py-1 !px-2.5 !text-[10px] !text-rose-500" data-id="' + rl.id + '"><i class="fas fa-trash"></i></button>' +
                            '</div>' +
                        '</div>' +
                    '</div>';
                }).join('') : '<div class="p-4 text-xs text-[var(--text-secondary)] col-span-full">No charge rules configured yet. Use the builder above to apply charges by property/floor/all with exclusions.</div>';

                document.querySelectorAll('.tm-rl-edit').forEach(function (b) {
                    b.onclick = function () {
                        var rl = rulesCache.find(function (x) { return Number(x.id) === Number(b.dataset.id); });
                        if (!rl) return;
                        A.qs('tm-cr-id').value = rl.id;
                        A.qs('tm-cr-type').value = rl.charge_type_id || '';
                        A.qs('tm-cr-name').value = rl.charge_name;
                        A.qs('tm-cr-amt').value = rl.amount;
                        A.qs('tm-cr-kind').value = rl.entry_kind;
                        A.qs('tm-cr-freq').value = rl.frequency;
                        if (rl.billing_month) A.qs('tm-cr-month').value = rl.billing_month;
                        if (rl.billing_year) A.qs('tm-cr-year').value = rl.billing_year;
                        A.qs('tm-cr-scope').value = rl.apply_scope;
                        selectedTargets = new Set((rl.target_ids || []).map(Number));
                        renderTargets();
                        setChecked('tm-ex-prop-cb', rl.exclude_properties);
                        setChecked('tm-ex-floor-cb', rl.exclude_floors);
                        setChecked('tm-ex-room-cb', rl.exclude_rooms);
                        setChecked('tm-ex-renter-cb', rl.exclude_renters);
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                    };
                });
                document.querySelectorAll('.tm-rl-tog').forEach(function (b) {
                    b.onclick = function () {
                        var txPin=requestTxPin();if(txPin===null)return;
                        A.post('finance_api.php', { action: 'toggle_charge_rule', id: b.dataset.id, is_active: b.dataset.next, transaction_pin:txPin.pin, transaction_username:txPin.username }).then(function () {
                            A.toast('Rule status updated!');
                            loadAll();
                        });
                    };
                });
                document.querySelectorAll('.tm-rl-del').forEach(function (b) {
                    b.onclick = function () {
                        if (!confirm('Delete this charge rule? Already paid historical receipts remain untouched.')) return;
                        var txPin=requestTxPin();if(txPin===null)return;
                        A.post('finance_api.php', { action: 'delete_charge_rule', id: b.dataset.id, transaction_pin:txPin.pin, transaction_username:txPin.username }).then(function () {
                            A.toast('Rule deleted.');
                            loadAll();
                        });
                    };
                });

                A.qs('tm-ct-list').innerHTML = types.map(function (c) {
                    var on = Number(c.is_enabled) === 1;
                    return '<div class="flex items-center justify-between p-3 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)] text-xs">' +
                        '<div><div class="font-bold">' + A.esc(c.name) + ' <span class="text-emerald-500 font-mono">' + A.fmtMoney(c.default_amount) + '</span></div>' +
                        '<div class="text-[10px] text-[var(--text-secondary)] uppercase">' + A.esc(c.charge_mode + ' • ' + c.frequency) + '</div></div>' +
                        '<button type="button" class="tm-ct-tog tm-btn-secondary !py-1 !px-2.5 !text-[10px]" data-id="' + c.id + '" data-next="' + (on ? 0 : 1) + '">' + (on ? 'Enabled' : 'Disabled') + '</button>' +
                    '</div>';
                }).join('');
                document.querySelectorAll('.tm-ct-tog').forEach(function (b) {
                    b.onclick = function () { A.post('finance_api.php', { action: 'toggle_charge_type', id: b.dataset.id, is_enabled: b.dataset.next }).then(loadAll); };
                });

                A.qs('tm-ac-renter').innerHTML = '<option value="">-- Select Renter --</option>' +
                    renters.map(function (r) { return '<option value="' + r.id + '">' + A.esc(r.full_name + (r.room_number ? ' (' + r.room_number + ')' : '')) + '</option>'; }).join('');
                A.qs('tm-ac-room').innerHTML = '<option value="">-- Or Room --</option>' +
                    rooms.map(function (rm) { return '<option value="' + rm.id + '">' + A.esc(rm.property_name + ' / ' + rm.room_number) + '</option>'; }).join('');

                A.qs('tm-ac-list').innerHTML = applied.map(function (a) {
                    return '<div class="flex justify-between items-center p-2.5 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)]">' +
                        '<div><strong>' + A.esc(a.charge_name) + '</strong> &bull; ' + A.esc(a.renter_name || a.room_number || 'Unit') + ' (' + a.billing_month + '/' + a.billing_year + ')' +
                        (a.charge_rule_id ? ' <span class="tm-badge bg-emerald-500/15 text-emerald-500 ml-1">Rule</span>' : '') + '</div>' +
                        '<span class="font-mono font-bold ' + (a.entry_kind === 'discount' ? 'text-emerald-500' : 'text-amber-500') + '">' + (a.entry_kind === 'discount' ? '-' : '+') + A.fmtMoney(a.amount) + '</span>' +
                    '</div>';
                }).join('') || '<div class="text-[var(--text-secondary)]">No charges posted yet.</div>';
            });
        }

        A.qs('tm-cr-type').onchange = function () {
            var o = this.options[this.selectedIndex];
            if (o && o.dataset.name) { A.qs('tm-cr-name').value = o.dataset.name; A.qs('tm-cr-amt').value = o.dataset.amt; }
        };
        A.qs('tm-ac-type').onchange = function () {
            var o = this.options[this.selectedIndex];
            if (o && o.dataset.name) { A.qs('tm-ac-name').value = o.dataset.name; A.qs('tm-ac-amt').value = o.dataset.amt; }
        };
        A.qs('tm-cr-scope').onchange = function () { selectedTargets = new Set(); renderTargets(); };
        A.qs('tm-cr-target-search').oninput = renderTargets;
        A.qs('tm-cr-excl-search').oninput = function () { renderExclusions(this.value); };

        A.qs('tm-cr-reset').onclick = function () {
            A.qs('tm-cr-form').reset();
            A.qs('tm-cr-id').value = '0';
            selectedTargets = new Set();
            renderTargets();
            renderExclusions('');
            A.qs('tm-cr-preview-box').classList.add('hidden');
        };

        A.qs('tm-cr-preview-btn').onclick = function () {
            A.post('finance_api.php', {
                action: 'preview_charge_rule',
                apply_scope: A.qs('tm-cr-scope').value,
                target_ids_json: JSON.stringify(Array.from(selectedTargets)),
                exclude_property_ids_json: JSON.stringify(collectChecked('tm-ex-prop-cb')),
                exclude_floor_ids_json: JSON.stringify(collectChecked('tm-ex-floor-cb')),
                exclude_room_ids_json: JSON.stringify(collectChecked('tm-ex-room-cb')),
                exclude_renter_ids_json: JSON.stringify(collectChecked('tm-ex-renter-cb'))
            }).then(function (r) {
                var box = A.qs('tm-cr-preview-box');
                box.classList.remove('hidden');
                if (!r || !r.ok) { box.textContent = 'Preview error.'; return; }
                box.innerHTML = '<strong>Matches ' + r.matched_count + ' active renter(s)</strong> (Skipped/Excluded: ' + r.skipped_count + '): ' +
                    (r.matched || []).slice(0, 10).map(function (m) { return A.esc(m.renter_name + ' [' + m.unit + ']'); }).join(', ') +
                    (r.matched_count > 10 ? ' ...' : '');
            });
        };

        A.qs('tm-cr-form').onsubmit = function (e) {
            e.preventDefault();
            var txPin=requestTxPin();if(txPin===null)return;
            A.post('finance_api.php', {
                action: 'save_charge_rule',
                id: A.qs('tm-cr-id').value,
                charge_type_id: A.qs('tm-cr-type').value,
                rule_name: A.qs('tm-cr-name').value + ' (' + A.qs('tm-cr-scope').value + ')',
                charge_name: A.qs('tm-cr-name').value,
                amount: A.qs('tm-cr-amt').value,
                entry_kind: A.qs('tm-cr-kind').value,
                frequency: A.qs('tm-cr-freq').value,
                billing_month: A.qs('tm-cr-month').value,
                billing_year: A.qs('tm-cr-year').value,
                apply_scope: A.qs('tm-cr-scope').value,
                target_ids_json: JSON.stringify(Array.from(selectedTargets)),
                exclude_property_ids_json: JSON.stringify(collectChecked('tm-ex-prop-cb')),
                exclude_floor_ids_json: JSON.stringify(collectChecked('tm-ex-floor-cb')),
                exclude_room_ids_json: JSON.stringify(collectChecked('tm-ex-room-cb')),
                exclude_renter_ids_json: JSON.stringify(collectChecked('tm-ex-renter-cb')),
                apply_now: A.qs('tm-cr-apply-now').checked ? 1 : 0,
                is_active: 1, transaction_pin:txPin.pin, transaction_username:txPin.username
            }).then(function (r) {
                if (!r || !r.ok) { A.toast((r && r.error) || 'Failed to save rule', true); return; }
                A.toast('Charge rule saved & synced across ' + (r.synced_allocations || 0) + ' active unit(s)!');
                A.qs('tm-cr-reset').click();
                loadAll();
            });
        };

        A.qs('tm-ct-form').onsubmit = function (e) {
            e.preventDefault();
            A.post('finance_api.php', {
                action: 'save_charge_type',
                id: A.qs('tm-ct-id').value,
                name: A.qs('tm-ct-name').value,
                default_amount: A.qs('tm-ct-amt').value,
                frequency: A.qs('tm-ct-freq').value,
                charge_mode: A.qs('tm-ct-mode').value,
                description: A.qs('tm-ct-desc').value,
                is_enabled: 1
            }).then(function (r) {
                if (!r || !r.ok) { A.toast((r && r.error) || 'Failed', true); return; }
                A.qs('tm-ct-form').reset();
                A.toast('Charge type saved!');
                loadAll();
            });
        };

        A.qs('tm-ac-form').onsubmit = function (e) {
            e.preventDefault();
            var txPin=requestTxPin();if(txPin===null)return;
            A.post('finance_api.php', {
                action: 'apply_additional_charge',
                charge_type_id: A.qs('tm-ac-type').value,
                renter_id: A.qs('tm-ac-renter').value,
                room_id: A.qs('tm-ac-room').value,
                entry_kind: A.qs('tm-ac-kind').value,
                charge_name: A.qs('tm-ac-name').value,
                amount: A.qs('tm-ac-amt').value,
                billing_month: A.qs('tm-ac-month').value,
                billing_year: A.qs('tm-ac-year').value, transaction_pin:txPin.pin, transaction_username:txPin.username
            }).then(function (r) {
                if (!r || !r.ok) { A.toast((r && r.error) || 'Failed', true); return; }
                A.toast('Charge entry added!');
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
