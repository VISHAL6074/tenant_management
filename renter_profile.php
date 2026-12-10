<?php
require_once __DIR__ . '/includes/layout.php';
$ctx = tm_page_boot(__FILE__, 'Renter Profile');
$renterId = (int)($_GET['renter_id'] ?? 0);
$settleBase = $ctx['web_base'] . 'admin/tenant_management/settlement.php?renter_id=';
$allocBase  = !empty($ctx['embedded']) ? '?page=tm_allocations&renter_id=' : 'allocations.php?renter_id=';
?>

<div class="space-y-4 sm:space-y-6 pb-12">
    <div class="hidden md:block"><?php tm_render_nav('tm_renters', $ctx); ?></div>
    <div class="md:hidden flex items-center justify-between gap-2">
        <a <?= tm_nav_href('tm_renters') ?> class="tm-btn-secondary !py-1.5 !px-3 !text-xs"><i class="fas fa-arrow-left text-emerald-500"></i><span data-tm-i18n="go_back">Go Back</span></a>
        <div class="inline-flex items-center rounded-xl border border-[var(--glass-border)] bg-[var(--sidebar-bg)] p-0.5 text-[10px] font-black shrink-0">
            <button type="button" data-tm-lang-btn="en" onclick="window.TmApp && window.TmApp.setLang('en')" class="px-2 py-1 rounded-lg">EN</button>
            <button type="button" data-tm-lang-btn="hi" onclick="window.TmApp && window.TmApp.setLang('hi')" class="px-2 py-1 rounded-lg">हिंदी</button>
        </div>
    </div>

    <div id="tm-rp-root" class="space-y-6">
        <div class="tm-card p-8 text-center text-xs text-[var(--text-secondary)]">Loading renter profile...</div>
    </div>
</div>

<!-- Upload / Replace Document Modal -->
<div id="tm-doc-modal" class="tm-modal-backdrop hidden">
    <div class="tm-modal-panel max-w-md p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-[var(--glass-border)] pb-3">
            <h3 class="text-base font-black">Upload Supporting Document</h3>
            <button type="button" onclick="window.TmApp.closeModal('tm-doc-modal')" class="text-[var(--text-secondary)] hover:text-rose-500 text-lg">&times;</button>
        </div>
        <form id="tm-doc-form" class="space-y-3" enctype="multipart/form-data">
            <input type="hidden" id="tm-d-replace-id" value="0">
            <div>
                <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Document Type</label>
                <input id="tm-d-type" type="text" class="tm-input" value="ID Proof" required>
            </div>
            <div>
                <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Title *</label>
                <input id="tm-d-title" type="text" class="tm-input" required placeholder="e.g. Aadhaar Front/Back PDF">
            </div>
            <div>
                <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">File (PDF, JPG, PNG, WEBP) *</label>
                <input id="tm-d-file" type="file" accept=".pdf,image/jpeg,image/png,image/webp" class="tm-input !py-1.5 text-xs" required>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="window.TmApp.closeModal('tm-doc-modal')" class="tm-btn-secondary">Cancel</button>
                <button type="submit" class="tm-btn-primary">Upload</button>
            </div>
        </form>
    </div>
</div>

