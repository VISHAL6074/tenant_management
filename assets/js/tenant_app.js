/**
 * admin/tenant_management/assets/js/tenant_app.js
 * Shared SaaS AJAX client, Toast alerts, Modal controller, Chart helpers & CSV/Print exporters.
 */
(function (g) {
    'use strict';

    // The module layout can be AJAX-included repeatedly; keep one translator/client instance.
    if (g.TmApp && g.TmApp.__tmAppInitialized) return;

    // Shared compact-header controller. Auto-hide is opt-in and OFF by default.
    if (!g.__tmSharedNavController) {
        (function () {
            var hideTimer = null;
            var KEY = 'tm_nav_auto_hide';
            function enabled() { try { return localStorage.getItem(KEY) === '1'; } catch (e) { return false; } }
            function cards() { return document.querySelectorAll('.tm-header-card'); }
            function setHidden(hidden) {
                cards().forEach(function (card) { card.classList.toggle('tm-nav-auto-hidden', !!hidden && enabled()); });
            }
            function scheduleHide() {
                clearTimeout(hideTimer);
                if (!enabled()) { setHidden(false); return; }
                hideTimer = setTimeout(function () { if (enabled()) setHidden(true); }, 1400);
            }
            function reveal() { setHidden(false); if (enabled()) scheduleHide(); }
            function setEnabled(value) {
                try { localStorage.setItem(KEY, value ? '1' : '0'); } catch (e) {}
                clearTimeout(hideTimer);
                if (value) scheduleHide(); else setHidden(false);
            }
            window.addEventListener('scroll', reveal, { passive: true });
            document.addEventListener('scroll', reveal, { passive: true, capture: true });
            document.addEventListener('wheel', reveal, { passive: true, capture: true });
            document.addEventListener('touchmove', reveal, { passive: true, capture: true });
            document.addEventListener('pointerdown', function (ev) {
                if (ev.target && ev.target.closest && ev.target.closest('.tm-header-card,button,a,input,select,textarea,[role="button"]')) reveal();
            }, { passive: true });
            document.addEventListener('keydown', function (ev) {
                if (['ArrowDown','ArrowUp','PageDown','PageUp','Home','End','Tab'].indexOf(ev.key) >= 0) reveal();
            }, { passive: true });
            if (typeof MutationObserver !== 'undefined' && document.documentElement) {
                var headerObserver = new MutationObserver(function (records) {
                    var found = false;
                    records.forEach(function (record) {
                        (record.addedNodes || []).forEach(function (node) {
                            if (node.nodeType !== 1) return;
                            if ((node.matches && node.matches('.tm-header-card')) || (node.querySelector && node.querySelector('.tm-header-card'))) found = true;
                        });
                    });
                    if (found) { setHidden(false); if (enabled()) scheduleHide(); }
                });
                headerObserver.observe(document.documentElement, { childList: true, subtree: true });
            }
            document.addEventListener('tm-nav-auto-hide-change', function (ev) { setEnabled(!!(ev.detail && ev.detail.enabled)); });
            g.__tmSharedNavController = { scheduleHide: scheduleHide, reveal: reveal, setEnabled: setEnabled, isEnabled: enabled };
            // Never auto-hide on initial page load unless the user explicitly enabled it.
            if (enabled()) scheduleHide(); else setHidden(false);
        })();
    }

    function qs(id) { return document.getElementById(id); }

    var TM_I18N = {
        en: {
            studio_title: 'Vivasha Tenant & Rental Studio',
            studio_sub: 'Multi-property rental infrastructure, FIFO rent ledger, electricity metering & financial reporting',
            admin_console: 'Admin Console',
            nav_dashboard: 'Dashboard',
            nav_subscribers: 'Subscribers',
            nav_properties: 'Properties',
            nav_floors: 'Floors',
            nav_rooms: 'Rooms',
            nav_renters: 'Renters',
            nav_allocations: 'Allocations',
            nav_rent_ledger: 'Rent Ledger',
            nav_electricity: 'Electricity',
            nav_charges: 'Charges',
            nav_history: 'History',
            nav_receipts: 'Receipts',
            nav_reports: 'Reports',
            nav_settings: 'Settings',
            nav_data: 'Data Cleanup',
            nav_api_manager: 'API & Sync',
            nav_flutter_guide: 'Flutter Guide',
            all_properties: 'All Properties',
            settle_rent: 'Settle Rent',
            register_renter: 'Register Renter',
            rent_ledger: 'Rent Ledger',
            rooms: 'Rooms',
            monthly_collection: 'Monthly Rent Collection Summary',
            room_occupancy: 'Room Occupancy',
            received_vs_pending: 'Current Month: Received vs Pending',
            collection_overview: 'Collection Pulse',
            occupancy_rate: 'Occupancy',
            upcoming_dues: 'Upcoming / Pending Dues',
            recent_payments: 'Recent Payments',
            recent_regs: 'Recent Renter Registrations',
            kpi_properties: 'Properties',
            kpi_floors: 'Floors',
            kpi_total_rooms: 'Total Rooms',
            kpi_occupied: 'Occupied Rooms',
            kpi_vacant: 'Vacant Rooms',
            kpi_active_renters: 'Active Renters',
            kpi_expected: 'Expected Rent',
            kpi_received: 'Rent Received',
            kpi_pending: 'Month Pending',
            kpi_electricity: 'Electricity',
            kpi_addl: 'Addl. Charges',
            kpi_outstanding: 'Total Outstanding',
            collected: 'Collected',
            pending: 'Pending',
            received: 'Received',
            occupied: 'Occupied',
            vacant: 'Vacant',
            reserved: 'Reserved',
            maint: 'Maint.',
            settle_summary: 'Settlement Summary',
            monthly_rent: 'Monthly Rent',
            elec_charges: 'Electricity Charges',
            addl_charges: 'Additional Charges',
            late_fee: 'Late Fee',
            discounts: 'Discounts / Rebates',
            prev_outstanding: 'Previous Outstanding',
            already_paid: 'Already Paid / Applied',
            avail_advance: 'Available Advance Credit',
            grand_total: 'Grand Total Payable',
            apply_advance: 'Apply available advance',
            amount_received: 'Amount Received *',
            method: 'Method',
            tx_ref: 'Transaction Ref',
            payment_notes: 'Payment Notes',
            confirm_settlement: 'Confirm Settlement & Receipt',
            elec_reading_title: 'Electricity Meter Reading',
            prev_reading: 'Previous Reading',
            curr_reading: 'Current Reading (Optional)',
            rate_unit: 'Rate / Unit',
            meter_reset: 'Meter Reset',
            add_charges_title: 'Add Charges / Discounts to',
            fifo_title: 'FIFO Open Dues & Allocation Order',
            auto_fifo: 'Automatic FIFO (Oldest First)',
            manual_override: 'Manual Allocation Override',
            no_pending_dues: 'No pending dues.',
            no_payments_yet: 'No payments recorded yet.',
            no_renters_yet: 'No renters registered yet.',
            mobile_quick_filters: 'Filter Period / Property',
            unpaid_rooms_title: 'Unpaid / Pending Rent Rooms',
            unpaid_rooms_short: 'Unpaid Rooms',
            tap_to_view_rooms: 'Tap to view all pending rooms',
            room_wise: 'Room-wise',
            floor_wise: 'Floor-wise',
            renter_wise: 'Renter-wise',
            go_back: 'Go Back',
            gross_total: 'Gross Total',
            less_advance_credit: 'Less: Advance Credit Applied',
            net_payable_grand_total: 'Net Payable (Grand Total)',
            paid_rooms: 'Paid Rooms',
            unpaid_rooms_lbl: 'Pending Rooms',
            all_rooms_settled: 'All occupied rooms have cleared their rent for this period!',
            already_paid_month: 'Rent Already Paid!',
            pay_next_month: 'Pay Next Month',
            next_month_short: 'Next',
            settle_odd_days_first: 'Settle Odd Days First',
            odd_days_help: 'Prorate the move-in month, then align rent to the 1st–month-end cycle',
            payment_review: 'Final payment review', confirm_rent_received: 'Confirm rent received', slide_to_confirm: 'Slide to confirm', slide_fully_right: 'Slide fully to the right to record this payment', not_confirmed: 'Not confirmed',
            billing_month_selected: 'Billing month selected', electricity_difference: 'Electricity difference', units_consumed_rate: 'Units consumed × rate', payment_oldest_first: 'Payment will be applied in this order (oldest first)', previous_due_tag: '(Previous due)', selected_month_tag: '(Selected month)', advance_credit_included: 'Advance credit included', no_open_invoice: 'No open rent invoice allocation found. Any excess amount will be stored as advance credit.', payment_received_success: 'Payment Received!', ledger_receipt_success: 'Rent ledger updated and receipt generated successfully.', back_to_dashboard: 'Taking you back to the dashboard…', confirm_receive_payment: 'Confirm and receive payment', slide_unlock: 'Slide to unlock confirmation'
        },
        hi: {
            studio_title: 'विवाशा किराया एवं रेंटल स्टूडियो',
            studio_sub: 'मल्टी-प्रॉपर्टी किराया प्रबंधन, FIFO लेज़र, बिजली मीटर रीडिंग और वित्तीय रिपोर्ट्स',
            admin_console: 'एडमिन कंसोल',
            nav_dashboard: 'डैशबोर्ड',
            nav_subscribers: 'सब्सक्राइबर्स',
            nav_properties: 'प्रॉपर्टी',
            nav_floors: 'मंजिलें',
            nav_rooms: 'कमरे',
            nav_renters: 'किरायेदार',
            nav_allocations: 'कमरा आवंटन',
            nav_rent_ledger: 'किराया बही',
            nav_electricity: 'बिजली',
            nav_charges: 'अतिरिक्त शुल्क',
            nav_history: 'इतिहास',
            nav_receipts: 'रसीदें',
            nav_reports: 'रिपोर्ट्स',
            nav_settings: 'सेटिंग्स',
            nav_data: 'डेटा क्लीनअप',
            nav_api_manager: 'API एवं सिंक',
            nav_flutter_guide: 'Flutter गाइड',
            all_properties: 'सभी प्रॉपर्टी',
            settle_rent: 'किराया जमा करें',
            register_renter: 'किरायेदार जोड़ें',
            rent_ledger: 'किराया बही',
            rooms: 'कमरे',
            monthly_collection: 'मासिक किराया संग्रह सारांश',
            room_occupancy: 'कमरे की स्थिति',
            received_vs_pending: 'वर्तमान माह: प्राप्त बनाम बकाया',
            collection_overview: 'संग्रह ग्राफ',
            occupancy_rate: 'कमरे भरे',
            upcoming_dues: 'बकाया / आगामी किराया',
            recent_payments: 'हाल के भुगतान',
            recent_regs: 'नए किरायेदार पंजीकरण',
            kpi_properties: 'प्रॉपर्टी',
            kpi_floors: 'मंजिलें',
            kpi_total_rooms: 'कुल कमरे',
            kpi_occupied: 'भरे कमरे',
            kpi_vacant: 'खाली कमरे',
            kpi_active_renters: 'सक्रिय किरायेदार',
            kpi_expected: 'अपेक्षित किराया',
            kpi_received: 'प्राप्त किराया',
            kpi_pending: 'मासिक बकाया',
            kpi_electricity: 'बिजली शुल्क',
            kpi_addl: 'अतिरिक्त शुल्क',
            kpi_outstanding: 'कुल बकाया',
            collected: 'जमा',
            pending: 'बकाया',
            received: 'प्राप्त',
            occupied: 'भरे',
            vacant: 'खाली',
            reserved: 'आरक्षित',
            maint: 'मरम्मत',
            settle_summary: 'भुगतान सारांश',
            monthly_rent: 'मासिक किराया',
            elec_charges: 'बिजली शुल्क',
            addl_charges: 'अतिरिक्त शुल्क',
            late_fee: 'विलंब शुल्क',
            discounts: 'छूट / रिबेट',
            prev_outstanding: 'पिछला बकाया',
            already_paid: 'पहले से जमा',
            avail_advance: 'उपलब्ध एडवांस बैलेंस',
            grand_total: 'कुल देय राशि (ग्रैंड टोटल)',
            apply_advance: 'उपलब्ध एडवांस समायोजित करें',
            amount_received: 'प्राप्त राशि *',
            method: 'भुगतान माध्यम',
            tx_ref: 'ट्रांज़ैक्शन रेफ',
            payment_notes: 'भुगतान टिप्पणी',
            confirm_settlement: 'भुगतान पक्का करें और रसीद पाएं',
            elec_reading_title: 'बिजली मीटर रीडिंग',
            prev_reading: 'पिछली रीडिंग',
            curr_reading: 'वर्तमान रीडिंग (वैकल्पिक)',
            rate_unit: 'प्रति यूनिट दर',
            meter_reset: 'मीटर रीसेट',
            add_charges_title: 'शुल्क / छूट जोड़ें:',
            fifo_title: 'पुराना बकाया और समायोजन क्रम',
            auto_fifo: 'स्वतः FIFO (सबसे पुराना पहले)',
            manual_override: 'मैनुअल आवंटन',
            no_pending_dues: 'कोई बकाया नहीं है।',
            no_payments_yet: 'अभी तक कोई भुगतान दर्ज नहीं।',
            no_renters_yet: 'अभी कोई किरायेदार पंजीकृत नहीं।',
            mobile_quick_filters: 'महीना / प्रॉपर्टी चुनें',
            unpaid_rooms_title: 'बकाया किराए वाले कमरे',
            unpaid_rooms_short: 'बकाया कमरे',
            tap_to_view_rooms: 'बकाया कमरे देखने के लिए टैप करें',
            room_wise: 'कमरे के अनुसार',
            floor_wise: 'मंजिल के अनुसार',
            renter_wise: 'किरायेदार के अनुसार',
            go_back: 'वापस जाएं',
            gross_total: 'कुल बिल राशि',
            less_advance_credit: 'घटाएं: एडवांस बैलेंस समायोजन',
            net_payable_grand_total: 'अंतिम देय राशि (ग्रैंड टोटल)',
            paid_rooms: 'जमा कमरे',
            unpaid_rooms_lbl: 'बकाया कमरे',
            all_rooms_settled: 'इस अवधि के लिए सभी कमरों का किराया जमा हो चुका है!',
            already_paid_month: 'किराया पहले से जमा है!',
            pay_next_month: 'अगला महीना भरें',
            next_month_short: 'अगला',
            settle_odd_days_first: 'पहले शेष दिनों का किराया लें',
            odd_days_help: 'आने वाले महीने के बचे दिनों का किराया लेकर अगली बार से महीने की पहली तारीख से चक्र शुरू करें',
            payment_review: 'भुगतान की अंतिम जाँच', confirm_rent_received: 'किराया प्राप्ति की पुष्टि करें', slide_to_confirm: 'पुष्टि के लिए स्लाइड करें', slide_fully_right: 'भुगतान दर्ज करने के लिए स्लाइड को पूरा दाईं ओर ले जाएँ', not_confirmed: 'अभी पुष्टि नहीं हुई',
            billing_month_selected: 'चुना गया बिलिंग महीना', electricity_difference: 'बिजली की खपत का अंतर', units_consumed_rate: 'खपत यूनिट × दर', payment_oldest_first: 'भुगतान सबसे पुराने बकाया महीने से लागू होगा', previous_due_tag: '(पिछला बकाया)', selected_month_tag: '(चुना गया महीना)', advance_credit_included: 'एडवांस क्रेडिट शामिल', no_open_invoice: 'कोई खुला किराया बिल नहीं मिला। अतिरिक्त राशि एडवांस क्रेडिट में रखी जाएगी।', payment_received_success: 'भुगतान प्राप्त हुआ!', ledger_receipt_success: 'किराया बही अपडेट हुई और रसीद सफलतापूर्वक बनी।', back_to_dashboard: 'डैशबोर्ड पर वापस जा रहे हैं…', confirm_receive_payment: 'पुष्टि करें और भुगतान प्राप्त करें', slide_unlock: 'पुष्टि अनलॉक करने के लिए स्लाइड करें'
        }
    };

    // Exact phrase translation for legacy pages and HTML generated by page scripts.
    // Dynamic user data (names, addresses, amounts, dates) is intentionally untouched.
    var TM_TEXT_HI = {
        'Properties':'प्रॉपर्टी','Floors':'मंजिलें','Rooms':'कमरे','Renters':'किरायेदार','Allocations':'आवंटन',
        'Rent Ledger':'किराया बही','Electricity':'बिजली','Charges':'शुल्क','History':'इतिहास','Reports':'रिपोर्ट्स',
        'Settings':'सेटिंग्स','Subscribers':'सब्सक्राइबर्स','Data Cleanup':'डेटा क्लीनअप','API & Sync':'API एवं सिंक','Flutter Guide':'Flutter गाइड',
        'Add Property':'प्रॉपर्टी जोड़ें','Edit Property':'प्रॉपर्टी संपादित करें','Save Property':'प्रॉपर्टी सेव करें',
        'Add Floor':'मंजिल जोड़ें','Edit Floor':'मंजिल संपादित करें','Save Floor':'मंजिल सेव करें','Archive':'आर्काइव करें','Cancel':'रद्द करें','Save':'सेव करें',
        'Property Name *':'प्रॉपर्टी का नाम *','Short Code':'संक्षिप्त कोड','Full Address':'पूरा पता','City':'शहर','State':'राज्य','Postal Code':'पिन कोड',
        'Contact Person':'संपर्क व्यक्ति','Contact Phone':'संपर्क फोन','Contact Email':'संपर्क ईमेल','Description':'विवरण',
        'Property *':'प्रॉपर्टी *','Floor Name *':'मंजिल का नाम *','Floor Number':'मंजिल नंबर','Sort Order':'क्रम','Notes':'नोट्स',
        'All Properties':'सभी प्रॉपर्टी','All Properties (':'सभी प्रॉपर्टी (','No properties added yet. Click':'अभी कोई प्रॉपर्टी नहीं जोड़ी गई। शुरू करने के लिए क्लिक करें',
        'No floors created yet.':'अभी कोई मंजिल नहीं बनाई गई।','Loading properties...':'प्रॉपर्टी लोड हो रही हैं...',
        'Loading...':'लोड हो रहा है...','Search':'खोजें','Search...':'खोजें...','Filter':'फ़िल्टर','Apply':'लागू करें','Reset':'रीसेट',
        'Actions':'कार्रवाई','Status':'स्थिति','Date':'तारीख','Amount':'राशि','Total':'कुल','Name':'नाम','Mobile Number':'मोबाइल नंबर',
        'Email':'ईमेल','Address':'पता','Monthly Rent':'मासिक किराया','Security Deposit':'सिक्योरिटी डिपॉज़िट',
        'Room Number':'कमरा नंबर','Room Type':'कमरे का प्रकार','Floor':'मंजिल','Property':'प्रॉपर्टी','Occupied':'भरा हुआ','Vacant':'खाली',
        'Reserved':'आरक्षित','Maintenance':'मरम्मत','Active':'सक्रिय','Inactive':'निष्क्रिय','Pending':'बकाया','Paid':'जमा',
        'Register Renter':'किरायेदार जोड़ें','Add Renter':'किरायेदार जोड़ें','Edit Renter':'किरायेदार संपादित करें','Save Renter':'किरायेदार सेव करें',
        'Renter Name':'किरायेदार का नाम','Full Name *':'पूरा नाम *','Father Name':'पिता का नाम','Mother Name':'माता का नाम',
        'Move In Date':'प्रवेश की तारीख','Move Out Date':'जाने की तारीख','Allocate Room':'कमरा आवंटित करें','Select Property':'प्रॉपर्टी चुनें',
        'Select Floor':'मंजिल चुनें','Select Room':'कमरा चुनें','No records found.':'कोई रिकॉर्ड नहीं मिला।','No data available.':'कोई डेटा उपलब्ध नहीं है।',
        'No renters registered yet.':'अभी कोई किरायेदार पंजीकृत नहीं है।','View':'देखें','Edit':'संपादित करें','Delete':'हटाएं','Archive this floor?':'इस मंजिल को आर्काइव करें?',
        'Floor Name':'मंजिल का नाम','Rooms / Occupied':'कमरे / भरे हुए','Rooms':'कमरे','Floors':'मंजिलें','occupied':'भरे हुए','rooms':'कमरे',
        'All':'सभी','From Date':'प्रारंभ तारीख','To Date':'अंतिम तारीख','Month':'महीना','Year':'वर्ष','Download':'डाउनलोड','Export':'एक्सपोर्ट',
        'Print':'प्रिंट','Refresh':'रिफ्रेश','Close':'बंद करें','Submit':'जमा करें','Update':'अपडेट','Create':'बनाएं',
        'Payment Method':'भुगतान का तरीका','Payment Date':'भुगतान तारीख','Transaction Reference':'लेनदेन संदर्भ','Receipt':'रसीद',
        'Electricity Meter Reading':'बिजली मीटर रीडिंग','Previous Reading':'पिछली रीडिंग','Current Reading':'वर्तमान रीडिंग','Rate / Unit':'प्रति यूनिट दर',
        'Additional Charges':'अतिरिक्त शुल्क','Add Charge':'शुल्क जोड़ें','Discount':'छूट','Settlement':'भुगतान निपटान',
        'Rent History':'किराया इतिहास','Monthly Rent Ledger':'मासिक किराया बही','Unpaid Rooms':'बकाया कमरे','Reports & Analytics':'रिपोर्ट्स एवं विश्लेषण',
        'Save Settings':'सेटिंग्स सेव करें','General Settings':'सामान्य सेटिंग्स','Billing Settings':'बिलिंग सेटिंग्स',
        'API & Sync Manager':'API एवं सिंक मैनेजर','Flutter API Integration Guide':'Flutter API इंटीग्रेशन गाइड',
        'Gateway Configuration':'गेटवे कॉन्फ़िगरेशन','Enable API Gateway':'API गेटवे सक्षम करें','Enable Authentication':'ऑथेंटिकेशन सक्षम करें',
        'Enable Offline Sync':'ऑफ़लाइन सिंक सक्षम करें','Maintenance Mode':'मेंटेनेंस मोड','Save API Configuration':'API कॉन्फ़िगरेशन सेव करें',
        'Registered Flutter Devices':'रजिस्टर्ड Flutter डिवाइस','Recent API Requests':'हाल की API रिक्वेस्ट','Recent Synchronization Batches':'हाल के सिंक बैच',
        'API Requests · 24h':'API रिक्वेस्ट · 24 घंटे','API Errors · 24h':'API त्रुटियां · 24 घंटे','Active Devices':'सक्रिय डिवाइस',
        'Sync Batches · 7d':'सिंक बैच · 7 दिन','Sync Conflicts · 7d':'सिंक विवाद · 7 दिन','Health Check':'हेल्थ चेक',
        'Flutter API Guide':'Flutter API गाइड','Connection Details':'कनेक्शन विवरण','Copy URL':'URL कॉपी करें','Copy':'कॉपी करें',
        'Gateway Enabled':'गेटवे चालू','Gateway Paused':'गेटवे बंद','Revoke':'रद्द करें','Revoked':'रद्द किया गया','Device':'डिवाइस',
        'Subscriber':'सब्सक्राइबर','Platform / Version':'प्लेटफ़ॉर्म / वर्ज़न','Last Seen':'अंतिम बार सक्रिय','No mobile devices registered yet.':'अभी कोई मोबाइल डिवाइस रजिस्टर नहीं है।',
        'No API requests recorded yet.':'अभी कोई API रिक्वेस्ट रिकॉर्ड नहीं हुई।','No sync activity recorded yet.':'अभी कोई सिंक गतिविधि रिकॉर्ड नहीं हुई।',
        'All Renters':'सभी किरायेदार','All Floors':'सभी मंजिलें','All Statuses':'सभी स्थितियां','Renter':'किरायेदार','Property / Room':'प्रॉपर्टी / कमरा',
        'Action':'कार्रवाई','Received':'प्राप्त','Partially Paid':'आंशिक जमा','Overdue':'समय-सीमा पार','Advance Paid':'एडवांस जमा',
        'Room Type':'कमरे का प्रकार','Floor *':'मंजिल *','Monthly Rent *':'मासिक किराया *','Room Number *':'कमरा नंबर *','Add Room':'कमरा जोड़ें',
        'Save Room':'कमरा सेव करें','Bulk Room Generator':'बल्क कमरा जनरेटर','Prefix':'प्रीफिक्स','Start Number *':'शुरुआती नंबर *',
        'End Number *':'अंतिम नंबर *','Default Monthly Rent *':'डिफ़ॉल्ट मासिक किराया *','Live Room Preview':'लाइव कमरा प्रीव्यू',
        'Generate Rooms':'कमरे बनाएं','Bulk Create Rooms':'बल्क कमरे बनाएं','Room Photos (Optional)':'कमरे की फोटो (वैकल्पिक)',
        'No rooms found. Use':'कोई कमरा नहीं मिला। उपयोग करें','No allocations created yet.':'अभी कोई आवंटन नहीं बनाया गया।',
        'No readings recorded yet.':'अभी कोई मीटर रीडिंग दर्ज नहीं है।','No historical rent records match your filter.':'आपके फ़िल्टर से कोई पुराना किराया रिकॉर्ड मेल नहीं खाता।',
        'No data matching selected filters.':'चुने गए फ़िल्टर से कोई डेटा मेल नहीं खाता।','No data available.':'कोई डेटा उपलब्ध नहीं है।',
        'Cash':'नकद','UPI':'UPI','Bank Transfer':'बैंक ट्रांसफर','Other':'अन्य','Frequency':'आवृत्ति','All Months':'सभी महीने',
        'Payment Method':'भुगतान का तरीका','Advance Used':'एडवांस उपयोग','Security Deposit':'सिक्योरिटी डिपॉज़िट','Due Day (1–28)':'किराया देय दिन (1–28)',
        'Electricity Method':'बिजली बिलिंग तरीका','Included in Rent':'किराये में शामिल','Initial Meter Reading':'शुरुआती मीटर रीडिंग','Monthly':'मासिक',
        'Go Back':'वापस जाएं','Settle Rent':'किराया जमा करें','Inspect Portal':'पोर्टल देखें','Reset Login':'लॉगिन रीसेट करें',
        'ZIP Backup':'ZIP बैकअप','Clear Data':'डेटा साफ करें','Bulk':'बल्क','New Tenant Subscriber':'नया टेनेंट सब्सक्राइबर',
        'New Tenant':'नया टेनेंट','Organization / Business Name *':'संस्था / व्यवसाय का नाम *','Admin Email (Login) *':'एडमिन ईमेल (लॉगिन) *',
        'Admin Password *':'एडमिन पासवर्ड *','Validity Date (Blank = Perpetual)':'वैधता तारीख (खाली = स्थायी)','Save Subscriber':'सब्सक्राइबर सेव करें',
        'Reset Admin Credentials':'एडमिन क्रेडेंशियल रीसेट करें','New Password (Min 6 characters) *':'नया पासवर्ड (कम से कम 6 अक्षर) *',
        'Update Password':'पासवर्ड अपडेट करें','Tenant Subscribers':'टेनेंट सब्सक्राइबर','Loading tenant subscribers...':'टेनेंट सब्सक्राइबर लोड हो रहे हैं...',
        'Loading property/floor room grid...':'प्रॉपर्टी / मंजिल / कमरा ग्रिड लोड हो रहा है...',
        'Upcoming / Pending Dues':'आगामी / बकाया भुगतान','Rent':'किराया','Discount':'छूट','Settlement':'निपटान',
        'Monthly Rent Ledger':'मासिक किराया बही','Electricity Meter Reading':'बिजली मीटर रीडिंग','Previous Reading':'पिछली रीडिंग',
        'Current Reading':'वर्तमान रीडिंग','Rate / Unit':'प्रति यूनिट दर','No':'नहीं','Yes':'हाँ',
        'Property saved!':'प्रॉपर्टी सेव हो गई!','Property archived.':'प्रॉपर्टी आर्काइव हो गई।','Floor saved!':'मंजिल सेव हो गई!','Floor archived.':'मंजिल आर्काइव हो गई!',
        'Failed':'विफल','Save failed':'सेव नहीं हुआ','Archive this property? Existing financial history stays preserved.':'इस प्रॉपर्टी को आर्काइव करें? मौजूदा वित्तीय इतिहास सुरक्षित रहेगा।',
        'API Contract & Security':'API अनुबंध और सुरक्षा','Login & Token Handling':'लॉगिन और टोकन प्रबंधन','Flutter Client Foundation (Dio)':'Flutter क्लाइंट फाउंडेशन (Dio)',
        'Offline-First Local Data & Sync Sequence':'ऑफ़लाइन-फर्स्ट लोकल डेटा और सिंक प्रक्रिया','Error Handling Reference':'त्रुटि प्रबंधन संदर्भ',
        'Complete Endpoint Reference':'संपूर्ण API एंडपॉइंट सूची','Release Checklist':'रिलीज़ चेकलिस्ट','Flutter Developer Documentation':'Flutter डेवलपर दस्तावेज़',
        'API Module Switches':'API मॉड्यूल स्विच','Maintenance Message':'मेंटेनेंस संदेश','Rate Limit / Minute':'प्रति मिनट रेट लिमिट',
        'Access Token (Seconds)':'एक्सेस टोकन (सेकंड)','Refresh Token (Seconds)':'रिफ्रेश टोकन (सेकंड)','API BASE URL':'API बेस URL',
        'Schema Version':'स्कीमा वर्ज़न','Endpoints':'एंडपॉइंट्स','Open Flutter Integration Guide':'Flutter इंटीग्रेशन गाइड खोलें'
    };
    var tmOriginalText = new WeakMap();
    function tmTranslateLegacyText(root) {
        var scope = root || document;
        var walker = document.createTreeWalker(scope, NodeFilter.SHOW_TEXT, {
            acceptNode: function (node) {
                var parent = node.parentElement;
                if (!parent || /^(SCRIPT|STYLE|CODE|PRE|TEXTAREA|OPTION)$/i.test(parent.tagName)) return NodeFilter.FILTER_REJECT;
                if (parent.closest('[data-tm-i18n]')) return NodeFilter.FILTER_REJECT;
                return NodeFilter.FILTER_ACCEPT;
            }
        });
        var nodes = [], n;
        while ((n = walker.nextNode())) nodes.push(n);
        nodes.forEach(function (node) {
            if (!tmOriginalText.has(node)) tmOriginalText.set(node, node.nodeValue);
            var original = tmOriginalText.get(node);
            var clean = String(original || '').replace(/\s+/g, ' ').trim();
            if (!clean) return;
            if (g.TmApp && g.TmApp.lang === 'hi' && Object.prototype.hasOwnProperty.call(TM_TEXT_HI, clean)) {
                var leading = (original.match(/^\s*/) || [''])[0];
                var trailing = (original.match(/\s*$/) || [''])[0];
                node.nodeValue = leading + TM_TEXT_HI[clean] + trailing;
            } else if (!g.TmApp || g.TmApp.lang !== 'hi') {
                node.nodeValue = original;
            }
        });
    }

    function savedLang() {
        try {
            var v = localStorage.getItem('tm_lang');
            return (v === 'hi' || v === 'en') ? v : 'en';
        } catch (e) { return 'en'; }
    }

    g.TmApp = {
        __tmAppInitialized: true,
        cfg: { ajaxBase: '', csrf: '', subscriberId: null, currency: '₹' },
        lang: savedLang(),

        t: function (key, fallback) {
            var dict = TM_I18N[this.lang] || TM_I18N.en;
            if (Object.prototype.hasOwnProperty.call(dict, key)) return dict[key];
            if (Object.prototype.hasOwnProperty.call(TM_I18N.en, key)) return TM_I18N.en[key];
            return fallback !== undefined ? fallback : key;
        },

        getLang: function () { return this.lang; },

        setLang: function (lang) {
            this.lang = (lang === 'hi') ? 'hi' : 'en';
            try { localStorage.setItem('tm_lang', this.lang); } catch (e) {}
            this.applyTranslations();
            try { g.dispatchEvent(new CustomEvent('tm:langchange', { detail: { lang: this.lang } })); } catch (e) {}
        },

        applyTranslations: function (root) {
            var scope = root || document;
            var self = this;
            scope.querySelectorAll('[data-tm-i18n]').forEach(function (el) {
                var key = el.getAttribute('data-tm-i18n');
                if (key) el.textContent = self.t(key, el.textContent);
            });
            scope.querySelectorAll('[data-tm-i18n-ph]').forEach(function (el) {
                var key = el.getAttribute('data-tm-i18n-ph');
                if (key) el.setAttribute('placeholder', self.t(key, el.getAttribute('placeholder') || ''));
            });
            tmTranslateLegacyText(scope);
            document.querySelectorAll('[data-tm-lang-btn]').forEach(function (btn) {
                var on = btn.getAttribute('data-tm-lang-btn') === self.lang;
                btn.className = 'px-2.5 py-1 rounded-lg transition cursor-pointer ' +
                    (on ? 'bg-emerald-600 text-white shadow-sm' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]');
            });
        },

        init: function (cfg) {
            this.cfg = Object.assign({}, this.cfg, cfg || {});
            this.lang = savedLang();
            this.ensureToastHost();
            this.applyTranslations();
        },

        qs: qs,

        esc: function (s) {
            return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (m) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m];
            });
        },

        fmtMoney: function (val, curr) {
            var num = Number(val || 0);
            var sym = curr || this.cfg.currency || '₹';
            return sym + num.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },

        genKey: function (prefix) {
            return (prefix || 'tm_') + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 10);
        },

        goPage: function (slug, url, evt) {
            if (g.loadAjaxContent && typeof g.loadAjaxContent === 'function' && String(url || '').indexOf('?page=') !== -1) {
                if (evt && evt.preventDefault) evt.preventDefault();
                g.loadAjaxContent(slug, url);
                return false;
            }
            g.location.href = url;
            return true;
        },

        ensureToastHost: function () {
            if (qs('tm-toast-host')) return;
            var host = document.createElement('div');
            host.id = 'tm-toast-host';
            host.className = 'fixed bottom-5 right-5 z-[120] flex flex-col gap-2 max-w-sm pointer-events-none tm-no-print';
            document.body.appendChild(host);
        },

        toast: function (msg, isError) {
            this.ensureToastHost();
            var host = qs('tm-toast-host');
            var el = document.createElement('div');
            el.className = 'pointer-events-auto px-4 py-3 rounded-xl text-xs font-bold shadow-2xl border backdrop-blur-xl transition-all duration-200 flex items-center gap-2.5 ' +
                (isError
                    ? 'bg-rose-950/90 text-rose-100 border-rose-500/40'
                    : 'bg-emerald-950/90 text-emerald-100 border-emerald-500/40');
            el.innerHTML = '<i class="fas ' + (isError ? 'fa-exclamation-circle text-rose-400' : 'fa-check-circle text-emerald-400') + '"></i><span>' + this.esc(msg) + '</span>';
            host.appendChild(el);
            setTimeout(function () {
                el.style.opacity = '0';
                el.style.transform = 'translateY(6px)';
                setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 220);
            }, 3400);
        },

        switchSubscriber: function (subId) {
            if (!subId) return;
            var u = new URL(g.location.href);
            u.searchParams.set('switch_org', subId);
            u.searchParams.set('switch_sub', subId);
            g.location.href = u.toString();
        },

        get: function (endpoint, params) {
            var q = new URLSearchParams(params || {});
            if (this.cfg.subscriberId && !q.has('subscriber_id')) {
                q.set('subscriber_id', this.cfg.subscriberId);
            }
            return fetch(this.cfg.ajaxBase + endpoint + '?' + q.toString(), {
                credentials: 'same-origin'
            }).then(function (r) { return r.json(); });
        },

        post: function (endpoint, data) {
            var fd;
            if (data instanceof FormData) {
                fd = data;
            } else {
                fd = new FormData();
                Object.keys(data || {}).forEach(function (k) {
                    var v = data[k];
                    if (typeof v === 'object' && v !== null) {
                        fd.append(k, JSON.stringify(v));
                    } else if (v !== undefined && v !== null) {
                        fd.append(k, v);
                    }
                });
            }
            if (!fd.has('csrf_token')) fd.append('csrf_token', this.cfg.csrf || '');
            if (this.cfg.subscriberId && !fd.has('subscriber_id')) fd.append('subscriber_id', this.cfg.subscriberId);

            return fetch(this.cfg.ajaxBase + endpoint, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin'
            }).then(function (r) { return r.json(); });
        },

        openModal: function (id) {
            var m = qs(id);
            if (m) m.classList.remove('hidden');
        },

        closeModal: function (id) {
            var m = qs(id);
            if (m) m.classList.add('hidden');
        },

        statusBadge: function (status) {
            var map = {
                paid:           'bg-emerald-500/15 text-emerald-500 border border-emerald-500/25',
                advance_paid:   'bg-teal-500/15 text-teal-400 border border-teal-500/25',
                partially_paid: 'bg-amber-500/15 text-amber-500 border border-amber-500/25',
                pending:        'bg-sky-500/15 text-sky-400 border border-sky-500/25',
                overdue:        'bg-rose-500/15 text-rose-500 border border-rose-500/25',
                vacant:         'bg-emerald-500/15 text-emerald-500 border border-emerald-500/25',
                occupied:       'bg-indigo-500/15 text-indigo-400 border border-indigo-500/25',
                reserved:       'bg-amber-500/15 text-amber-500 border border-amber-500/25',
                maintenance:    'bg-rose-500/15 text-rose-500 border border-rose-500/25',
                active:         'bg-emerald-500/15 text-emerald-500 border border-emerald-500/25',
                moved_out:      'bg-slate-500/15 text-slate-400 border border-slate-500/25',
                archived:       'bg-slate-500/15 text-slate-400 border border-slate-500/25'
            };
            var cls = map[status] || 'bg-slate-500/15 text-slate-400';
            return '<span class="tm-badge ' + cls + '">' + this.esc(String(status || '').replace(/_/g, ' ')) + '</span>';
        },

        exportTableCsv: function (filename, headers, rows) {
            var lines = [];
            function csvCell(c) {
                var str = String(c === null || c === undefined ? '' : c).replace(/"/g, '""');
                return '"' + str + '"';
            }
            lines.push(headers.map(csvCell).join(','));
            rows.forEach(function (r) { lines.push(r.map(csvCell).join(',')); });
            var blob = new Blob(["\uFEFF" + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
            var url = URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url;
            a.download = filename || 'tenant_report.csv';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
        },

        /**
         * Shared Visual Property -> Floor -> Search -> Tap Room Card Picker
         * Replaces painful long <select> dropdowns during renter registration & allocation.
         */
        mountVisualRoomPicker: function (opts) {
            var self = this;
            var host = typeof opts.container === 'string' ? qs(opts.container) : opts.container;
            if (!host) return null;

            var rooms = opts.rooms || [];
            var allowEmpty = !!opts.allowEmpty;
            var selectedId = Number(opts.selectedRoomId || 0);
            var activeProp = 0;
            var activeFloor = 0;
            var query = '';

            // If preselected room exists, auto-focus its property/floor
            if (selectedId > 0) {
                var pre = rooms.find(function (r) { return Number(r.id) === selectedId; });
                if (pre) {
                    activeProp = Number(pre.property_id || 0);
                    activeFloor = Number(pre.floor_id || 0);
                }
            }

            function uniqueBy(arr, idKey, lblKey) {
                var seen = {}, out = [];
                arr.forEach(function (item) {
                    var k = Number(item[idKey]);
                    if (k && !seen[k]) {
                        seen[k] = true;
                        out.push({ id: k, name: item[lblKey] });
                    }
                });
                return out;
            }

            function render() {
                var props = uniqueBy(rooms, 'property_id', 'property_name');
                var floorsPool = rooms.filter(function (r) { return !activeProp || Number(r.property_id) === activeProp; });
                var floors = uniqueBy(floorsPool, 'floor_id', 'floor_name');

                var q = query.trim().toLowerCase();
                var visible = rooms.filter(function (r) {
                    if (activeProp && Number(r.property_id) !== activeProp) return false;
                    if (activeFloor && Number(r.floor_id) !== activeFloor) return false;
                    if (q && (String(r.room_number) + ' ' + String(r.property_name) + ' ' + String(r.floor_name) + ' ' + String(r.room_type)).toLowerCase().indexOf(q) === -1) return false;
                    return true;
                });

                var selRoom = rooms.find(function (r) { return Number(r.id) === selectedId; });

                var propPills = '<button type="button" class="tm-vp-prop px-2.5 py-1.5 rounded-xl border text-[11px] font-bold whitespace-nowrap ' + (!activeProp ? 'bg-emerald-600 text-white border-emerald-600' : 'border-[var(--glass-border)]') + '" data-pid="0">All Properties (' + rooms.length + ')</button>' +
                    props.map(function (p) {
                        var on = activeProp === p.id;
                        return '<button type="button" class="tm-vp-prop px-2.5 py-1.5 rounded-xl border text-[11px] font-bold whitespace-nowrap ' + (on ? 'bg-emerald-600 text-white border-emerald-600' : 'border-[var(--glass-border)]') + '" data-pid="' + p.id + '">' + self.esc(p.name) + '</button>';
                    }).join('');

                var floorPills = '<button type="button" class="tm-vp-floor px-2.5 py-1 rounded-lg border text-[10px] font-bold whitespace-nowrap ' + (!activeFloor ? 'bg-indigo-600 text-white border-indigo-600' : 'border-[var(--glass-border)]') + '" data-fid="0">All Floors</button>' +
                    floors.map(function (f) {
                        var on = activeFloor === f.id;
                        return '<button type="button" class="tm-vp-floor px-2.5 py-1 rounded-lg border text-[10px] font-bold whitespace-nowrap ' + (on ? 'bg-indigo-600 text-white border-indigo-600' : 'border-[var(--glass-border)]') + '" data-fid="' + f.id + '">' + self.esc(f.name) + '</button>';
                    }).join('');

                var cardsHtml = visible.length ? visible.map(function (rm) {
                    var isSel = Number(rm.id) === selectedId;
                    return '<button type="button" class="tm-vp-room text-left p-2.5 rounded-xl border transition-all ' +
                        (isSel
                            ? 'bg-emerald-600/15 border-emerald-500 ring-2 ring-emerald-500/40'
                            : 'bg-[var(--sidebar-bg)] border-[var(--glass-border)] hover:border-emerald-500/50') + '" data-rid="' + rm.id + '">' +
                        '<div class="flex items-center justify-between gap-1">' +
                            '<span class="text-sm font-black text-[var(--text-primary)]">' + self.esc(rm.room_number) + '</span>' +
                            (isSel ? '<i class="fas fa-check-circle text-emerald-500 text-xs"></i>' : '') +
                        '</div>' +
                        '<div class="text-[10px] text-[var(--text-secondary)] truncate">' + self.esc(rm.floor_name) + ' &bull; ' + self.esc(rm.room_type) + '</div>' +
                        '<div class="text-xs font-mono font-bold text-emerald-500 mt-1">' + self.fmtMoney(rm.monthly_rent) + '</div>' +
                    '</button>';
                }).join('') : '<div class="col-span-full py-5 text-center text-xs text-[var(--text-secondary)]">No vacant rooms match your filter.</div>';

                host.innerHTML =
                    '<div class="space-y-2.5">' +
                        (selRoom
                            ? '<div class="flex items-center justify-between gap-2 p-2.5 rounded-xl bg-emerald-500/15 border border-emerald-500/30 text-xs">' +
                                '<span><i class="fas fa-door-open text-emerald-500 mr-1.5"></i>Selected: <strong>' + self.esc(selRoom.property_name + ' • ' + selRoom.floor_name + ' • Room ' + selRoom.room_number) + '</strong> (' + self.fmtMoney(selRoom.monthly_rent) + '/mo)</span>' +
                                (allowEmpty ? '<button type="button" class="tm-vp-clear text-[11px] font-bold text-rose-500 px-2">Clear</button>' : '') +
                              '</div>'
                            : '<div class="text-[11px] text-[var(--text-secondary)]">Tap a property/floor below and pick a vacant room tile:</div>') +
                        '<div class="flex items-center gap-1.5 overflow-x-auto pb-1 tm-scroll">' + propPills + '</div>' +
                        '<div class="flex flex-wrap items-center justify-between gap-2">' +
                            '<div class="flex items-center gap-1.5 overflow-x-auto pb-1 tm-scroll flex-1">' + floorPills + '</div>' +
                            '<input type="search" class="tm-vp-search tm-input !py-1.5 !text-xs !w-full sm:!w-44" placeholder="Find room #..." value="' + self.esc(query) + '">' +
                        '</div>' +
                        '<div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2 max-h-52 overflow-y-auto tm-scroll p-0.5">' + cardsHtml + '</div>' +
                    '</div>';

                host.querySelectorAll('.tm-vp-prop').forEach(function (b) {
                    b.onclick = function () { activeProp = Number(b.dataset.pid); activeFloor = 0; render(); };
                });
                host.querySelectorAll('.tm-vp-floor').forEach(function (b) {
                    b.onclick = function () { activeFloor = Number(b.dataset.fid); render(); };
                });
                var sr = host.querySelector('.tm-vp-search');
                if (sr) {
                    sr.oninput = function () {
                        query = sr.value;
                        var pos = sr.selectionStart;
                        render();
                        var sr2 = host.querySelector('.tm-vp-search');
                        if (sr2) { sr2.focus(); try { sr2.setSelectionRange(pos, pos); } catch (e) {} }
                    };
                }
                var clr = host.querySelector('.tm-vp-clear');
                if (clr) {
                    clr.onclick = function () {
                        selectedId = 0;
                        if (opts.onSelect) opts.onSelect(null);
                        render();
                    };
                }
                host.querySelectorAll('.tm-vp-room').forEach(function (b) {
                    b.onclick = function () {
                        selectedId = Number(b.dataset.rid);
                        var rm = rooms.find(function (x) { return Number(x.id) === selectedId; }) || null;
                        if (opts.onSelect) opts.onSelect(rm);
                        render();
                    };
                });
            }

            render();
            return {
                setRooms: function (newRooms, keepSelectionId) {
                    rooms = newRooms || [];
                    if (keepSelectionId !== undefined) selectedId = Number(keepSelectionId || 0);
                    render();
                },
                getSelectedId: function () { return selectedId; }
            };
        }
    };

    // Translate text inserted by page-specific AJAX renderers as well as initial markup.
    if (typeof MutationObserver !== 'undefined' && document.documentElement) {
        var tmLangObserver = new MutationObserver(function (records) {
            if (!g.TmApp || g.TmApp.lang !== 'hi') return;
            records.forEach(function (record) {
                record.addedNodes && record.addedNodes.forEach(function (node) {
                    if (node.nodeType === 1) tmTranslateLegacyText(node);
                    else if (node.nodeType === 3) {
                        var original = node.nodeValue || '';
                        var key = original.replace(/\s+/g, ' ').trim();
                        if (Object.prototype.hasOwnProperty.call(TM_TEXT_HI, key)) {
                            tmOriginalText.set(node, original);
                            node.nodeValue = original.replace(key, TM_TEXT_HI[key]);
                        }
                    }
                });
            });
        });
        tmLangObserver.observe(document.documentElement, { childList: true, subtree: true });
    }
})(window);
