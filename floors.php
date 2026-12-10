<?php
require_once __DIR__ . '/includes/layout.php';
$ctx = tm_page_boot(__FILE__, 'Floors Management');
?>

<div class="space-y-4 sm:space-y-6 pb-12">
    <?php tm_render_nav('tm_floors', $ctx); ?>

    <div class="tm-card p-3 sm:p-4 flex items-center justify-between gap-2">
        <div class="flex items-center gap-2 min-w-0 flex-1">
            <span class="tm-live-bars !h-3.5 shrink-0"><span class="bg-emerald-500"></span><span class="bg-indigo-500"></span><span class="bg-teal-500"></span></span>
            <select id="tm-fl-prop-filter" class="tm-input w-full sm:!w-auto sm:min-w-[200px] !py-1.5 font-bold">
                <option value="0">All Properties</option>
            </select>
        </div>
        <button type="button" id="tm-fl-new-btn" class="tm-btn-primary !py-2 !px-3.5 text-xs shrink-0 tm-progress-shimmer">
            <i class="fas fa-plus"></i><span>Add Floor</span>
        </button>
    </div>

    <div id="tm-fl-building-preview" class="grid grid-cols-1 xl:grid-cols-2 gap-3"></div>
    <div id="tm-fl-cards" class="md:hidden space-y-2"></div>

    <div class="tm-card overflow-hidden hidden md:block">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-[var(--glass-border)] text-[10px] uppercase text-[var(--text-secondary)]">
                    <tr>
                        <th class="p-4">Order</th>
                        <th class="p-4">Property</th>
                        <th class="p-4">Floor Name</th>
                        <th class="p-4">Floor Number</th>
                        <th class="p-4">Rooms / Occupied</th>
                        <th class="p-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody id="tm-fl-tbody" class="divide-y divide-[var(--glass-border)]"></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Floor Modal -->
