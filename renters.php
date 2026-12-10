<?php
require_once __DIR__ . '/includes/layout.php';
$ctx = tm_page_boot(__FILE__, 'Renters Management');
$profileBase = !empty($ctx['embedded']) ? '?page=tm_renter_profile&renter_id=' : 'renter_profile.php?renter_id=';
$allocBase   = !empty($ctx['embedded']) ? '?page=tm_allocations&renter_id=' : 'allocations.php?renter_id=';
?>

<div class="space-y-4 sm:space-y-6 pb-12">
    <?php tm_render_nav('tm_renters', $ctx); ?>

    <div class="tm-card p-3 sm:p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
        <div class="flex items-center gap-2 w-full sm:w-auto">
            <span class="tm-live-bars !h-3.5 shrink-0"><span class="bg-emerald-500"></span><span class="bg-indigo-500"></span><span class="bg-teal-500"></span></span>
            <input id="tm-rnt-search" type="search" class="tm-input flex-1 sm:!w-56 !py-1.5" placeholder="Search name, mobile, room...">
            <select id="tm-rnt-status" class="tm-input !w-28 sm:!w-auto !py-1.5">
                <option value="active">Active</option>
                <option value="moved_out">Moved Out</option>
                <option value="archived">Archived</option>
                <option value="all">All</option>
            </select>
        </div>
        <div class="grid grid-cols-2 gap-2 w-full sm:w-auto">
            <button type="button" id="tm-rnt-bulk-btn" class="tm-btn-secondary justify-center"><i class="fas fa-file-csv text-emerald-500"></i><span>Bulk Register</span></button>
            <button type="button" id="tm-rnt-new-btn" class="tm-btn-primary justify-center tm-progress-shimmer"><i class="fas fa-user-plus"></i><span data-tm-i18n="register_renter">Register Renter</span></button>
        </div>
    </div>

    <div id="tm-rnt-grid" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-2.5 sm:gap-5">
        <div class="tm-card p-8 text-center text-xs text-[var(--text-secondary)] col-span-full">Loading renters...</div>
    </div>
</div>


<!-- Bulk renter import -->
<div id="tm-rnt-bulk-modal" class="tm-modal-backdrop hidden">
    <div class="tm-modal-panel max-w-xl p-5 sm:p-6 space-y-4">
        <div class="flex items-center justify-between"><div><div class="text-[10px] uppercase tracking-wider font-black text-emerald-500">Batch onboarding</div><h3 class="text-lg font-black">Bulk Register Renters</h3></div><button type="button" id="tm-rnt-bulk-close" class="tm-btn-secondary !px-3">&times;</button></div>
        <div class="tm-bulk-import-card p-4 space-y-2"><div class="font-bold text-sm"><i class="fas fa-file-circle-check text-emerald-500 mr-2"></i>Use the sample CSV format</div><p class="text-xs text-[var(--text-secondary)]">Fill tenant details and optionally select Property, Floor and Room to allocate during import. Move-in, rent, security deposit, opening advance and Settlement Until Date are supported. The sample contains your currently available rooms.</p><a class="tm-btn-secondary !inline-flex" href="<?= htmlspecialchars($ctx['ajax_base'] . 'renter_api.php?action=download_bulk_template', ENT_QUOTES, 'UTF-8') ?>"><i class="fas fa-download"></i>Download sample CSV</a></div>
        <form id="tm-rnt-bulk-form" class="space-y-3">
            <label class="block text-xs font-bold uppercase text-[var(--text-secondary)]">Upload completed CSV file</label>
            <input id="tm-rnt-bulk-file" type="file" accept=".csv,text/csv" required class="tm-input">
            <div id="tm-rnt-bulk-result" class="hidden rounded-xl p-3 text-xs bg-[var(--bg-color)] border border-[var(--glass-border)]"></div>
            <div class="flex justify-end gap-2"><button type="button" id="tm-rnt-bulk-cancel" class="tm-btn-secondary">Cancel</button><button type="submit" id="tm-rnt-bulk-submit" class="tm-btn-primary"><i class="fas fa-cloud-arrow-up"></i>Validate & Import</button></div>
        </form>
    </div>
</div>