<div id="tm-rp-moveout-modal" class="tm-modal-backdrop hidden"><div class="tm-modal-panel max-w-lg p-5 space-y-4">
 <div><div class="text-[10px] uppercase tracking-wider font-black text-rose-500">Move-out reconciliation</div><h3 id="tm-rp-mo-name" class="text-lg font-black">Tenant settlement</h3></div>
 <div class="grid grid-cols-2 gap-2 text-xs"><div class="tm-kpi"><div class="text-[10px]">Outstanding dues</div><strong id="tm-rp-mo-dues" class="text-rose-500">₹0.00</strong></div><div class="tm-kpi"><div class="text-[10px]">Payments received</div><strong id="tm-rp-mo-payments">₹0.00</strong></div><div class="tm-kpi"><div class="text-[10px]">Advance</div><strong id="tm-rp-mo-advance">₹0.00</strong></div><div class="tm-kpi"><div class="text-[10px]">Security deposit</div><strong id="tm-rp-mo-deposit">₹0.00</strong></div><div class="tm-kpi"><div class="text-[10px]">Other adjustments</div><strong id="tm-rp-mo-adjustments">₹0.00</strong></div><div class="tm-kpi"><div class="text-[10px]">Final payable / refund</div><strong id="tm-rp-mo-final">₹0.00</strong></div></div>
 <p id="tm-rp-mo-note" class="text-[10px] text-[var(--text-secondary)]">Advance and security deposit are shown as potential credits for reconciliation; they are not automatically deducted from invoice history or refunded.</p>
 <div><label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Move-out date</label><input id="tm-rp-mo-date" type="date" class="tm-input" value="<?= date('Y-m-d') ?>"></div>
 <div class="tm-card p-3 space-y-2"><label class="text-xs font-bold">Slide to confirm move-out</label><input id="tm-rp-mo-slide" type="range" min="0" max="100" value="0" class="w-full accent-rose-500"><div id="tm-rp-mo-slide-label" class="text-[10px] text-[var(--text-secondary)]">Slide to confirm</div></div>
 <div class="flex justify-end gap-2"><button type="button" id="tm-rp-mo-cancel" class="tm-btn-secondary">Cancel</button><button type="button" id="tm-rp-mo-confirm" class="tm-btn-primary !bg-rose-600" disabled>Confirm move-out</button></div>
</div></div>

