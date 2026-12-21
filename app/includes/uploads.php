<?php
/**
 * Secure image uploads: MIME sniffing, size limits, re-encoding through GD
 * (strips metadata and any embedded payload), random file names, and
 * date-partitioned storage under /uploads (where script execution is disabled).
 */

const UPLOAD_MAX_BYTES = 5 * 1024 * 1024;
const UPLOAD_MAX_DIMENSION = 2400;

function upload_error_message(int $code): string
{
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'The file is larger than the server allows.';
        case UPLOAD_ERR_PARTIAL:
            return 'The upload was interrupted. Please try again.';
        case UPLOAD_ERR_NO_FILE:
            return 'No file was selected.';
        default:
            return 'The upload failed (code ' . $code . ').';
    }
}

/**
 * Normalise $_FILES[$field] into a list (supports multiple uploads).
 */
function uploaded_files(string $field): array
{
    if (empty($_FILES[$field])) {
        return [];
    }
    $f = $_FILES[$field];
    if (!is_array($f['name'])) {
        return $f['error'] === UPLOAD_ERR_NO_FILE ? [] : [$f];
    }
    $out = [];
    foreach ($f['name'] as $i => $name) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $out[] = ['name' => $name, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $out;
}

/**
 * Validate and store one uploaded image.
 * @return array{0:?string,1:?string} [relative path, error]
 */
function store_image_upload(array $file, string $folder = 'media', int $maxDim = UPLOAD_MAX_DIMENSION, int $maxBytes = UPLOAD_MAX_BYTES): array
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return [null, upload_error_message((int) $file['error'])];
    }
    if (!is_uploaded_file($file['tmp_name']) && PHP_SAPI !== 'cli') {
        return [null, 'Invalid upload.'];
    }
    return store_image_file($file['tmp_name'], $folder, $maxDim, $maxBytes);
}

/**
 * Validate a local image file (an upload or a file extracted from a ZIP) and
 * store a re-encoded copy under /uploads. The source file is left untouched.
 * @return array{0:?string,1:?string} [relative path, error]
 */
function store_image_file(string $src, string $folder = 'media', int $maxDim = UPLOAD_MAX_DIMENSION, int $maxBytes = UPLOAD_MAX_BYTES): array
{
    $size = (int) @filesize($src);
    if ($size <= 0 || $size > $maxBytes) {
        return [null, 'Images must be smaller than ' . round($maxBytes / 1024 / 1024) . ' MB.'];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($src);
    $map = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if (!isset($map[$mime])) {
        return [null, 'Only JPG, PNG, WebP or GIF images are allowed.'];
    }
    $info = @getimagesize($src);
    if (!$info || $info[0] < 10 || $info[1] < 10 || $info[0] * $info[1] > 40000000) {
        return [null, 'The file is not a valid image or is too large in pixels.'];
    }
    $ext = $map[$mime];
    $folder = preg_replace('/[^a-z0-9_-]/', '', strtolower($folder)) ?: 'media';
    $relDir = 'uploads/' . $folder . '/' . date('Y/m');
    $absDir = ROOT_PATH . '/' . $relDir;
    if (!is_dir($absDir) && !mkdir($absDir, 0755, true)) {
        return [null, 'Upload folder is not writable.'];
    }
    $name = date('His') . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = $absDir . '/' . $name;
    if (!reencode_image($src, $dest, $mime, $maxDim)) {
        return [null, 'The image could not be processed.'];
    }
    @chmod($dest, 0644);
    return [$relDir . '/' . $name, null];
}

function reencode_image(string $src, string $dest, string $mime, int $maxDim): bool
{
    if (!function_exists('imagecreatefromstring')) {
        return copy($src, $dest);
    }
    if ($mime === 'image/gif') {
        // Preserve animation: GIFs are validated above and copied as-is.
        return copy($src, $dest);
    }
    $img = @imagecreatefromstring((string) file_get_contents($src));
    if (!$img) {
        return false;
    }
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($src);
        $orientation = (int) ($exif['Orientation'] ?? 1);
        $rot = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
        if ($rot) {
            $img = imagerotate($img, $rot, 0);
        }
    }
    $w = imagesx($img);
    $h = imagesy($img);
    if (max($w, $h) > $maxDim) {
        $scale = $maxDim / max($w, $h);
        $nw = (int) round($w * $scale);
        $nh = (int) round($h * $scale);
        $resized = imagecreatetruecolor($nw, $nh);
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);
        $img = $resized;
    } else {
        imagesavealpha($img, true);
    }
    switch ($mime) {
        case 'image/png':
            $ok = imagepng($img, $dest, 7);
            break;
        case 'image/webp':
            $ok = imagewebp($img, $dest, 85);
            break;
        default:
            imageinterlace($img, true);
            $ok = imagejpeg($img, $dest, 86);
    }
    imagedestroy($img);
    return $ok;
}