<!-- Financial move-out review and slide-to-confirm -->
<div id="tm-rnt-moveout-modal" class="tm-modal-backdrop hidden"><div class="tm-modal-panel max-w-lg p-5 sm:p-6 space-y-4">
 <div class="flex items-center justify-between"><div><div class="text-[10px] uppercase tracking-wider font-black text-rose-500">Move-out reconciliation</div><h3 id="tm-rnt-moveout-name" class="text-lg font-black">Tenant settlement</h3></div><button type="button" id="tm-rnt-moveout-close" class="tm-btn-secondary !px-3">&times;</button></div>
 <input type="hidden" id="tm-rnt-moveout-id"><input type="hidden" id="tm-rnt-moveout-target" value="moved_out"><div class="grid grid-cols-2 gap-2 text-xs">
  <div class="tm-card p-3"><div class="text-[var(--text-secondary)]">Outstanding dues</div><strong id="tm-mo-dues" class="text-rose-500 text-lg">₹0.00</strong></div>
  <div class="tm-card p-3"><div class="text-[var(--text-secondary)]">Advance balance</div><strong id="tm-mo-advance" class="text-emerald-500 text-lg">₹0.00</strong></div>
  <div class="tm-card p-3"><div class="text-[var(--text-secondary)]">Security deposit</div><strong id="tm-mo-deposit" class="text-lg">₹0.00</strong></div>
  <div class="tm-card p-3"><div class="text-[var(--text-secondary)]">Payments received</div><strong id="tm-mo-payments" class="text-lg">₹0.00</strong></div>
  <div class="tm-card p-3"><div class="text-[var(--text-secondary)]">Other adjustments</div><strong id="tm-mo-adjustments" class="text-lg">₹0.00</strong></div>
  <div class="tm-card p-3"><div class="text-[var(--text-secondary)]">Final payable / refund</div><strong id="tm-mo-final" class="text-lg">₹0.00</strong></div>
 </div><p id="tm-mo-note" class="text-[10px] text-[var(--text-secondary)]"></p>
 <div><label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Move-out date</label><input id="tm-mo-date" type="date" class="tm-input" value="<?= date('Y-m-d') ?>"></div>
 <div class="p-3 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)] space-y-2"><label class="text-xs font-bold">Slide fully to confirm move-out</label><input id="tm-mo-slide" type="range" min="0" max="100" value="0" class="w-full accent-rose-500"><div class="flex justify-between text-[10px] text-[var(--text-secondary)]"><span>Review</span><span id="tm-mo-slide-label">Slide to confirm</span></div></div>
 <div class="flex justify-end"><button type="button" id="tm-mo-confirm" class="tm-btn-primary !bg-rose-600" disabled>Confirm move-out</button></div>
</div></div>

