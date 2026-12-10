<?php
require_once __DIR__ . '/includes/layout.php';
$ctx = tm_page_boot(__FILE__, 'Properties Management');
?>

<div class="space-y-4 sm:space-y-6 pb-12">
    <?php tm_render_nav('tm_properties', $ctx); ?>

    <div class="tm-card p-3 sm:p-4 flex items-center justify-between gap-2">
        <div class="flex items-center gap-2 min-w-0">
            <span class="tm-live-bars !h-3.5 shrink-0"><span class="bg-emerald-500"></span><span class="bg-teal-500"></span><span class="bg-indigo-500"></span></span>
            <div class="min-w-0">
                <h2 class="text-sm sm:text-base font-extrabold truncate text-[var(--text-primary)]">Properties</h2>
                <p class="hidden sm:block text-xs text-[var(--text-secondary)]">Buildings, apartments, hostels &amp; rental blocks</p>
            </div>
        </div>
        <button type="button" id="tm-prop-new-btn" class="tm-btn-primary !py-2 !px-3.5 text-xs shrink-0 tm-progress-shimmer">
            <i class="fas fa-plus"></i><span>Add Property</span>
        </button>
    </div>

    <div id="tm-prop-grid" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3 sm:gap-5">
        <div class="tm-card p-8 text-center text-xs text-[var(--text-secondary)] col-span-full">Loading properties...</div>
    </div>
</div>

