<?php
require_once __DIR__ . '/includes/layout.php';
$ctx = tm_page_boot(__FILE__, 'Rooms & Bulk Creation');
$roomSettleBase = !empty($ctx['embedded']) ? '?page=tm_settlement&renter_id=' : 'settlement.php?renter_id=';
$roomProfileBase = !empty($ctx['embedded']) ? '?page=tm_renter_profile&renter_id=' : 'renter_profile.php?renter_id=';
$roomAllocateBase = !empty($ctx['embedded']) ? '?page=tm_allocations&room_id=' : 'allocations.php?room_id=';
?>

<div class="tm-rooms-page space-y-3 sm:space-y-4 pb-12">
    <?php tm_render_nav('tm_rooms', $ctx); ?>

    <div class="tm-card tm-rooms-commandbar p-3 sm:p-3.5">
        <div class="flex items-center gap-3 min-w-0">
            <div class="tm-room-insights flex-1 min-w-0" aria-live="polite">
                <div class="tm-insight-slide is-active" data-insight="0"><span class="tm-insight-kicker">ROOM MAP</span><div class="tm-mini-roommap" id="tm-mini-roommap"><span class="tm-mini-skeleton"></span></div><small id="tm-insight-map-label">Live room occupancy</small></div>
                <div class="tm-insight-slide" data-insight="1"><span class="tm-insight-kicker">OCCUPANCY</span><div class="tm-insight-stats"><strong id="tm-insight-occupancy">—</strong><span>occupied</span><i class="tm-insight-track"><b id="tm-insight-occupancy-bar"></b></i></div><small id="tm-insight-occupancy-label">Live occupancy overview</small></div>
                <div class="tm-insight-slide" data-insight="2"><span class="tm-insight-kicker">RENT HEALTH</span><div class="tm-insight-stats"><strong id="tm-insight-due">₹0</strong><span>outstanding</span><i class="tm-insight-track tm-track-due"><b id="tm-insight-due-bar"></b></i></div><small id="tm-insight-due-label">Outstanding on selected floor</small></div>
                <div class="tm-insight-dots" aria-label="Room insights slides"><button type="button" data-insight-dot="0" class="is-active" aria-label="Room map"></button><button type="button" data-insight-dot="1" aria-label="Occupancy"></button><button type="button" data-insight-dot="2" aria-label="Rent health"></button></div>
            </div>
            <div class="flex items-center gap-1.5 shrink-0">
                <button type="button" id="tm-rm-filter-toggle" class="tm-btn-secondary !py-2 !px-2.5 !text-[11px]" aria-label="Filters"><i class="fas fa-sliders text-emerald-500"></i></button>
                <button type="button" id="tm-rm-bulk-btn" class="tm-btn-secondary !border-emerald-500/40 !text-emerald-500 !py-2 !px-2.5 !text-[11px]"><i class="fas fa-layer-group"></i><span class="hidden sm:inline">Bulk</span></button>
                <button type="button" id="tm-rm-new-btn" class="tm-btn-primary !py-2 !px-3 !text-[11px] tm-progress-shimmer"><i class="fas fa-plus"></i><span>Add</span></button>
            </div>
        </div>
        <div id="tm-rm-filters" class="hidden flex-wrap items-center gap-2 pt-3 mt-2 border-t border-[var(--glass-border)]">
            <select id="tm-rm-f-prop" class="tm-input w-[calc(50%-0.25rem)] md:!w-auto md:min-w-[170px] !py-1.5"><option value="0">All Properties</option></select>
            <select id="tm-rm-f-floor" class="tm-input w-[calc(50%-0.25rem)] md:!w-auto md:min-w-[150px] !py-1.5"><option value="0">All Floors</option></select>
            <select id="tm-rm-f-status" class="tm-input w-full md:!w-auto !py-1.5"><option value="">All Statuses</option><option value="vacant">Vacant</option><option value="occupied">Occupied</option><option value="reserved">Reserved</option><option value="maintenance">Maintenance</option></select>
        </div>
    </div>

    <!-- Compact floor tabs and status key -->
    <section class="tm-rooms-floorbar">
        <div id="tm-rm-floor-strip" class="tm-floor-strip" aria-label="Select floor"></div>
        <div class="tm-room-legend"><span><i class="vacant"></i>Vacant</span><span><i class="clear"></i>Clear</span><span><i class="due"></i>Due</span><span><i class="reserved"></i>Reserved</span><span><i class="maintenance"></i>Service</span></div>
    </section>

    <!-- Visual Property / Floor / Room Layout -->
    <div id="tm-rm-visual" class="space-y-5">
        <div class="tm-card p-8 text-center text-xs text-[var(--text-secondary)]">Loading property/floor room grid...</div>
    </div>