/* ---------------------------------------------------------------------------
 * Product videos. Videos cannot be re-encoded on shared hosting, so they are
 * checked by content (MIME sniffing + container signature), size-limited,
 * renamed randomly and stored under /uploads where nothing can execute.
 * ------------------------------------------------------------------------- */

const VIDEO_MAX_BYTES = 100 * 1024 * 1024;

/** Largest video the server will accept, in bytes (PHP limits and our own cap). */
function video_upload_limit(): int
{
    $toBytes = function ($v): int {
        $v = trim((string) $v);
        $n = (float) $v;
        switch (strtolower(substr($v, -1))) {
            case 'g': return (int) ($n * 1024 ** 3);
            case 'm': return (int) ($n * 1024 ** 2);
            case 'k': return (int) ($n * 1024);
        }
        return (int) $n;
    };
    $limits = array_filter([VIDEO_MAX_BYTES, $toBytes(ini_get('upload_max_filesize')), $toBytes(ini_get('post_max_size'))]);
    return (int) min($limits);
}

/** @return array{0:?string,1:?string,2:?string} [relative path, mime type, error] */
function store_video_upload(array $file): array
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return [null, null, upload_error_message((int) $file['error'])];
    }
    if (!is_uploaded_file($file['tmp_name']) && PHP_SAPI !== 'cli') {
        return [null, null, 'Invalid upload.'];
    }
    return store_video_file($file['tmp_name']);
}

/** Validate and copy a local video file (upload or ZIP entry) into /uploads/videos. */
function store_video_file(string $src): array
{
    $size = (int) @filesize($src);
    $max = video_upload_limit();
    if ($size <= 0 || $size > $max) {
        return [null, null, 'Videos must be smaller than ' . round($max / 1024 / 1024) . ' MB.'];
    }
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($src);
    $map = ['video/mp4' => 'mp4', 'video/x-m4v' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov'];
    $head = (string) @file_get_contents($src, false, null, 0, 12);
    $isIsoBmff = strlen($head) >= 8 && substr($head, 4, 4) === 'ftyp';      // MP4 / MOV
    $isWebm = strncmp($head, "\x1A\x45\xDF\xA3", 4) === 0;                 // Matroska / WebM
    if (!isset($map[$mime]) || ($map[$mime] === 'webm' ? !$isWebm : !$isIsoBmff)) {
        return [null, null, 'Only MP4, WebM or MOV videos are allowed.'];
    }
    $ext = $map[$mime];
    $mime = $ext === 'mp4' ? 'video/mp4' : $mime;
    $relDir = 'uploads/videos/' . date('Y/m');
    $absDir = ROOT_PATH . '/' . $relDir;
    if (!is_dir($absDir) && !mkdir($absDir, 0755, true)) {
        return [null, null, 'Upload folder is not writable.'];
    }
    $name = date('His') . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = $absDir . '/' . $name;
    $ok = is_uploaded_file($src) ? move_uploaded_file($src, $dest) : copy($src, $dest);
    if (!$ok) {
        return [null, null, 'The video could not be saved.'];
    }
    @chmod($dest, 0644);
    return [$relDir . '/' . $name, $mime, null];
}

/** Delete a previously uploaded file (only inside /uploads). */
function delete_upload(?string $relPath): void
{
    $relPath = (string) $relPath;
    if (strpos($relPath, 'uploads/') !== 0 || strpos($relPath, '..') !== false) {
        return;
    }
    $abs = ROOT_PATH . '/' . $relPath;
    if (is_file($abs)) {
        @unlink($abs);
    }
}

/**
 * Handle an optional single-image field in an admin form.
 * Returns [newPath|null (unchanged), error|null]. Supports "<field>_remove" checkbox.
 */
function handle_image_field(string $field, ?string $current, string $folder): array
{
    $files = uploaded_files($field);
    if ($files) {
        [$path, $err] = store_image_upload($files[0], $folder);
        if ($err) {
            return [$current, $err];
        }
        if ($current && $current !== $path) {
            delete_upload($current);
        }
        return [$path, null];
    }
    if (!empty($_POST[$field . '_remove'])) {
        delete_upload($current);
        return ['', null];
    }
    return [$current, null];
}