<!-- Register / Edit Renter Modal (Includes Workflow A Optional Immediate Room Allocation) -->
<div id="tm-rnt-modal" class="tm-modal-backdrop hidden">
    <div class="tm-modal-panel max-w-3xl p-4 sm:p-6 space-y-5">
        <div class="flex items-center justify-between border-b border-[var(--glass-border)] pb-3">
            <h3 id="tm-rnt-modal-title" class="text-base font-black">Register Renter</h3>
            <button type="button" onclick="window.tmStopRntCam&&window.tmStopRntCam();window.TmApp.closeModal('tm-rnt-modal')" class="text-[var(--text-secondary)] hover:text-rose-500 text-lg">&times;</button>
        </div>
        <form id="tm-rnt-form" class="space-y-4" enctype="multipart/form-data">
            <input type="hidden" id="tm-r-id" value="0">

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Full Name *</label>
                    <input id="tm-r-name" type="text" class="tm-input" required>
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Mobile Number *</label>
                    <input id="tm-r-mobile" type="tel" inputmode="numeric" class="tm-input" required>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Father's Name</label>
                    <input id="tm-r-father" type="text" class="tm-input" placeholder="Father's full name">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Mother's Name</label>
                    <input id="tm-r-mother" type="text" class="tm-input" placeholder="Mother's full name">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Email</label>
                    <input id="tm-r-email" type="email" class="tm-input">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Gender</label>
                    <select id="tm-r-gender" class="tm-input">
                        <option value="">Prefer not to say</option>
                        <option value="male">Male</option>
                        <option value="female">Female</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Date of Birth</label>
                    <input id="tm-r-dob" type="date" class="tm-input">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Registration Date</label>
                    <input id="tm-r-regdate" type="date" class="tm-input" value="<?= date('Y-m-d') ?>">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Emergency Contact Name</label>
                    <input id="tm-r-emgname" type="text" class="tm-input">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Emergency Contact Phone</label>
                    <input id="tm-r-emgphone" type="text" class="tm-input">
                </div>
            </div>

            <div>
                <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Permanent Address</label>
                <textarea id="tm-r-addr" rows="2" class="tm-input"></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">ID Type</label>
                    <select id="tm-r-idtype" class="tm-input">
                        <option value="Aadhaar">Aadhaar Card</option>
                        <option value="PAN">PAN Card</option>
                        <option value="Passport">Passport</option>
                        <option value="Driving License">Driving License</option>
                        <option value="Voter ID">Voter ID</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">ID Document Number</label>
                    <input id="tm-r-idnum" type="text" class="tm-input">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-start">
                <div class="space-y-2">
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)]">Profile Photo (Camera / Media)</label>
                    <input id="tm-r-photo" type="file" accept="image/jpeg,image/png,image/webp" class="hidden">
                    <input id="tm-r-photo-cam" type="file" accept="image/*" capture="user" class="hidden">
                    <div class="flex items-center gap-3 p-2.5 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)]">
                        <img id="tm-r-photo-preview" src="" alt="" class="w-12 h-12 rounded-xl object-cover border border-[var(--glass-border)] hidden shrink-0">
                        <div id="tm-r-photo-empty" class="w-12 h-12 rounded-xl bg-emerald-500/10 text-emerald-500 flex items-center justify-center shrink-0"><i class="fas fa-user text-lg"></i></div>
                        <div class="flex flex-wrap items-center gap-1.5 flex-1">
                            <button type="button" id="tm-r-photo-cam-btn" class="tm-btn-primary !py-1.5 !px-3 !text-[11px]">
                                <i class="fas fa-camera"></i><span>Capture</span>
                            </button>
                            <button type="button" id="tm-r-photo-pick-btn" class="tm-btn-secondary !py-1.5 !px-3 !text-[11px]">
                                <i class="fas fa-image"></i><span>Choose Media</span>
                            </button>
                            <button type="button" id="tm-r-photo-clear-btn" class="hidden text-[10px] font-bold text-rose-500 px-1.5">Clear</button>
                        </div>
                    </div>
                    <div id="tm-r-cam-box" class="hidden p-2.5 rounded-xl bg-slate-900 border border-slate-700 space-y-2">
                        <video id="tm-r-cam-video" autoplay playsinline muted class="w-full max-h-52 rounded-lg object-cover bg-black"></video>
                        <div class="flex items-center justify-end gap-2">
                            <button type="button" id="tm-r-cam-stop" class="tm-btn-secondary !py-1.5 !px-3 !text-xs">Cancel</button>
                            <button type="button" id="tm-r-cam-snap" class="tm-btn-primary !py-1.5 !px-3 !text-xs"><i class="fas fa-circle-dot"></i>Snap Photo</button>
                        </div>
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Supporting Docs (Multi)</label>
                    <input id="tm-r-docs" type="file" multiple accept=".pdf,image/jpeg,image/png,image/webp" class="tm-input !py-1.5 text-xs">
                </div>
            </div>

            <!-- Workflow A: Optional Immediate Room Allocation -->
            <div id="tm-r-alloc-box" class="p-3.5 sm:p-4 rounded-xl bg-[var(--bg-color)] border border-emerald-500/25 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-black text-emerald-500"><i class="fas fa-key mr-1.5"></i>Workflow A: Optional Immediate Room Allocation</span>
                    <span class="text-[10px] text-[var(--text-secondary)]">Pick by Property &amp; Floor, or leave unselected</span>
                </div>
                <input type="hidden" id="tm-r-room" value="">
                <div id="tm-r-room-picker"></div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Agreed Monthly Rent</label>
                        <input id="tm-r-rent" type="number" step="0.01" class="tm-input" placeholder="Auto from selected room">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Security Deposit</label>
                        <input id="tm-r-dep" type="number" step="0.01" class="tm-input" value="0">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Opening Advance Payment</label>
                        <input id="tm-r-advance" type="number" min="0" step="0.01" class="tm-input" value="0">
                    </div>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Move-In Date</label>
                        <input id="tm-r-mvin" type="date" class="tm-input" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Settlement Until Date (optional)</label>
                        <input id="tm-r-settle-until" type="date" class="tm-input" title="Rent is covered through this date">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Due Day (1–28)</label>
                        <input id="tm-r-dueday" type="number" min="1" max="28" class="tm-input" value="5">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Electricity Method</label>
                        <select id="tm-r-elmethod" class="tm-input">
                            <option value="unit_based">Unit-Based Meter</option>
                            <option value="fixed">Fixed Monthly</option>
                            <option value="included">Included in Rent</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Initial Meter Reading</label>
                        <input id="tm-r-initmeter" type="number" step="0.01" class="tm-input" value="0">
                    </div>
                </div>
            </div>

            <div>
                <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Notes</label>
                <textarea id="tm-r-notes" rows="2" class="tm-input"></textarea>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-[var(--glass-border)]">
                <button type="button" onclick="window.tmStopRntCam&&window.tmStopRntCam();window.TmApp.closeModal('tm-rnt-modal')" class="tm-btn-secondary">Cancel</button>
                <button type="submit" class="tm-btn-primary">Save Renter</button>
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

        var cache = [], vacantRooms = [], roomPicker = null;
        function syncRoomPicker(keepId) {
            if (!roomPicker) {
                roomPicker = A.mountVisualRoomPicker({
                    container: 'tm-r-room-picker',
                    rooms: vacantRooms,
                    selectedRoomId: keepId || 0,
                    allowEmpty: true,
                    onSelect: function (rm) {
                        A.qs('tm-r-room').value = rm ? String(rm.id) : '';
                        if (rm && rm.monthly_rent !== undefined) {
                            A.qs('tm-r-rent').value = rm.monthly_rent;
                        }
                    }
                });
            } else {
                roomPicker.setRooms(vacantRooms, keepId || 0);
            }
        }
        function loadVacantRooms(resetSelection) {
            A.get('property_api.php', { action: 'list_rooms', status: 'vacant' }).then(function (r) {
                vacantRooms = (r && r.rooms) || [];
                var keepId = resetSelection ? 0 : Number(A.qs('tm-r-room').value || 0);
                if (resetSelection) A.qs('tm-r-room').value = '';
                syncRoomPicker(keepId);
            });
        }

        function loadRenters() {
            A.get('renter_api.php', {
                action: 'list_renters',
                search: A.qs('tm-rnt-search').value,
                status: A.qs('tm-rnt-status').value
            }).then(function (r) {
                cache = (r && r.renters) || [];
                var grid = A.qs('tm-rnt-grid');
                if (!cache.length) {
                    grid.innerHTML = '<div class="tm-card p-10 text-center text-xs text-[var(--text-secondary)] col-span-full">No renters found for this filter.</div>';
                    return;
                }
                grid.innerHTML = cache.map(function (rn) {
                    var avatar = rn.profile_photo
                        ? '<img loading="lazy" decoding="async" src="' + A.cfg.ajaxBase + 'download_document.php?inline=1&thumb=1&size=128&rel=' + encodeURIComponent(rn.profile_photo) + '" class="w-10 h-10 sm:w-12 sm:h-12 rounded-full sm:rounded-2xl object-cover border border-[var(--glass-border)] shrink-0">'
                        : '<div class="w-10 h-10 sm:w-12 sm:h-12 rounded-full sm:rounded-2xl bg-emerald-500/15 text-emerald-500 flex items-center justify-center font-black text-base shrink-0">' + A.esc((rn.full_name || 'R').slice(0, 1).toUpperCase()) + '</div>';

                    var dotCls = rn.status === 'active' ? (Number(rn.total_due) > 0 ? 'bg-rose-500 tm-pulse-ring' : 'bg-emerald-500') : 'bg-slate-400';
                    var unitStr = rn.room_number
                        ? A.esc(rn.property_name + ' • Room ' + rn.room_number)
                        : 'No active room';

                    return '<div class="tm-card tm-card-hover p-3.5 sm:p-5 flex flex-col justify-between gap-3">' +
                        '<div class="flex items-center justify-between gap-2.5">' +
                            '<div class="flex items-center gap-2.5 min-w-0">' + avatar +
                                '<div class="min-w-0">' +
                                    '<div class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full shrink-0 ' + dotCls + '"></span><span class="text-[13px] sm:text-sm font-extrabold truncate">' + A.esc(rn.full_name) + '</span></div>' +
                                    '<div class="text-[11px] text-[var(--text-secondary)] truncate">' + unitStr + ' &bull; ' + A.esc(rn.mobile_number) + '</div>' +
                                '</div>' +
                            '</div>' +
                            '<div class="text-right shrink-0">' +
                                '<div class="text-[13px] font-extrabold ' + (Number(rn.total_due) > 0 ? 'text-rose-500' : 'text-emerald-500') + '">' + (Number(rn.total_due) > 0 ? ('Due ' + A.fmtMoney(rn.total_due)) : A.fmtMoney(rn.agreed_rent || 0)) + '</div>' +
                                (Number(rn.advance_balance) > 0 ? '<div class="text-[10px] font-bold text-teal-400">Adv ' + A.fmtMoney(rn.advance_balance) + '</div>' : '<div class="text-[10px] text-[var(--text-secondary)]">' + A.esc(rn.status) + '</div>') +
                            '</div>' +
                        '</div>' +
                        '<div class="flex items-center justify-between gap-1.5 pt-2 border-t border-[var(--glass-border)]">' +
                            '<a href="' + <?= json_encode($profileBase) ?> + rn.id + '" onclick="return window.TmApp.goPage(\'tm_renter_profile\', this.getAttribute(\'href\'), event);" class="tm-btn-primary !py-1.5 !px-3 !text-[11px]">Profile &amp; Docs</a>' +
                            '<div class="flex gap-1">' +
                                '<a href="' + <?= json_encode($allocBase) ?> + rn.id + '" onclick="return window.TmApp.goPage(\'tm_allocations\', this.getAttribute(\'href\'), event);" class="tm-btn-secondary !py-1.5 !px-2.5 !text-[11px]" title="Allocate / Move Room"><i class="fas fa-key text-amber-500"></i></a>' +
                                '<button type="button" class="tm-rn-edit tm-btn-secondary !py-1.5 !px-2.5 !text-[11px]" data-id="' + rn.id + '"><i class="fas fa-pen"></i></button>' +
                                (rn.status === 'active' ? '<button type="button" class="tm-rn-out tm-btn-secondary !py-1.5 !px-2.5 !text-[11px] !text-rose-500" data-id="' + rn.id + '" title="Move Out"><i class="fas fa-right-from-bracket"></i></button>' : (rn.status === 'moved_out' ? '<button type="button" class="tm-rn-archive tm-btn-secondary !py-1.5 !px-2.5 !text-[11px] !text-rose-500" data-id="' + rn.id + '" title="Archive renter (preserve financial history)"><i class="fas fa-box-archive"></i></button>' : '')) +
                            '</div>' +
                        '</div>' +
                    '</div>';
                }).join('');

                grid.querySelectorAll('.tm-rn-edit').forEach(function (b) {
                    b.onclick = function () {
                        var rn = cache.find(function (x) { return Number(x.id) === Number(b.dataset.id); });
                        if (!rn) return;
                        A.qs('tm-rnt-modal-title').textContent = 'Edit Renter';
                        A.qs('tm-r-id').value = rn.id;
                        A.qs('tm-r-name').value = rn.full_name;
                        A.qs('tm-r-father').value = rn.father_name || '';
                        A.qs('tm-r-mother').value = rn.mother_name || '';
                        A.qs('tm-r-mobile').value = rn.mobile_number;
                        A.qs('tm-r-email').value = rn.email || '';
                        A.qs('tm-r-gender').value = rn.gender || '';
                        A.qs('tm-r-dob').value = rn.date_of_birth || '';
                        A.qs('tm-r-regdate').value = rn.registration_date || '';
                        A.qs('tm-r-emgname').value = rn.emergency_contact_name || '';
                        A.qs('tm-r-emgphone').value = rn.emergency_contact_phone || '';
                        A.qs('tm-r-addr').value = rn.permanent_address || '';
                        A.qs('tm-r-idtype').value = rn.id_doc_type || 'Aadhaar';
                        A.qs('tm-r-idnum').value = rn.id_doc_number || '';
                        A.qs('tm-r-notes').value = rn.notes || '';
                        resetPhotoState(rn.profile_photo ? (A.cfg.ajaxBase + 'download_document.php?inline=1&thumb=1&size=128&rel=' + encodeURIComponent(rn.profile_photo)) : '');
                        A.qs('tm-r-alloc-box').classList.add('hidden');
                        A.openModal('tm-rnt-modal');
                    };
                });

                grid.querySelectorAll('.tm-rn-out').forEach(function (b) {
                    b.onclick = function () {
                        A.get('renter_api.php',{action:'moveout_summary',renter_id:b.dataset.id}).then(function(res){
                            if(!res||!res.ok){A.toast((res&&res.error)||'Unable to load financial summary',true);return;}
                            var f=function(v){return '₹'+Number(v||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});};
                            A.qs('tm-rnt-moveout-id').value=b.dataset.id;A.qs('tm-rnt-moveout-target').value='moved_out';A.qs('tm-rnt-moveout-name').textContent=res.renter.name;
                            A.qs('tm-mo-dues').textContent=f(res.outstanding_dues);A.qs('tm-mo-advance').textContent=f(res.advance_balance);A.qs('tm-mo-deposit').textContent=f(res.security_deposit);A.qs('tm-mo-adjustments').textContent=f(res.other_adjustments);A.qs('tm-mo-payments').textContent=f(res.payments_received);
                            A.qs('tm-mo-final').textContent=Number(res.final_payable)>0?('Payable '+f(res.final_payable)):('Refund '+f(res.potential_refund));A.qs('tm-mo-note').textContent=res.note||'';
                            A.qs('tm-mo-slide').value=0;A.qs('tm-mo-slide-label').textContent='Slide to confirm';A.qs('tm-mo-confirm').textContent='Confirm move-out';A.qs('tm-mo-confirm').disabled=true;A.openModal('tm-rnt-moveout-modal');
                        });
                    };
                });
                grid.querySelectorAll('.tm-rn-archive').forEach(function(b){b.onclick=function(){A.get('renter_api.php',{action:'moveout_summary',renter_id:b.dataset.id}).then(function(sum){if(!sum||!sum.ok){A.toast((sum&&sum.error)||'Unable to load financial summary',true);return;}var f=function(v){return '₹'+Number(v||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});};A.qs('tm-rnt-moveout-id').value=b.dataset.id;A.qs('tm-rnt-moveout-target').value='archived';A.qs('tm-rnt-moveout-name').textContent='Archive · '+sum.renter.name;A.qs('tm-mo-dues').textContent=f(sum.outstanding_dues);A.qs('tm-mo-advance').textContent=f(sum.advance_balance);A.qs('tm-mo-deposit').textContent=f(sum.security_deposit);A.qs('tm-mo-adjustments').textContent=f(sum.other_adjustments);A.qs('tm-mo-payments').textContent=f(sum.payments_received);A.qs('tm-mo-final').textContent=Number(sum.final_payable)>0?('Payable '+f(sum.final_payable)):('Refund '+f(sum.potential_refund));A.qs('tm-mo-note').textContent='Archiving is a soft status change. All invoices, payments and receipts remain preserved.';A.qs('tm-mo-slide').value=0;A.qs('tm-mo-slide-label').textContent='Slide to confirm archive';A.qs('tm-mo-confirm').textContent='Confirm archive';A.qs('tm-mo-confirm').disabled=true;A.openModal('tm-rnt-moveout-modal');});};});
            });
        }

        var selectedPhotoFile = null, camStream = null;
        function stopCamera() {
            if (camStream) {
                camStream.getTracks().forEach(function (t) { try { t.stop(); } catch (e) {} });
                camStream = null;
            }
            if (A.qs('tm-r-cam-box')) A.qs('tm-r-cam-box').classList.add('hidden');
        }
        window.tmStopRntCam = stopCamera;
        function setPhotoPreviewUrl(url, isNew) {
            var img = A.qs('tm-r-photo-preview');
            var emp = A.qs('tm-r-photo-empty');
            var clr = A.qs('tm-r-photo-clear-btn');
            if (url) {
                img.src = url;
                img.classList.remove('hidden');
                emp.classList.add('hidden');
            } else {
                img.src = '';
                img.classList.add('hidden');
                emp.classList.remove('hidden');
            }
            if (clr) clr.classList.toggle('hidden', !isNew);
        }
        function resetPhotoState(existingUrl) {
            selectedPhotoFile = null;
            A.qs('tm-r-photo').value = '';
            A.qs('tm-r-photo-cam').value = '';
            stopCamera();
            setPhotoPreviewUrl(existingUrl || '', false);
        }
        function handlePickedFile(file) {
            if (!file) return;
            selectedPhotoFile = file;
            var rdr = new FileReader();
            rdr.onload = function (ev) { setPhotoPreviewUrl(ev.target.result, true); };
            rdr.readAsDataURL(file);
        }

        A.qs('tm-r-photo-pick-btn').onclick = function () { stopCamera(); A.qs('tm-r-photo').click(); };
        A.qs('tm-r-photo').onchange = function () { if (this.files[0]) handlePickedFile(this.files[0]); };
        A.qs('tm-r-photo-cam').onchange = function () { if (this.files[0]) handlePickedFile(this.files[0]); };
        A.qs('tm-r-photo-clear-btn').onclick = function () { resetPhotoState(''); };
        A.qs('tm-r-cam-stop').onclick = stopCamera;
        A.qs('tm-r-cam-snap').onclick = function () {
            var vid = A.qs('tm-r-cam-video');
            if (!vid || !vid.videoWidth) return;
            var cv = document.createElement('canvas');
            cv.width = vid.videoWidth;
            cv.height = vid.videoHeight;
            cv.getContext('2d').drawImage(vid, 0, 0);
            cv.toBlob(function (blob) {
                if (!blob) return;
                var f = new File([blob], 'capture_' + Date.now() + '.jpg', { type: 'image/jpeg' });
                handlePickedFile(f);
                stopCamera();
            }, 'image/jpeg', 0.9);
        };
        A.qs('tm-r-photo-cam-btn').onclick = function () {
            var isCoarse = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
            if (isCoarse || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                A.qs('tm-r-photo-cam').click();
                return;
            }
            navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' } }).then(function (stream) {
                camStream = stream;
                var vid = A.qs('tm-r-cam-video');
                vid.srcObject = stream;
                A.qs('tm-r-cam-box').classList.remove('hidden');
            }).catch(function () {
                A.qs('tm-r-photo-cam').click();
            });
        };

        A.qs('tm-rnt-search').oninput = loadRenters;
        A.qs('tm-rnt-status').onchange = loadRenters;
        A.qs('tm-rnt-moveout-close').onclick=function(){A.closeModal('tm-rnt-moveout-modal');};
        A.qs('tm-mo-slide').oninput=function(){var ready=Number(this.value)>=100;A.qs('tm-mo-confirm').disabled=!ready;A.qs('tm-mo-slide-label').textContent=ready?'Ready to confirm':'Slide to confirm';};
        A.qs('tm-mo-confirm').onclick=function(){var username=prompt('Enter operator username for audit attribution (leave blank if not using transaction users):');if(username===null)return;var pin=username===''?'':prompt('Enter four-digit PIN if verification is enabled (otherwise leave blank):');if(pin===null)return;if(pin!==''&&!/^\d{4}$/.test(pin)){A.toast('Enter a valid four-digit PIN.',true);return;}var btn=this;btn.disabled=true;A.post('renter_api.php',{action:'mark_moved_out',renter_id:A.qs('tm-rnt-moveout-id').value,move_out_date:A.qs('tm-mo-date').value,target_status:A.qs('tm-rnt-moveout-target').value,transaction_pin:pin,transaction_username:username}).then(function(res){if(!res||!res.ok){A.toast((res&&res.error)||'Move-out failed',true);btn.disabled=false;return;}A.closeModal('tm-rnt-moveout-modal');A.toast(A.qs('tm-rnt-moveout-target').value==='archived'?'Renter archived; financial history retained.':'Move-out completed. Financial history retained.');A.qs('tm-mo-confirm').textContent='Confirm move-out';loadRenters();loadVacantRooms();}).catch(function(){btn.disabled=false;A.toast('Move-out request failed.',true);});};

        A.qs('tm-rnt-bulk-btn').onclick = function () {
            A.qs('tm-rnt-bulk-form').reset();
            A.qs('tm-rnt-bulk-result').classList.add('hidden');
            A.openModal('tm-rnt-bulk-modal');
        };
        function closeBulkRenterModal(){ A.closeModal('tm-rnt-bulk-modal'); }
        A.qs('tm-rnt-bulk-close').onclick = closeBulkRenterModal;
        A.qs('tm-rnt-bulk-cancel').onclick = closeBulkRenterModal;
        A.qs('tm-rnt-bulk-form').onsubmit = function(e){
            e.preventDefault();
            var file = A.qs('tm-rnt-bulk-file').files[0];
            if(!file){ A.toast('Choose a CSV file first.', true); return; }
            if(!/\.csv$/i.test(file.name)){ A.toast('Only CSV files are supported.', true); return; }
            var username=prompt('Enter operator username for audit attribution (leave blank if not using transaction users):');if(username===null)return;var pin=username===''?'':prompt('Enter four-digit PIN if verification is enabled (otherwise leave blank):');if(pin===null)return;if(pin!==''&&!/^\d{4}$/.test(pin)){A.toast('Enter a valid four-digit PIN.',true);return;}
            var fd = new FormData(); fd.append('action','bulk_import_renters'); fd.append('csv_file',file);fd.append('transaction_username',username);fd.append('transaction_pin',pin);
            var btn=A.qs('tm-rnt-bulk-submit'); btn.disabled=true; btn.innerHTML='<i class="fas fa-spinner fa-spin"></i> Importing…';
            A.post('renter_api.php',fd).then(function(r){
                if(!r || !r.ok){ A.toast((r&&r.error)||'Bulk import failed.',true); return; }
                var box=A.qs('tm-rnt-bulk-result'); box.classList.remove('hidden');
                var errs=(r.errors||[]).map(function(x){return '<li>'+A.esc(x)+'</li>';}).join('');
                box.innerHTML='<div class="font-black text-emerald-500 mb-1">'+A.esc(r.message||'Import complete')+'</div>'+(errs?'<ul class="list-disc pl-4 space-y-1 mt-2">'+errs+'</ul>':'<div>All rows passed validation.</div>');
                A.toast(r.message||'Import complete'); loadRenters();
                if(Number(r.imported)>0 && Number(r.skipped)===0) setTimeout(closeBulkRenterModal,900);
            }).catch(function(){A.toast('Upload failed. Please try again.',true);}).finally(function(){btn.disabled=false;btn.innerHTML='<i class="fas fa-cloud-arrow-up"></i>Validate & Import';});
        };

        A.qs('tm-rnt-new-btn').onclick = function () {
            A.qs('tm-rnt-modal-title').textContent = 'Register Renter';
            A.qs('tm-rnt-form').reset();
            A.qs('tm-r-id').value = '0';
            A.qs('tm-r-room').value = '';
            resetPhotoState('');
            A.qs('tm-r-alloc-box').classList.remove('hidden');
            loadVacantRooms(true);
            A.openModal('tm-rnt-modal');
        };

        A.qs('tm-rnt-form').onsubmit = function (e) {
            e.preventDefault();
            stopCamera();
            var fd = new FormData();
            fd.append('action', 'save_renter');
            fd.append('id', A.qs('tm-r-id').value);
            fd.append('full_name', A.qs('tm-r-name').value);
            fd.append('father_name', A.qs('tm-r-father').value);
            fd.append('mother_name', A.qs('tm-r-mother').value);
            fd.append('mobile_number', A.qs('tm-r-mobile').value);
            fd.append('email', A.qs('tm-r-email').value);
            fd.append('gender', A.qs('tm-r-gender').value);
            fd.append('date_of_birth', A.qs('tm-r-dob').value);
            fd.append('registration_date', A.qs('tm-r-regdate').value);
            fd.append('emergency_contact_name', A.qs('tm-r-emgname').value);
            fd.append('emergency_contact_phone', A.qs('tm-r-emgphone').value);
            fd.append('permanent_address', A.qs('tm-r-addr').value);
            fd.append('id_doc_type', A.qs('tm-r-idtype').value);
            fd.append('id_doc_number', A.qs('tm-r-idnum').value);
            fd.append('notes', A.qs('tm-r-notes').value);
            var upPhoto = selectedPhotoFile || A.qs('tm-r-photo').files[0] || A.qs('tm-r-photo-cam').files[0];
            if (upPhoto) fd.append('profile_photo', upPhoto);
            var docsIn = A.qs('tm-r-docs');
            if (docsIn.files) for (var i = 0; i < docsIn.files.length; i++) fd.append('documents[]', docsIn.files[i]);

            var allocRoom = A.qs('tm-r-room').value;
            var txUsername='',txPin='';
            if(Number(A.qs('tm-r-id').value)===0 && (allocRoom || Number(A.qs('tm-r-advance').value||0)>0)){txUsername=prompt('Enter operator username for audit attribution (leave blank if not using transaction users):');if(txUsername===null)return;txPin=txUsername===''?'':prompt('Enter four-digit PIN if verification is enabled (otherwise leave blank):');if(txPin===null)return;if(txPin!==''&&!/^\d{4}$/.test(txPin)){A.toast('Enter a valid four-digit PIN.',true);return;}fd.append('transaction_username',txUsername);fd.append('transaction_pin',txPin);}
            if (Number(A.qs('tm-r-id').value) === 0) fd.append('initial_advance', A.qs('tm-r-advance').value);
            if (Number(A.qs('tm-r-id').value) === 0 && allocRoom) {
                fd.append('allocate_room_id', allocRoom);
                fd.append('alloc_monthly_rent', A.qs('tm-r-rent').value);
                fd.append('security_deposit', A.qs('tm-r-dep').value);
                fd.append('move_in_date', A.qs('tm-r-mvin').value);
                fd.append('settlement_until_date', A.qs('tm-r-settle-until').value);
                fd.append('rent_due_day', A.qs('tm-r-dueday').value);
                fd.append('electricity_billing_method', A.qs('tm-r-elmethod').value);
                fd.append('initial_meter_reading', A.qs('tm-r-initmeter').value);
            }

            A.post('renter_api.php', fd).then(function (r) {
                if (!r || !r.ok) { A.toast((r && r.error) || 'Save failed', true); return; }
                A.closeModal('tm-rnt-modal');
                A.toast('Renter profile saved!');
                loadRenters();
                loadVacantRooms();
            });
        };

        loadVacantRooms();
        loadRenters();
        if (new URLSearchParams(window.location.search).get('new') === '1') {
            setTimeout(function () { A.qs('tm-rnt-new-btn').click(); }, 80);
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
</script>
<?php tm_page_footer($ctx); ?>
