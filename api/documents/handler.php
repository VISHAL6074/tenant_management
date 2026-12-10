<?php
/**
 * admin/tenant_management/api/documents/handler.php
 * Renter Documents, Profile Photos & Room Photos Multipart / Base64 Upload & Authenticated Download API.
 */

function tm_api_store_document_payload(int $subscriberId, array $fileArr, ?string $base64, string $origName, string $bucket, array $allowedMimes, int $maxBytes = 8388608): array
{
    if (!empty($fileArr) && ($fileArr['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        return tm_handle_upload($fileArr, $subscriberId, $bucket, $allowedMimes, $maxBytes);
    }

    if ($base64 !== null && $base64 !== '') {
        if (preg_match('/^data:([^;]+);base64,(.*)$/s', $base64, $m)) {
            $base64 = $m[2];
        }
        $bin = base64_decode($base64, true);
        if ($bin === false || strlen($bin) === 0) {
            return ['ok' => false, 'error' => 'Invalid base64 payload.'];
        }
        if (strlen($bin) > $maxBytes) {
            return ['ok' => false, 'error' => 'File exceeds allowed size limit.'];
        }
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string)finfo_buffer($finfo, $bin) : '';
        if ($finfo) finfo_close($finfo);
        if (!isset($allowedMimes[$mime])) {
            return ['ok' => false, 'error' => 'Unsupported file MIME type (' . $mime . ').'];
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
        if (file_put_contents($absPath, $bin) === false) {
            return ['ok' => false, 'error' => 'Could not write decoded file.'];
        }
        return [
            'ok'            => true,
            'rel_path'      => $relPath,
            'abs_path'      => $absPath,
            'original_name' => basename($origName ?: $filename),
            'mime_type'     => $mime,
            'file_size'     => strlen($bin),
        ];
    }

    return ['ok' => false, 'error' => 'No file multipart field or base64 payload provided.'];
}

function tm_api_handle_documents(PDO $pdo, string $method, array $segments): void
{
    $ctx = tm_api_enforce_gates($pdo, 'documents', true);
    $subscriberId = (int)$ctx['subscriber_id'];
    $sub   = (string)($segments[1] ?? '');
    $sub2  = (string)($segments[2] ?? '');

    // GET /v1/documents?renter_id=
    if ($method === 'GET' && $sub === '') {
        [$page, $perPage, $offset] = tm_api_pagination_params();
        $renterId = (int)($_GET['renter_id'] ?? 0);
        $where  = "d.subscriber_id = ? AND d.is_archived = 0 AND d.deleted_at IS NULL";
        $params = [$subscriberId];
        if ($renterId > 0) {
            $where .= " AND d.renter_id = ?";
            $params[] = $renterId;
        }

        $stCnt = $pdo->prepare("SELECT COUNT(*) FROM tenants_renter_documents d WHERE {$where}");
        $stCnt->execute($params);
        $total = (int)$stCnt->fetchColumn();

        $st = $pdo->prepare("
            SELECT d.*, r.full_name AS renter_name
            FROM tenants_renter_documents d
            INNER JOIN tenants_renters r ON r.id = d.renter_id
            WHERE {$where}
            ORDER BY d.id DESC
            LIMIT {$perPage} OFFSET {$offset}
        ");
        $st->execute($params);
        tm_api_paginated($st->fetchAll(PDO::FETCH_ASSOC) ?: [], $total, $page, $perPage, 'documents', 'Documents fetched.');
    }

    // POST /v1/documents/upload (supports target=document|renter_photo|room_photo)
    if ($method === 'POST' && ($sub === 'upload' || $sub === '')) {
        $in       = !empty($_POST) ? $_POST : tm_api_read_input();
        $target   = tm_pick_enum($in['target'] ?? 'document', ['document', 'renter_photo', 'room_photo'], 'document');
        $renterId = (int)($in['renter_id'] ?? 0);
        $roomId   = (int)($in['room_id'] ?? 0);
        $docType  = tm_api_clean_str($in['document_type'] ?? 'ID Proof', 80);
        $title    = tm_api_clean_str($in['title'] ?? '', 180);
        $uuid     = tm_api_clean_str($in['client_uuid'] ?? '', 64) ?: null;
        $base64   = isset($in['file_base64']) ? (string)$in['file_base64'] : null;
        $origName = tm_api_clean_str($in['original_name'] ?? 'upload.jpg', 200);

        if ($target === 'room_photo') {
            if ($roomId <= 0) tm_api_error('room_id is required for room_photo upload.', 422, 'VALIDATION_ERROR');
            $stRm = $pdo->prepare("SELECT id, photos_json FROM tenants_rooms WHERE id = ? AND subscriber_id = ? LIMIT 1");
            $stRm->execute([$roomId, $subscriberId]);
            $rm = $stRm->fetch(PDO::FETCH_ASSOC);
            if (!$rm) tm_api_error('Room not found.', 404, 'NOT_FOUND');

            $up = tm_api_store_document_payload($subscriberId, $_FILES['file'] ?? [], $base64, $origName, 'rooms', tm_image_mimes(), 8388608);
            if (empty($up['ok'])) tm_api_error((string)$up['error'], 422, 'UPLOAD_FAILED');

            $photos = json_decode((string)($rm['photos_json'] ?? '[]'), true);
            if (!is_array($photos)) $photos = [];
            $photos[] = $up['rel_path'];
            $pdo->prepare("UPDATE tenants_rooms SET photos_json = ?, sync_version = sync_version + 1 WHERE id = ? AND subscriber_id = ?")
                ->execute([json_encode(array_values($photos)), $roomId, $subscriberId]);
            tm_api_ok(['target' => 'room_photo', 'room_id' => $roomId, 'rel_path' => $up['rel_path'], 'photos' => $photos], 'Room photo uploaded.', 201);
        }

        if ($renterId <= 0) {
            tm_api_error('renter_id is required.', 422, 'VALIDATION_ERROR');
        }
        $stR = $pdo->prepare("SELECT id FROM tenants_renters WHERE id = ? AND subscriber_id = ? LIMIT 1");
        $stR->execute([$renterId, $subscriberId]);
        if (!$stR->fetchColumn()) {
            tm_api_error('Renter not found.', 404, 'NOT_FOUND');
        }

        if ($target === 'renter_photo') {
            $up = tm_api_store_document_payload($subscriberId, $_FILES['file'] ?? [], $base64, $origName, 'renter_photos', tm_image_mimes(), 8388608);
            if (empty($up['ok'])) tm_api_error((string)$up['error'], 422, 'UPLOAD_FAILED');
            $pdo->prepare("UPDATE tenants_renters SET profile_photo = ?, sync_version = sync_version + 1 WHERE id = ? AND subscriber_id = ?")
                ->execute([$up['rel_path'], $renterId, $subscriberId]);
            tm_api_ok(['target' => 'renter_photo', 'renter_id' => $renterId, 'rel_path' => $up['rel_path']], 'Renter photo uploaded.', 201);
        }

        if ($uuid) {
            $dup = $pdo->prepare("SELECT * FROM tenants_renter_documents WHERE subscriber_id = ? AND client_uuid = ? LIMIT 1");
            $dup->execute([$subscriberId, $uuid]);
            if ($row = $dup->fetch(PDO::FETCH_ASSOC)) {
                tm_api_ok(['document' => $row, 'idempotent' => true], 'Document already uploaded.');
            }
        }

        $up = tm_api_store_document_payload($subscriberId, $_FILES['file'] ?? [], $base64, $origName, 'renter_docs', tm_document_mimes(), 8388608);
        if (empty($up['ok'])) tm_api_error((string)$up['error'], 422, 'UPLOAD_FAILED');

        $finalTitle = $title !== '' ? $title : $up['original_name'];
        $pdo->prepare("
            INSERT INTO tenants_renter_documents
                (subscriber_id, client_uuid, renter_id, document_type, title, file_path, original_name, mime_type, file_size)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([$subscriberId, $uuid, $renterId, $docType, $finalTitle, $up['rel_path'], $up['original_name'], $up['mime_type'], (int)$up['file_size']]);
        $docId = (int)$pdo->lastInsertId();

        $stD = $pdo->prepare("SELECT * FROM tenants_renter_documents WHERE id = ? LIMIT 1");
        $stD->execute([$docId]);
        tm_api_ok(['document' => $stD->fetch(PDO::FETCH_ASSOC)], 'Document uploaded securely.', 201);
    }

    // GET /v1/documents/{id}/download OR GET /v1/documents/stream?rel=...
    if ($method === 'GET' && (($sub === 'stream') || (ctype_digit($sub) && ($sub2 === 'download' || $sub2 === '')))) {
        if ($sub === 'stream') {
            $cleanRel = ltrim(str_replace(['..', '\\'], ['', '/'], (string)($_GET['rel'] ?? '')), '/');
            if ($cleanRel === '' || strpos($cleanRel, 'sub_' . $subscriberId . '/') !== 0) {
                tm_api_error('Access denied to requested file.', 403, 'FORBIDDEN');
            }
            $absPath = tm_upload_base_dir() . '/' . $cleanRel;
            $finfo = is_file($absPath) ? finfo_open(FILEINFO_MIME_TYPE) : false;
            $mime  = $finfo ? (string)finfo_file($finfo, $absPath) : 'application/octet-stream';
            if ($finfo) finfo_close($finfo);
            $dlName = basename($cleanRel);
        } else {
            $docId = (int)$sub;
            $st = $pdo->prepare("SELECT * FROM tenants_renter_documents WHERE id = ? AND subscriber_id = ? AND deleted_at IS NULL LIMIT 1");
            $st->execute([$docId, $subscriberId]);
            $doc = $st->fetch(PDO::FETCH_ASSOC);
            if (!$doc) tm_api_error('Document not found.', 404, 'NOT_FOUND');
            $cleanRel = ltrim(str_replace(['..', '\\'], ['', '/'], (string)$doc['file_path']), '/');
            if (strpos($cleanRel, 'sub_' . $subscriberId . '/') !== 0) {
                tm_api_error('Subscriber isolation check failed.', 403, 'FORBIDDEN');
            }
            $absPath = tm_upload_base_dir() . '/' . $cleanRel;
            $mime    = (string)($doc['mime_type'] ?: 'application/octet-stream');
            $dlName  = basename((string)($doc['original_name'] ?: $cleanRel));
        }

        if (!is_file($absPath) || !is_readable($absPath)) {
            tm_api_error('File not found on storage.', 404, 'FILE_MISSING');
        }

        if (!empty($GLOBALS['TM_API_TEST_MODE'])) {
            tm_api_ok(['file_name' => $dlName, 'mime_type' => $mime, 'file_size' => filesize($absPath)], 'Download verified in test mode.');
        }

        while (ob_get_level() > 0) { ob_end_clean(); }
        $disp = !empty($_GET['inline']) ? 'inline' : 'attachment';
        header('Content-Type: ' . $mime);
        header('Content-Disposition: ' . $disp . '; filename="' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $dlName) . '"');
        header('Content-Length: ' . filesize($absPath));
        header('X-Content-Type-Options: nosniff');
        readfile($absPath);
        exit;
    }

    // DELETE /v1/documents/{id}
    if ($method === 'DELETE' && ctype_digit($sub)) {
        $id = (int)$sub;
        $st = $pdo->prepare("SELECT id FROM tenants_renter_documents WHERE id = ? AND subscriber_id = ? AND deleted_at IS NULL LIMIT 1");
        $st->execute([$id, $subscriberId]);
        if (!$st->fetchColumn()) tm_api_error('Document not found.', 404, 'NOT_FOUND');

        $pdo->prepare("UPDATE tenants_renter_documents SET is_archived = 1, deleted_at = NOW(), sync_version = sync_version + 1 WHERE id = ? AND subscriber_id = ?")
            ->execute([$id, $subscriberId]);
        tm_api_ok(['deleted_id' => $id], 'Document deleted.');
    }

    tm_api_error('Document endpoint not found.', 404, 'NOT_FOUND');
}
