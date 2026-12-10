<?php
/**
 * admin/tenant_management/api/common/response.php
 * Standardized JSON Envelope, Exception Trap, CORS Headers, Pagination & Request Parsing.
 */

if (!defined('TM_API_RESPONSE_LOADED')) {
    define('TM_API_RESPONSE_LOADED', true);

    function tm_api_send_cors(): void
    {
        if (headers_sent()) {
            return;
        }
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '*';
        header('Access-Control-Allow-Origin: ' . ($origin ?: '*'));
        header('Vary: Origin');
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Device-Id, X-App-Version, X-Subscriber-Id, X-Api-Key, X-Idempotency-Key');
        header('Access-Control-Max-Age: 86400');
        header('X-Content-Type-Options: nosniff');
    }

    function tm_api_meta(array $extra = []): array
    {
        return array_merge([
            'timestamp'      => gmdate('Y-m-d\TH:i:s\Z'),
            'api_version'    => defined('TM_API_VERSION') ? TM_API_VERSION : 'v1',
            'schema_version' => defined('TM_API_SCHEMA_VERSION') ? TM_API_SCHEMA_VERSION : '2026.12.1',
        ], $extra);
    }

    function tm_api_finish(array $payload, int $httpStatus = 200): void
    {
        if (isset($GLOBALS['tm_api_log_cb']) && is_callable($GLOBALS['tm_api_log_cb'])) {
            try {
                ($GLOBALS['tm_api_log_cb'])($httpStatus, $payload['error_code'] ?? '');
            } catch (Throwable $e) {
            }
            $GLOBALS['tm_api_log_cb'] = null;
        }

        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        if (!headers_sent()) {
            tm_api_send_cors();
            http_response_code($httpStatus);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (empty($GLOBALS['TM_API_TEST_MODE'])) {
            exit;
        }
        throw new TmApiHaltedException($payload, $httpStatus);
    }

    class TmApiHaltedException extends RuntimeException
    {
        public array $payload;
        public int $httpStatus;

        public function __construct(array $payload, int $httpStatus)
        {
            parent::__construct((string)($payload['message'] ?? ''), $httpStatus);
            $this->payload = $payload;
            $this->httpStatus = $httpStatus;
        }
    }

    function tm_api_ok($data = [], string $message = 'Operation completed successfully', int $status = 200, array $metaExtra = []): void
    {
        tm_api_finish([
            'success' => true,
            'message' => $message,
            'data'    => $data === null ? (object)[] : $data,
            'meta'    => tm_api_meta($metaExtra),
        ], $status);
    }

    function tm_api_error(string $message, int $status = 400, string $errorCode = 'BAD_REQUEST', $errors = null): void
    {
        $payload = [
            'success'    => false,
            'message'    => $message,
            'error_code' => $errorCode,
            'data'       => null,
            'meta'       => tm_api_meta(),
        ];
        if ($errors !== null) {
            $payload['errors'] = $errors;
        }
        tm_api_finish($payload, $status);
    }

    function tm_api_paginated(array $items, int $total, int $page, int $perPage, string $listKey = 'items', string $message = 'Fetched successfully', array $extraData = []): void
    {
        $lastPage = max(1, (int)ceil($total / max(1, $perPage)));
        $data = array_merge([$listKey => $items], $extraData);
        tm_api_ok($data, $message, 200, [
            'pagination' => [
                'total'        => $total,
                'per_page'     => $perPage,
                'current_page' => $page,
                'last_page'    => $lastPage,
                'has_more'     => $page < $lastPage,
            ],
        ]);
    }

    function tm_api_read_input(): array
    {
        if (!empty($_POST)) {
            return $_POST;
        }
        $raw = (string)($GLOBALS['TM_API_RAW_BODY'] ?? @file_get_contents('php://input'));
        if (trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    function tm_api_pagination_params(): array
    {
        $page    = max(1, (int)($_GET['page'] ?? $_GET['p'] ?? 1));
        $perPage = max(1, min(200, (int)($_GET['per_page'] ?? $_GET['limit'] ?? 25)));
        $offset  = ($page - 1) * $perPage;
        return [$page, $perPage, $offset];
    }

    function tm_api_clean_str($val, int $maxLen = 500): string
    {
        $s = trim(strip_tags((string)($val ?? '')));
        if (mb_strlen($s) > $maxLen) {
            $s = mb_substr($s, 0, $maxLen);
        }
        return $s;
    }
}
