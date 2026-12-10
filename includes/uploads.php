<?php
/**
 * admin/tenant_management/includes/uploads.php
 * Private Upload & Secure Document Storage for Tenant Management.
 * Blocks direct public HTTP access via .htaccess and validates MIME/size strictly.
 */

if (!defined('TM_UPLOADS_LOADED')) {
    define('TM_UPLOADS_LOADED', true);

    function tm_upload_base_dir(): string
    {
        $base = dirname(__DIR__) . '/uploads';
        if (!is_dir($base)) {
            @mkdir($base, 0750, true);
        }
        $htaccess = $base . '/.htaccess';
        if (!file_exists($htaccess)) {
            @file_put_contents(
                $htaccess,
                "Order allow,deny\nDeny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
            );
        }
        $indexFile = $base . '/index.php';
        if (!file_exists($indexFile)) {
            @file_put_contents($indexFile, "<?php http_response_code(403); exit;\n");
        }
        return $base;
    }

    function tm_handle_upload(array $file, int $subscriberId, string $bucket, array $allowedMimes, int $maxBytes = 8388608): array
    {
        if (empty($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'No valid file uploaded (code ' . (int)($file['error'] ?? -1) . ').'];
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > $maxBytes) {
            return ['ok' => false, 'error' => 'File exceeds allowed size limit (' . round($maxBytes / 1048576, 1) . ' MB).'];
        }
        $tmpName = (string)($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            return ['ok' => false, 'error' => 'Invalid upload source.'];
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string)finfo_file($finfo, $tmpName) : '';
        if ($finfo) finfo_close($finfo);

        if (!isset($allowedMimes[$mime])) {
            return ['ok' => false, 'error' => 'Unsupported file format (' . htmlspecialchars($mime) . ').'];
        }

        $ext = $allowedMimes[$mime];
        $safeBucket = preg_replace('/[^a-z0-9_-]/i', '', $bucket) ?: 'misc';
        $base = tm_upload_base_dir();
        $relDir = "sub_{$subscriberId}/{$safeBucket}";
        $absDir = $base . '/' . $relDir;
        if (!is_dir($absDir) && !@mkdir($absDir, 0750, true)) {
            return ['ok' => false, 'error' => 'Failed to create upload directory.'];
        }

        $filename = $safeBucket . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $relPath  = $relDir . '/' . $filename;
        $absPath  = $absDir . '/' . $filename;

        if (!move_uploaded_file($tmpName, $absPath)) {
            return ['ok' => false, 'error' => 'Could not store uploaded file securely.'];
        }

        return [
            'ok'            => true,
            'rel_path'      => $relPath,
            'abs_path'      => $absPath,
            'original_name' => basename((string)($file['name'] ?? $filename)),
            'mime_type'     => $mime,
            'file_size'     => $size,
        ];
    }

    function tm_image_mimes(): array
    {
        return [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];
    }

    function tm_document_mimes(): array
    {
        return [
            'application/pdf' => 'pdf',
            'image/jpeg'      => 'jpg',
            'image/png'       => 'png',
            'image/webp'      => 'webp',
        ];
    }

    function tm_delete_uploaded_rel(?string $relPath): void
    {
        if (!$relPath) return;
        $clean = ltrim(str_replace(['..', '\\'], ['', '/'], $relPath), '/');
        if ($clean === '') return;
        $abs = tm_upload_base_dir() . '/' . $clean;
        if (is_file($abs)) {
            @unlink($abs);
        }
    }

    function tm_delete_subscriber_uploads(int $subscriberId): int
    {
        $dir = tm_upload_base_dir() . '/sub_' . $subscriberId;
        return tm_rrmdir($dir);
    }

    function tm_rrmdir(string $dir): int
    {
        if (!is_dir($dir)) return 0;
        $removed = 0;
        $items = @scandir($dir);
        if (is_array($items)) {
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') continue;
                $path = $dir . '/' . $item;
                if (is_dir($path)) {
                    $removed += tm_rrmdir($path);
                } elseif (is_file($path)) {
                    if (@unlink($path)) $removed++;
                }
            }
        }
        @rmdir($dir);
        return $removed;
    }
}
