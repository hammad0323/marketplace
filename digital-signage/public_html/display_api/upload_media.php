<?php
/**
 * POST upload_media.php (multipart, field "file") -> {id, file_type, url, width, height, ...}
 *
 * Files are named by their SHA-1, so uploading the same image twice reuses the
 * same file and URL, and every display keeps using its cached copy.
 */
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/media.php';
ds_require_method('POST');
$venueId = ds_auth_venue();

$file = $_FILES['file'] ?? null;
if (!$file || !is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
    $code = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    $msg = in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
        ? 'That file is larger than the server allows (check upload_max_filesize / post_max_size in PHP settings).'
        : 'No file was uploaded.';
    ds_error($msg, ['file' => 'Required'], 422);
}

$allowed = [
    'image/jpeg' => ['image', 'jpg'], 'image/png' => ['image', 'png'], 'image/gif' => ['image', 'gif'], 'image/webp' => ['image', 'webp'],
    'video/mp4' => ['video', 'mp4'], 'video/webm' => ['video', 'webm'], 'video/quicktime' => ['video', 'mov'],
];
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
if (!isset($allowed[$mime])) {
    ds_error('Unsupported file type. Use JPG, PNG, GIF, WebP, MP4 or WebM.', ['file' => $mime], 415);
}
[$fileType, $ext] = $allowed[$mime];
$maxMb = $fileType === 'image' ? ds_setting_int('max_image_upload_mb', 8) : ds_setting_int('max_video_upload_mb', 80);
if ($file['size'] > $maxMb * 1048576) {
    ds_error("The file is too large. The maximum for {$fileType}s is {$maxMb} MB.", ['file' => 'Too large'], 413);
}

$width = $height = null;
if ($fileType === 'image') {
    $info = @getimagesize($file['tmp_name']);
    if ($info === false) {
        ds_error('The image could not be read.', ['file' => 'Corrupt'], 422);
    }
    [$width, $height] = $info;
}

$hash = sha1_file($file['tmp_name']);
$relDir = 'uploads/display/' . $venueId;
$absDir = __DIR__ . '/' . $relDir;
if (!is_dir($absDir) && !mkdir($absDir, 0755, true)) {
    ds_error('The upload folder is not writable.', [], 500);
}
$fileName = $hash . '.' . $ext;
$filePath = trim(DS_API_URL_PATH, '/') . '/' . $relDir . '/' . $fileName;

$existing = db_one("SELECT * FROM th_display_media WHERE venue_id = ? AND file_path = ? AND status = 'active' LIMIT 1", 'is', [$venueId, $filePath]);
if ($existing && is_file($absDir . '/' . $fileName)) {
    ds_success(ds_media_json($existing), 'This file is already in your library.');
}
if (!is_file($absDir . '/' . $fileName) && !move_uploaded_file($file['tmp_name'], $absDir . '/' . $fileName)) {
    ds_error('Could not save the file.', [], 500);
}
@chmod($absDir . '/' . $fileName, 0644);

$original = mb_substr(basename((string) $file['name']), 0, 255);
[, $id] = db_exec(
    'INSERT INTO th_display_media (venue_id, file_type, file_path, file_name, mime_type, file_size, width, height) VALUES (?,?,?,?,?,?,?,?)',
    'issssiii',
    [$venueId, $fileType, $filePath, $original, $mime, (int) $file['size'], $width, $height]
);
ds_audit('media.upload', 'media', $id, null, ['file_type' => $fileType, 'file_size' => (int) $file['size']]);
ds_success(ds_media_json(db_one('SELECT * FROM th_display_media WHERE id = ?', 'i', [$id])), 'Uploaded.', 201);
