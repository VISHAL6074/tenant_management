<?php
require_once __DIR__ . '/includes/layout.php';
$ctx = tm_page_boot(__FILE__, 'Settle Rent Payment');
$renterId     = (int)($_GET['renter_id'] ?? 0);
$allocationId = (int)($_GET['allocation_id'] ?? 0);
$year         = (int)($_GET['year'] ?? date('Y'));
$month        = (int)($_GET['month'] ?? date('n'));
$backHref     = !empty($ctx['embedded']) ? '?page=tm_dashboard' : 'index.php';
?>

<style>
.tm-success-pop { animation: tmSuccessPop .48s cubic-bezier(.2,.9,.2,1) both; }
.tm-success-ring { width:76px;height:76px;border-radius:999px;display:flex;align-items:center;justify-content:center;background:rgba(16,185,129,.14);border:2px solid #10b981;color:#10b981;font-size:32px;animation:tmSuccessRing .7s ease-out both; }
@keyframes tmSuccessPop { from { opacity:0; transform:translateY(18px) scale(.92); } to { opacity:1; transform:translateY(0) scale(1); } }
@keyframes tmSuccessRing { 0% { transform:scale(.45) rotate(-35deg); opacity:0; } 70% { transform:scale(1.12) rotate(8deg); opacity:1; } 100% { transform:scale(1) rotate(0); } }
.tm-meter-shell {
    display: flex;
    align-items: stretch;
    width: 100%;
    max-width: 340px;
    margin: 0 auto;
    border-radius: 14px;
    overflow: hidden;
    border: 1.5px solid #64748b;
    background: #334155;
    box-shadow: inset 0 2px 6px rgba(15, 23, 42, 0.35), 0 6px 16px -8px rgba(15, 23, 42, 0.3);
}
.tm-dial-col {
    flex: 1 1 0;
    min-width: 0;
    display: flex;
    flex-direction: column;
    border-right: 2px solid #1e293b;
    background: linear-gradient(180deg, #334155 0%, #475569 50%, #334155 100%);
    touch-action: none;
    user-select: none;
}
.tm-dial-col.tm-dial-col-dec {
    border-right: 0;
    background: linear-gradient(180deg, #dc2626 0%, #ef4444 50%, #b91c1c 100%);
}
.tm-dial-step {
    height: 15px;
    border: 0;
    background: rgba(15, 23, 42, 0.16);
    color: rgba(248, 250, 252, 0.72);
    font-size: 8px;
    line-height: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    padding: 0;
}
.tm-dial-step:active {
    background: rgba(255, 255, 255, 0.2);
}
.tm-meter-cell {
    width: 100%;
    height: 36px;
    border: 0;
    background: transparent;
    color: #ffffff;
    text-align: center;
    font-family: inherit;
    font-size: 1.25rem;
    font-weight: 800;
    outline: none;
    caret-color: #34d399;
    transition: transform 0.12s ease, background 0.15s ease;
    padding: 0;
}
.tm-meter-cell:focus {
    background: rgba(16, 185, 129, 0.22);
    box-shadow: inset 0 0 0 1.5px #34d399;
}
.tm-meter-cell.tm-dial-rolling {
    transform: translateY(-2px);
}
.tm-meter-sep {
    width: 6px;
    background: #1e293b;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fca5a5;
    font-weight: 900;
    font-size: 16px;
    user-select: none;
}
</style>

<div class="space-y-4 pb-28 md:pb-10">
    <div class="tm-no-print hidden md:block"><?php tm_render_nav('tm_rent_management', $ctx); ?></div>

    <div id="tm-settle-root" class="max-w-2xl mx-auto space-y-3.5 tm-no-print">
        <div class="tm-card p-8 text-center text-xs text-[var(--text-secondary)]">Loading settlement workspace...</div>
    </div>

    <!-- Review payment + slide-to-confirm modal -->
    <div id="tm-confirm-settlement-modal" class="tm-modal-backdrop hidden" style="z-index:10050">
        <div class="tm-modal-panel max-w-lg p-5 sm:p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-[var(--glass-border)] pb-3">
                <div><div class="text-[10px] font-black uppercase tracking-widest text-emerald-500"><span data-tm-i18n="payment_review">Final payment review</span></div><h3 class="text-base font-black" data-tm-i18n="confirm_rent_received">Confirm rent received</h3></div>
                <button type="button" id="tm-confirm-close" class="text-[var(--text-secondary)] text-xl">&times;</button>
            </div>
            <div id="tm-confirm-summary" class="space-y-3"></div>
            <div class="rounded-2xl border border-emerald-500/30 bg-emerald-500/5 p-4 space-y-3">
                <div class="flex justify-between items-center gap-3"><div><div class="text-xs font-black" data-tm-i18n="slide_to_confirm">Slide to confirm</div><div class="text-[10px] text-[var(--text-secondary)]" data-tm-i18n="slide_fully_right">Slide fully to the right to record this payment</div></div><i class="fas fa-arrow-right text-emerald-500"></i></div>
                <input id="tm-confirm-slider" type="range" min="0" max="100" value="0" step="1" class="w-full accent-emerald-500">
                <div class="flex justify-between text-[10px] font-bold text-[var(--text-secondary)]"><span data-tm-i18n="not_confirmed">Not confirmed</span><span id="tm-confirm-slider-label">0%</span></div>
                <button type="button" id="tm-confirm-submit" class="tm-btn-primary w-full opacity-50" disabled><i class="fas fa-lock mr-1"></i>Slide to unlock confirmation</button>
            </div>
        </div>
    </div>

    <!-- Animated payment success state -->
    <div id="tm-settle-success" class="hidden fixed inset-0 z-[10100] bg-slate-950/75 backdrop-blur-md items-center justify-center p-5">
        <div class="tm-card max-w-sm w-full p-7 text-center space-y-3 tm-success-pop">
            <div class="tm-success-ring mx-auto"><i class="fas fa-check"></i></div>
            <h2 class="text-xl font-black text-emerald-500" data-tm-i18n="payment_received_success">Payment Received!</h2>
            <p class="text-xs text-[var(--text-secondary)]" data-tm-i18n="ledger_receipt_success">Rent ledger updated and receipt generated successfully.</p>
            <div id="tm-success-receipt" class="text-[11px] font-mono font-bold"></div>
            <button type="button" id="tm-success-view-receipt" class="tm-btn-secondary w-full">View Receipt</button>
            <div class="text-[10px] text-[var(--text-secondary)]" data-tm-i18n="back_to_dashboard">Taking you back to the dashboard…</div>
        </div>
    </div>

    <!-- Printable / Downloadable Receipt Modal -->
    <div id="tm-receipt-modal" class="tm-modal-backdrop hidden">
        <div class="tm-modal-panel max-w-2xl p-5 sm:p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-[var(--glass-border)] pb-3 tm-no-print">
                <h3 class="text-base font-black text-emerald-500"><i class="fas fa-check-circle mr-1.5"></i>Payment Settled &amp; Receipt Generated</h3>
                <button type="button" onclick="window.TmApp.closeModal('tm-receipt-modal')" class="text-[var(--text-secondary)] hover:text-rose-500 text-lg">&times;</button>
            </div>
            <div id="tm-receipt-body" class="p-4 rounded-xl bg-white text-slate-900 border border-slate-200 text-xs space-y-4"></div>
            <div class="flex flex-wrap justify-end gap-2 tm-no-print">
                <button type="button" id="tm-rcpt-print" class="tm-btn-secondary"><i class="fas fa-print"></i>Print Receipt</button>
                <button type="button" id="tm-rcpt-dl" class="tm-btn-primary"><i class="fas fa-download"></i>Download Receipt HTML</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    function boot() {
        var A = window.TmApp;
        if (!A) {
            // The admin shell may inject this page via AJAX and strip/skip the
            // shared external script. Load the app runtime explicitly before boot.
            if (window.__tmSettlementAppLoading) return;
            window.__tmSettlementAppLoading = true;
            var appScript = document.createElement('script');
            appScript.src = <?= json_encode($ctx['web_base'] . 'admin/tenant_management/assets/js/tenant_app.js?v=1.1') ?>;
            appScript.onload = function () { window.__tmSettlementAppLoading = false; boot(); };
            appScript.onerror = function () {
                window.__tmSettlementAppLoading = false;
                var root = document.getElementById('tm-settle-root');
                if (root) root.innerHTML = '<div class="tm-card p-6 text-center text-sm text-rose-500">Tenant Management runtime could not load. Refresh this page and check the assets path.</div>';
            };
            document.head.appendChild(appScript);
            return;
        }
        A.init({ ajaxBase: <?= json_encode($ctx['ajax_base']) ?>, csrf: <?= json_encode($ctx['csrf']) ?>, subscriberId: <?= json_encode($ctx['subscriber_id']) ?> });

        var renterId   = <?= json_encode($renterId) ?>;
        var allocId    = <?= json_encode($allocationId) ?>;
        var year       = <?= json_encode($year) ?>;
        var month      = <?= json_encode($month) ?>;
        var dashboardHref = <?= json_encode($backHref) ?>;
        var idemKey    = A.genKey('settle_');
        var previewData = null;
        var submitting  = false;
        var amtDirty    = false;
        var performSettlementAction = null;
        var redirectTimer = null;

        function fmtMeter6(num) {
            var val = Math.max(0, Number(num || 0));
            var tenths = Math.round(val * 10);
            var intPart = Math.floor(tenths / 10);
            var decPart = tenths % 10;
            return String(intPart).padStart(5, '0') + '.' + String(decPart);
        }

        function readMeterDial() {
            var cells = document.querySelectorAll('.tm-meter-cell');
            if (!cells.length) return '';
            var hasAny = false;
            var digits = [];
            cells.forEach(function (c) {
                var v = (c.value || '').replace(/\D/g, '');
                if (v !== '') hasAny = true;
                digits.push(v === '' ? '0' : v.charAt(0));
            });
            if (!hasAny) return '';
            var whole = parseInt(digits.slice(0, 5).join(''), 10) || 0;
            var dec   = parseInt(digits[5] || '0', 10) || 0;
            return (whole + dec / 10).toFixed(1);
        }

        function fillMeterFromString(str) {
            var clean = String(str || '').trim();
            if (!clean) return;
            var cells = document.querySelectorAll('.tm-meter-cell');
            if (cells.length !== 6) return;
            var whole = 0, dec = 0;
            if (clean.indexOf('.') !== -1) {
                var parts = clean.split('.');
                whole = parseInt(parts[0].replace(/\D/g, '') || '0', 10);
                dec   = parseInt((parts[1] || '0').replace(/\D/g, '').charAt(0) || '0', 10);
            } else {
                var onlyD = clean.replace(/\D/g, '');
                if (!onlyD) return;
                if (onlyD.length === 6) {
                    whole = parseInt(onlyD.slice(0, 5), 10);
                    dec   = parseInt(onlyD.slice(5, 6), 10);
                } else {
                    whole = parseInt(onlyD, 10);
                    dec   = 0;
                }
            }
            var str6 = String(Math.max(0, whole)).padStart(5, '0').slice(-5) + String(dec);
            for (var i = 0; i < 6; i++) cells[i].value = str6.charAt(i);
        }

        function shiftMonth(delta) {
            var nm = month + delta;
            var ny = year;
            if (nm > 12) { nm = 1; ny++; }
            else if (nm < 1) { nm = 12; ny--; }
            month = nm;
            year = ny;
            loadPreview();
        }
        function nextPeriodLabel() {
            var nm = month === 12 ? 1 : month + 1;
            var ny = month === 12 ? year + 1 : year;
            return new Date(ny, nm - 1, 1).toLocaleString('en', { month: 'short' }) + ' ' + ny;
        }

        function loadPreview() {
            var root = A.qs('tm-settle-root');
            if (!renterId) {
                root.innerHTML = '<div class="tm-card p-8 text-center text-xs text-rose-500">Select a renter from Rent Ledger to settle rent.</div>';
                return;
            }
            root.innerHTML = '<div class="tm-card p-8 text-center text-xs text-[var(--text-secondary)]"><i class="fas fa-circle-notch fa-spin mr-2 text-emerald-500"></i>Loading settlement workspace...</div>';
            var previewTimeout = new Promise(function (_, reject) {
                window.setTimeout(function () { reject(new Error('Settlement preview timed out after 25 seconds.')) ; }, 25000);
            });
            Promise.race([A.get('finance_api.php', {
                action: 'settlement_preview',
                renter_id: renterId,
                allocation_id: allocId,
                year: year,
                month: month
            }), previewTimeout]).then(function (r) {
                if (!r || !r.ok) {
                    root.innerHTML = '<div class="tm-card p-8 text-center text-xs text-rose-500">' + A.esc((r && r.error) || 'Failed to load settlement preview') + '</div>';
                    return;
                }
                if (!r.renter || !r.allocation || !r.settings || !r.target_invoice) {
                    throw new Error('Settlement API returned incomplete data. Please check the finance API response.');
                }
                previewData = r;
                renderWorkspace();
            }).catch(function (err) {
                console.error('Tenant settlement preview failed:', err);
                root.innerHTML = '<div class="tm-card p-6 text-center space-y-2"><div class="text-sm font-black text-rose-500">Unable to load settlement workspace</div><div class="text-xs text-[var(--text-secondary)]">' + A.esc((err && err.message) || 'Please check your connection and try again.') + '</div><div class="text-[10px] text-[var(--text-secondary)]">Request: finance_api.php?action=settlement_preview</div><button type="button" id="tm-settlement-retry" class="tm-btn-primary mx-auto"><i class="fas fa-rotate-right mr-1"></i>Retry</button></div>';
                var retry = A.qs('tm-settlement-retry');
                if (retry) retry.onclick = loadPreview;
            });
        }

        function computeTotals() {
            var d = previewData;
            if (!d) return;
            var inv = d.target_invoice || {};
            var prevOut = Number(d.previous_outstanding || 0);
            var baseRent = Number(inv.base_rent || 0);
            var savedEl  = Number(inv.electricity_charge || 0);
            var savedAddl = Number(inv.additional_charges_total || 0);
            var lateFee   = Number(inv.late_fee || 0);
            var savedDisc = Number(inv.discount_amount || 0);
            var alreadyPaid = Number(inv.amount_paid || 0) + Number(inv.advance_applied || 0);

            var prevEl = parseFloat(d.previous_meter || 0) || 0;
            var prevStr6 = fmtMeter6(prevEl);
            var dialValStr = readMeterDial();
            var reset = A.qs('tm-st-el-reset') && A.qs('tm-st-el-reset').checked;
            var meterModified = (dialValStr !== '' && (dialValStr !== prevStr6 || reset));
            var currElStr = meterModified ? dialValStr : '';
            if (A.qs('tm-st-curr-el')) A.qs('tm-st-curr-el').value = currElStr;

            var rate = parseFloat(A.qs('tm-st-el-rate') ? A.qs('tm-st-el-rate').value : d.settings.electricity_unit_rate) || 0;
            var liveElCharge = 0, liveUnits = 0, elErr = '';
            if (currElStr !== '') {
                var currEl = parseFloat(currElStr);
                if (!reset && currEl < prevEl) {
                    elErr = 'Reading (' + fmtMeter6(currEl) + ') < previous (' + prevStr6 + ')';
                } else {
                    liveUnits = reset ? Math.max(0, currEl) : Math.max(0, currEl - prevEl);
                    liveElCharge = Math.round(liveUnits * rate * 100) / 100;
                }
            }

            var totalElec = savedEl + liveElCharge;
            var currPeriodTotal = Math.max(0, baseRent + totalElec + savedAddl + lateFee - savedDisc);
            var currPeriodRemaining = Math.max(0, currPeriodTotal - alreadyPaid);
            var grossTotal = Math.max(0, prevOut + currPeriodRemaining);
            var availAdv = Number((d.renter && d.renter.advance_balance) || 0);
            var useAdvChk = A.qs('tm-st-useadv');
            var advDeduct = (useAdvChk && useAdvChk.checked && availAdv > 0) ? Math.min(availAdv, grossTotal) : 0;
            var grandTotal = Math.max(0, grossTotal - advDeduct);

            if (A.qs('tm-st-el-calc')) {
                A.qs('tm-st-el-calc').innerHTML = elErr
                    ? '<span class="text-rose-500 font-bold"><i class="fas fa-triangle-exclamation mr-1"></i>' + A.esc(elErr) + '</span>'
                    : (currElStr === ''
                        ? '<span class="text-[var(--text-secondary)]">Slide / tap any digit to update reading (Prefilled: ' + prevStr6 + ')</span>'
                        : '<span class="inline-flex items-center gap-1.5"><span class="tm-live-bars !h-3"><span class="bg-amber-500"></span><span class="bg-amber-500"></span><span class="bg-emerald-500"></span></span><strong>' + liveUnits.toFixed(1) + ' units</strong> &times; ' + A.fmtMoney(rate) + ' = <strong class="text-emerald-500">' + A.fmtMoney(liveElCharge) + '</strong></span>');
            }
            if (A.qs('tm-st-sum-elec')) A.qs('tm-st-sum-elec').textContent = A.fmtMoney(totalElec);
            if (A.qs('tm-st-sum-gross')) A.qs('tm-st-sum-gross').textContent = A.fmtMoney(grossTotal);
            if (A.qs('tm-st-sum-adv')) A.qs('tm-st-sum-adv').textContent = '-' + A.fmtMoney(advDeduct);
            if (A.qs('tm-st-sum-adv-row')) A.qs('tm-st-sum-adv-row').classList.toggle('hidden', advDeduct <= 0.009);
            if (A.qs('tm-st-total-due')) A.qs('tm-st-total-due').textContent = A.fmtMoney(grandTotal);
            if (A.qs('tm-st-sticky-due')) A.qs('tm-st-sticky-due').textContent = A.fmtMoney(grandTotal);
            if (A.qs('tm-st-amt') && !amtDirty) {
                A.qs('tm-st-amt').value = grandTotal.toFixed(2);
            }
        }

        function stepDialCell(inp, delta) {
            var cur = parseInt((inp.value || '0').replace(/\D/g, ''), 10) || 0;
            var next = (cur + delta + 10) % 10;
            inp.value = String(next);
            inp.classList.add('tm-dial-rolling');
            setTimeout(function () { inp.classList.remove('tm-dial-rolling'); }, 120);
            computeTotals();
        }

        function bindMeterDial() {
            var cells = Array.prototype.slice.call(document.querySelectorAll('.tm-meter-cell'));
            cells.forEach(function (inp, idx) {
                inp.onfocus = function () { try { inp.select(); } catch (e) {} };
                inp.onclick = function () { try { inp.select(); } catch (e) {} };
                inp.oninput = function () {
                    var clean = (inp.value || '').replace(/\D/g, '');
                    if (clean.length > 1) {
                        fillMeterFromString(inp.value);
                    } else if (clean.length === 1) {
                        inp.value = clean;
                        if (idx < 5) cells[idx + 1].focus();
                    } else {
                        inp.value = '0';
                    }
                    computeTotals();
                };
                inp.onkeydown = function (e) {
                    if (e.key === 'ArrowUp') { e.preventDefault(); stepDialCell(inp, 1); return; }
                    if (e.key === 'ArrowDown') { e.preventDefault(); stepDialCell(inp, -1); return; }
                    if (e.key === 'Backspace' && idx > 0) {
                        e.preventDefault();
                        inp.value = '0';
                        cells[idx - 1].focus();
                        computeTotals();
                    }
                };
                inp.onwheel = function (e) {
                    e.preventDefault();
                    stepDialCell(inp, e.deltaY < 0 ? 1 : -1);
                };
                inp.onpaste = function (e) {
                    e.preventDefault();
                    var txt = (e.clipboardData || window.clipboardData).getData('text');
                    fillMeterFromString(txt);
                    computeTotals();
                };
            });

            document.querySelectorAll('.tm-dial-col').forEach(function (col) {
                var inp = col.querySelector('.tm-meter-cell');
                var upBtn = col.querySelector('.tm-dial-up');
                var dnBtn = col.querySelector('.tm-dial-dn');
                if (upBtn) upBtn.onclick = function () { stepDialCell(inp, 1); };
                if (dnBtn) dnBtn.onclick = function () { stepDialCell(inp, -1); };

                var startY = null;
                col.ontouchstart = function (ev) {
                    if (ev.touches && ev.touches.length) startY = ev.touches[0].clientY;
                };
                col.ontouchmove = function (ev) {
                    if (startY === null || !ev.touches || !ev.touches.length) return;
                    var dy = ev.touches[0].clientY - startY;
                    if (Math.abs(dy) >= 14) {
                        ev.preventDefault();
                        stepDialCell(inp, dy < 0 ? 1 : -1);
                        startY = ev.touches[0].clientY;
                    }
                };
                col.ontouchend = function () { startY = null; };
            });
        }

        function renderWorkspace() {
            var d = previewData, rn = d.renter, al = d.allocation, st = d.settings, inv = d.target_invoice;
            var photo = rn.profile_photo
                ? '<img loading="lazy" decoding="async" src="' + A.cfg.ajaxBase + 'download_document.php?inline=1&thumb=1&size=128&rel=' + encodeURIComponent(rn.profile_photo) + '" class="w-14 h-14 rounded-2xl object-cover border border-[var(--glass-border)] shrink-0">'
                : '<div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center text-xl font-black shrink-0 shadow-md">' + A.esc((rn.full_name || 'R').slice(0, 1).toUpperCase()) + '</div>';

            // Individual Category-wise Additional Charges Breakdown (Tiny Text)
            var applied = d.applied_charges || [];
            var chargesOnly = applied.filter(function (c) { return c.entry_kind !== 'discount'; });
            var discsOnly   = applied.filter(function (c) { return c.entry_kind === 'discount'; });

            var addlBreakdownHtml = chargesOnly.length
                ? chargesOnly.map(function (c) {
                    return '<div class="flex justify-between text-[11px] text-[var(--text-secondary)] pl-2.5">' +
                        '<span>&bull; ' + A.esc(c.charge_name) + '</span>' +
                        '<span class="font-mono font-bold text-[var(--text-primary)]">' + A.fmtMoney(c.amount) + '</span>' +
                    '</div>';
                }).join('')
                : '<div class="flex justify-between text-[11px] text-[var(--text-secondary)]"><span data-tm-i18n="addl_charges">' + A.esc(A.t('addl_charges')) + ':</span><span class="font-mono">' + A.fmtMoney(inv.additional_charges_total || 0) + '</span></div>';

            var discBreakdownHtml = discsOnly.length
                ? discsOnly.map(function (c) {
                    return '<div class="flex justify-between text-[11px] text-emerald-500 pl-2.5">' +
                        '<span>&bull; ' + A.esc(c.charge_name) + '</span>' +
                        '<span class="font-mono font-bold">-' + A.fmtMoney(c.amount) + '</span>' +
                    '</div>';
                }).join('')
                : (Number(inv.discount_amount || 0) > 0
                    ? '<div class="flex justify-between text-[11px] text-emerald-500"><span data-tm-i18n="discounts">' + A.esc(A.t('discounts')) + ':</span><strong class="font-mono">-' + A.fmtMoney(inv.discount_amount) + '</strong></div>'
                    : '');

            var prevMeterStr = fmtMeter6(d.previous_meter || 0);
            var currMethod = st.default_payment_method || 'cash';

            var root = A.qs('tm-settle-root');
            root.innerHTML =
                '<!-- Top Mobile-App Bar (Back + Month/Year + Lang Toggle on mobile) -->' +
                '<div class="flex items-center justify-between gap-2">' +
                    '<a href="' + dashboardHref + '" class="tm-btn-secondary !py-1.5 !px-3 !text-xs shrink-0">' +
                        '<i class="fas fa-arrow-left text-emerald-500"></i><span data-tm-i18n="go_back">' + A.esc(A.t('go_back')) + '</span>' +
                    '</a>' +
                    '<div class="flex items-center gap-1">' +
                        '<button type="button" id="tm-st-prev-m" class="tm-btn-secondary !py-1.5 !px-2.5 !text-xs" title="Previous Month">&lsaquo;</button>' +
                        '<select id="tm-st-month" class="tm-input !w-auto !py-1.5 !text-xs font-bold">' +
                            Array.from({length: 12}, function (_, i) { var m = i + 1; return '<option value="' + m + '"' + (m === month ? ' selected' : '') + '>' + new Date(2000, i, 1).toLocaleString('en', {month: 'short'}) + '</option>'; }).join('') +
                        '</select>' +
                        '<input id="tm-st-year" type="number" class="tm-input !w-20 !py-1.5 !text-xs font-bold" value="' + year + '">' +
                        '<button type="button" id="tm-st-next-m" class="tm-btn-secondary !py-1.5 !px-2.5 !text-xs" title="Next Month">&rsaquo;</button>' +
                        '<div class="md:hidden inline-flex items-center rounded-xl border border-[var(--glass-border)] bg-[var(--sidebar-bg)] p-0.5 text-[10px] font-black shrink-0">' +
                            '<button type="button" data-tm-lang-btn="en" onclick="window.TmApp.setLang(\'en\')" class="px-2 py-1 rounded-lg">EN</button>' +
                            '<button type="button" data-tm-lang-btn="hi" onclick="window.TmApp.setLang(\'hi\')" class="px-2 py-1 rounded-lg">हिंदी</button>' +
                        '</div>' +
                    '</div>' +
                '</div>' +

                (Number(inv.remaining_balance || 0) <= 0.009
                    ? '<div class="tm-card p-3 border-emerald-500/40 bg-emerald-500/10 flex flex-wrap items-center justify-between gap-2">' +
                        '<div class="text-xs font-bold text-emerald-600 dark:text-emerald-400"><i class="fas fa-circle-check mr-1.5"></i><span>' + A.esc(inv.period_label) + ' ' + A.esc(A.t('already_paid_month')) + '</span></div>' +
                        '<button type="button" id="tm-st-pay-next-btn" class="tm-btn-primary !py-1.5 !px-3.5 !text-xs tm-progress-shimmer">' +
                            '<span>' + A.esc(A.t('pay_next_month')) + ' (' + A.esc(nextPeriodLabel()) + ')</span> <i class="fas fa-arrow-right"></i>' +
                        '</button>' +
                      '</div>'
                    : '') +

                '<!-- 1. User Profile Card at Top -->' +
                '<div class="tm-card p-3.5 sm:p-4 flex items-center justify-between gap-3">' +
                    '<div class="flex items-center gap-3 min-w-0">' + photo +
                        '<div class="min-w-0">' +
                            '<div class="text-base font-black truncate">' + A.esc(rn.full_name) + '</div>' +
                            '<a href="tel:' + A.esc(rn.mobile_number) + '" class="text-[11px] font-mono text-[var(--text-secondary)] hover:text-emerald-500 block"><i class="fas fa-phone text-[9px] mr-1"></i>' + A.esc(rn.mobile_number) + '</a>' +
                            '<div class="text-xs font-bold text-indigo-400 truncate mt-0.5">' + A.esc(al.property_name + ' • ' + al.floor_name + ' • Room ' + al.room_number) + '</div>' +
                        '</div>' +
                    '</div>' +
                    '<div class="text-right shrink-0 space-y-1">' +
                        A.statusBadge(inv.status) +
                        (Number(rn.advance_balance || 0) > 0
                            ? '<div class="text-[10px] font-black text-teal-500">Adv: ' + A.fmtMoney(rn.advance_balance) + '</div>'
                            : '') +
                    '</div>' +
                '</div>' +

                '<form id="tm-st-form" class="space-y-3.5">' +
                    '<input type="hidden" id="tm-st-curr-el" value="">' +

                    '<!-- 2. Wide 6-Digit Mechanical Electricity Meter Dial -->' +
                    '<div class="tm-card p-3.5 sm:p-4 space-y-2.5">' +
                        '<div class="flex items-center justify-between gap-2 text-[10px]">' +
                            '<span class="font-bold text-[var(--text-secondary)]">' +
                                '<i class="fas fa-bolt text-amber-500 mr-1"></i>' +
                                'Prev Reading: <strong class="font-mono text-[var(--text-primary)]">' + prevMeterStr + '</strong>' +
                            '</span>' +
                            '<div class="flex items-center gap-2 shrink-0">' +
                                '<label class="inline-flex items-center gap-1 text-[var(--text-secondary)]">₹/u <input id="tm-st-el-rate" type="number" step="0.01" class="w-12 px-1 py-0.5 rounded bg-[var(--bg-color)] border border-[var(--glass-border)] font-mono font-bold text-[10px] text-center" value="' + st.electricity_unit_rate + '"></label>' +
                                '<label class="inline-flex items-center gap-1 font-bold cursor-pointer"><input id="tm-st-el-reset" type="checkbox" class="accent-amber-500">Reset</label>' +
                            '</div>' +
                        '</div>' +

                        '<div class="tm-meter-shell" role="group" aria-label="6-digit electricity meter slider dial">' +
                            [0, 1, 2, 3, 4].map(function (i) {
                                return '<div class="tm-dial-col">' +
                                    '<button type="button" class="tm-dial-step tm-dial-up" tabindex="-1" aria-label="Increase digit">&#9650;</button>' +
                                    '<input type="tel" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="tm-meter-cell" value="' + prevMeterStr.charAt(i) + '" aria-label="Digit ' + (i + 1) + '">' +
                                    '<button type="button" class="tm-dial-step tm-dial-dn" tabindex="-1" aria-label="Decrease digit">&#9660;</button>' +
                                '</div>';
                            }).join('') +
                            '<div class="tm-meter-sep">.</div>' +
                            '<div class="tm-dial-col tm-dial-col-dec">' +
                                '<button type="button" class="tm-dial-step tm-dial-up" tabindex="-1" aria-label="Increase decimal">&#9650;</button>' +
                                '<input type="tel" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="tm-meter-cell" value="' + prevMeterStr.charAt(6) + '" aria-label="Decimal digit">' +
                                '<button type="button" class="tm-dial-step tm-dial-dn" tabindex="-1" aria-label="Decrease decimal">&#9660;</button>' +
                            '</div>' +
                        '</div>' +

                        '<div class="flex items-center justify-between text-[11px]">' +
                            '<div id="tm-st-el-calc" class="text-[var(--text-secondary)]"></div>' +
                            '<button type="button" id="tm-st-el-clear" class="text-[10px] font-bold text-[var(--text-secondary)] hover:text-emerald-500">Reset to Prev</button>' +
                        '</div>' +
                    '</div>' +

                    '<!-- 3. Settlement Summary Breakdown Card (with Category-Wise Tiny Additional Charges) -->' +
                    '<div class="tm-card p-3.5 sm:p-4 space-y-2">' +
                        '<div class="flex items-center justify-between">' +
                            '<h3 class="text-xs font-black uppercase tracking-wider text-[var(--text-secondary)]" data-tm-i18n="settle_summary">' + A.esc(A.t('settle_summary')) + '</h3>' +
                            '<span class="text-[10px] font-bold text-indigo-400">' + A.esc(inv.period_label) + '</span>' +
                        '</div>' +
                        '<div class="space-y-1.5 text-xs pt-1">' +
                            '<div class="flex justify-between"><span data-tm-i18n="monthly_rent">' + A.esc(A.t('monthly_rent')) + ':</span><strong class="font-mono">' + A.fmtMoney(inv.base_rent || 0) + '</strong></div>' +
                            '<div class="flex justify-between"><span data-tm-i18n="elec_charges">' + A.esc(A.t('elec_charges')) + ':</span><strong id="tm-st-sum-elec" class="font-mono text-amber-500">' + A.fmtMoney(inv.electricity_charge || 0) + '</strong></div>' +
                            '<div class="pt-0.5 space-y-0.5">' +
                                (chargesOnly.length ? '<div class="text-[10px] font-bold uppercase text-[var(--text-secondary)]" data-tm-i18n="addl_charges">' + A.esc(A.t('addl_charges')) + '</div>' : '') +
                                addlBreakdownHtml +
                            '</div>' +
                            (Number(inv.late_fee || 0) > 0 ? '<div class="flex justify-between text-[11px]"><span data-tm-i18n="late_fee">' + A.esc(A.t('late_fee')) + ':</span><strong class="font-mono text-rose-500">+' + A.fmtMoney(inv.late_fee) + '</strong></div>' : '') +
                            discBreakdownHtml +
                            ((Number(inv.amount_paid || 0) + Number(inv.advance_applied || 0)) > 0 ? '<div class="flex justify-between text-[11px]"><span data-tm-i18n="already_paid">' + A.esc(A.t('already_paid')) + ':</span><strong class="font-mono text-emerald-500">-' + A.fmtMoney(Number(inv.amount_paid || 0) + Number(inv.advance_applied || 0)) + '</strong></div>' : '') +
                            (Number(d.previous_outstanding || 0) > 0 ? '<div class="flex justify-between pt-1 border-t border-dashed border-[var(--glass-border)]"><span data-tm-i18n="prev_outstanding">' + A.esc(A.t('prev_outstanding')) + ':</span><strong class="font-mono text-rose-500">' + A.fmtMoney(d.previous_outstanding) + '</strong></div>' : '') +
                            '<div class="flex justify-between pt-1 border-t border-[var(--glass-border)] font-bold"><span data-tm-i18n="gross_total">' + A.esc(A.t('gross_total')) + ':</span><strong id="tm-st-sum-gross" class="font-mono">0.00</strong></div>' +
                            '<div id="tm-st-sum-adv-row" class="flex justify-between hidden text-[11px]"><span class="text-teal-500 font-bold" data-tm-i18n="less_advance_credit">' + A.esc(A.t('less_advance_credit')) + ':</span><strong id="tm-st-sum-adv" class="font-mono text-teal-500">-0.00</strong></div>' +
                            '<div class="hidden"><span id="tm-st-total-due"></span></div>' +
                        '</div>' +

                        (Number(rn.advance_balance) > 0
                            ? '<label class="flex items-center gap-2 mt-2 p-2 rounded-xl bg-teal-500/10 border border-teal-500/25 text-[11px] font-bold cursor-pointer"><input id="tm-st-useadv" type="checkbox" class="accent-teal-500" ' + (st.advance_handling === 'auto_apply' ? 'checked' : '') + '><span>' + A.esc(A.t('apply_advance')) + ' (' + A.fmtMoney(rn.advance_balance) + ')</span></label>'
                            : '') +
                    '</div>' +

                    '<!-- 4. Payment Amount & Quick Method Pills -->' +
                    '<div class="tm-card p-3.5 sm:p-4 space-y-3">' +
                        '<div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-end">' +
                            '<div>' +
                                '<label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1" data-tm-i18n="amount_received">' + A.esc(A.t('amount_received')) + '</label>' +
                                '<input id="tm-st-amt" type="number" inputmode="decimal" step="0.01" min="0" class="tm-input font-mono text-base font-black" value="0.00">' +
                            '</div>' +
                            '<div>' +
                                '<label class="block text-[10px] font-bold uppercase text-[var(--text-secondary)] mb-1" data-tm-i18n="method">' + A.esc(A.t('method')) + '</label>' +
                                '<input type="hidden" id="tm-st-method" value="' + A.esc(currMethod) + '">' +
                                '<div class="grid grid-cols-4 gap-1.5">' +
                                    [['cash', 'Cash'], ['upi', 'UPI'], ['bank_transfer', 'Bank'], ['other', 'Other']].map(function (pm) {
                                        var on = pm[0] === currMethod;
                                        return '<button type="button" data-pm="' + pm[0] + '" class="tm-pm-btn py-2 rounded-xl text-[11px] font-black border transition ' + (on ? 'bg-emerald-600 text-white border-emerald-600' : 'border-[var(--glass-border)] text-[var(--text-secondary)]') + '">' + pm[1] + '</button>';
                                    }).join('') +
                                '</div>' +
                            '</div>' +
                        '</div>' +
                        '<div class="grid grid-cols-1 sm:grid-cols-2 gap-2">' +
                            '<input id="tm-st-ref" type="text" class="tm-input !py-2 !text-xs" placeholder="UPI / UTR Reference (Optional)">' +
                            '<input id="tm-st-notes" type="text" class="tm-input !py-2 !text-xs" placeholder="Notes (Optional)">' +
                        '</div>' +
                    '</div>' +

                    '<!-- 5. Sticky Bottom Bar: Highlighted Total + Confirm Settle Button -->' +
                    '<div class="fixed bottom-0 inset-x-0 md:sticky md:bottom-3 z-40 px-3 py-2.5 md:p-3 bg-[var(--sidebar-bg)]/95 backdrop-blur-xl border-t md:border border-[var(--glass-border)] md:rounded-2xl shadow-2xl flex items-center justify-between gap-3">' +
                        '<div class="min-w-0">' +
                            '<div class="text-[10px] font-bold uppercase tracking-wider text-[var(--text-secondary)]" data-tm-i18n="net_payable_grand_total">' + A.esc(A.t('net_payable_grand_total')) + '</div>' +
                            '<div id="tm-st-sticky-due" class="text-xl sm:text-2xl font-black font-mono text-emerald-500 leading-tight truncate">₹0.00</div>' +
                        '</div>' +
                        '<button type="submit" id="tm-st-submit" class="tm-btn-primary !py-3 !px-5 text-sm shrink-0 shadow-xl shadow-emerald-600/30">' +
                            '<i class="fas fa-check-double"></i><span data-tm-i18n="confirm_settlement">' + A.esc(A.t('confirm_settlement')) + '</span>' +
                        '</button>' +
                    '</div>' +
                '</form>';

            amtDirty = false;
            A.qs('tm-st-amt').oninput = function () { amtDirty = true; };
            if (A.qs('tm-st-useadv')) A.qs('tm-st-useadv').onchange = computeTotals;
            A.qs('tm-st-el-rate').oninput = computeTotals;
            A.qs('tm-st-el-reset').onchange = computeTotals;
            A.qs('tm-st-el-clear').onclick = function () {
                fillMeterFromString(prevMeterStr);
                computeTotals();
            };

            document.querySelectorAll('.tm-pm-btn').forEach(function (b) {
                b.onclick = function () {
                    var pm = b.getAttribute('data-pm');
                    A.qs('tm-st-method').value = pm;
                    document.querySelectorAll('.tm-pm-btn').forEach(function (x) {
                        var on = x.getAttribute('data-pm') === pm;
                        x.className = 'tm-pm-btn py-2 rounded-xl text-[11px] font-black border transition ' +
                            (on ? 'bg-emerald-600 text-white border-emerald-600' : 'border-[var(--glass-border)] text-[var(--text-secondary)]');
                    });
                };
            });

            if (A.qs('tm-st-prev-m')) A.qs('tm-st-prev-m').onclick = function () { shiftMonth(-1); };
            if (A.qs('tm-st-next-m')) A.qs('tm-st-next-m').onclick = function () { shiftMonth(1); };
            if (A.qs('tm-st-pay-next-btn')) A.qs('tm-st-pay-next-btn').onclick = function () { shiftMonth(1); };
            A.qs('tm-st-month').onchange = function () {
                var newM = Number(this.value);
                if (month === 12 && newM === 1) year++;
                else if (month === 1 && newM === 12) year--;
                month = newM;
                loadPreview();
            };
            A.qs('tm-st-year').onchange = function () { year = Number(this.value); loadPreview(); };

            bindMeterDial();
            A.applyTranslations(root);

            A.qs('tm-st-form').onsubmit = function (e) {
                e.preventDefault();
                if (submitting) return;
                openSettlementConfirmation();
            };

            function openSettlementConfirmation() {
                computeTotals();
                var amount = Math.max(0, Number(A.qs('tm-st-amt').value || 0));
                var useAdv = !!(A.qs('tm-st-useadv') && A.qs('tm-st-useadv').checked);
                var advance = useAdv ? Math.min(Number((previewData.renter || {}).advance_balance || 0), Number(previewData.previous_outstanding || 0) + Number((previewData.target_invoice || {}).remaining_balance || 0)) : 0;
                var curr = readMeterDial();
                var prev = Number(previewData.previous_meter || 0);
                var reset = !!(A.qs('tm-st-el-reset') && A.qs('tm-st-el-reset').checked);
                var units = curr === '' ? 0 : (reset ? Math.max(0, Number(curr)) : Math.max(0, Number(curr) - prev));
                var rate = Number(A.qs('tm-st-el-rate').value || (previewData.settings || {}).electricity_unit_rate || 0);
                var electricity = Math.round(units * rate * 100) / 100;
                var pool = amount + advance;
                var invoices = (previewData.open_invoices || []).slice().sort(function (a, b) {
                    return (Number(a.billing_year) * 12 + Number(a.billing_month)) - (Number(b.billing_year) * 12 + Number(b.billing_month));
                });
                var remainingPool = pool;
                var rows = [];
                invoices.forEach(function (inv) {
                    var due = Number(inv.remaining_balance || 0);
                    if (Number(inv.id) === Number((previewData.target_invoice || {}).id)) due += electricity;
                    if (due <= 0.009 || remainingPool <= 0.009) return;
                    var applied = Math.min(due, remainingPool);
                    remainingPool -= applied;
                    var period = inv.period_label || (String(inv.billing_month).padStart(2, '0') + '/' + inv.billing_year);
                    var older = Number(inv.billing_year) < Number(year) || (Number(inv.billing_year) === Number(year) && Number(inv.billing_month) < Number(month));
                    rows.push('<div class="flex justify-between gap-3 text-[11px]"><span class="font-bold">' + A.esc(period) + (older ? ' <em class="text-rose-500 not-italic">(Previous due)</em>' : ' <em class="text-emerald-500 not-italic">(Selected month)</em>') + '</span><strong class="font-mono">' + A.fmtMoney(applied) + '</strong></div>');
                });
                if (!rows.length) rows.push('<div class="text-[11px] text-[var(--text-secondary)]">No open rent invoice allocation found. Any excess amount will be stored as advance credit.</div>');
                var periodLabel = new Date(Number(year), Number(month) - 1, 1).toLocaleString('en', { month: 'long', year: 'numeric' });
                A.qs('tm-confirm-summary').innerHTML =
                    '<div class="grid grid-cols-2 gap-2">' +
                        '<div class="rounded-xl bg-[var(--bg-color)] p-3"><div class="text-[9px] uppercase font-bold text-[var(--text-secondary)]">Amount received</div><div class="text-lg font-black font-mono text-emerald-500">' + A.fmtMoney(amount) + '</div></div>' +
                        '<div class="rounded-xl bg-[var(--bg-color)] p-3"><div class="text-[9px] uppercase font-bold text-[var(--text-secondary)]">Billing month selected</div><div class="text-sm font-black">' + A.esc(periodLabel) + '</div></div>' +
                    '</div>' +
                    '<div class="rounded-xl bg-[var(--bg-color)] p-3 space-y-2"><div class="text-[10px] uppercase font-black tracking-wide">Electricity difference</div><div class="flex justify-between text-xs"><span>Previous reading</span><strong class="font-mono">' + prev.toFixed(1) + '</strong></div><div class="flex justify-between text-xs"><span>Current reading</span><strong class="font-mono">' + (curr === '' ? 'Not changed' : Number(curr).toFixed(1)) + '</strong></div><div class="flex justify-between text-xs"><span>Units consumed × rate</span><strong class="font-mono">' + units.toFixed(1) + ' × ' + A.fmtMoney(rate) + '</strong></div><div class="flex justify-between border-t border-[var(--glass-border)] pt-2 text-xs"><span>Electricity difference</span><strong class="font-mono text-amber-500">' + A.fmtMoney(electricity) + '</strong></div></div>' +
                    '<div class="rounded-xl bg-[var(--bg-color)] p-3 space-y-2"><div class="text-[10px] uppercase font-black tracking-wide">Payment will be applied in this order (oldest first)</div>' + rows.join('') + (advance > 0 ? '<div class="text-[10px] text-teal-500 border-t border-[var(--glass-border)] pt-2">Advance credit included: ' + A.fmtMoney(advance) + '</div>' : '') + '</div>';
                A.qs('tm-confirm-slider').value = '0';
                A.qs('tm-confirm-slider-label').textContent = '0%';
                A.qs('tm-confirm-submit').disabled = true;
                A.qs('tm-confirm-submit').classList.add('opacity-50');
                A.qs('tm-confirm-submit').innerHTML = '<i class="fas fa-lock mr-1"></i>Slide to unlock confirmation';
                A.qs('tm-confirm-settlement-modal').classList.remove('hidden');
                A.qs('tm-confirm-settlement-modal').classList.add('flex');
                A.applyTranslations(A.qs('tm-confirm-settlement-modal'));
            }

            function performSettlement() {
                if (submitting) return;
                var transactionUsername = prompt('Enter operator username for audit attribution (leave blank if not using transaction users):');
                if (transactionUsername === null) return;
                var transactionPin = transactionUsername === '' ? '' : prompt('Enter four-digit PIN if verification is enabled (otherwise leave blank):');
                if (transactionPin === null) return;
                if (transactionPin !== '' && !/^\d{4}$/.test(transactionPin)) { A.toast('Enter a valid four-digit PIN.', true); return; }
                submitting = true;
                var confirmBtn = A.qs('tm-confirm-submit');
                confirmBtn.disabled = true;
                confirmBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i>Recording payment…';
                A.post('finance_api.php', {
                    action: 'settle_payment', renter_id: renterId, allocation_id: al.id,
                    billing_year: year, billing_month: month,
                    amount_received: A.qs('tm-st-amt').value,
                    use_advance: (A.qs('tm-st-useadv') && A.qs('tm-st-useadv').checked) ? 1 : 0,
                    payment_method: A.qs('tm-st-method').value,
                    transaction_reference: A.qs('tm-st-ref').value,
                    notes: A.qs('tm-st-notes').value,
                    allocation_strategy: 'fifo', manual_allocations_json: '{}', extra_charges_json: '[]',
                    previous_meter_reading: d.previous_meter || 0,
                    current_meter_reading: A.qs('tm-st-curr-el') ? A.qs('tm-st-curr-el').value : '',
                    electricity_unit_rate: A.qs('tm-st-el-rate').value,
                    is_meter_reset: A.qs('tm-st-el-reset').checked ? 1 : 0,
                    idempotency_key: idemKey, transaction_pin: transactionPin, transaction_username: transactionUsername
                }).then(function (res) {
                    submitting = false;
                    if (!res || !res.ok) {
                        confirmBtn.disabled = false;
                        confirmBtn.innerHTML = 'Confirm payment';
                        A.toast((res && res.error) || 'Settlement failed', true);
                        return;
                    }
                    idemKey = A.genKey('settle_');
                    A.qs('tm-confirm-settlement-modal').classList.add('hidden');
                    A.qs('tm-confirm-settlement-modal').classList.remove('flex');
                    var success = A.qs('tm-settle-success');
                    success.classList.remove('hidden');
                    success.classList.add('flex');
                    A.applyTranslations(success);
                    A.qs('tm-success-receipt').textContent = res.receipt ? ('Receipt: ' + (res.receipt.receipt_number || 'Generated')) : (res.message || 'Payment recorded');
                    window.__tmLastReceipt = res.receipt || null;
                    A.qs('tm-success-view-receipt').onclick = function () {
                        if (redirectTimer) window.clearTimeout(redirectTimer);
                        success.classList.add('hidden');
                        success.classList.remove('flex');
                        if (window.__tmLastReceipt) showReceipt(window.__tmLastReceipt);
                    };
                    redirectTimer = window.setTimeout(function () {
                        if (window.TmApp && typeof window.TmApp.goPage === 'function') window.TmApp.goPage('tm_dashboard', dashboardHref);
                        else window.location.href = dashboardHref;
                    }, 2400);
                }).catch(function () {
                    submitting = false;
                    confirmBtn.disabled = false;
                    confirmBtn.innerHTML = 'Confirm payment';
                    A.toast('Network error while settling.', true);
                });
            }

            performSettlementAction = performSettlement;
            computeTotals();
        }

        A.qs('tm-confirm-close').onclick = function () {
            A.qs('tm-confirm-settlement-modal').classList.add('hidden');
            A.qs('tm-confirm-settlement-modal').classList.remove('flex');
        };
        A.qs('tm-confirm-slider').oninput = function () {
            var value = Number(this.value || 0);
            A.qs('tm-confirm-slider-label').textContent = value + '%';
            var btn = A.qs('tm-confirm-submit');
            btn.disabled = value < 100;
            btn.classList.toggle('opacity-50', value < 100);
            btn.innerHTML = value >= 100 ? '<i class="fas fa-check mr-1"></i>Confirm and receive payment' : '<i class="fas fa-lock mr-1"></i>Slide to unlock confirmation';
        };
        A.qs('tm-confirm-submit').onclick = function () {
            if (Number(A.qs('tm-confirm-slider').value) >= 100 && typeof performSettlementAction === 'function') performSettlementAction();
        };

        function showReceipt(rc) {
            var cur = (rc.business && rc.business.currency) || '₹';
            var allocRows = (rc.allocations || []).map(function (a) {
                return '<tr><td class="py-1.5">' + A.esc(a.period_label + ' (' + a.invoice_number + ')') + '</td><td class="py-1.5 text-right">' + cur + Number(a.cash_applied).toFixed(2) + '</td><td class="py-1.5 text-right">' + cur + Number(a.advance_applied).toFixed(2) + '</td><td class="py-1.5 text-right font-bold uppercase">' + A.esc(a.new_status) + '</td></tr>';
            }).join('');

            var html = '<div class="flex justify-between items-start border-b pb-3">' +
                '<div><h4 class="text-base font-black">' + A.esc(rc.business.name || 'Tenant Rental Receipt') + '</h4><div class="text-[11px] text-slate-500">' + A.esc(rc.business.address || '') + ' ' + A.esc(rc.business.phone || '') + '</div></div>' +
                '<div class="text-right"><div class="font-mono font-black text-emerald-700">' + A.esc(rc.receipt_number) + '</div><div class="text-[10px] text-slate-500">' + A.esc(rc.issued_at) + '</div></div>' +
                '</div>' +
                '<div class="grid grid-cols-2 gap-3 bg-slate-50 p-3 rounded-lg">' +
                    '<div><strong>Renter:</strong> ' + A.esc(rc.renter.name) + '<br><span class="text-slate-500">' + A.esc(rc.renter.mobile) + '</span></div>' +
                    '<div><strong>Unit:</strong> ' + A.esc(rc.unit.property + ' / ' + rc.unit.floor + ' / Room ' + rc.unit.room) + '<br><strong>Method:</strong> ' + A.esc(String(rc.payment.method).toUpperCase()) + (rc.payment.reference ? ' (' + A.esc(rc.payment.reference) + ')' : '') + '</div>' +
                '</div>' +
                '<table class="w-full text-left border-collapse"><thead class="border-b text-[10px] uppercase text-slate-500"><tr><th class="py-1.5">Billing Period</th><th class="py-1.5 text-right">Cash Paid</th><th class="py-1.5 text-right">Advance Used</th><th class="py-1.5 text-right">Status</th></tr></thead><tbody class="divide-y">' + allocRows + '</tbody></table>' +
                '<div class="border-t pt-3 space-y-1 text-right font-bold">' +
                    '<div>Cash Received: ' + cur + Number(rc.payment.amount_received).toFixed(2) + '</div>' +
                    (Number(rc.payment.advance_used) > 0 ? '<div class="text-teal-700">Advance Applied: ' + cur + Number(rc.payment.advance_used).toFixed(2) + '</div>' : '') +
                    (Number(rc.payment.excess_advance) > 0 ? '<div class="text-indigo-700">Stored to Advance Credit: ' + cur + Number(rc.payment.excess_advance).toFixed(2) + '</div>' : '') +
                    '<div class="text-[11px] text-slate-500">Updated Advance Credit Balance: ' + cur + Number(rc.payment.new_advance_bal).toFixed(2) + '</div>' +
                '</div>';

            A.qs('tm-receipt-body').innerHTML = html;
            A.openModal('tm-receipt-modal');
        }

        A.qs('tm-rcpt-print').onclick = function () { window.print(); };
        A.qs('tm-rcpt-dl').onclick = function () {
            var docHtml = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Payment Receipt</title><style>body{font-family:Arial,sans-serif;padding:24px;max-width:720px;margin:auto;}table{width:100%;border-collapse:collapse;}th,td{padding:6px 4px;border-bottom:1px solid #e2e8f0;}</style></head><body>' +
                A.qs('tm-receipt-body').innerHTML + '</body></html>';
            var blob = new Blob([docHtml], { type: 'text/html;charset=utf-8' });
            var url = URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url; a.download = 'rent_receipt_' + Date.now() + '.html';
            document.body.appendChild(a); a.click(); document.body.removeChild(a);
            setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
        };

        loadPreview();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
</script>
<?php tm_page_footer($ctx); ?>