<div id="tm-fl-modal" class="tm-modal-backdrop hidden">
    <div class="tm-modal-panel max-w-md p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-[var(--glass-border)] pb-3">
            <h3 id="tm-fl-modal-title" class="text-base font-black">Add Floor</h3>
            <button type="button" onclick="window.TmApp.closeModal('tm-fl-modal')" class="text-[var(--text-secondary)] hover:text-rose-500 text-lg">&times;</button>
        </div>
        <form id="tm-fl-form" class="space-y-3">
            <input type="hidden" id="tm-fl-id" value="0">
            <div>
                <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Property *</label>
                <select id="tm-fl-prop" class="tm-input" required></select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Floor Name *</label>
                    <input id="tm-fl-name" type="text" class="tm-input" required placeholder="e.g. First Floor">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Floor Number</label>
                    <input id="tm-fl-num" type="text" class="tm-input" value="1">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Sort Order</label>
                    <input id="tm-fl-order" type="number" class="tm-input" value="1">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Notes</label>
                    <input id="tm-fl-notes" type="text" class="tm-input">
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-[var(--glass-border)]">
                <button type="button" onclick="window.TmApp.closeModal('tm-fl-modal')" class="tm-btn-secondary">Cancel</button>
                <button type="submit" class="tm-btn-primary">Save Floor</button>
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

        var flCache = [];
        function loadProps() {
            return A.get('property_api.php', { action: 'list_properties' }).then(function (r) {
                var props = (r && r.properties) || [];
                var opts = props.map(function (p) { return '<option value="' + p.id + '">' + A.esc(p.name) + '</option>'; }).join('');
                A.qs('tm-fl-prop-filter').innerHTML = '<option value="0">All Properties</option>' + opts;
                A.qs('tm-fl-prop').innerHTML = opts || '<option value="">Create a property first</option>';
            });
        }

        function renderBuildingPreviews() {
            var host = A.qs('tm-fl-building-preview');
            var groups = {};
            flCache.forEach(function (f) {
                var key = String(f.property_id || 0);
                if (!groups[key]) groups[key] = { name: f.property_name || 'Property', floors: [] };
                groups[key].floors.push(f);
            });
            host.innerHTML = Object.keys(groups).map(function (key) {
                var group = groups[key];
                group.floors.sort(function(a,b){return Number(a.sort_order||0)-Number(b.sort_order||0);});
                var slabs = group.floors.map(function(f,i){return '<button type="button" class="tm-building-floor" style="--floor-i:' + i + '" data-fl-building-floor="' + f.id + '" title="' + A.esc(f.floor_name) + '"><span class="tm-building-windows"><i></i><i></i><i></i><i></i></span></button>';}).join('');
                var chips = group.floors.map(function(f){return '<button type="button" class="tm-building-floor-chip" data-fl-building-chip="' + f.id + '">' + A.esc(f.floor_name) + ' · ' + Number(f.rooms_count||0) + ' rooms</button>';}).join('');
                return '<div class="tm-card p-3"><div class="text-xs font-extrabold mb-2"><i class="fas fa-building text-indigo-500 mr-1.5"></i>' + A.esc(group.name) + '</div><div class="tm-building-panel"><div class="tm-building-scene"><div class="tm-building-stack">' + slabs + '</div></div><div class="tm-building-controls"><div class="tm-building-controls-title">3D Floor Visibility</div><div class="text-[10px] text-[var(--text-secondary)] mt-1">Select individual floors to animate visibility</div><div class="tm-building-floor-list">' + chips + '</div></div></div></div>';
            }).join('');
            host.querySelectorAll('[data-fl-building-floor]').forEach(function(btn){btn.onclick=function(){var id=btn.getAttribute('data-fl-building-floor');var chip=host.querySelector('[data-fl-building-chip="'+id+'"]');btn.classList.toggle('is-hidden');if(chip){chip.classList.toggle('is-hidden',btn.classList.contains('is-hidden'));chip.classList.toggle('is-selected',!btn.classList.contains('is-hidden'));}};});
            host.querySelectorAll('[data-fl-building-chip]').forEach(function(chip){chip.onclick=function(){var id=chip.getAttribute('data-fl-building-chip');var btn=host.querySelector('[data-fl-building-floor="'+id+'"]');if(btn)btn.click();};});
        }

        function loadFloors() {
            A.get('property_api.php', { action: 'list_floors', property_id: A.qs('tm-fl-prop-filter').value }).then(function (r) {
                flCache = (r && r.floors) || [];
                renderBuildingPreviews();
                var tb = A.qs('tm-fl-tbody');
                var cards = A.qs('tm-fl-cards');

                cards.innerHTML = flCache.length ? flCache.map(function (f) {
                    var rmTot = Number(f.rooms_count || 0), rmOcc = Number(f.occupied_count || 0);
                    var pct = rmTot > 0 ? Math.min(100, Math.round((rmOcc / rmTot) * 100)) : 0;
                    return '<div class="tm-card px-3.5 py-2.5 flex items-center justify-between gap-2.5">' +
                        '<div class="min-w-0 flex-1 space-y-1">' +
                            '<div class="flex items-center gap-1.5">' +
                                '<span class="w-2 h-2 rounded-full bg-emerald-500 tm-pulse-ring shrink-0"></span>' +
                                '<span class="text-[13px] font-bold truncate">' + A.esc(f.floor_name) + '</span>' +
                                '<span class="text-[10px] font-bold text-[var(--text-secondary)]">#' + f.sort_order + '</span>' +
                            '</div>' +
                            '<div class="text-[11px] text-[var(--text-secondary)] truncate">' + A.esc(f.property_name) + ' &bull; ' + rmOcc + '/' + rmTot + ' occupied</div>' +
                            '<div class="w-full h-1 rounded-full bg-[var(--bg-color)] overflow-hidden"><div class="h-full rounded-full bg-indigo-500 tm-progress-shimmer" style="width:' + Math.max(8, pct) + '%"></div></div>' +
                        '</div>' +
                        '<div class="flex gap-1.5 shrink-0">' +
                            '<button type="button" class="tm-fl-edit tm-btn-secondary !py-1.5 !px-2.5 !text-[11px]" data-id="' + f.id + '"><i class="fas fa-pen"></i></button>' +
                            '<button type="button" class="tm-fl-del tm-btn-secondary !py-1.5 !px-2.5 !text-[11px] !text-rose-500" data-id="' + f.id + '"><i class="fas fa-archive"></i></button>' +
                        '</div>' +
                    '</div>';
                }).join('') : '<div class="tm-card p-6 text-center text-xs text-[var(--text-secondary)]">No floors created yet.</div>';

                tb.innerHTML = flCache.length ? flCache.map(function (f) {
                    return '<tr>' +
                        '<td class="p-4 font-mono font-bold">#' + f.sort_order + '</td>' +
                        '<td class="p-4 font-bold">' + A.esc(f.property_name) + '</td>' +
                        '<td class="p-4 font-bold text-emerald-500">' + A.esc(f.floor_name) + '</td>' +
                        '<td class="p-4">' + A.esc(f.floor_number) + '</td>' +
                        '<td class="p-4">' + (f.rooms_count || 0) + ' rooms (' + (f.occupied_count || 0) + ' occupied)</td>' +
                        '<td class="p-4 text-right space-x-2">' +
                            '<button type="button" class="tm-fl-edit tm-btn-secondary !py-1 !px-2.5 !text-[11px]" data-id="' + f.id + '">Edit</button>' +
                            '<button type="button" class="tm-fl-del tm-btn-secondary !py-1 !px-2.5 !text-[11px] !text-rose-500" data-id="' + f.id + '">Archive</button>' +
                        '</td>' +
                    '</tr>';
                }).join('') : '<tr><td colspan="6" class="p-8 text-center text-[var(--text-secondary)]">No floors created yet.</td></tr>';

                document.querySelectorAll('.tm-fl-edit').forEach(function (b) {
                    b.onclick = function () {
                        var f = flCache.find(function (x) { return Number(x.id) === Number(b.dataset.id); });
                        if (!f) return;
                        A.qs('tm-fl-modal-title').textContent = 'Edit Floor';
                        A.qs('tm-fl-id').value = f.id;
                        A.qs('tm-fl-prop').value = f.property_id;
                        A.qs('tm-fl-name').value = f.floor_name;
                        A.qs('tm-fl-num').value = f.floor_number;
                        A.qs('tm-fl-order').value = f.sort_order;
                        A.qs('tm-fl-notes').value = f.notes || '';
                        A.openModal('tm-fl-modal');
                    };
                });

                document.querySelectorAll('.tm-fl-del').forEach(function (b) {
                    b.onclick = function () {
                        if (!confirm('Archive this floor?')) return;
                        A.post('property_api.php', { action: 'archive_floor', id: b.dataset.id }).then(function (res) {
                            if (!res || !res.ok) { A.toast((res && res.error) || 'Failed', true); return; }
                            A.toast('Floor archived.');
                            loadFloors();
                        });
                    };
                });
            });
        }

        A.qs('tm-fl-prop-filter').onchange = loadFloors;
        A.qs('tm-fl-new-btn').onclick = function () {
            A.qs('tm-fl-modal-title').textContent = 'Add Floor';
            A.qs('tm-fl-form').reset();
            A.qs('tm-fl-id').value = '0';
            if (A.qs('tm-fl-prop-filter').value !== '0') A.qs('tm-fl-prop').value = A.qs('tm-fl-prop-filter').value;
            A.openModal('tm-fl-modal');
        };
        A.qs('tm-fl-form').onsubmit = function (e) {
            e.preventDefault();
            A.post('property_api.php', {
                action: 'save_floor',
                id: A.qs('tm-fl-id').value,
                property_id: A.qs('tm-fl-prop').value,
                floor_name: A.qs('tm-fl-name').value,
                floor_number: A.qs('tm-fl-num').value,
                sort_order: A.qs('tm-fl-order').value,
                notes: A.qs('tm-fl-notes').value
            }).then(function (res) {
                if (!res || !res.ok) { A.toast((res && res.error) || 'Failed', true); return; }
                A.closeModal('tm-fl-modal');
                A.toast('Floor saved!');
                loadFloors();
            });
        };

        loadProps().then(loadFloors);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
</script>
<?php tm_page_footer($ctx); ?>
