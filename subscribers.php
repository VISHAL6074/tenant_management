<?php
require_once __DIR__ . '/includes/layout.php';
$ctx = tm_page_boot(__FILE__, 'Tenant Subscribers Manager', true);
?>

<div class="space-y-4 sm:space-y-6 pb-12">
    <?php tm_render_nav('tm_subscribers', $ctx); ?>

    <div class="tm-card p-3 sm:p-4 flex items-center justify-between gap-2">
        <div class="flex items-center gap-2 min-w-0">
            <span class="tm-live-bars !h-3.5 shrink-0"><span class="bg-emerald-500"></span><span class="bg-indigo-500"></span><span class="bg-teal-500"></span></span>
            <div class="min-w-0">
                <h2 class="text-sm sm:text-base font-extrabold truncate text-[var(--text-primary)]">Tenant Subscribers</h2>
                <p class="hidden sm:block text-xs text-[var(--text-secondary)]">Unified platform login, portfolio financials, credentials &amp; exports</p>
            </div>
        </div>
        <button type="button" id="tm-sub-new-btn" class="tm-btn-primary !py-2 !px-3.5 text-xs shrink-0 tm-progress-shimmer">
            <i class="fas fa-plus"></i><span>New Tenant</span>
        </button>
    </div>

    <div id="tm-sub-grid" class="grid grid-cols-1 lg:grid-cols-2 gap-3 sm:gap-5">
        <div class="tm-card p-8 text-center text-xs text-[var(--text-secondary)] col-span-full">Loading tenant subscribers...</div>
    </div>
</div>

<!-- Create / Edit Subscriber Modal -->
<div id="tm-sub-modal" class="tm-modal-backdrop hidden">
    <div class="tm-modal-panel max-w-lg p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-[var(--glass-border)] pb-3">
            <h3 id="tm-sub-modal-title" class="text-base font-black text-[var(--text-primary)]">New Tenant Subscriber</h3>
            <button type="button" onclick="window.TmApp.closeModal('tm-sub-modal')" class="text-[var(--text-secondary)] hover:text-rose-500 text-lg">&times;</button>
        </div>
        <form id="tm-sub-form" class="space-y-3">
            <input type="hidden" id="tm-sub-id" value="0">
            <div>
                <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Organization / Business Name *</label>
                <input id="tm-sub-name" type="text" class="tm-input" required placeholder="e.g. Horizon Residency">
            </div>
            <div>
                <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Description</label>
                <textarea id="tm-sub-desc" rows="2" class="tm-input" placeholder="Properties managed &amp; notes"></textarea>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Admin Email (Login) *</label>
                    <input id="tm-sub-email" type="email" class="tm-input" required>
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Phone</label>
                    <input id="tm-sub-phone" type="text" class="tm-input">
                </div>
            </div>
            <div id="tm-sub-pass-wrap" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Admin Password *</label>
                    <input id="tm-sub-pass" type="password" minlength="6" class="tm-input" placeholder="Min 6 chars">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Validity Date (Blank = Perpetual)</label>
                    <input id="tm-sub-val" type="date" class="tm-input">
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-[var(--glass-border)]">
                <button type="button" onclick="window.TmApp.closeModal('tm-sub-modal')" class="tm-btn-secondary">Cancel</button>
                <button type="submit" class="tm-btn-primary">Save Subscriber</button>
            </div>
        </form>
    </div>
</div>