</div>

<!-- Room quick actions -->
<div id="tm-room-actions-modal" class="tm-modal-backdrop hidden">
    <div class="tm-modal-panel tm-room-action-panel p-4 space-y-3">
        <div class="flex items-center justify-between"><div><div class="text-[10px] uppercase tracking-wider text-[var(--text-secondary)] font-bold">Room actions</div><h3 id="tm-room-action-title" class="text-lg font-black">Room</h3></div><button type="button" id="tm-room-action-close" class="tm-btn-secondary !py-1.5 !px-3" aria-label="Close">×</button></div>
        <div id="tm-room-action-status" class="text-xs text-[var(--text-secondary)]"></div>
        <div id="tm-room-action-buttons" class="grid grid-cols-2 gap-2"></div>
    </div>
</div>

<!-- Single Room Modal -->
<div id="tm-rm-modal" class="tm-modal-backdrop hidden">
    <div class="tm-modal-panel max-w-lg p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-[var(--glass-border)] pb-3">
            <h3 id="tm-rm-modal-title" class="text-base font-black">Add Room</h3>
            <button type="button" onclick="window.TmApp.closeModal('tm-rm-modal')" class="text-[var(--text-secondary)] hover:text-rose-500 text-lg">&times;</button>
        </div>
        <form id="tm-rm-form" class="space-y-3" enctype="multipart/form-data">
            <input type="hidden" id="tm-rm-id" value="0">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Property *</label>
                    <select id="tm-rm-prop" class="tm-input" required></select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Floor *</label>
                    <select id="tm-rm-floor" class="tm-input" required></select>
                </div>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Room Number *</label>
                    <input id="tm-rm-num" type="text" class="tm-input" required placeholder="A101">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Room Type</label>
                    <input id="tm-rm-type" type="text" class="tm-input" value="Single">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Monthly Rent *</label>
                    <input id="tm-rm-rent" type="number" step="0.01" class="tm-input" required>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Status</label>
                    <select id="tm-rm-status" class="tm-input">
                        <option value="vacant">Vacant</option>
                        <option value="occupied">Occupied</option>
                        <option value="reserved">Reserved</option>
                        <option value="maintenance">Maintenance</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Room Photos (Optional)</label>
                    <input id="tm-rm-photos" type="file" multiple accept="image/jpeg,image/png,image/webp" class="tm-input !py-1.5 text-xs">
                </div>
            </div>
            <div>
                <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Description</label>
                <textarea id="tm-rm-desc" rows="2" class="tm-input"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-[var(--glass-border)]">
                <button type="button" onclick="window.TmApp.closeModal('tm-rm-modal')" class="tm-btn-secondary">Cancel</button>
                <button type="submit" class="tm-btn-primary">Save Room</button>
            </div>
        </form>
    </div>
</div>

