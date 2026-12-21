<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/seo-tools.php';
require_once __DIR__ . '/../../includes/migrations.php';
if (file_exists(__DIR__ . '/../../uploads/.installed')) { try { run_migrations(); } catch (Throwable $e) {} }

header('X-Frame-Options: SAMEORIGIN');
header('X-Robots-Tag: noindex, nofollow');

function is_logged_in(): bool { return !empty($_SESSION['admin_id']); }
function require_login(): void {
    if (!is_logged_in()) { header('Location: login.php'); exit; }
}

/* ---------- CSRF ---------- */
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_check(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals(csrf_token(), $_POST['csrf'] ?? '')) {
        http_response_code(400); exit('Invalid security token. Go back and reload the page.');
    }
}

/* ---------- Flash ---------- */
function flash(string $msg, string $type = 'success'): void { $_SESSION['flash'][] = [$type, $msg]; }
function redirect(string $to): void { header('Location: ' . $to); exit; }

/* ---------- Uploads ---------- */
/**
 * Handles an <input type=file name=$field>. Returns stored path (uploads/xxx.jpg) or null.
 * Throws RuntimeException with a readable message on invalid files.
 */
function handle_upload(string $field): ?string {
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return null;
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Upload failed (code ' . $f['error'] . ').');
    if ($f['size'] > 8 * 1024 * 1024) throw new RuntimeException('Image too large (max 8 MB).');
    $info = @getimagesize($f['tmp_name']);
    $map = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if (!$info || !isset($map[$info['mime']])) throw new RuntimeException('Only JPG, PNG, WEBP or GIF images are allowed.');
    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
    $name = date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $map[$info['mime']];
    if (!move_uploaded_file($f['tmp_name'], UPLOAD_DIR . $name)) throw new RuntimeException('Could not save the file. Check that /uploads is writable.');
    return UPLOAD_URL . $name;
}
/** Picks the image for a form: new upload > chosen from library > typed URL > current */
function image_from_form(string $prefix, string $current = ''): string {
    $up = handle_upload($prefix . '_file');
    if ($up) return $up;
    if (!empty($_POST[$prefix . '_remove'])) return '';
    $v = trim($_POST[$prefix] ?? $current);
    return $v;
}
/** All images available for the media picker */
function media_library(): array {
    $out = [];
    foreach (glob(UPLOAD_DIR . '*.{jpg,jpeg,png,webp,gif}', GLOB_BRACE) ?: [] as $f) $out[] = UPLOAD_URL . basename($f);
    foreach (glob(__DIR__ . '/../../assets/img/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [] as $f) $out[] = 'assets/img/' . basename($f);
    rsort($out);
    return $out;
}
/** Admin pages live in /admin, so prefix site-relative paths with ../ */
function admin_media(string $p): string {
    if ($p === '' || preg_match('~^(https?:)?//~', $p)) return $p;
    return '../' . ltrim($p, '/');
}

/** Image field: preview + upload + library picker + URL */
function image_field(string $name, string $value, string $label = 'Image'): string {
    ob_start(); ?>
    <div class="mb-3 img-field" data-img-field>
        <label class="form-label fw-semibold"><?= e($label) ?></label>
        <div class="d-flex gap-3 align-items-start flex-wrap">
            <div class="img-preview" style="background-image:url('<?= e(admin_media($value)) ?>')" data-preview><?= $value ? '' : '<i class="bi bi-image"></i>' ?></div>
            <div class="flex-grow-1" style="min-width:240px">
                <input type="file" name="<?= e($name) ?>_file" accept="image/*" class="form-control form-control-sm mb-2" data-file>
                <div class="input-group input-group-sm mb-2">
                    <input type="text" name="<?= e($name) ?>" value="<?= e($value) ?>" class="form-control" placeholder="uploads/... or https://..." data-path>
                    <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#mediaModal" data-pick="<?= e($name) ?>"><i class="bi bi-images"></i> Library</button>
                </div>
                <div class="form-check form-check-inline small"><input class="form-check-input" type="checkbox" name="<?= e($name) ?>_remove" value="1" id="rm_<?= e($name) ?>"><label class="form-check-label" for="rm_<?= e($name) ?>">Remove image</label></div>
            </div>
        </div>
    </div>
    <?php return ob_get_clean();
}

function bi_icons(): array {
    return ['bi-taxi-front','bi-car-front','bi-car-front-fill','bi-truck','bi-airplane','bi-bus-front','bi-signpost-split','bi-sign-turn-right','bi-geo-alt','bi-geo-alt-fill','bi-geo','bi-map','bi-pin-map','bi-compass','bi-heart-pulse','bi-hospital','bi-bag-check','bi-cart','bi-basket','bi-briefcase','bi-moon-stars','bi-sun','bi-clock','bi-clock-history','bi-alarm','bi-stopwatch','bi-calendar-week','bi-calendar-check','bi-shield-check','bi-shield-lock','bi-hand-thumbs-up','bi-emoji-smile','bi-star','bi-star-fill','bi-award','bi-trophy','bi-gem','bi-people','bi-person','bi-person-check','bi-telephone','bi-telephone-fill','bi-telephone-outbound','bi-chat-dots','bi-chat-dots-fill','bi-envelope','bi-whatsapp','bi-facebook','bi-check2-circle','bi-check-circle-fill','bi-lightning-charge','bi-snow','bi-cash-coin','bi-credit-card','bi-wifi','bi-suitcase','bi-luggage','bi-mortarboard','bi-building','bi-house','bi-shop','bi-headset','bi-wheelchair','bi-universal-access','bi-tree','bi-fuel-pump','bi-speedometer2'];
}
