<?php
/**
 * /api/upload.php
 * Secure file upload for chat attachments (images for vision, documents for analysis).
 * Uploaded files are stored outside guessable paths and never executed.
 */

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

$user = require_login_api();
require_rate_limit('upload', 10, (int) $user['id']);
require_csrf_or_fail();

if (empty($_FILES['file'])) {
    json_response(['success' => false, 'error' => 'No file received.'], 422);
}

$file = $_FILES['file'];
$imageExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
$docExts = ['pdf', 'txt', 'csv', 'docx'];
$allowed = array_merge($imageExts, $docExts);

[$ok, $extOrError] = validate_uploaded_file($file, $allowed, MAX_UPLOAD_SIZE_MB);
if (!$ok) {
    json_response(['success' => false, 'error' => $extOrError], 422);
}
$ext = $extOrError;
$isImage = in_array($ext, $imageExts, true);

$subDir = $isImage ? 'images' : 'files';
$targetDir = APP_ROOT . '/uploads/' . $subDir;
if (!is_dir($targetDir)) {
    mkdir($targetDir, 0755, true);
}

$safeName = safe_filename($file['name']);
$destination = $targetDir . '/' . $safeName;

if (!move_uploaded_file($file['tmp_name'], $destination)) {
    json_response(['success' => false, 'error' => 'Failed to save uploaded file.'], 500);
}

// Strip EXIF-based path leakage risk isn't applicable server-side; ensure
// the file is not web-executable regardless of extension spoofing by
// serving uploads through a dedicated, non-PHP-executing directory
// (see /uploads/.htaccess).

$publicPath = APP_URL . '/uploads/' . $subDir . '/' . $safeName;

$db = Database::getConnection();
$stmt = $db->prepare(
    'INSERT INTO uploads (user_id, original_name, stored_name, file_type, mime_category, created_at)
     VALUES (:uid, :orig, :stored, :ftype, :mime_cat, NOW())'
);
$stmt->execute([
    'uid' => $user['id'],
    'orig' => mb_substr($file['name'], 0, 255),
    'stored' => $safeName,
    'ftype' => $ext,
    'mime_cat' => $isImage ? 'image' : 'document',
]);

json_response([
    'success' => true,
    'url' => $publicPath,
    'is_image' => $isImage,
    'original_name' => $file['name'],
    'ext' => $ext,
]);