<!-- Reset Credentials Modal -->
<div id="tm-sub-reset-modal" class="tm-modal-backdrop hidden">
    <div class="tm-modal-panel max-w-md p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-[var(--glass-border)] pb-3">
            <h3 class="text-base font-black text-[var(--text-primary)]">Reset Admin Credentials</h3>
            <button type="button" onclick="window.TmApp.closeModal('tm-sub-reset-modal')" class="text-[var(--text-secondary)] hover:text-rose-500 text-lg">&times;</button>
        </div>
        <form id="tm-sub-reset-form" class="space-y-3">
            <input type="hidden" id="tm-reset-sub-id" value="0">
            <p class="text-xs text-[var(--text-secondary)]">Target: <strong id="tm-reset-sub-name" class="text-[var(--text-primary)]"></strong></p>
            <div>
                <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">New Password (Min 6 characters) *</label>
                <input id="tm-reset-pass" type="password" minlength="6" class="tm-input" required>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="window.TmApp.closeModal('tm-sub-reset-modal')" class="tm-btn-secondary">Cancel</button>
                <button type="submit" class="tm-btn-primary">Update Password</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    function boot() {
        var A = window.TmApp;
        if (!A) return;
        A.init({ ajaxBase: <?= json_encode($ctx['ajax_base']) ?>, csrf: <?= json_encode($ctx['csrf']) ?> });

        var subCache = [];
        function loadSubscribers() {
            A.get('superadmin_api.php', { action: 'list_subscribers' }).then(function (res) {
                var grid = A.qs('tm-sub-grid');
                if (!res || !res.ok) {
                    grid.innerHTML = '<div class="tm-card p-6 text-rose-500 text-xs col-span-full">' + A.esc((res && res.error) || 'Failed to load subscribers') + '</div>';
                    return;
                }
                subCache = res.subscribers || [];
                if (!subCache.length) {
                    grid.innerHTML = '<div class="tm-card p-10 text-center text-xs text-[var(--text-secondary)] col-span-full">No <strong>Tenants</strong> subscribers registered yet. Click <strong>New Tenant Subscriber</strong> to create one.</div>';
                    return;
                }

                grid.innerHTML = subCache.map(function (s) {
                    var st = s.stats || {};
                    var stateCls = s.subscriber_status === 'active'
                        ? 'bg-emerald-500/15 text-emerald-500 border-emerald-500/30'
                        : 'bg-rose-500/15 text-rose-500 border-rose-500/30';
                    var nextState = s.subscriber_status === 'active' ? 'suspended' : 'active';

                    return '<div class="tm-card tm-card-hover p-5 space-y-4">' +
                        '<div class="flex items-start justify-between gap-3">' +
                            '<div>' +
                                '<div class="flex items-center gap-2">' +
                                    '<h3 class="text-base font-black text-[var(--text-primary)]">' + A.esc(s.name) + '</h3>' +
                                    '<span class="tm-badge border ' + stateCls + '">' + A.esc(s.subscriber_status) + '</span>' +
                                '</div>' +
                                '<div class="text-xs font-mono text-[var(--text-secondary)] mt-0.5">' + A.esc(s.admin_email || 'No admin email') + (s.admin_phone ? ' &bull; ' + A.esc(s.admin_phone) : '') + '</div>' +
                                '<div class="text-[11px] text-[var(--text-secondary)] mt-1">' + A.esc(s.description || 'Tenant property portfolio subscriber') + '</div>' +
                            '</div>' +
                            '<span class="text-[11px] font-bold text-[var(--text-secondary)]">ID #' + s.id + '</span>' +
                        '</div>' +

                        '<div class="grid grid-cols-3 sm:grid-cols-6 gap-2 text-center">' +
                            '<div class="p-2 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)]"><div class="text-sm font-black">' + (st.properties_cnt || 0) + '</div><div class="text-[9px] uppercase text-[var(--text-secondary)] font-bold">Props</div></div>' +
                            '<div class="p-2 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)]"><div class="text-sm font-black">' + (st.floors_cnt || 0) + '</div><div class="text-[9px] uppercase text-[var(--text-secondary)] font-bold">Floors</div></div>' +
                            '<div class="p-2 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)]"><div class="text-sm font-black">' + (st.rooms_cnt || 0) + '</div><div class="text-[9px] uppercase text-[var(--text-secondary)] font-bold">Rooms</div></div>' +
                            '<div class="p-2 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)]"><div class="text-sm font-black text-indigo-400">' + (st.renters_cnt || 0) + '</div><div class="text-[9px] uppercase text-[var(--text-secondary)] font-bold">Renters</div></div>' +
                            '<div class="p-2 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)]"><div class="text-xs font-black text-emerald-500">' + A.fmtMoney(st.total_received) + '</div><div class="text-[9px] uppercase text-[var(--text-secondary)] font-bold">Received</div></div>' +
                            '<div class="p-2 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)]"><div class="text-xs font-black text-rose-500">' + A.fmtMoney(st.outstanding_rent) + '</div><div class="text-[9px] uppercase text-[var(--text-secondary)] font-bold">Due</div></div>' +
                        '</div>' +

                        '<div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-[var(--glass-border)]">' +
                            '<div class="flex flex-wrap gap-1.5">' +
                                '<button type="button" class="tm-sub-switch tm-btn-secondary !py-1.5 !px-2.5 !text-[11px]" data-id="' + s.id + '"><i class="fas fa-arrow-right-to-bracket text-emerald-500"></i>Inspect Portal</button>' +
                                '<button type="button" class="tm-sub-edit tm-btn-secondary !py-1.5 !px-2.5 !text-[11px]" data-id="' + s.id + '"><i class="fas fa-pen"></i>Edit</button>' +
                                '<button type="button" class="tm-sub-pass tm-btn-secondary !py-1.5 !px-2.5 !text-[11px]" data-id="' + s.id + '"><i class="fas fa-key text-amber-500"></i>Reset Login</button>' +
                            '</div>' +
                            '<div class="flex flex-wrap gap-1.5">' +
                                '<button type="button" class="tm-sub-toggle tm-btn-secondary !py-1.5 !px-2.5 !text-[11px]" data-id="' + s.id + '" data-next="' + nextState + '">' + (s.subscriber_status === 'active' ? 'Deactivate' : 'Activate') + '</button>' +
                                '<button type="button" class="tm-sub-export tm-btn-secondary !py-1.5 !px-2.5 !text-[11px]" data-id="' + s.id + '"><i class="fas fa-file-zipper text-sky-400"></i>ZIP Backup</button>' +
                                '<button type="button" class="tm-sub-purge tm-btn-secondary !py-1.5 !px-2.5 !text-[11px] !text-amber-500" data-id="' + s.id + '" title="Delete module data only"><i class="fas fa-eraser"></i>Clear Data</button>' +
                                '<button type="button" class="tm-sub-del tm-btn-secondary !py-1.5 !px-2.5 !text-[11px] !text-rose-500" data-id="' + s.id + '" title="Delete account + backup"><i class="fas fa-trash"></i></button>' +
                            '</div>' +
                        '</div>' +
                    '</div>';
                }).join('');

                grid.querySelectorAll('.tm-sub-switch').forEach(function (b) { b.onclick = function () { A.switchSubscriber(b.dataset.id); }; });
                grid.querySelectorAll('.tm-sub-edit').forEach(function (b) {
                    b.onclick = function () {
                        var s = subCache.find(function (x) { return Number(x.id) === Number(b.dataset.id); });
                        if (!s) return;
                        A.qs('tm-sub-modal-title').textContent = 'Edit Tenant Subscriber';
                        A.qs('tm-sub-id').value = s.id;
                        A.qs('tm-sub-name').value = s.name;
                        A.qs('tm-sub-desc').value = s.description || '';
                        A.qs('tm-sub-email').value = s.admin_email || '';
                        A.qs('tm-sub-phone').value = s.admin_phone || '';
                        A.qs('tm-sub-val').value = s.validity_date || '';
                        A.qs('tm-sub-pass').required = false;
                        A.openModal('tm-sub-modal');
                    };
                });
                grid.querySelectorAll('.tm-sub-pass').forEach(function (b) {
                    b.onclick = function () {
                        var s = subCache.find(function (x) { return Number(x.id) === Number(b.dataset.id); });
                        A.qs('tm-reset-sub-id').value = s.id;
                        A.qs('tm-reset-sub-name').textContent = s.name + ' (' + (s.admin_email || '') + ')';
                        A.qs('tm-reset-pass').value = '';
                        A.openModal('tm-sub-reset-modal');
                    };
                });
                grid.querySelectorAll('.tm-sub-toggle').forEach(function (b) {
                    b.onclick = function () {
                        A.post('superadmin_api.php', { action: 'toggle_subscriber_status', id: b.dataset.id, subscriber_status: b.dataset.next }).then(function (r) {
                            if (!r || !r.ok) { A.toast((r && r.error) || 'Failed', true); return; }
                            A.toast('Subscriber status updated.');
                            loadSubscribers();
                        });
                    };
                });
                grid.querySelectorAll('.tm-sub-export').forEach(function (b) {
                    b.onclick = function () {
                        A.toast('Generating verifiable ZIP backup...');
                        A.post('superadmin_api.php', { action: 'export_subscriber_zip', id: b.dataset.id }).then(function (r) {
                            if (!r || !r.ok) { A.toast((r && r.error) || 'Export failed', true); return; }
                            A.toast('Backup ZIP ready: ' + r.filename);
                            window.location.href = A.cfg.ajaxBase + 'download_backup.php?file=' + encodeURIComponent(r.filename);
                        });
                    };
                });
                grid.querySelectorAll('.tm-sub-purge').forEach(function (b) {
                    b.onclick = function () {
                        if (!confirm('Export verified ZIP backup and permanently delete all Tenant Management data for subscriber #' + b.dataset.id + '? (Login account stays intact)')) return;
                        A.post('superadmin_api.php', { action: 'delete_subscriber_module_data', id: b.dataset.id, mode: 'export_and_delete' }).then(function (r) {
                            if (!r || !r.ok) { A.toast((r && r.error) || 'Operation failed', true); return; }
                            A.toast('Backup saved (' + r.backup_file + ') & module data cleared.');
                            if (r.backup_file) window.location.href = A.cfg.ajaxBase + 'download_backup.php?file=' + encodeURIComponent(r.backup_file);
                            loadSubscribers();
                        });
                    };
                });
                grid.querySelectorAll('.tm-sub-del').forEach(function (b) {
                    b.onclick = function () {
                        if (!confirm('Permanently delete subscriber #' + b.dataset.id + ' including org, user credentials & all module data? (A ZIP backup will be generated first.)')) return;
                        A.post('superadmin_api.php', { action: 'delete_subscriber_account', id: b.dataset.id }).then(function (r) {
                            if (!r || !r.ok) { A.toast((r && r.error) || 'Delete failed', true); return; }
                            A.toast('Subscriber removed. Backup: ' + r.backup_file);
                            loadSubscribers();
                        });
                    };
                });
            });
        }

        A.qs('tm-sub-new-btn').onclick = function () {
            A.qs('tm-sub-modal-title').textContent = 'New Tenant Subscriber';
            A.qs('tm-sub-form').reset();
            A.qs('tm-sub-id').value = '0';
            A.qs('tm-sub-pass').required = true;
            A.openModal('tm-sub-modal');
        };

        A.qs('tm-sub-form').onsubmit = function (e) {
            e.preventDefault();
            var id = Number(A.qs('tm-sub-id').value || 0);
            A.post('superadmin_api.php', {
                action: id > 0 ? 'update_subscriber' : 'create_subscriber',
                id: id,
                org_name: A.qs('tm-sub-name').value,
                description: A.qs('tm-sub-desc').value,
                admin_email: A.qs('tm-sub-email').value,
                admin_phone: A.qs('tm-sub-phone').value,
                admin_password: A.qs('tm-sub-pass').value,
                validity_date: A.qs('tm-sub-val').value
            }).then(function (r) {
                if (!r || !r.ok) { A.toast((r && r.error) || 'Save failed', true); return; }
                A.closeModal('tm-sub-modal');
                A.toast(id > 0 ? 'Subscriber updated!' : 'Tenant subscriber created!');
                loadSubscribers();
            });
        };

        A.qs('tm-sub-reset-form').onsubmit = function (e) {
            e.preventDefault();
            A.post('superadmin_api.php', {
                action: 'reset_credentials',
                id: A.qs('tm-reset-sub-id').value,
                new_password: A.qs('tm-reset-pass').value
            }).then(function (r) {
                if (!r || !r.ok) { A.toast((r && r.error) || 'Reset failed', true); return; }
                A.closeModal('tm-sub-reset-modal');
                A.toast('Subscriber password updated!');
            });
        };

        loadSubscribers();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
</script>
<?php tm_page_footer($ctx); ?>
