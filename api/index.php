<?php
/**
 * admin/tenant_management/api/index.php
 * REST API Front Controller & Router for Vivasha Tenant Management + Flutter Offline-Sync App.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/common/response.php';
require_once __DIR__ . '/common/middleware.php';
require_once __DIR__ . '/common/route_registry.php';

// Domain business engines
require_once __DIR__ . '/../includes/allocation_helpers.php';
require_once __DIR__ . '/../includes/finance_engine.php';
require_once __DIR__ . '/../includes/uploads.php';

// Handlers
require_once __DIR__ . '/auth/handler.php';
require_once __DIR__ . '/dashboard/handler.php';
require_once __DIR__ . '/properties/handler.php';
require_once __DIR__ . '/units/handler.php';
require_once __DIR__ . '/tenants/handler.php';
require_once __DIR__ . '/agreements/handler.php';
require_once __DIR__ . '/payments/handler.php';
require_once __DIR__ . '/expenses/handler.php';
require_once __DIR__ . '/documents/handler.php';
require_once __DIR__ . '/reports/handler.php';
require_once __DIR__ . '/notifications/handler.php';
require_once __DIR__ . '/common/settings_handler.php';
require_once __DIR__ . '/sync/handler.php';

function tm_api_parse_route(?string $explicitRoute = null): array
{
    if ($explicitRoute !== null) {
        $raw = $explicitRoute;
    } elseif (isset($_GET['route'])) {
        $raw = (string)$_GET['route'];
    } else {
        $uri  = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
        $self = dirname(str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '')));
        if ($self !== '' && $self !== '/' && strpos($uri, $self) === 0) {
            $raw = substr($uri, strlen($self));
        } else {
            $pos = strpos($uri, '/api/');
            $raw = $pos !== false ? substr($uri, $pos + 5) : $uri;
        }
    }

    $clean = trim(str_replace('\\', '/', $raw), '/');
    if (strpos($clean, 'index.php') === 0) {
        $clean = trim(substr($clean, 9), '/');
    }
    $parts = $clean === '' ? [] : array_values(array_filter(explode('/', $clean), static fn($s) => $s !== ''));
    // Strip optional v1 / v2 prefix
    if (!empty($parts) && preg_match('/^v\d+$/i', $parts[0])) {
        array_shift($parts);
    }
    return $parts;
}

function tm_api_dispatch(PDO $pdo, ?string $explicitMethod = null, ?string $explicitRoute = null): void
{
    $GLOBALS['TM_API_START_TS'] = microtime(true);
    tm_api_send_cors();

    $method = strtoupper($explicitMethod ?? ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method === 'OPTIONS') {
        http_response_code(204);
        if (!empty($GLOBALS['TM_API_TEST_MODE'])) {
            throw new TmApiHaltedException(204, ['success' => true, 'message' => 'CORS preflight OK']);
        }
        exit;
    }

    tm_init_schema($pdo);
    $segments = tm_api_parse_route($explicitRoute);
    $resource = strtolower((string)($segments[0] ?? ''));

    try {
        if ($resource === '' || $resource === 'health') {
            $cfg = tm_api_get_config($pdo);
            tm_api_ok([
                'service'          => 'Vivasha Tenant Management API',
                'api_version'      => $cfg['api_version'] ?? TM_API_VERSION,
                'schema_version'   => $cfg['schema_version'] ?? TM_API_SCHEMA_VERSION,
                'is_api_enabled'   => (bool)($cfg['is_api_enabled'] ?? true),
                'maintenance_mode' => (bool)($cfg['maintenance_mode'] ?? false),
                'endpoints_count'  => count(tm_api_route_registry()),
            ], 'Tenant Management API Gateway ready.');
        }

        switch ($resource) {
            case 'auth':
                tm_api_handle_auth($pdo, $method, $segments);
                break;
            case 'dashboard':
                tm_api_handle_dashboard($pdo, $method, $segments);
                break;
            case 'properties':
            case 'floors':
                tm_api_handle_properties($pdo, $method, $segments);
                break;
            case 'units':
            case 'rooms':
                tm_api_handle_units($pdo, $method, $segments);
                break;
            case 'tenants':
            case 'renters':
                tm_api_handle_tenants($pdo, $method, $segments);
                break;
            case 'agreements':
            case 'allocations':
                tm_api_handle_agreements($pdo, $method, $segments);
                break;
            case 'payments':
                tm_api_handle_payments($pdo, $method, $segments);
                break;
            case 'charges':
            case 'expenses':
                tm_api_handle_expenses($pdo, $method, $segments);
                break;
            case 'documents':
                tm_api_handle_documents($pdo, $method, $segments);
                break;
            case 'reports':
                tm_api_handle_reports($pdo, $method, $segments);
                break;
            case 'notifications':
                tm_api_handle_notifications($pdo, $method, $segments);
                break;
            case 'settings':
                tm_api_handle_settings($pdo, $method, $segments);
                break;
            case 'sync':
                tm_api_handle_sync($pdo, $method, $segments);
                break;
            default:
                tm_api_error("Unknown API resource '/{$resource}'.", 404, 'ROUTE_NOT_FOUND');
        }
    } catch (TmApiHaltedException $e) {
        if (!empty($GLOBALS['TM_API_TEST_MODE'])) {
            throw $e;
        }
    } catch (Throwable $e) {
        tm_api_error('Server error: ' . $e->getMessage(), 500, 'INTERNAL_ERROR');
    }
}

// Auto-execute only when invoked via HTTP directly (not when included in CLI unit tests)
if (basename((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === 'index.php' && PHP_SAPI !== 'cli') {
    require_once __DIR__ . '/../../../db_connect.php';
    global $pdo;
    tm_api_dispatch($pdo);
}
