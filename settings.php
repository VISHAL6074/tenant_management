<?php
require_once __DIR__ . '/includes/layout.php';
$ctx = tm_page_boot(__FILE__, 'Tenant Settings');
?>

<div class="space-y-4 sm:space-y-6 pb-12">
    <?php tm_render_nav('tm_settings', $ctx); ?>

    <form id="tm-set-form" class="tm-card p-3.5 sm:p-6 space-y-5">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="space-y-4">
                <h2 class="text-sm font-black text-[var(--text-primary)]"><i class="fas fa-building text-emerald-500 mr-1.5"></i>Business &amp; Receipt Branding</h2>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Business / Property Group Name</label>
                    <input id="tm-st-bname" type="text" class="tm-input">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Contact Phone</label>
                        <input id="tm-st-bphone" type="text" class="tm-input">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Contact Email</label>
                        <input id="tm-st-bemail" type="email" class="tm-input">
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Office Address</label>
                    <textarea id="tm-st-baddr" rows="2" class="tm-input"></textarea>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Currency Code</label>
                        <input id="tm-st-ccode" type="text" class="tm-input" value="INR">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Symbol</label>
                        <input id="tm-st-csym" type="text" class="tm-input" value="₹">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Receipt Layout</label>
                        <select id="tm-st-rcptfmt" class="tm-input">
                            <option value="a4">A4 Standard</option>
                            <option value="compact">Compact Slip</option>
                            <option value="thermal">Thermal 80mm</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Invoice Prefix</label>
                        <input id="tm-st-invpref" type="text" class="tm-input" value="TM-INV-">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Receipt Prefix</label>
                        <input id="tm-st-rcptpref" type="text" class="tm-input" value="TM-RCPT-">
                    </div>
                </div>
            </div>

            <div class="space-y-4">
                <h2 class="text-sm font-black text-[var(--text-primary)]"><i class="fas fa-bolt text-amber-500 mr-1.5"></i>Rent Rules &amp; Electricity Billing</h2>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Default Monthly Rent</label>
                        <input id="tm-st-defrent" type="number" step="0.01" class="tm-input">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Due Day (1–28)</label>
                        <input id="tm-st-dueday" type="number" min="1" max="28" class="tm-input">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Grace Days</label>
                        <input id="tm-st-grace" type="number" min="0" max="30" class="tm-input">
                    </div>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Late Fee Type</label>
                        <select id="tm-st-latetype" class="tm-input">
                            <option value="fixed">Fixed Amount</option>
                            <option value="percent">% of Rent</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Late Fee Value</label>
                        <input id="tm-st-lateval" type="number" step="0.01" class="tm-input">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Default Method</label>
                        <select id="tm-st-method" class="tm-input">
                            <option value="cash">Cash</option>
                            <option value="upi">UPI</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                </div>

                <div class="p-4 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)] space-y-3">
                    <label class="flex items-center justify-between text-xs font-bold cursor-pointer">
                        <span>Enable Unit-Based Electricity Metering</span>
                        <input id="tm-st-elen" type="checkbox" class="accent-emerald-500 w-4 h-4">
                    </label>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Rate / Unit</label>
                            <input id="tm-st-elrate" type="number" step="0.01" class="tm-input">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Frequency</label>
                            <select id="tm-st-elfreq" class="tm-input">
                                <option value="monthly">Monthly</option>
                                <option value="bi_monthly">Bi-Monthly</option>
                                <option value="on_settlement">On Settlement</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Decimals</label>
                            <input id="tm-st-elprec" type="number" min="0" max="4" class="tm-input">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1">Rounding</label>
                            <select id="tm-st-elround" class="tm-input">
                                <option value="nearest">Nearest</option>
                                <option value="up">Round Up</option>
                                <option value="down">Round Down</option>
                                <option value="none">Exact</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="p-4 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)] space-y-2">
                    <label class="flex items-center justify-between gap-3 text-xs font-bold cursor-pointer" for="tm-st-nav-autohide">
                        <span><i class="fas fa-compress-alt text-emerald-500 mr-1.5"></i>Auto-hide section header</span>
                        <input id="tm-st-nav-autohide" type="checkbox" class="accent-emerald-500 w-4 h-4">
                    </label>
                    <p class="text-[10px] text-[var(--text-secondary)]">Disabled by default. When enabled, the shared section header hides after inactivity and reappears when you scroll or interact. This preference is saved on this browser.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[var(--text-secondary)] mb-1">Advance Credit Handling</label>
                        <select id="tm-st-adv" class="tm-input">
                            <option value="auto_apply">Offer Auto-Apply on Settlement</option>
                            <option value="manual_apply">Manual Apply Only</option>
                            <option value="hold_credit">Hold Credit Balance</option>
                        </select>
                    </div>
                    <label class="flex items-center gap-2.5 p-3 rounded-xl bg-[var(--bg-color)] border border-[var(--glass-border)] text-xs font-bold cursor-pointer self-end">
                        <input id="tm-st-prorate" type="checkbox" class="accent-emerald-500 w-4 h-4">
                        <span><span data-tm-i18n="settle_odd_days_first">Settle Odd Days First</span><small class="block font-normal text-[10px] text-[var(--text-secondary)] mt-0.5" data-tm-i18n="odd_days_help">Prorate the move-in month, then align rent to the 1st–month-end cycle</small></span>
                    </label>
                </div>
            </div>
        </div>

        <section class="tm-card p-4 sm:p-6 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="text-sm font-black"><i class="fas fa-user-shield text-emerald-500 mr-2"></i>Transaction Users & PIN Verification</h2><p class="text-xs text-[var(--text-secondary)] mt-1">Create operator PINs. PINs are stored as secure password hashes and leading zeroes are preserved.</p></div><label class="flex items-center gap-2 text-xs font-bold"><input id="tm-pin-enabled" type="checkbox" class="accent-emerald-500 w-4 h-4">Require PIN for protected transactions</label></div>
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-2"><input id="tm-tu-id" type="hidden" value="0"><input id="tm-tu-username" class="tm-input" placeholder="Username"><input id="tm-tu-display" class="tm-input" placeholder="Display name"><input id="tm-tu-pin" type="password" class="tm-input" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="new-password" placeholder="4-digit PIN"><button id="tm-tu-save" type="button" class="tm-btn-primary">Add / Update User</button></div>
            <div id="tm-tu-list" class="space-y-2"><div class="text-xs text-[var(--text-secondary)]">Loading transaction users…</div></div>
        </section>

        <div class="flex justify-end pt-3 border-t border-[var(--glass-border)]">
            <button type="submit" class="tm-btn-primary w-full sm:w-auto !px-6 !py-2.5 tm-progress-shimmer">Save Subscriber Settings</button>
        </div>
    </form>
