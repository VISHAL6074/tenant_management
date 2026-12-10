<?php
require_once __DIR__ . '/includes/layout.php';
$ctx = tm_page_boot(__FILE__, 'Superadmin Module Data Management', true);
?>

<div class="space-y-4 sm:space-y-6 pb-12">
    <?php tm_render_nav('tm_data_management', $ctx); ?>

    <div class="p-3.5 sm:p-4 rounded-2xl bg-amber-500/10 border border-amber-500/30 text-xs flex flex-wrap items-center justify-between gap-2.5">
        <div class="flex items-center gap-2">
            <span class="w-2.5 h-2.5 rounded-full bg-amber-500 tm-pulse-ring shrink-0"></span>
            <div>
                <strong class="text-amber-500 uppercase tracking-wider">Superadmin Data Management</strong>
                <p class="hidden sm:block text-[var(--text-secondary)] mt-0.5">Export verifiable ZIP archives or run isolated <code class="font-mono">tenants_*</code> cleanups safely.</p>
            </div>
        </div>
        <span class="tm-badge bg-emerald-500/15 text-emerald-500">Audit Active</span>
    </div>

    <!-- Live Module Impact Summary -->
    <div id="tm-dm-impact" class="grid grid-cols-2 sm:grid-cols-5 gap-2.5 sm:gap-3.5"></div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-6 items-start">
        <!-- A. Individual Subscriber Module Data Cleanup -->
        <div class="tm-card p-4 sm:p-6 space-y-4">
            <h2 class="text-base font-black text-[var(--text-primary)]"><i class="fas fa-user-slash text-amber-500 mr-1.5"></i>A. Individual Subscriber Data Deletion</h2>
            <p class="text-xs text-[var(--text-secondary)]">Clears only the chosen subscriber's <code class="font-mono">tenants_*</code> records and private uploads. Their login account &amp; organization remain intact.</p>

            <div>
                <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Select Tenant Subscriber *</label>
                <select id="tm-dm-sub-sel" class="tm-input"></select>
            </div>
            <div id="tm-dm-sub-preview" class="p-3 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)] text-xs text-[var(--text-secondary)]">Select a subscriber to preview impact.</div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                <button type="button" id="tm-dm-sub-expdel" class="tm-btn-primary !py-2.5">
                    <i class="fas fa-file-zipper"></i><span>1. Export ZIP &amp; Delete Data</span>
                </button>
                <button type="button" id="tm-dm-sub-delonly-btn" class="tm-btn-secondary !border-rose-500/40 !text-rose-500 !py-2.5">
                    <i class="fas fa-trash"></i><span>2. Delete Without Export</span>
                </button>
            </div>

            <!-- Strong confirmation box for Delete Without Export -->
            <div id="tm-dm-sub-danger" class="hidden p-4 rounded-xl bg-rose-500/10 border border-rose-500/35 space-y-3 text-xs">
                <div class="font-black text-rose-500">PERMANENT DELETION WITHOUT BACKUP</div>
                <p>Target Subscriber: <strong id="tm-dm-sub-target-lbl"></strong></p>
                <input id="tm-dm-sub-phrase" type="text" class="tm-input" placeholder="Type exact phrase: DELETE SUBSCRIBER DATA">
                <div class="flex justify-end gap-2">
                    <button type="button" onclick="window.TmApp.qs('tm-dm-sub-danger').classList.add('hidden')" class="tm-btn-secondary">Cancel</button>
                    <button type="button" id="tm-dm-sub-confirm-del" class="px-4 py-2 rounded-xl bg-rose-600 text-white font-bold">Confirm Permanent Delete</button>
                </div>
            </div>
        </div>

        <!-- B & C. Entire Module Data Deletion & Database Table Cleanup -->
        <div class="tm-card p-4 sm:p-6 space-y-4 border-rose-500/25">
            <h2 class="text-base font-black text-rose-500"><i class="fas fa-radiation mr-1.5"></i>B. Clear Entire Tenant Management Module</h2>
            <p class="text-xs text-[var(--text-secondary)]">Remove records, uploaded files, and optionally drop all <code class="font-mono">tenants_*</code> tables cleanly with dependency safety.</p>

            <div class="p-3.5 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)] space-y-2 text-xs font-bold">
                <label class="flex items-center justify-between cursor-pointer">
                    <span>Clear all <code class="font-mono">tenants_*</code> database rows</span>
                    <input type="checkbox" checked disabled class="accent-rose-500 w-4 h-4">
                </label>
                <label class="flex items-center justify-between cursor-pointer">
                    <span>Delete all uploaded module files &amp; documents (<code class="font-mono">uploads/</code>)</span>
                    <input id="tm-dm-del-uploads" type="checkbox" checked class="accent-rose-500 w-4 h-4">
                </label>
                <label class="flex items-center justify-between cursor-pointer">
                    <span>Drop all <code class="font-mono">tenants_*</code> database tables (DB Uninstaller)</span>
                    <input id="tm-dm-drop-tables" type="checkbox" class="accent-rose-500 w-4 h-4">
                </label>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Required Confirmation Phrase *</label>
                <input id="tm-dm-all-phrase" type="text" class="tm-input font-mono" placeholder="Type exact phrase: CLEAR TENANT MODULE">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <button type="button" id="tm-dm-all-expdel" class="tm-btn-primary !py-2.5">
                    <i class="fas fa-file-zipper"></i><span>1. Export Entire Module &amp; Delete</span>
                </button>
                <button type="button" id="tm-dm-all-delonly" class="px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-extrabold">
                    <i class="fas fa-trash-can mr-1"></i><span>2. Delete Without Export</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Protected External Audit Log -->
    <div class="tm-card p-5 space-y-3">
        <h3 class="text-sm font-black"><i class="fas fa-lock text-emerald-500 mr-1.5"></i>Protected Superadmin Purge Audit Trail (External to Deleted Tables)</h3>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-[var(--glass-border)] text-[10px] uppercase text-[var(--text-secondary)]">
                    <tr><th class="py-2 pr-3">Timestamp (UTC)</th><th class="py-2 pr-3">Actor</th><th class="py-2 pr-3">Action</th><th class="py-2">Details</th></tr>
                </thead>
                <tbody id="tm-dm-logs" class="divide-y divide-[var(--glass-border)]"></tbody>
            </table>
        </div>
    </div>