<!-- Property Modal -->
<div id="tm-prop-modal" class="tm-modal-backdrop hidden">
    <div class="tm-modal-panel max-w-xl p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-[var(--glass-border)] pb-3">
            <h3 id="tm-prop-modal-title" class="text-base font-black">Add Property</h3>
            <button type="button" onclick="window.TmApp.closeModal('tm-prop-modal')" class="text-[var(--text-secondary)] hover:text-rose-500 text-lg">&times;</button>
        </div>
        <form id="tm-prop-form" class="space-y-3">
            <input type="hidden" id="tm-p-id" value="0">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Property Name *</label>
                    <input id="tm-p-name" type="text" class="tm-input" required placeholder="e.g. Main Building / Sunrise Residency">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Short Code</label>
                    <input id="tm-p-code" type="text" class="tm-input" placeholder="e.g. MB-01">
                </div>
            </div>
            <div>
                <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Full Address</label>
                <textarea id="tm-p-addr" rows="2" class="tm-input"></textarea>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">City</label>
                    <input id="tm-p-city" type="text" class="tm-input">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">State</label>
                    <input id="tm-p-state" type="text" class="tm-input">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Postal Code</label>
                    <input id="tm-p-postal" type="text" class="tm-input">
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Contact Person</label>
                    <input id="tm-p-cperson" type="text" class="tm-input">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Contact Phone</label>
                    <input id="tm-p-cphone" type="text" class="tm-input">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Contact Email</label>
                    <input id="tm-p-cemail" type="email" class="tm-input">
                </div>
            </div>
            <div>
                <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Description</label>
                <textarea id="tm-p-desc" rows="2" class="tm-input"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-[var(--glass-border)]">
                <button type="button" onclick="window.TmApp.closeModal('tm-prop-modal')" class="tm-btn-secondary">Cancel</button>
                <button type="submit" class="tm-btn-primary">Save Property</button>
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

        var cache = [];
        function load() {
            A.get('property_api.php', { action: 'list_properties' }).then(function (r) {
                var grid = A.qs('tm-prop-grid');
                if (!r || !r.ok) {
                    grid.innerHTML = '<div class="tm-card p-6 text-rose-500 text-xs col-span-full">' + A.esc((r && r.error) || 'Failed') + '</div>';
                    return;
                }
                cache = r.properties || [];
                if (!cache.length) {
                    grid.innerHTML = '<div class="tm-card p-10 text-center text-xs text-[var(--text-secondary)] col-span-full"><i class="fas fa-building text-3xl opacity-30 mb-3 block"></i>No properties added yet. Click <strong>Add Property</strong> to get started.</div>';
                    return;
                }
                Promise.all(cache.map(function (p) {
                    return A.get('property_api.php', { action: 'list_floors', property_id: p.id }).then(function (fr) {
                        p._floors = (fr && fr.floors) || [];
                        return p;
                    }).catch(function () { p._floors = []; return p; });
                })).then(function () {
                grid.innerHTML = cache.map(function (p) {
                    var rmTotal = Number(p.rooms_count || 0), rmOcc = Number(p.occupied_count || 0);
                    var occPct = rmTotal > 0 ? Math.min(100, Math.round((rmOcc / rmTotal) * 100)) : 0;
                    var floors = (p._floors || []).slice().sort(function(a,b){return Number(a.sort_order||0)-Number(b.sort_order||0);});
                    var floorVisual = floors.length ? floors.map(function(f,i){return '<button type="button" class="tm-building-floor" style="--floor-i:' + i + '" data-building-floor="' + f.id + '" title="' + A.esc(f.floor_name) + '"><span class="tm-building-windows"><i></i><i></i><i></i><i></i></span></button>';}).join('') : '<div class="tm-building-floor" style="--floor-i:0;opacity:.35"><span class="tm-building-windows"><i></i><i></i><i></i></span></div>';
                    var floorChips = floors.map(function(f){return '<button type="button" class="tm-building-floor-chip" data-building-chip="' + f.id + '">' + A.esc(f.floor_name) + ' · ' + Number(f.rooms_count||0) + '</button>';}).join('');
                    return '<div class="tm-card tm-card-hover p-3.5 sm:p-5 flex flex-col justify-between gap-3">' +
                        '<div class="space-y-1.5">' +
                            '<div class="flex items-start justify-between gap-2">' +
                                '<div class="min-w-0">' +
                                    '<div class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-emerald-500 tm-pulse-ring shrink-0"></span><h3 class="text-sm sm:text-base font-extrabold truncate text-[var(--text-primary)]">' + A.esc(p.name) + '</h3></div>' +
                                    '<div class="text-[11px] text-[var(--text-secondary)] truncate">' + A.esc([p.address, p.city, p.state].filter(Boolean).join(', ') || 'No address specified') + '</div>' +
                                '</div>' +
                                (p.property_code ? '<span class="tm-badge bg-emerald-500/15 text-emerald-500 shrink-0">' + A.esc(p.property_code) + '</span>' : '') +
                            '</div>' +
                            (p.contact_person || p.contact_phone ? '<div class="text-[11px] text-[var(--text-secondary)] truncate"><i class="fas fa-phone mr-1 text-emerald-500"></i>' + A.esc(p.contact_person) + ' ' + A.esc(p.contact_phone) + '</div>' : '') +
                        '</div>' +
                        '<div class="tm-building-panel"><div class="tm-building-scene"><div class="tm-building-stack" style="--floor-step:' + Math.min(25, 90 / Math.max(floors.length,1)) + 'px">' + floorVisual + '</div></div><div class="tm-building-controls"><div class="tm-building-controls-title">3D Building · Floor Visibility</div><div class="text-[10px] text-[var(--text-secondary)] mt-1">Tap a floor to show / hide it</div><div class="tm-building-floor-list">' + (floorChips || '<span class="text-[10px] text-[var(--text-secondary)]">Add floors to build the floor view</span>') + '</div></div></div>' +
                        '<div class="w-full h-1.5 rounded-full bg-[var(--bg-color)] overflow-hidden"><div class="h-full rounded-full bg-emerald-500 tm-progress-shimmer" style="width:' + Math.max(8, occPct) + '%"></div></div>' +
                        '<div class="flex items-center justify-between gap-2 pt-1 text-xs">' +
                            '<div class="flex items-center gap-3 text-[11px] font-bold text-[var(--text-secondary)]">' +
                                '<span><strong class="text-[var(--text-primary)]">' + (p.floors_count || 0) + '</strong> Floors</span>' +
                                '<span><strong class="text-emerald-500">' + rmOcc + '/' + rmTotal + '</strong> Rooms</span>' +
                            '</div>' +
                            '<div class="flex gap-1.5 shrink-0">' +
                                '<button type="button" class="tm-p-edit tm-btn-secondary !py-1 !px-2.5 !text-[11px]" data-id="' + p.id + '"><i class="fas fa-pen"></i></button>' +
                                '<button type="button" class="tm-p-arch tm-btn-secondary !py-1 !px-2.5 !text-[11px] !text-rose-500" data-id="' + p.id + '"><i class="fas fa-archive"></i></button>' +
                            '</div>' +
                        '</div>' +
                    '</div>';
                }).join('');
                grid.querySelectorAll('[data-building-floor]').forEach(function (floorBtn) {
                    floorBtn.onclick = function () {
                        var id = floorBtn.getAttribute('data-building-floor');
                        var chip = grid.querySelector('[data-building-chip="' + id + '"]');
                        floorBtn.classList.toggle('is-hidden');
                        if (chip) chip.classList.toggle('is-hidden', floorBtn.classList.contains('is-hidden'));
                    };
                });
                grid.querySelectorAll('[data-building-chip]').forEach(function (chip) {
                    chip.onclick = function () {
                        var id = chip.getAttribute('data-building-chip');
                        var floorBtn = grid.querySelector('[data-building-floor="' + id + '"]');
                        if (floorBtn) floorBtn.click();
                        chip.classList.toggle('is-selected', floorBtn && !floorBtn.classList.contains('is-hidden'));
                    };
                });

                grid.querySelectorAll('.tm-p-edit').forEach(function (b) {
                    b.onclick = function () {
                        var p = cache.find(function (x) { return Number(x.id) === Number(b.dataset.id); });
                        if (!p) return;
                        A.qs('tm-prop-modal-title').textContent = 'Edit Property';
                        A.qs('tm-p-id').value = p.id;
                        A.qs('tm-p-name').value = p.name;
                        A.qs('tm-p-code').value = p.property_code || '';
                        A.qs('tm-p-addr').value = p.address || '';
                        A.qs('tm-p-city').value = p.city || '';
                        A.qs('tm-p-state').value = p.state || '';
                        A.qs('tm-p-postal').value = p.postal_code || '';
                        A.qs('tm-p-cperson').value = p.contact_person || '';
                        A.qs('tm-p-cphone').value = p.contact_phone || '';
                        A.qs('tm-p-cemail').value = p.contact_email || '';
                        A.qs('tm-p-desc').value = p.description || '';
                        A.openModal('tm-prop-modal');
                    };
                });

                grid.querySelectorAll('.tm-p-arch').forEach(function (b) {
                    b.onclick = function () {
                        if (!confirm('Archive this property? Existing financial history stays preserved.')) return;
                        A.post('property_api.php', { action: 'archive_property', id: b.dataset.id, is_archived: 1 }).then(function (r) {
                            if (!r || !r.ok) { A.toast((r && r.error) || 'Failed', true); return; }
                            A.toast('Property archived.');
                            load();
                        });
                    };
                });
                });
            });
        }

        A.qs('tm-prop-new-btn').onclick = function () {
            A.qs('tm-prop-modal-title').textContent = 'Add Property';
            A.qs('tm-prop-form').reset();
            A.qs('tm-p-id').value = '0';
            A.openModal('tm-prop-modal');
        };

        A.qs('tm-prop-form').onsubmit = function (e) {
            e.preventDefault();
            A.post('property_api.php', {
                action: 'save_property',
                id: A.qs('tm-p-id').value,
                name: A.qs('tm-p-name').value,
                property_code: A.qs('tm-p-code').value,
                address: A.qs('tm-p-addr').value,
                city: A.qs('tm-p-city').value,
                state: A.qs('tm-p-state').value,
                postal_code: A.qs('tm-p-postal').value,
                contact_person: A.qs('tm-p-cperson').value,
                contact_phone: A.qs('tm-p-cphone').value,
                contact_email: A.qs('tm-p-cemail').value,
                description: A.qs('tm-p-desc').value
            }).then(function (r) {
                if (!r || !r.ok) { A.toast((r && r.error) || 'Failed', true); return; }
                A.closeModal('tm-prop-modal');
                A.toast('Property saved!');
                load();
            });
        };

        load();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
</script>
<?php tm_page_footer($ctx); ?>
