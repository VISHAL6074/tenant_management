<?php
/**
 * admin/tenant_management/ajax/download_backup.php
 * Superadmin-Only ZIP Archive Download Endpoint.
 */

require_once __DIR__ . '/../../../db_connect.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/data_lifecycle.php';

tm_require_superadmin(false);

$file = basename((string)($_GET['file'] ?? ''));
if ($file === '' || !preg_match('/^[a-zA-Z0-9_.-]+\.zip$/', $file)) {
    http_response_code(400);
    die('Invalid backup filename.');
}

$abs = tm_export_dir() . '/' . $file;
if (!is_file($abs) || !is_readable($abs)) {
    http_response_code(404);
    die('Backup archive not found.');
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $file . '"');
header('Content-Length: ' . filesize($abs));
header('X-Content-Type-Options: nosniff');
readfile($abs);
exit;