</div>

<script>
(function () {
    function boot() {
        var A = window.TmApp;
        if (!A) return;
        A.init({ ajaxBase: <?= json_encode($ctx['ajax_base']) ?>, csrf: <?= json_encode($ctx['csrf']) ?> });

        var subs = [];
        function loadOverview() {
            Promise.all([
                A.get('superadmin_api.php', { action: 'list_subscribers' }),
                A.get('superadmin_api.php', { action: 'list_audit_logs' })
            ]).then(function (res) {
                var d = res[0] || {};
                subs = d.subscribers || [];
                var ms = d.module_stats || {};

                A.qs('tm-dm-impact').innerHTML = [
                    ['Subscribers', ms.subscribers || 0],
                    ['Properties', ms.properties || 0],
                    ['Rooms', ms.rooms || 0],
                    ['Renters', ms.renters || 0],
                    ['Payment Records', ms.payments || 0]
                ].map(function (c) {
                    return '<div class="tm-kpi"><div class="text-[10px] font-bold uppercase text-[var(--text-secondary)]">' + c[0] + '</div><div class="text-xl font-black mt-1">' + c[1] + '</div></div>';
                }).join('');

                A.qs('tm-dm-sub-sel').innerHTML = subs.map(function (s) {
                    return '<option value="' + s.id + '">' + A.esc(s.name + ' (ID #' + s.id + ')') + '</option>';
                }).join('') || '<option value="">No Tenant subscribers found</option>';
                updateSubPreview();

                var logs = (res[1] && res[1].logs) || [];
                A.qs('tm-dm-logs').innerHTML = logs.map(function (l) {
                    return '<tr>' +
                        '<td class="py-2 pr-3 font-mono text-[11px]">' + A.esc((l.timestamp || '').slice(0, 19)) + '</td>' +
                        '<td class="py-2 pr-3">' + A.esc(l.actor_email || l.actor_user_id) + '</td>' +
                        '<td class="py-2 pr-3 font-mono font-bold text-amber-500">' + A.esc(l.action_type) + '</td>' +
                        '<td class="py-2 font-mono text-[11px] max-w-lg truncate">' + A.esc(JSON.stringify(l.details || {})) + '</td>' +
                    '</tr>';
                }).join('') || '<tr><td colspan="4" class="py-4 text-center text-[var(--text-secondary)]">No destructive operations logged yet.</td></tr>';
            });
        }

        function updateSubPreview() {
            var sid = Number(A.qs('tm-dm-sub-sel').value || 0);
            var s = subs.find(function (x) { return Number(x.id) === sid; });
            if (!s) {
                A.qs('tm-dm-sub-preview').textContent = 'No subscriber selected.';
                return;
            }
            var st = s.stats || {};
            A.qs('tm-dm-sub-preview').innerHTML = '<strong>' + A.esc(s.name) + '</strong>: ' +
                (st.properties_cnt || 0) + ' Properties, ' + (st.rooms_cnt || 0) + ' Rooms, ' +
                (st.renters_cnt || 0) + ' Active Renters, Received: ' + A.fmtMoney(st.total_received);
            A.qs('tm-dm-sub-target-lbl').textContent = s.name + ' (#' + s.id + ')';
        }

        A.qs('tm-dm-sub-sel').onchange = updateSubPreview;

        A.qs('tm-dm-sub-expdel').onclick = function () {
            var sid = A.qs('tm-dm-sub-sel').value;
            if (!sid) { A.toast('Select a subscriber', true); return; }
            if (!confirm('Generate verified ZIP archive and permanently delete module data for this subscriber?')) return;
            A.toast('Packaging subscriber ZIP backup...');
            A.post('superadmin_api.php', { action: 'delete_subscriber_module_data', id: sid, mode: 'export_and_delete' }).then(function (r) {
                if (!r || !r.ok) { A.toast((r && r.error) || 'Failed', true); return; }
                A.toast('ZIP verified & module data deleted!');
                if (r.backup_file) window.location.href = A.cfg.ajaxBase + 'download_backup.php?file=' + encodeURIComponent(r.backup_file);
                loadOverview();
            });
        };

        A.qs('tm-dm-sub-delonly-btn').onclick = function () { A.qs('tm-dm-sub-danger').classList.remove('hidden'); };
        A.qs('tm-dm-sub-confirm-del').onclick = function () {
            var sid = A.qs('tm-dm-sub-sel').value;
            A.post('superadmin_api.php', {
                action: 'delete_subscriber_module_data',
                id: sid,
                mode: 'delete_only',
                confirm_phrase: A.qs('tm-dm-sub-phrase').value
            }).then(function (r) {
                if (!r || !r.ok) { A.toast((r && r.error) || 'Confirmation mismatch', true); return; }
                A.qs('tm-dm-sub-danger').classList.add('hidden');
                A.toast('Subscriber module data deleted.');
                loadOverview();
            });
        };

        function runFullClear(mode) {
            var phrase = A.qs('tm-dm-all-phrase').value.trim();
            if (phrase !== 'CLEAR TENANT MODULE') {
                A.toast('Type exact phrase: CLEAR TENANT MODULE', true);
                return;
            }
            if (!confirm('CRITICAL: Clear ENTIRE Tenant Management module (' + mode.replace(/_/g, ' ') + ')?')) return;
            A.post('superadmin_api.php', {
                action: 'clear_entire_module',
                mode: mode,
                confirm_phrase: phrase,
                delete_uploads: A.qs('tm-dm-del-uploads').checked ? 1 : 0,
                drop_tables: A.qs('tm-dm-drop-tables').checked ? 1 : 0
            }).then(function (r) {
                if (!r || !r.ok) { A.toast((r && r.error) || 'Clear failed', true); return; }
                A.toast('Tenant Management module cleared!' + (r.backup_file ? ' Backup: ' + r.backup_file : ''));
                if (r.backup_file) window.location.href = A.cfg.ajaxBase + 'download_backup.php?file=' + encodeURIComponent(r.backup_file);
                loadOverview();
            });
        }

        A.qs('tm-dm-all-expdel').onclick = function () { runFullClear('export_and_delete'); };
        A.qs('tm-dm-all-delonly').onclick = function () { runFullClear('delete_only'); };

        loadOverview();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
</script>
<?php tm_page_footer($ctx); ?>
