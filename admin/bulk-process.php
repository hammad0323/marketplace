<?php
/**
 * Process one queued bulk-upload photo (called by the progress page, one photo
 * per request so shared-hosting time limits are never hit).
 */
require __DIR__ . '/_inc/bootstrap.php';
require_admin('products.edit');
if (!is_post()) {
    json_response(['ok' => false, 'message' => 'POST required'], 405);
}
require_csrf();
@set_time_limit(120);
@ini_set('memory_limit', '512M');

$job = db_one("SELECT * FROM media_jobs WHERE id = ? AND status = 'queued'", [input_int('job_id')]);
if (!$job) {
    json_response(['ok' => true, 'status' => 'done', 'message' => 'Already processed']);
}
$abs = ROOT_PATH . '/' . $job['source_path'];
$cut = null;
$err = null;
if (strpos($job['source_path'], 'uploads/') !== 0 || !is_file($abs)) {
    $err = 'original photo not found';
} elseif ($job['mode'] === 'removebg') {
    [$cut, $err] = imaging_cutout_removebg($abs, decrypt_secret(setting('removebg_api_key', '')));
} else {
    $src = imaging_load($abs);
    [$cut, $err] = $src ? imaging_cutout_studio($src) : [null, 'unreadable image'];
}
if (!$cut) {
    db_exec("UPDATE media_jobs SET status = 'failed', message = ? WHERE id = ?", [mb_substr((string) $err, 0, 255), $job['id']]);
    json_response(['ok' => true, 'status' => 'failed', 'message' => $err]);
}
$out = imaging_compose_studio($cut);
$path = imaging_save_upload($out, 'products');
if (!$path) {
    db_exec("UPDATE media_jobs SET status = 'failed', message = 'could not save' WHERE id = ?", [$job['id']]);
    json_response(['ok' => false, 'status' => 'failed', 'message' => 'Could not save the processed image.'], 500);
}
// The original upload is kept so a photo can be re-processed later.
db_exec('UPDATE product_images SET file_path = ? WHERE id = ?', [$path, $job['image_id']]);
db_exec("UPDATE media_jobs SET status = 'done', message = NULL WHERE id = ?", [$job['id']]);
json_response(['ok' => true, 'status' => 'done', 'image' => media_url($path)]);
