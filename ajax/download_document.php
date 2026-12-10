<?php
/**
 * admin/tenant_management/ajax/download_document.php
 * Authenticated, Subscriber-Isolated Private File Streamer for Renter IDs, Photos & Room Images.
 */

require_once __DIR__ . '/../../../db_connect.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/uploads.php';

global $pdo;
$subscriberId = tm_resolve_subscriber_id($pdo, false);
if (!$subscriberId) {
    http_response_code(403);
    die('Unauthorized.');
}

$docId = (int)($_GET['doc_id'] ?? 0);
$rel   = trim((string)($_GET['rel'] ?? ''));
$inline = !empty($_GET['inline']);

$absPath = '';
$mime    = 'application/octet-stream';
$dlName  = 'document';

if ($docId > 0) {
    $st = $pdo->prepare("SELECT * FROM tenants_renter_documents WHERE id = ? AND subscriber_id = ? LIMIT 1");
    $st->execute([$docId, $subscriberId]);
    $doc = $st->fetch(PDO::FETCH_ASSOC);
    if (!$doc) {
        http_response_code(404);
        die('Document not found or access denied.');
    }
    $cleanRel = ltrim(str_replace(['..', '\\'], ['', '/'], (string)$doc['file_path']), '/');
    // Double-check prefix matches sub_{subscriberId}/
    if (strpos($cleanRel, 'sub_' . $subscriberId . '/') !== 0) {
        http_response_code(403);
        die('Subscriber isolation check failed.');
    }
    $absPath = tm_upload_base_dir() . '/' . $cleanRel;
    $mime    = (string)($doc['mime_type'] ?: 'application/octet-stream');
    $dlName  = basename((string)($doc['original_name'] ?: $cleanRel));
} elseif ($rel !== '') {
    $cleanRel = ltrim(str_replace(['..', '\\'], ['', '/'], $rel), '/');
    if (strpos($cleanRel, 'sub_' . $subscriberId . '/') !== 0) {
        http_response_code(403);
        die('Access denied to cross-subscriber file.');
    }
    $absPath = tm_upload_base_dir() . '/' . $cleanRel;
    $finfo = is_file($absPath) ? finfo_open(FILEINFO_MIME_TYPE) : false;
    $mime  = $finfo ? (string)finfo_file($finfo, $absPath) : 'application/octet-stream';
    if ($finfo) finfo_close($finfo);
    $dlName = basename($cleanRel);
} else {
    http_response_code(400);
    die('Missing file identifier.');
}

if (!is_file($absPath) || !is_readable($absPath)) {
    http_response_code(404);
    die('File not found on disk.');
}

// Small cached thumbnails for renter avatars and room-list previews.
// This avoids downloading multi-megabyte original camera photos in compact lists.
$wantThumb = !empty($_GET['thumb']) && $inline;
if ($wantThumb) {
    $thumbMax = max(48, min(256, (int)($_GET['size'] ?? 112)));
    $cacheDir = tm_upload_base_dir() . '/sub_' . $subscriberId . '/.tm_photo_cache';
    if (!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);
    $cacheKey = hash('sha256', $absPath . '|' . (string)@filemtime($absPath) . '|' . (string)@filesize($absPath) . '|' . $thumbMax);
    $thumbPath = $cacheDir . '/' . $cacheKey . '.jpg';

    if (!is_file($thumbPath) || filesize($thumbPath) < 100) {
        if (class_exists('Imagick')) {
            try {
                $im = new Imagick($absPath);
                if ($im->getNumberImages() > 1) $im->setIteratorIndex(0);
                $im->thumbnailImage($thumbMax, $thumbMax, true, true);
                $im->setImageFormat('jpeg');
                $im->setImageCompressionQuality(78);
                $im->writeImage($thumbPath);
                $im->clear(); $im->destroy();
            } catch (Throwable $thumbError) {
                // Keep original available if the host's image library rejects this format.
            }
        } elseif (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
            $raw = @file_get_contents($absPath);
            $src = $raw !== false ? @imagecreatefromstring($raw) : false;
            if ($src) {
                $sw = imagesx($src); $sh = imagesy($src);
                if ($sw > 0 && $sh > 0) {
                    $scale = min(1, $thumbMax / max($sw, $sh));
                    $tw = max(1, (int)round($sw * $scale));
                    $th = max(1, (int)round($sh * $scale));
                    $dst = imagecreatetruecolor($tw, $th);
                    $white = imagecolorallocate($dst, 255, 255, 255);
                    imagefill($dst, 0, 0, $white);
                    imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $sw, $sh);
                    @imagejpeg($dst, $thumbPath, 78);
                    imagedestroy($dst);
                }
                imagedestroy($src);
            }
        }
    }

    if (is_file($thumbPath) && filesize($thumbPath) > 100) {
        $absPath = $thumbPath;
        $mime = 'image/jpeg';
        $dlName = 'profile-thumb.jpg';
    }
}
while (ob_get_level() > 0) {
    ob_end_clean();
}

$disp = $inline ? 'inline' : 'attachment';
header('Content-Type: ' . $mime);\nheader('Cache-Control: private, max-age=86400');\nheader('Vary: Accept-Encoding');
header('Content-Disposition: ' . $disp . '; filename="' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $dlName) . '"');
header('Content-Length: ' . filesize($absPath));
header('X-Content-Type-Options: nosniff');
readfile($absPath);
exit;