<!-- Bulk Room Creation Modal -->
<div id="tm-bulk-modal" class="tm-modal-backdrop hidden">
    <div class="tm-modal-panel max-w-lg p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-[var(--glass-border)] pb-3">
            <h3 class="text-base font-black"><i class="fas fa-magic text-emerald-500 mr-1.5"></i>Bulk Room Generator</h3>
            <button type="button" onclick="window.TmApp.closeModal('tm-bulk-modal')" class="text-[var(--text-secondary)] hover:text-rose-500 text-lg">&times;</button>
        </div>
        <form id="tm-bulk-form" class="space-y-3">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Property *</label>
                    <select id="tm-b-prop" class="tm-input" required></select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Floor *</label>
                    <select id="tm-b-floor" class="tm-input" required></select>
                </div>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Prefix</label>
                    <input id="tm-b-pref" type="text" class="tm-input" value="A" placeholder="e.g. A">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Start Number *</label>
                    <input id="tm-b-start" type="number" class="tm-input" value="101" required>
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">End Number *</label>
                    <input id="tm-b-end" type="number" class="tm-input" value="110" required>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Room Type</label>
                    <input id="tm-b-type" type="text" class="tm-input" value="Single AC/Non-AC">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Default Monthly Rent *</label>
                    <input id="tm-b-rent" type="number" step="0.01" class="tm-input" value="5000" required>
                </div>
            </div>
            <div class="p-3 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)] text-xs">
                <div class="text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Live Room Preview</div>
                <div id="tm-bulk-preview" class="font-mono text-emerald-500 font-bold">A101, A102, A103 ... A110 (10 rooms)</div>
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t border-[var(--glass-border)]">
                <button type="button" onclick="window.TmApp.closeModal('tm-bulk-modal')" class="tm-btn-secondary">Cancel</button>
                <button type="submit" class="tm-btn-primary">Generate Rooms</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    function boot() {
        var A = window.TmApp;
        if (!A) return;
        A.init({ ajaxBase: <?= json_encode($ctx['ajax_base']) ?>, csrf: <?= json_encode($ctx['csrf']) ?>, subscriberId: <?= json_encode($ctx['subscriber_id']) ?> });

        var props = [], floors = [], rooms = [], allRooms = [], defRent = 5000;

        function populateFloorSelect(propSelId, floorSelId, includeAll) {
            var pid = Number(A.qs(propSelId).value || 0);
            var matched = floors.filter(function (f) { return !pid || Number(f.property_id) === pid; });
            A.qs(floorSelId).innerHTML = (includeAll ? '<option value="0">All Floors</option>' : '') +
                matched.map(function (f) { return '<option value="' + f.id + '">' + A.esc(f.floor_name) + '</option>'; }).join('');
        }

        function updateBulkPreview() {
            var p = A.qs('tm-b-pref').value || '';
            var s = parseInt(A.qs('tm-b-start').value || '0', 10);
            var e = parseInt(A.qs('tm-b-end').value || '0', 10);
            if (isNaN(s) || isNaN(e) || e < s) {
                A.qs('tm-bulk-preview').textContent = 'Invalid number range';
                return;
            }
            var cnt = e - s + 1;
            var samples = [];
            for (var i = s; i <= Math.min(e, s + 3); i++) samples.push(p + i);
            A.qs('tm-bulk-preview').textContent = samples.join(', ') + (cnt > 4 ? ' ... ' + p + e : '') + ' (' + cnt + ' room' + (cnt === 1 ? '' : 's') + ')';
        }

        function loadInit() {
            return Promise.all([
                A.get('property_api.php', { action: 'list_properties' }),
                A.get('property_api.php', { action: 'list_floors' })
            ]).then(function (arr) {
                props = (arr[0] && arr[0].properties) || [];
                floors = (arr[1] && arr[1].floors) || [];
                var pOpts = props.map(function (p) { return '<option value="' + p.id + '">' + A.esc(p.name) + '</option>'; }).join('');
                A.qs('tm-rm-f-prop').innerHTML = '<option value="0">All Properties</option>' + pOpts;
                A.qs('tm-rm-prop').innerHTML = pOpts;
                A.qs('tm-b-prop').innerHTML = pOpts;
                populateFloorSelect('tm-rm-f-prop', 'tm-rm-f-floor', true);
                populateFloorSelect('tm-rm-prop', 'tm-rm-floor', false);
                populateFloorSelect('tm-b-prop', 'tm-b-floor', false);
            });
        }

        function renderFloorStrip() {
            var host = A.qs('tm-rm-floor-strip');
            if (!host) return;
            var pid = Number(A.qs('tm-rm-f-prop').value || 0);
            var visible = floors.filter(function (f) { return !pid || Number(f.property_id) === pid; });
            var selected = String(A.qs('tm-rm-f-floor').value || '0');
            // Prefer a concrete floor: the room canvas should show one floor at a time.
            if (selected === '0' && visible.length) { selected = String(visible[0].id); A.qs('tm-rm-f-floor').value = selected; }
            A.qs('tm-rm-f-floor').value = selected;
            host.innerHTML = visible.map(function (f, i) {
                var active = String(f.id) === selected;
                var label = String(f.floor_name || 'Floor').replace(/\s+(floor|level)$/i, '').trim();
                if (/^(ground|ground floor|gf)$/i.test(label)) label = 'G';
                else if (/^(first|first floor)$/i.test(label)) label = '1';
                else if (/^(second|second floor)$/i.test(label)) label = '2';
                else if (/^(third|third floor)$/i.test(label)) label = '3';
                else if (/^floor\s*(\d+)$/i.test(label)) label = label.match(/^floor\s*(\d+)$/i)[1];
                return '<button type="button" class="tm-floor-chip' + (active ? ' is-active' : '') + '" data-floor="' + f.id + '" aria-pressed="' + (active ? 'true' : 'false') + '" title="' + A.esc(f.floor_name) + '"><span>' + A.esc(label || ('F' + (i + 1))) + '</span></button>';
            }).join('');
            host.querySelectorAll('[data-floor]').forEach(function (b) { b.onclick = function () { A.qs('tm-rm-f-floor').value = b.dataset.floor; loadRooms(); }; });
        }

        function renderInsights() {
            var insightRooms = allRooms.length ? allRooms : rooms;
            var total = insightRooms.length, occupied = 0, vacant = 0, dueRooms = 0, dueTotal = 0, reserved = 0, maintenance = 0;
            insightRooms.forEach(function (rm) {
                var status = rm.active_allocation_id ? 'occupied' : String(rm.status || 'vacant').toLowerCase();
                var due = Number(rm.room_outstanding || 0);
                if (status === 'occupied') occupied++;
                else if (status === 'reserved') reserved++;
                else if (status === 'maintenance') maintenance++;
                else vacant++;
                if (due > .009) { dueRooms++; dueTotal += due; }
            });
            var map = A.qs('tm-mini-roommap');
            if (map) map.innerHTML = insightRooms.slice(0, 100).map(function (rm) {
                var status = rm.active_allocation_id ? 'clear' : String(rm.status || 'vacant').toLowerCase();
                var due = Number(rm.room_outstanding || 0) > .009;
                var tone = status === 'maintenance' ? 'maintenance' : status === 'reserved' ? 'reserved' : status === 'vacant' ? 'vacant' : due ? 'due' : 'clear';
                return '<i class="tm-mini-cell ' + tone + '" title="' + A.esc(rm.room_number) + '"></i>';
            }).join('') || '<small>No rooms on this floor</small>';
            A.qs('tm-insight-map-label').textContent = total + ' rooms · ' + occupied + ' occupied · ' + vacant + ' vacant';
            A.qs('tm-insight-occupancy').textContent = occupied + ' / ' + total;
            A.qs('tm-insight-occupancy-bar').style.width = (total ? Math.round(occupied / total * 100) : 0) + '%';
            A.qs('tm-insight-occupancy-label').textContent = vacant + ' vacant · ' + reserved + ' reserved · ' + maintenance + ' service';
            A.qs('tm-insight-due').textContent = A.fmtMoney(dueTotal);
            A.qs('tm-insight-due-bar').style.width = (total ? Math.min(100, Math.round(dueRooms / total * 100)) : 0) + '%';
            A.qs('tm-insight-due-label').textContent = dueRooms + ' rooms with outstanding balance';
        }

        function openRoomEditor(rm) {
            A.qs('tm-room-actions-modal').classList.add('hidden');
            A.qs('tm-rm-modal-title').textContent = 'Edit Room ' + rm.room_number;
            A.qs('tm-rm-form').reset();
            A.qs('tm-rm-id').value = String(rm.id);
            populateFloorSelect('tm-rm-prop', 'tm-rm-floor', false);
            A.qs('tm-rm-prop').value = String(rm.property_id || '');
            populateFloorSelect('tm-rm-prop', 'tm-rm-floor', false);
            A.qs('tm-rm-floor').value = String(rm.floor_id || '');
            A.qs('tm-rm-num').value = rm.room_number || '';
            A.qs('tm-rm-type').value = rm.room_type || 'single';
            A.qs('tm-rm-rent').value = rm.monthly_rent || rm.agreed_rent || defRent;
            A.qs('tm-rm-status').value = rm.status || 'vacant';
            A.qs('tm-rm-desc').value = rm.description || '';
            A.openModal('tm-rm-modal');
        }

        function openRoomActions(rm, manageMode) {
            var occupied = !!rm.active_allocation_id;
            var due = Number(rm.room_outstanding || 0);
            var title = A.qs('tm-room-action-title');
            title.textContent = rm.room_number;
            A.qs('tm-room-action-status').textContent = (rm.property_name || '') + ' · ' + (rm.floor_name || '') + ' · ' + (occupied ? 'OCCUPIED' : 'VACANT') + (due > .009 ? ' · Due ' + A.fmtMoney(due) : '');
            var buttons = [];
            if (manageMode) {
                buttons.push('<button type="button" class="tm-btn-secondary tm-room-edit-action"><i class="fas fa-pen-to-square mr-2"></i>Edit room</button>');
                if (!occupied) buttons.push('<button type="button" class="tm-btn-secondary !text-rose-500 tm-room-delete-action"><i class="fas fa-trash mr-2"></i>Delete room</button>');
                else buttons.push('<div class="col-span-2 text-xs text-[var(--text-secondary)] text-center py-3">Room cannot be deleted while a renter is allocated.</div>');
            } else if (occupied && rm.active_renter_id) {
                var profileUrl = <?= json_encode($roomProfileBase) ?> + encodeURIComponent(rm.active_renter_id);
                buttons.push('<a class="tm-btn-secondary text-center" data-tm-room-route="tm_renter_profile" href="' + profileUrl + '"><i class="fas fa-user mr-2"></i>Renter profile</a>');
                if (due > .009) {
                    var settleUrl = <?= json_encode($roomSettleBase) ?> + encodeURIComponent(rm.active_renter_id) + '&allocation_id=' + encodeURIComponent(rm.active_allocation_id);
                    buttons.push('<a class="tm-btn-primary text-center" data-tm-room-route="tm_settlement" href="' + settleUrl + '"><i class="fas fa-wallet mr-2"></i>Clear dues</a>');
                }
            } else if (occupied) {
                buttons.push('<div class="col-span-2 text-xs text-[var(--text-secondary)] text-center py-3">An active allocation is linked to this room. Review the allocation before making changes.</div>');
            } else {
                buttons.push('<div class="col-span-2 text-xs text-[var(--text-secondary)] text-center py-3">Vacant room · Press and hold this room for 3 seconds to edit or delete.</div>');
            }
            A.qs('tm-room-action-buttons').innerHTML = buttons.join('');
            A.qs('tm-room-action-buttons').querySelectorAll('[data-tm-room-route]').forEach(function (link) {
                link.addEventListener('click', function (ev) {
                    ev.preventDefault();
                    var slug = link.getAttribute('data-tm-room-route');
                    var href = link.getAttribute('href');
                    if (slug && href) A.goPage(slug, href, ev);
                });
            });
            A.qs('tm-room-actions-modal').classList.remove('hidden');
            var editRoom = A.qs('tm-room-action-buttons').querySelector('.tm-room-edit-action');
            if (editRoom) editRoom.onclick = function () { openRoomEditor(rm); };
            var delRoom = A.qs('tm-room-action-buttons').querySelector('.tm-room-delete-action');
            if (delRoom) delRoom.onclick = function () {
                if (occupied) { A.toast('Move the renter out before deleting this room.', true); return; }
                if (!confirm('Delete room ' + rm.room_number + '? This will archive it and preserve historical records.')) return;
                A.post('property_api.php', { action: 'archive_room', id: rm.id }).then(function (res) {
                    if (!res || !res.ok) { A.toast((res && res.error) || 'Could not delete room', true); return; }
                    A.qs('tm-room-actions-modal').classList.add('hidden'); A.toast('Room deleted'); loadRooms();
                });
            };
        }

        function loadRooms() {
            Promise.all([
                A.get('property_api.php', { action: 'list_rooms', property_id: A.qs('tm-rm-f-prop').value, floor_id: A.qs('tm-rm-f-floor').value, status: A.qs('tm-rm-f-status').value }),
                A.get('property_api.php', { action: 'list_rooms', property_id: A.qs('tm-rm-f-prop').value, floor_id: 0, status: '' })
            ]).then(function (results) {
                var r = results[0];
                rooms = (r && r.rooms) || [];
                allRooms = (results[1] && results[1].rooms) || rooms;
                renderFloorStrip();
                defRent = Number((r && r.default_rent) || 5000);
                A.qs('tm-b-rent').value = defRent;
                if (A.qs('tm-rm-summary-pill')) A.qs('tm-rm-summary-pill').textContent = '(' + rooms.length + ')';

                renderInsights();
                var host = A.qs('tm-rm-visual');
                if (!rooms.length) {
                    host.innerHTML = '<div class="tm-card p-10 text-center text-xs text-[var(--text-secondary)]">No rooms found. Use <strong>Bulk Create Rooms</strong> to add e.g. A101–A110 in seconds!</div>';
                    return;
                }

                host.innerHTML = '<section class="tm-card tm-room-floor-canvas"><div class="tm-room-floor-heading"><span><i class="fas fa-layer-group text-emerald-500 mr-1"></i>' + A.esc((rooms[0] && rooms[0].property_name) || 'Rooms') + ' · ' + A.esc((rooms[0] && rooms[0].floor_name) || 'Selected floor') + '</span><small>' + rooms.length + ' rooms</small></div><div class="tm-room-grid">' + rooms.map(function (rm, index) {
                    var due = Number(rm.room_outstanding || 0);
                    var status = rm.active_allocation_id ? 'occupied' : String(rm.status || 'vacant').toLowerCase();
                    var tone = status === 'maintenance' ? 'maintenance' : status === 'reserved' ? 'reserved' : status === 'vacant' ? 'vacant' : due > .009 ? 'due' : 'clear';
                    var raw = String(rm.room_number || '');
                    var match = raw.match(/(\d+)(?!.*\d)/);
                    var displayNo = match ? match[1] : raw;
                    var label = tone === 'due' ? 'Rent due ' + A.fmtMoney(due) : tone === 'clear' ? 'Occupied · clear' : tone === 'vacant' ? 'Vacant' : tone === 'reserved' ? 'Reserved' : 'Maintenance';
                    return '<button type="button" class="tm-room-tile tm-room-tone-' + tone + '" style="--room-i:' + (index % 24) + '" data-room-id="' + rm.id + '" aria-label="Room ' + A.esc(rm.room_number) + ', ' + label + '" title="' + A.esc(rm.room_number) + ' · ' + label + '"><span class="tm-room-number">' + A.esc(displayNo) + '</span><i class="tm-room-dot"></i></button>';
                }).join('') + '</div></section>';
                host.querySelectorAll('[data-room-id]').forEach(function (b) {
                    var pressTimer = null, longPressed = false, startX = 0, startY = 0;
                    function roomForButton() { return rooms.find(function (x) { return Number(x.id) === Number(b.dataset.roomId); }); }
                    function cancelPress() { if (pressTimer) clearTimeout(pressTimer); pressTimer = null; }
                    b.addEventListener('pointerdown', function (ev) {
                        if (ev.pointerType === 'mouse' && ev.button !== 0) return;
                        longPressed = false; startX = ev.clientX; startY = ev.clientY; cancelPress();
                        pressTimer = setTimeout(function () { longPressed = true; var rm = roomForButton(); if (rm) openRoomActions(rm, true); }, 3000);
                    });
                    b.addEventListener('pointermove', function (ev) { if (Math.abs(ev.clientX-startX) > 12 || Math.abs(ev.clientY-startY) > 12) cancelPress(); });
                    ['pointerup','pointerleave','pointercancel'].forEach(function (name) { b.addEventListener(name, cancelPress); });
                    b.addEventListener('contextmenu', function (ev) { ev.preventDefault(); });
                    b.addEventListener('click', function (ev) { if (longPressed) { ev.preventDefault(); ev.stopPropagation(); longPressed = false; return; } var rm = roomForButton(); if (rm) openRoomActions(rm, false); });
                });

            });
        }

        if (A.qs('tm-rm-filter-toggle')) {
            A.qs('tm-rm-filter-toggle').onclick = function () {
                var f = A.qs('tm-rm-filters');
                f.classList.toggle('hidden');
                f.classList.toggle('flex');
            };
        }
        A.qs('tm-rm-f-prop').onchange = function () { populateFloorSelect('tm-rm-f-prop', 'tm-rm-f-floor', true); var fs = floors.filter(function(f){ return !Number(A.qs('tm-rm-f-prop').value) || Number(f.property_id) === Number(A.qs('tm-rm-f-prop').value); }); A.qs('tm-rm-f-floor').value = fs.length ? String(fs[0].id) : '0'; loadRooms(); };
        A.qs('tm-rm-f-floor').onchange = loadRooms;
        A.qs('tm-rm-f-status').onchange = loadRooms;
        A.qs('tm-rm-prop').onchange = function () { populateFloorSelect('tm-rm-prop', 'tm-rm-floor', false); };
        A.qs('tm-b-prop').onchange = function () { populateFloorSelect('tm-b-prop', 'tm-b-floor', false); };
        ['tm-b-pref', 'tm-b-start', 'tm-b-end'].forEach(function (id) { A.qs(id).oninput = updateBulkPreview; });

        A.qs('tm-rm-new-btn').onclick = function () {
            A.qs('tm-rm-modal-title').textContent = 'Add Single Room';
            A.qs('tm-rm-form').reset();
            A.qs('tm-rm-id').value = '0';
            A.qs('tm-rm-rent').value = defRent;
            populateFloorSelect('tm-rm-prop', 'tm-rm-floor', false);
            A.openModal('tm-rm-modal');
        };
        A.qs('tm-rm-bulk-btn').onclick = function () {
            populateFloorSelect('tm-b-prop', 'tm-b-floor', false);
            updateBulkPreview();
            A.openModal('tm-bulk-modal');
        };

        A.qs('tm-rm-form').onsubmit = function (e) {
            e.preventDefault();
            var fd = new FormData();
            fd.append('action', 'save_room');
            fd.append('id', A.qs('tm-rm-id').value);
            fd.append('property_id', A.qs('tm-rm-prop').value);
            fd.append('floor_id', A.qs('tm-rm-floor').value);
            fd.append('room_number', A.qs('tm-rm-num').value);
            fd.append('room_type', A.qs('tm-rm-type').value);
            fd.append('monthly_rent', A.qs('tm-rm-rent').value);
            fd.append('status', A.qs('tm-rm-status').value);
            fd.append('description', A.qs('tm-rm-desc').value);
            var fi = A.qs('tm-rm-photos');
            if (fi && fi.files) {
                for (var i = 0; i < fi.files.length; i++) fd.append('room_photos[]', fi.files[i]);
            }
            A.post('property_api.php', fd).then(function (r) {
                if (!r || !r.ok) { A.toast((r && r.error) || 'Failed', true); return; }
                A.closeModal('tm-rm-modal');
                A.toast('Room saved!');
                loadRooms();
            });
        };

        A.qs('tm-bulk-form').onsubmit = function (e) {
            e.preventDefault();
            A.post('property_api.php', {
                action: 'bulk_create_rooms',
                property_id: A.qs('tm-b-prop').value,
                floor_id: A.qs('tm-b-floor').value,
                prefix: A.qs('tm-b-pref').value,
                start_number: A.qs('tm-b-start').value,
                end_number: A.qs('tm-b-end').value,
                room_type: A.qs('tm-b-type').value,
                monthly_rent: A.qs('tm-b-rent').value
            }).then(function (r) {
                if (!r || !r.ok) { A.toast((r && r.error) || 'Bulk failed', true); return; }
                A.closeModal('tm-bulk-modal');
                A.toast('Created ' + (r.created ? r.created.length : 0) + ' rooms' + (r.skipped && r.skipped.length ? ' (skipped ' + r.skipped.length + ' existing)' : ''));
                loadRooms();
            });
        };

        A.qs('tm-room-action-close').onclick = function () { A.qs('tm-room-actions-modal').classList.add('hidden'); };
        A.qs('tm-room-actions-modal').addEventListener('click', function (e) { if (e.target === this) this.classList.add('hidden'); });

        // Three compact insight slides rotate gently and pause while the user interacts.
        var insightIndex = 0, insightTimer = null;
        function showInsight(index) {
            insightIndex = index % 3;
            document.querySelectorAll('.tm-insight-slide').forEach(function (el, i) { el.classList.toggle('is-active', i === insightIndex); });
            document.querySelectorAll('[data-insight-dot]').forEach(function (el, i) { el.classList.toggle('is-active', i === insightIndex); });
        }
        function startInsightRotation() { clearInterval(insightTimer); insightTimer = setInterval(function () { showInsight(insightIndex + 1); }, 4800); }
        document.querySelectorAll('[data-insight-dot]').forEach(function (el) { el.onclick = function () { showInsight(Number(el.dataset.insightDot)); startInsightRotation(); }; });
        startInsightRotation();

        loadInit().then(function () {
            var floorSelect = A.qs('tm-rm-f-floor');
            if (floorSelect && floorSelect.value === '0' && floors.length) floorSelect.value = String(floors[0].id);
            loadRooms();
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
</script>
<?php tm_page_footer($ctx); ?>
