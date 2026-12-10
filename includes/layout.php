<?php
/**
 * admin/tenant_management/includes/layout.php
 * Shared SaaS Module Bootstrapper, Navigation Ribbon, Dark/Light Theme Vars,
 * AJAX-Shell Compatibility & Standalone Mode Support.
 */

if (!defined('TM_LAYOUT_LOADED')) {
    define('TM_LAYOUT_LOADED', true);

    require_once __DIR__ . '/security.php';
    require_once __DIR__ . '/../migrations/schema.php';

    function tm_web_base(): string
    {
        static $cached = null;
        if ($cached !== null) return $cached;
        $projectRoot = realpath(__DIR__ . '/../../../');
        $webBase = '/';
        if ($projectRoot && !empty($_SERVER['DOCUMENT_ROOT'])) {
            $docRoot  = rtrim(str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT']), '/');
            $projPath = rtrim(str_replace('\\', '/', $projectRoot), '/');
            if ($docRoot !== '' && stripos($projPath, $docRoot) === 0) {
                $rel = substr($projPath, strlen($docRoot));
                if ($rel !== '' && $rel !== false) {
                    $segs = array_filter(explode('/', trim($rel, '/')), static fn($s) => $s !== '');
                    $webBase = '/' . implode('/', array_map('rawurlencode', $segs)) . '/';
                }
            }
        }
        if ($webBase === '/' && !empty($_SERVER['SCRIPT_NAME'])) {
            $sn = str_replace('\\', '/', (string)$_SERVER['SCRIPT_NAME']);
            if (preg_match('#^(.*?)/admin/tenant_management/#i', $sn, $m)) {
                $webBase = rtrim($m[1], '/') . '/';
            }
        }
        $cached = $webBase;
        return $cached;
    }

    function tm_is_embedded(string $entryFile): bool
    {
        if (defined('ADMIN_SHELL_INCLUDED') || !empty($GLOBALS['tm_force_embedded'])) {
            return true;
        }
        $script = (string)($_SERVER['SCRIPT_FILENAME'] ?? '');
        if ($script === '') return false;
        $realScript = realpath($script) ?: str_replace('\\', '/', $script);
        $realEntry  = realpath($entryFile) ?: str_replace('\\', '/', $entryFile);
        return strcasecmp(str_replace('\\', '/', $realScript), str_replace('\\', '/', $realEntry)) !== 0;
    }

    function tm_nav_href(string $slug, array $extraQuery = []): string
    {
        $map = [
            'tm_dashboard'       => 'index.php',
            'tm_subscribers'     => 'subscribers.php',
            'tm_properties'      => 'properties.php',
            'tm_floors'          => 'floors.php',
            'tm_rooms'           => 'rooms.php',
            'tm_renters'         => 'renters.php',
            'tm_renter_profile'  => 'renter_profile.php',
            'tm_allocations'     => 'allocations.php',
            'tm_rent_management' => 'rent_management.php',
            'tm_unpaid_rooms'    => 'unpaid_rooms.php',
            'tm_settlement'      => 'settlement.php',
            'tm_electricity'     => 'electricity.php',
            'tm_charges'         => 'additional_charges.php',
            'tm_rent_history'    => 'rent_history.php',
            'tm_receipts'        => 'receipts.php',
            'tm_reports'         => 'reports.php',
            'tm_settings'        => 'settings.php',
            'tm_audit_logs'      => 'audit_logs.php',
            'tm_data_management' => 'data_management.php',
            'tm_api_management'  => 'api_management.php',
            'tm_instructions'    => 'instructions.php',
        ];
        $qs = $extraQuery ? ('&' . http_build_query($extraQuery)) : '';
        $s = htmlspecialchars($slug, ENT_QUOTES, 'UTF-8');
        if (!empty($GLOBALS['tm_embedded'])) {
            $url = '?page=' . $s . $qs;
            return 'href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" onclick="if(window.loadAjaxContent){event.preventDefault();window.loadAjaxContent(\'' . $s . '\',\'' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '\');}"';
        }
        $file = ($map[$slug] ?? 'index.php') . ($extraQuery ? ('?' . http_build_query($extraQuery)) : '');
        return 'href="' . htmlspecialchars($file, ENT_QUOTES, 'UTF-8') . '"';
    }

    /**
     * Boot page: DB connection, session/role auth, schema init, subscriber resolution,
     * and standalone HTML header if accessed directly outside admin/index.php.
     */
    function tm_page_boot(string $entryFile, string $pageTitle = 'Tenant Management', bool $superadminOnly = false): array
    {
        tm_ensure_session();
        $isEmbedded = tm_is_embedded($entryFile);
        $GLOBALS['tm_embedded'] = $isEmbedded;

        global $pdo, $conn;
        if (!isset($pdo) || !($pdo instanceof PDO)) {
            $dbPath = realpath(__DIR__ . '/../../../db_connect.php');
            if ($dbPath && file_exists($dbPath)) {
                require_once $dbPath;
            } else {
                die("<div class='p-6 text-rose-500 font-bold'>Database connection error.</div>");
            }
        }

        if (!$isEmbedded && tm_current_user_id() === '') {
            $loginUrl = tm_web_base() . 'login.php';
            if (!headers_sent()) header('Location: ' . $loginUrl);
            echo '<meta http-equiv="refresh" content="0;url=' . htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8') . '">';
            exit;
        }

        if ($superadminOnly) {
            tm_require_superadmin(false);
        } else {
            tm_require_login(false);
        }

        tm_init_schema($pdo);

        // Enforce subscriber_status gate for tenant users
        $subscriberId = tm_resolve_subscriber_id($pdo, false);
        $subscriberRow = null;
        if ($subscriberId) {
            try {
                $stO = $pdo->prepare("SELECT id, name, business_type, validity_date, subscriber_status FROM organizations WHERE id = ?");
                $stO->execute([$subscriberId]);
                $subscriberRow = $stO->fetch(PDO::FETCH_ASSOC) ?: null;
            } catch (Throwable $e) {
                $stO = $pdo->prepare("SELECT id, name, business_type, validity_date FROM organizations WHERE id = ?");
                $stO->execute([$subscriberId]);
                $subscriberRow = $stO->fetch(PDO::FETCH_ASSOC) ?: null;
            }

            if (!tm_is_superadmin() && $subscriberRow) {
                $subState = strtolower((string)($subscriberRow['subscriber_status'] ?? 'active'));
                if ($subState === 'suspended' || $subState === 'on_hold') {
                    echo "<div class='p-8 max-w-xl mx-auto mt-10 rounded-2xl border border-rose-500/30 bg-rose-500/10 text-center text-rose-500 font-bold'>Your Tenant Management subscription is currently " . htmlspecialchars(str_replace('_', ' ', $subState)) . ". Please contact platform administration.</div>";
                    if (!$isEmbedded) echo '</body></html>';
                    exit;
                }
            }
        }

        $webBase = tm_web_base();
        if (!$isEmbedded) {
            echo '<!DOCTYPE html>
<html lang="en" class="dark scroll-smooth">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>' . htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') . ' | Vivasha Tenant Management</title>
<script src="https://cdn.tailwindcss.com"></script>
<script>
tailwind.config = { darkMode: "class" };
(function(){
    var th = localStorage.getItem("theme");
    if (!th) {
        try {
            var gt = JSON.parse(localStorage.getItem("vivasha_global_theme") || "{}");
            if (gt && gt.color_mode) th = gt.color_mode;
        } catch (e) {}
    }
    if (th === "light") { document.documentElement.classList.remove("dark"); }
    else if (th === "dark") { document.documentElement.classList.add("dark"); }
})();
</script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<style>
:root { --bg-color:#f8fafc; --sidebar-bg:#ffffff; --text-primary:#1e293b; --text-secondary:#64748b; --glass-border:#e2e8f0; --glass-bg:#f1f5f9; }
html.dark { --bg-color:#020617; --sidebar-bg:#0b1120; --text-primary:#f1f5f9; --text-secondary:#94a3b8; --glass-border:#1e293b; --glass-bg:#111827; }
body { margin:0; font-family:"Inter",sans-serif; background:var(--bg-color); color:var(--text-primary); }
</style>
</head>
<body class="min-h-screen bg-[var(--bg-color)] text-[var(--text-primary)]">
<div class="max-w-[1440px] mx-auto p-4 md:p-6">';
        } else {
            // Ensure Chart.js is available when loaded inside admin/index.php AJAX shell
            echo '<script>if(typeof window.Chart==="undefined"){var s=document.createElement("script");s.src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js";document.head.appendChild(s);}</script>';
        }

        echo '<link rel="stylesheet" href="' . htmlspecialchars($webBase . 'admin/tenant_management/assets/css/tenant.css?v=1.2', ENT_QUOTES, 'UTF-8') . '">';
        echo '<script src="' . htmlspecialchars($webBase . 'admin/tenant_management/assets/js/tenant_app.js?v=1.1', ENT_QUOTES, 'UTF-8') . '"></script>';

        return [
            'embedded'      => $isEmbedded,
            'subscriber_id' => $subscriberId,
            'subscriber'    => $subscriberRow,
            'is_superadmin' => tm_is_superadmin(),
            'csrf'          => tm_csrf_token(),
            'web_base'      => $webBase,
            'ajax_base'     => $webBase . 'admin/tenant_management/ajax/',
        ];
    }

    function tm_render_nav(string $activeSlug, array $ctx): void
    {
        $isSuper = !empty($ctx['is_superadmin']);
        $subName = $ctx['subscriber']['name'] ?? ($ctx['subscriber_id'] ? ('Subscriber #' . $ctx['subscriber_id']) : 'No Tenant Selected');
        $tabs = [
            'tm_dashboard'       => ['Dashboard', 'fa-chart-pie', 'nav_dashboard'],
            'tm_properties'      => ['Properties', 'fa-building', 'nav_properties'],
            'tm_floors'          => ['Floors', 'fa-layer-group', 'nav_floors'],
            'tm_rooms'           => ['Rooms', 'fa-door-open', 'nav_rooms'],
            'tm_renters'         => ['Renters', 'fa-users', 'nav_renters'],
            'tm_allocations'     => ['Allocations', 'fa-key', 'nav_allocations'],
            'tm_rent_management' => ['Rent Ledger', 'fa-file-invoice-dollar', 'nav_rent_ledger'],
            'tm_electricity'     => ['Electricity', 'fa-bolt', 'nav_electricity'],
            'tm_charges'         => ['Charges', 'fa-receipt', 'nav_charges'],
            'tm_rent_history'    => ['History', 'fa-clock-rotate-left', 'nav_history'],
            'tm_receipts'        => ['Receipts', 'fa-receipt', 'nav_receipts'],
            'tm_reports'         => ['Reports', 'fa-chart-bar', 'nav_reports'],
            'tm_settings'        => ['Settings', 'fa-sliders', 'nav_settings'],
        ];
        if ($isSuper || in_array(tm_current_role(), ['admin','tenantowner'], true)) {
            $tabs['tm_audit_logs'] = ['Audit Logs', 'fa-shield-halved', 'nav_audit_logs'];
        }
        if ($isSuper) {
            $tabs = ['tm_subscribers' => ['Subscribers', 'fa-users-gear', 'nav_subscribers']] + $tabs + [
                'tm_data_management' => ['Data Cleanup', 'fa-database', 'nav_data'],
                'tm_api_management'  => ['API & Sync', 'fa-plug-circle-bolt', 'nav_api_manager'],
                'tm_instructions'    => ['Flutter Guide', 'fa-book-open', 'nav_flutter_guide'],
            ];
        }

        $subList = [];
        if ($isSuper) {
            global $pdo;
            try {
                $subList = $pdo->query("SELECT id, name FROM organizations WHERE business_type = 'tenants' ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable $e) {}
        }

        // Keep the desktop tab strip scrollable without displaying a scrollbar.
        // This prevents the scrollbar track from adding visual height/misalignment.
        echo '<style>.tm-nav-strip{scrollbar-width:none;-ms-overflow-style:none;overscroll-behavior-x:contain;-webkit-overflow-scrolling:touch}.tm-nav-strip::-webkit-scrollbar{display:none!important;width:0!important;height:0!important}.tm-nav-strip>.tm-nav-pill{flex:0 0 auto;white-space:nowrap}</style>';
        echo '<div class="tm-header-card !p-2.5 sm:!p-3.5 mb-3 sm:mb-5">';
        echo '  <div class="flex items-center justify-between gap-2">';
        echo '    <div class="flex-1 min-w-0">';
        echo '      <div class="md:hidden">';
        echo '        <select aria-label="Jump to Tenant section" onchange="if(this.value){if(window.loadAjaxContent&&this.dataset.embedded===\'1\'){var u=\'?page=\'+this.value;window.loadAjaxContent(this.value,u);}else{window.location.href=this.options[this.selectedIndex].dataset.href;}}" data-embedded="' . (!empty($ctx['embedded']) ? '1' : '0') . '" class="tm-input font-bold !py-2">';
        $navFileMap = [
            'tm_dashboard' => 'index.php', 'tm_subscribers' => 'subscribers.php', 'tm_properties' => 'properties.php',
            'tm_floors' => 'floors.php', 'tm_rooms' => 'rooms.php', 'tm_renters' => 'renters.php',
            'tm_allocations' => 'allocations.php', 'tm_rent_management' => 'rent_management.php',
            'tm_electricity' => 'electricity.php', 'tm_charges' => 'additional_charges.php',
            'tm_rent_history' => 'rent_history.php', 'tm_receipts' => 'receipts.php', 'tm_reports' => 'reports.php',
            'tm_settings' => 'settings.php', 'tm_audit_logs' => 'audit_logs.php', 'tm_data_management' => 'data_management.php',
            'tm_api_management' => 'api_management.php', 'tm_instructions' => 'instructions.php',
        ];
        foreach ($tabs as $slug => [$lbl, $ico, $i18nKey]) {
            $sel = ($slug === $activeSlug) ? ' selected' : '';
            $href = $navFileMap[$slug] ?? 'index.php';
            echo '<option value="' . htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') . '" data-href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" data-tm-i18n="' . htmlspecialchars($i18nKey, ENT_QUOTES, 'UTF-8') . '"' . $sel . '>' . htmlspecialchars($lbl, ENT_QUOTES, 'UTF-8') . '</option>';
        }
        echo '        </select>';
        echo '      </div>';
        echo '      <div class="hidden md:flex min-w-0 items-center gap-1.5 overflow-x-auto overflow-y-hidden whitespace-nowrap tm-nav-strip">';
        foreach ($tabs as $slug => [$lbl, $ico, $i18nKey]) {
            $cls = ($slug === $activeSlug) ? 'tm-nav-pill is-active' : 'tm-nav-pill';
            echo '<a ' . tm_nav_href($slug) . ' class="' . $cls . ' shrink-0 whitespace-nowrap"><i class="fas ' . htmlspecialchars($ico, ENT_QUOTES, 'UTF-8') . '"></i><span data-tm-i18n="' . htmlspecialchars($i18nKey, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($lbl, ENT_QUOTES, 'UTF-8') . '</span></a>';
        }
        echo '      </div>';
        echo '    </div>';

        echo '    <div class="flex items-center gap-2 shrink-0">';
        if ($isSuper && !empty($subList)) {
            $currSid = (int)($ctx['subscriber_id'] ?? 0);
            echo '<select id="tm-super-sub-switch" onchange="window.TmApp && window.TmApp.switchSubscriber(this.value)" class="hidden sm:block tm-input text-xs font-bold !w-auto min-w-[150px] !py-1.5">';
            foreach ($subList as $subItem) {
                $sel = ((int)$subItem['id'] === $currSid) ? ' selected' : '';
                echo '<option value="' . (int)$subItem['id'] . '"' . $sel . '>' . htmlspecialchars($subItem['name']) . '</option>';
            }
            echo '</select>';
        }
        if (empty($ctx['embedded'])) {
            echo '<a href="' . htmlspecialchars($ctx['web_base'] . 'admin/index.php?page=' . $activeSlug, ENT_QUOTES, 'UTF-8') . '" class="hidden sm:inline-flex tm-nav-pill !py-1.5"><i class="fas fa-arrow-left"></i><span data-tm-i18n="admin_console">Admin Console</span></a>';
        }
        echo '      <div id="tm-lang-toggle" class="inline-flex items-center rounded-xl border border-[var(--glass-border)] bg-[var(--bg-color)] p-0.5 text-[11px] font-black shrink-0" role="group" aria-label="Language Switcher">';
        echo '        <button type="button" data-tm-lang-btn="en" onclick="window.TmApp && window.TmApp.setLang(\'en\')" class="px-2.5 py-1 rounded-lg transition bg-emerald-600 text-white">EN</button>';
        echo '        <button type="button" data-tm-lang-btn="hi" onclick="window.TmApp && window.TmApp.setLang(\'hi\')" class="px-2.5 py-1 rounded-lg transition text-[var(--text-secondary)]">हिंदी</button>';
        echo '      </div>';
        echo '    </div>';
        echo '  </div>';
        if ($isSuper && !empty($subList)) {
            $currSid = (int)($ctx['subscriber_id'] ?? 0);
            echo '  <div class="sm:hidden mt-2">';
            echo '    <select onchange="window.TmApp && window.TmApp.switchSubscriber(this.value)" class="tm-input text-xs font-bold w-full !py-1.5">';
            foreach ($subList as $subItem) {
                $sel = ((int)$subItem['id'] === $currSid) ? ' selected' : '';
                echo '<option value="' . (int)$subItem['id'] . '"' . $sel . '>Tenant: ' . htmlspecialchars($subItem['name']) . '</option>';
            }
            echo '    </select>';
            echo '  </div>';
        }
        echo '</div>';
    }

    function tm_page_footer(array $ctx): void
    {
        if (empty($ctx['embedded'])) {
            echo '</div></body></html>';
        }
    }
}