</div>

<script>
(function () {
    function boot() {
        var A = window.TmApp;
        if (!A) return;
        A.init({ ajaxBase: <?= json_encode($ctx['ajax_base']) ?>, csrf: <?= json_encode($ctx['csrf']) ?>, subscriberId: <?= json_encode($ctx['subscriber_id']) ?> });

        var navAutoHide = A.qs('tm-st-nav-autohide');
        if (navAutoHide) {
            navAutoHide.checked = !!(window.__tmSharedNavController && window.__tmSharedNavController.isEnabled && window.__tmSharedNavController.isEnabled());
            navAutoHide.addEventListener('change', function () {
                document.dispatchEvent(new CustomEvent('tm-nav-auto-hide-change', { detail: { enabled: navAutoHide.checked } }));
                A.toast(navAutoHide.checked ? 'Auto-hide enabled for this browser.' : 'Auto-hide disabled. Header will remain visible.');
            });
        }

        A.get('settings_api.php', { action: 'get' }).then(function (r) {
            if (!r || !r.ok) return;
            var s = r.settings || {};
            A.qs('tm-st-bname').value = s.business_name || '';
            A.qs('tm-st-bphone').value = s.business_phone || '';
            A.qs('tm-st-bemail').value = s.business_email || '';
            A.qs('tm-st-baddr').value = s.business_address || '';
            A.qs('tm-st-ccode').value = s.currency_code || 'INR';
            A.qs('tm-st-csym').value = s.currency_symbol || '₹';
            A.qs('tm-st-rcptfmt').value = s.receipt_format || 'a4';
            A.qs('tm-st-invpref').value = s.invoice_prefix || 'TM-INV-';
            A.qs('tm-st-rcptpref').value = s.receipt_prefix || 'TM-RCPT-';
            A.qs('tm-st-defrent').value = s.default_monthly_rent || 5000;
            A.qs('tm-st-dueday').value = s.rent_due_day || 5;
            A.qs('tm-st-grace').value = s.grace_period_days || 5;
            A.qs('tm-st-latetype').value = s.late_fee_type || 'fixed';
            A.qs('tm-st-lateval').value = s.late_fee_value || 0;
            A.qs('tm-st-method').value = s.default_payment_method || 'cash';
            A.qs('tm-st-elen').checked = Number(s.electricity_enabled) === 1;
            A.qs('tm-st-elrate').value = s.electricity_unit_rate || 8;
            A.qs('tm-st-elfreq').value = s.electricity_frequency || 'monthly';
            A.qs('tm-st-elprec').value = s.electricity_precision ?? 2;
            A.qs('tm-st-elround').value = s.electricity_rounding || 'nearest';
            A.qs('tm-st-adv').value = s.advance_handling || 'auto_apply';
            A.qs('tm-st-prorate').checked = Number(s.settle_odd_days_first || s.prorate_partial_month) === 1;
            A.qs('tm-pin-enabled').checked = Number(s.transaction_pin_enabled) === 1;
        });

        function loadTransactionUsers(){A.get('settings_api.php',{action:'transaction_users'}).then(function(r){var box=A.qs('tm-tu-list');if(!r||!r.ok){box.textContent='Unable to load users';return;}box.innerHTML=(r.users||[]).map(function(u){return '<div class="flex items-center justify-between gap-2 p-3 rounded-xl border border-[var(--glass-border)]"><div><div class="text-xs font-black">'+A.esc(u.display_name)+'</div><div class="text-[10px] text-[var(--text-secondary)]">'+A.esc(u.username)+'</div></div><div class="flex items-center gap-2"><span class="text-[10px] font-bold '+(Number(u.is_enabled)?'text-emerald-500':'text-rose-500')+'">'+(Number(u.is_enabled)?'Enabled':'Disabled')+'</span><button type="button" class="tm-tu-edit tm-btn-secondary !py-1.5 !px-2 text-[10px]" data-id="'+u.id+'" data-user="'+A.esc(u.username)+'" data-display="'+A.esc(u.display_name)+'" data-enabled="'+u.is_enabled+'">Edit</button><button type="button" class="tm-tu-toggle tm-btn-secondary !py-1.5 !px-2 text-[10px]" data-id="'+u.id+'" data-user="'+A.esc(u.username)+'" data-display="'+A.esc(u.display_name)+'" data-enabled="'+u.is_enabled+'">'+(Number(u.is_enabled)?'Disable':'Enable')+'</button></div></div>';}).join('')||'<div class="text-xs text-[var(--text-secondary)]">No transaction users created.</div>';box.querySelectorAll('.tm-tu-toggle').forEach(function(b){b.onclick=function(){A.post('settings_api.php',{action:'save_transaction_user',id:b.dataset.id,username:b.dataset.user,display_name:b.dataset.display,pin:'',is_enabled:Number(b.dataset.enabled)?0:1}).then(function(x){if(!x||!x.ok){A.toast((x&&x.error)||'Unable to update user',true);return;}loadTransactionUsers();});};});box.querySelectorAll('.tm-tu-edit').forEach(function(b){b.onclick=function(){A.qs('tm-tu-id').value=b.dataset.id;A.qs('tm-tu-username').value=b.dataset.user;A.qs('tm-tu-display').value=b.dataset.display;A.qs('tm-tu-pin').value='';A.qs('tm-tu-pin').placeholder='Leave blank to keep PIN';};});});}
        A.qs('tm-tu-save').onclick=function(){A.post('settings_api.php',{action:'save_transaction_user',id:A.qs('tm-tu-id').value,username:A.qs('tm-tu-username').value,display_name:A.qs('tm-tu-display').value,pin:A.qs('tm-tu-pin').value,is_enabled:1}).then(function(r){if(!r||!r.ok){A.toast((r&&r.error)||'Unable to save user',true);return;}A.qs('tm-tu-id').value='0';A.qs('tm-tu-username').value='';A.qs('tm-tu-display').value='';A.qs('tm-tu-pin').value='';loadTransactionUsers();A.toast('Transaction user saved.');});};
        A.qs('tm-pin-enabled').onchange=function(){A.post('settings_api.php',{action:'toggle_transaction_pin',enabled:this.checked?1:0}).then(function(r){if(!r||!r.ok){A.qs('tm-pin-enabled').checked=false;A.toast((r&&r.error)||'Unable to change PIN setting',true);}else A.toast(r.enabled?'PIN verification enabled.':'PIN verification disabled.');});};
        loadTransactionUsers();

        A.qs('tm-set-form').onsubmit = function (e) {
            e.preventDefault();
            A.post('settings_api.php', {
                action: 'save',
                business_name: A.qs('tm-st-bname').value,
                business_phone: A.qs('tm-st-bphone').value,
                business_email: A.qs('tm-st-bemail').value,
                business_address: A.qs('tm-st-baddr').value,
                currency_code: A.qs('tm-st-ccode').value,
                currency_symbol: A.qs('tm-st-csym').value,
                receipt_format: A.qs('tm-st-rcptfmt').value,
                invoice_prefix: A.qs('tm-st-invpref').value,
                receipt_prefix: A.qs('tm-st-rcptpref').value,
                default_monthly_rent: A.qs('tm-st-defrent').value,
                rent_due_day: A.qs('tm-st-dueday').value,
                grace_period_days: A.qs('tm-st-grace').value,
                late_fee_type: A.qs('tm-st-latetype').value,
                late_fee_value: A.qs('tm-st-lateval').value,
                default_payment_method: A.qs('tm-st-method').value,
                electricity_enabled: A.qs('tm-st-elen').checked ? 1 : 0,
                electricity_unit_rate: A.qs('tm-st-elrate').value,
                electricity_frequency: A.qs('tm-st-elfreq').value,
                electricity_precision: A.qs('tm-st-elprec').value,
                electricity_rounding: A.qs('tm-st-elround').value,
                advance_handling: A.qs('tm-st-adv').value,
                prorate_partial_month: A.qs('tm-st-prorate').checked ? 1 : 0,
                settle_odd_days_first: A.qs('tm-st-prorate').checked ? 1 : 0
            }).then(function (r) {
                if (!r || !r.ok) { A.toast((r && r.error) || 'Failed to save', true); return; }
                A.toast('Tenant settings updated!');
            });
        };
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
</script>
<?php tm_page_footer($ctx); ?>