<script>
(function () {
    function boot() {
        var A = window.TmApp;
        if (!A) return;
        A.init({ ajaxBase: <?= json_encode($ctx['ajax_base']) ?>, csrf: <?= json_encode($ctx['csrf']) ?>, subscriberId: <?= json_encode($ctx['subscriber_id']) ?> });

        var renterId = <?= json_encode($renterId) ?>;
        function loadProfile() {
            var root = A.qs('tm-rp-root');
            if (!renterId) {
                root.innerHTML = '<div class="tm-card p-8 text-center text-xs text-rose-500">Select a renter from the Renters directory first.</div>';
                return;
            }
            A.get('renter_api.php', { action: 'get_renter_profile', renter_id: renterId }).then(function (r) {
                if (!r || !r.ok) {
                    root.innerHTML = '<div class="tm-card p-8 text-center text-xs text-rose-500">' + A.esc((r && r.error) || 'Unable to load renter profile') + '</div>';
                    return;
                }
                var rn = r.renter, cur = r.current_allocation, el = r.last_electricity;
                var bh = r.payment_behavior || {early:0,on_time:0,late:0,unsettled:0,classified:0};
                var bhTotal = Number(bh.early||0) + Number(bh.on_time||0) + Number(bh.late||0);
                var bhEarly = bhTotal ? Number(bh.early||0) / bhTotal * 100 : 0;
                var bhOn = bhTotal ? Number(bh.on_time||0) / bhTotal * 100 : 0;
                var bhLate = bhTotal ? Number(bh.late||0) / bhTotal * 100 : 0;
                var bhGradient = bhTotal ? 'conic-gradient(#10b981 0 ' + bhEarly + '%, #0ea5e9 ' + bhEarly + '% ' + (bhEarly+bhOn) + '%, #f43f5e ' + (bhEarly+bhOn) + '% 100%)' : 'conic-gradient(#64748b 0 100%)';
                var photo = rn.profile_photo
                    ? '<img loading="lazy" decoding="async" src="' + A.cfg.ajaxBase + 'download_document.php?inline=1&thumb=1&size=128&rel=' + encodeURIComponent(rn.profile_photo) + '" class="w-20 h-20 rounded-2xl object-cover border-2 border-emerald-500/30">'
                    : '<div class="w-20 h-20 rounded-2xl bg-emerald-500/15 text-emerald-500 flex items-center justify-center text-3xl font-black">' + A.esc((rn.full_name || 'R').slice(0, 1).toUpperCase()) + '</div>';

                var docsHtml = (r.documents || []).map(function (d) {
                    var dlUrl = A.cfg.ajaxBase + 'download_document.php?doc_id=' + d.id;
                    return '<div class="flex items-center justify-between p-3 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)] text-xs">' +
                        '<div class="min-w-0">' +
                            '<div class="font-bold truncate">' + A.esc(d.title) + '</div>' +
                            '<div class="text-[10px] text-[var(--text-secondary)]">' + A.esc(d.document_type) + ' &bull; ' + Math.round((d.file_size || 0) / 1024) + ' KB</div>' +
                        '</div>' +
                        '<div class="flex gap-1.5 shrink-0">' +
                            '<a href="' + dlUrl + '&inline=1" target="_blank" class="tm-btn-secondary !py-1 !px-2 !text-[10px]">View</a>' +
                            '<a href="' + dlUrl + '" class="tm-btn-secondary !py-1 !px-2 !text-[10px]">Download</a>' +
                            '<button type="button" class="tm-doc-replace tm-btn-secondary !py-1 !px-2 !text-[10px]" data-id="' + d.id + '" data-type="' + A.esc(d.document_type) + '" data-title="' + A.esc(d.title) + '">Replace</button>' +
                        '</div>' +
                    '</div>';
                }).join('') || '<div class="text-xs text-[var(--text-secondary)]">No supporting documents uploaded yet.</div>';

                root.innerHTML =
                    '<div class="tm-card p-4 sm:p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">' +
                        '<div class="flex items-center gap-3 sm:gap-4 min-w-0">' + photo +
                            '<div class="min-w-0">' +
                                '<div class="flex flex-wrap items-center gap-2">' +
                                    '<h2 class="text-lg sm:text-xl font-black truncate">' + A.esc(rn.full_name) + '</h2>' + A.statusBadge(rn.status) +
                                '</div>' +
                                '<div class="text-xs text-[var(--text-secondary)] mt-1 break-all">' + A.esc(rn.mobile_number) + (rn.email ? ' &bull; ' + A.esc(rn.email) : '') + ' &bull; ID: ' + A.esc(rn.id_doc_type + ' ' + rn.id_doc_number) + '</div>' +
                                ((rn.father_name || rn.mother_name) ? '<div class="text-xs text-[var(--text-secondary)] mt-1">' + (rn.father_name ? 'Father: <strong>' + A.esc(rn.father_name) + '</strong>' : '') + (rn.father_name && rn.mother_name ? ' &bull; ' : '') + (rn.mother_name ? 'Mother: <strong>' + A.esc(rn.mother_name) + '</strong>' : '') + '</div>' : '') +
                                '<div class="text-xs text-[var(--text-secondary)] mt-1">Address: ' + A.esc(rn.permanent_address || '—') + ' | Emergency: ' + A.esc((rn.emergency_contact_name || '') + ' ' + (rn.emergency_contact_phone || '')) + '</div>' +
                            '</div>' +
                        '</div>' +
                        '<div class="flex flex-wrap gap-2 w-full md:w-auto">' +
                            (cur ? '<a href="' + <?= json_encode($settleBase) ?> + rn.id + '&allocation_id=' + cur.id + '" class="tm-btn-primary flex-1 md:flex-none justify-center tm-progress-shimmer"><i class="fas fa-cash-register"></i>Settle Rent</a>' : '') +
                            '<a href="' + <?= json_encode($allocBase) ?> + rn.id + '" onclick="return window.TmApp.goPage(\'tm_allocations\', this.getAttribute(\'href\'), event);" class="tm-btn-secondary flex-1 md:flex-none justify-center"><i class="fas fa-key"></i>' + (cur ? 'Change Room' : 'Allocate Room') + '</a>' +
                            (rn.status === 'active' ? '<button type="button" id="tm-rp-moveout" class="tm-btn-secondary !text-rose-500 w-full sm:w-auto justify-center">Mark Moved Out</button>' : '') +
                        '</div>' +
                    '</div>' +

                    '<div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">' +
                        '<div class="tm-kpi"><div class="text-[10px] font-bold uppercase text-[var(--text-secondary)]">Current Unit</div><div class="text-sm sm:text-base font-extrabold mt-1 truncate">' + (cur ? A.esc(cur.property_name + ' • ' + cur.room_number) : 'Unassigned') + '</div><div class="text-[11px] text-[var(--text-secondary)] truncate">' + (cur ? A.esc(cur.floor_name) : '') + '</div></div>' +
                        '<div class="tm-kpi"><div class="text-[10px] font-bold uppercase text-[var(--text-secondary)]">Monthly Rent</div><div class="text-sm sm:text-base font-extrabold text-emerald-500 mt-1">' + (cur ? A.fmtMoney(cur.monthly_rent) : '—') + '</div><div class="text-[11px] text-[var(--text-secondary)]">Deposit: ' + (cur ? A.fmtMoney(cur.security_deposit) : '—') + '</div></div>' +
                        '<div class="tm-kpi"><div class="text-[10px] font-bold uppercase text-[var(--text-secondary)]">Outstanding</div><div class="text-sm sm:text-base font-extrabold text-rose-500 mt-1">' + A.fmtMoney(r.outstanding_amount) + '</div><div class="text-[11px] text-teal-400 font-bold">Advance: ' + A.fmtMoney(rn.advance_balance) + '</div></div>' +
                        '<div class="tm-kpi"><div class="text-[10px] font-bold uppercase text-[var(--text-secondary)]">Meter Reading</div><div class="text-sm sm:text-base font-extrabold mt-1">' + (el ? el.current_reading + ' kWh' : (cur ? cur.initial_meter_reading + ' kWh' : '—')) + '</div><div class="text-[11px] text-[var(--text-secondary)]">' + (el ? el.reading_date : '') + '</div></div>' +
                    '</div>' +

                    (cur ? '<section class="tm-card p-4 sm:p-5 space-y-2"><div class="flex items-center justify-between gap-2"><h3 class="text-sm font-black">Paid-through settlement date</h3><span class="text-[10px] text-[var(--text-secondary)]">Future rent starts after this date</span></div><div class="flex flex-col sm:flex-row gap-2"><input id="tm-rp-settlement-date" type="date" class="tm-input" value="' + A.esc(cur.settlement_until_date || '') + '"><button type="button" id="tm-rp-save-settlement-date" class="tm-btn-secondary">Update date</button></div></section>' : '') +
                    '<section class="tm-card p-4 sm:p-5 space-y-3">' +
                        '<div class="flex items-center justify-between gap-2"><h3 class="text-sm font-black">Rent payment pattern</h3><span class="text-[10px] text-[var(--text-secondary)]">Based on fully settled invoices</span></div>' +
                        '<div class="flex flex-col sm:flex-row items-center gap-5">' +
                            '<div class="tm-payment-donut" style="background:' + bhGradient + '"><div><strong>' + bhTotal + '</strong><small>invoices</small></div></div>' +
                            '<div class="flex-1 w-full space-y-3">' +
                                '<div class="flex items-center justify-between text-xs"><span class="flex items-center gap-2"><i class="w-2.5 h-2.5 rounded-full bg-emerald-500"></i>Early</span><strong>' + Number(bh.early||0) + '</strong></div>' +
                                '<div class="h-2 rounded-full bg-[var(--bg-color)] overflow-hidden"><div class="h-full bg-emerald-500 rounded-full" style="width:' + bhEarly + '%"></div></div>' +
                                '<div class="flex items-center justify-between text-xs"><span class="flex items-center gap-2"><i class="w-2.5 h-2.5 rounded-full bg-sky-500"></i>On time</span><strong>' + Number(bh.on_time||0) + '</strong></div>' +
                                '<div class="h-2 rounded-full bg-[var(--bg-color)] overflow-hidden"><div class="h-full bg-sky-500 rounded-full" style="width:' + bhOn + '%"></div></div>' +
                                '<div class="flex items-center justify-between text-xs"><span class="flex items-center gap-2"><i class="w-2.5 h-2.5 rounded-full bg-rose-500"></i>Late</span><strong>' + Number(bh.late||0) + '</strong></div>' +
                                '<div class="h-2 rounded-full bg-[var(--bg-color)] overflow-hidden"><div class="h-full bg-rose-500 rounded-full" style="width:' + bhLate + '%"></div></div>' +
                                '<div class="text-[10px] text-[var(--text-secondary)]">' + Number(bh.unsettled||0) + ' invoices not fully settled; excluded from this pattern.</div>' +
                            '</div>' +
                        '</div>' +
                    '</section>' +

                    '<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">' +
                        '<div class="tm-card p-5 space-y-3">' +
                            '<div class="flex items-center justify-between"><h3 class="text-sm font-black">Private Documents</h3><button type="button" id="tm-rp-adddoc" class="tm-btn-secondary !py-1 !px-2.5 !text-[11px]"><i class="fas fa-upload"></i>Add</button></div>' +
                            '<div class="space-y-2">' + docsHtml + '</div>' +
                        '</div>' +
                        '<div class="tm-card p-5 lg:col-span-2 space-y-3">' +
                            '<h3 class="text-sm font-black">Rental &amp; Room Allocation History</h3>' +
                            '<div class="overflow-x-auto"><table class="w-full text-left text-xs"><thead class="border-b border-[var(--glass-border)] text-[10px] uppercase text-[var(--text-secondary)]"><tr><th class="py-2 pr-3">Property / Room</th><th class="py-2 pr-3">Move In</th><th class="py-2 pr-3">Move Out</th><th class="py-2 pr-3">Rent</th><th class="py-2">Status</th></tr></thead><tbody class="divide-y divide-[var(--glass-border)]">' +
                            ((r.rental_history || []).map(function (al) {
                                return '<tr><td class="py-2 pr-3 font-bold">' + A.esc(al.property_name + ' / ' + al.room_number) + '</td><td class="py-2 pr-3">' + A.esc(al.move_in_date) + '</td><td class="py-2 pr-3">' + A.esc(al.move_out_date || 'Current') + '</td><td class="py-2 pr-3 font-mono">' + A.fmtMoney(al.monthly_rent || 0) + '</td><td class="py-2">' + (Number(al.is_active) === 1 ? A.statusBadge('active') : A.statusBadge('moved_out')) + '</td></tr>';
                            }).join('') || '<tr><td colspan="5" class="py-4 text-center text-[var(--text-secondary)]">No allocation records.</td></tr>') +
                            '</tbody></table></div>' +
                        '</div>' +
                    '</div>' +

                    '<div class="tm-card p-5 space-y-3">' +
                        '<h3 class="text-sm font-black">Payment &amp; Receipt History</h3>' +
                        '<div class="overflow-x-auto"><table class="w-full text-left text-xs"><thead class="border-b border-[var(--glass-border)] text-[10px] uppercase text-[var(--text-secondary)]"><tr><th class="py-2 pr-3">Date</th><th class="py-2 pr-3">Receipt #</th><th class="py-2 pr-3">Method</th><th class="py-2 pr-3">Cash Received</th><th class="py-2 pr-3">Advance Used</th><th class="py-2">Excess Advance</th></tr></thead><tbody class="divide-y divide-[var(--glass-border)]">' +
                        ((r.payments || []).map(function (p) {
                            return '<tr><td class="py-2 pr-3">' + A.esc((p.payment_date || '').slice(0, 16)) + '</td><td class="py-2 pr-3 font-mono font-bold text-emerald-500">' + A.esc(p.receipt_number || ('PAY-' + p.id)) + '</td><td class="py-2 pr-3 uppercase">' + A.esc(p.payment_method) + '</td><td class="py-2 pr-3 font-bold">' + A.fmtMoney(p.amount_received) + '</td><td class="py-2 pr-3">' + A.fmtMoney(p.advance_used) + '</td><td class="py-2 text-teal-400">' + A.fmtMoney(p.excess_to_advance) + '</td></tr>';
                        }).join('') || '<tr><td colspan="6" class="py-4 text-center text-[var(--text-secondary)]">No payments recorded yet.</td></tr>') +
                        '</tbody></table></div>' +
                    '</div>';

                if (A.qs('tm-rp-adddoc')) {
                    A.qs('tm-rp-adddoc').onclick = function () {
                        A.qs('tm-d-replace-id').value = '0';
                        A.qs('tm-doc-form').reset();
                        A.openModal('tm-doc-modal');
                    };
                }
                root.querySelectorAll('.tm-doc-replace').forEach(function (b) {
                    b.onclick = function () {
                        A.qs('tm-d-replace-id').value = b.dataset.id;
                        A.qs('tm-d-type').value = b.dataset.type || 'ID Proof';
                        A.qs('tm-d-title').value = b.dataset.title || '';
                        A.openModal('tm-doc-modal');
                    };
                });
                var settlementSave=A.qs('tm-rp-save-settlement-date');if(settlementSave){settlementSave.onclick=function(){var username=prompt('Enter operator username for audit attribution (leave blank if not using transaction users):');if(username===null)return;var pin=username===''?'':prompt('Enter four-digit PIN if verification is enabled (otherwise leave blank):');if(pin===null)return;if(pin!==''&&!/^\d{4}$/.test(pin)){A.toast('Enter a valid four-digit PIN.',true);return;}A.post('renter_api.php',{action:'update_settlement_date',allocation_id:cur.id,settlement_until_date:A.qs('tm-rp-settlement-date').value,transaction_pin:pin,transaction_username:username}).then(function(x){if(!x||!x.ok){A.toast((x&&x.error)||'Unable to update settlement date',true);return;}A.toast('Settlement Until Date updated.');loadProfile();});};}
                if (A.qs('tm-rp-moveout')) {
                    A.qs('tm-rp-moveout').onclick = function () {
                        A.get('renter_api.php',{action:'moveout_summary',renter_id:renterId}).then(function(sum){
                            if(!sum||!sum.ok){A.toast((sum&&sum.error)||'Unable to load financial summary',true);return;}
                            var f=function(v){return '₹'+Number(v||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});};
                            A.qs('tm-rp-mo-name').textContent=sum.renter.name;
                            A.qs('tm-rp-mo-dues').textContent=f(sum.outstanding_dues);
                            A.qs('tm-rp-mo-payments').textContent=f(sum.payments_received);
                            A.qs('tm-rp-mo-advance').textContent=f(sum.advance_balance);
                            A.qs('tm-rp-mo-deposit').textContent=f(sum.security_deposit);
                            A.qs('tm-rp-mo-adjustments').textContent=f(sum.other_adjustments);
                            A.qs('tm-rp-mo-final').textContent=Number(sum.final_payable)>0?('Payable '+f(sum.final_payable)):('Refund '+f(sum.potential_refund));
                            A.qs('tm-rp-mo-slide').value=0;A.qs('tm-rp-mo-confirm').disabled=true;A.openModal('tm-rp-moveout-modal');
                        });
                    };
                }
            });
        }

        A.qs('tm-rp-mo-cancel').onclick=function(){A.closeModal('tm-rp-moveout-modal');};
        A.qs('tm-rp-mo-slide').oninput=function(){var ready=Number(this.value)>=100;A.qs('tm-rp-mo-confirm').disabled=!ready;A.qs('tm-rp-mo-slide-label').textContent=ready?'Ready to confirm':'Slide to confirm';};
        A.qs('tm-rp-mo-confirm').onclick=function(){var username=prompt('Enter operator username for audit attribution (leave blank if not using transaction users):');if(username===null)return;var pin=username===''?'':prompt('Enter four-digit PIN if verification is enabled (otherwise leave blank):');if(pin===null)return;if(pin!==''&&!/^\\d{4}$/.test(pin)){A.toast('Enter a valid four-digit PIN.',true);return;}var d=A.qs('tm-rp-mo-date').value;A.post('renter_api.php',{action:'mark_moved_out',renter_id:renterId,move_out_date:d,transaction_pin:pin,transaction_username:username}).then(function(res){if(!res||!res.ok){A.toast((res&&res.error)||'Move-out blocked',true);return;}A.closeModal('tm-rp-moveout-modal');A.toast('Moved out successfully. Financial history retained.');loadProfile();});};

        A.qs('tm-doc-form').onsubmit = function (e) {
            e.preventDefault();
            var fd = new FormData();
            fd.append('action', 'upload_document');
            fd.append('renter_id', renterId);
            fd.append('replace_doc_id', A.qs('tm-d-replace-id').value);
            fd.append('document_type', A.qs('tm-d-type').value);
            fd.append('title', A.qs('tm-d-title').value);
            fd.append('file', A.qs('tm-d-file').files[0]);
            A.post('renter_api.php', fd).then(function (res) {
                if (!res || !res.ok) { A.toast((res && res.error) || 'Upload failed', true); return; }
                A.closeModal('tm-doc-modal');
                A.toast('Document uploaded securely!');
                loadProfile();
            });
        };

        loadProfile();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
</script>
<?php tm_page_footer($ctx); ?>
