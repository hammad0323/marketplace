<?php
require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ---------- Escaping ---------- */
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function nl2p(string $s): string {
    $out = '';
    foreach (preg_split("/\n\s*\n/", trim($s)) as $p) {
        if ($p !== '') $out .= '<p>' . nl2br(e(trim($p))) . '</p>';
    }
    return $out;
}

/* ---------- URLs ---------- */
function base_path(): string {
    // path of the site root (works in sub-folders)
    $root = str_replace('\\', '/', realpath(__DIR__ . '/..'));
    $doc  = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    if ($doc && strpos($root, $doc) === 0) {
        $p = substr($root, strlen($doc));
        return rtrim($p, '/') . '/';
    }
    return '/';
}
function site_url(string $path = ''): string {
    if (SITE_URL !== '') return rtrim(SITE_URL, '/') . '/' . ltrim($path, '/');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host  = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return ($https ? 'https' : 'http') . '://' . $host . base_path() . ltrim($path, '/');
}
/** Turn a stored image/file path into a usable URL */
function media(?string $path): string {
    $path = (string)$path;
    if ($path === '') return '';
    if (preg_match('~^(https?:)?//~i', $path)) return $path;
    return base_path() . ltrim($path, '/');
}

/* ---------- Settings ---------- */
function settings_all(bool $refresh = false): array {
    static $cache = null;
    if ($cache === null || $refresh) {
        $cache = [];
        foreach (db()->query('SELECT skey, svalue FROM settings') as $r) $cache[$r['skey']] = $r['svalue'];
    }
    return $cache;
}
function setting(string $key, $default = '') {
    $all = settings_all();
    return (isset($all[$key]) && $all[$key] !== '') ? $all[$key] : $default;
}
function save_setting(string $key, $value): void {
    $st = db()->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)');
    $st->execute([$key, (string)$value]);
}

/* ---------- Content ---------- */
function section(string $key): ?array {
    static $all = null;
    if ($all === null) {
        $all = [];
        foreach (db()->query('SELECT * FROM sections ORDER BY sort_order, id') as $r) {
            $r['items_arr'] = json_decode($r['items'] ?: '[]', true) ?: [];
            $all[$r['skey']] = $r;
        }
    }
    $s = $all[$key] ?? null;
    return ($s && (int)$s['is_active'] === 1) ? $s : null;
}
/** Ordered list of active section keys (used by designs to honour the admin ordering) */
function section_order(): array {
    return db()->query('SELECT skey FROM sections WHERE is_active = 1 ORDER BY sort_order, id')->fetchAll(PDO::FETCH_COLUMN);
}
function slides(): array {
    return db()->query('SELECT * FROM slides WHERE is_active = 1 ORDER BY sort_order, id')->fetchAll();
}
function services_list(): array {
    return db()->query('SELECT * FROM services WHERE is_active = 1 ORDER BY sort_order, id')->fetchAll();
}
function testimonials_list(): array {
    return db()->query('SELECT * FROM testimonials WHERE is_active = 1 ORDER BY sort_order, id')->fetchAll();
}
function page_seo(string $page): array {
    $st = db()->prepare('SELECT * FROM pages_seo WHERE page = ?');
    $st->execute([$page]);
    return $st->fetch() ?: [];
}

/* ---------- Phone helpers ---------- */
function tel_link(): string { return 'tel:' . preg_replace('~[^0-9+]~', '', setting('phone_raw', setting('phone'))); }
function sms_link(): string { return 'sms:' . preg_replace('~[^0-9+]~', '', setting('phone_raw', setting('phone'))); }

/* ---------- Menu ---------- */
function menu_items(): array {
    $m = json_decode(setting('menu_items', '[]'), true);
    return is_array($m) ? $m : [];
}
function menu_disabled(): bool { return setting('menu_disabled', '1') === '1'; }
/** Render an <a> for menu/footer links. While links are disabled they do nothing. */
function nav_a(array $item, string $class = ''): string {
    $label = e($item['label'] ?? '');
    $link  = trim($item['link'] ?? '#');
    if (menu_disabled() || $link === '' || $link === '#') {
        return '<a href="#" class="' . e($class) . ' is-disabled" aria-disabled="true" data-disabled>' . $label . '</a>';
    }
    return '<a href="' . e($link) . '" class="' . e($class) . '">' . $label . '</a>';
}
/** Buttons from DB (slides / sections) */
function btn_href(string $link): string {
    $link = trim($link);
    if ($link === '' || $link === '#') return '#';
    return $link;
}
function btn_attrs(string $link): string {
    $l = btn_href($link);
    return $l === '#' ? 'href="#" data-disabled' : 'href="' . e($l) . '"';
}

/* ---------- Stars ---------- */
function stars(int $n): string {
    $o = '';
    for ($i = 1; $i <= 5; $i++) $o .= '<i class="bi ' . ($i <= $n ? 'bi-star-fill' : 'bi-star') . '"></i>';
    return $o;
}

/* ---------- Designs ---------- */
function designs(): array {
    return [
        1 => ['name' => 'Black & Gold',          'desc' => 'Dark luxury look, gold accents, full-screen fade carousel.'],
        2 => ['name' => 'White, Yellow & Black', 'desc' => 'Bright & friendly, yellow top bar, carousel with quick-call card.'],
        3 => ['name' => 'White & Black',         'desc' => 'Clean monochrome, centred logo header, boxed carousel.'],
        4 => ['name' => 'Night Yellow',          'desc' => 'Bold black/yellow, transparent header over a zoom carousel.'],
        5 => ['name' => 'Prestige Gold',         'desc' => 'Premium black & gold, split banner with diagonal photo and image tabs.'],
        6 => ['name' => 'Sunshine Pro',          'desc' => 'White, yellow & black, banner with angled yellow text panel.'],
        7 => ['name' => 'Editorial Mono',        'desc' => 'White & black magazine style, banner with text + rounded photo side by side.'],
        8 => ['name' => 'Midnight Cab',          'desc' => 'Black & yellow, floating glass header, full-screen banner with progress tabs.'],
    ];
}

/* URL of a CSS/JS file with a version number taken from the file's
   last-modified time, so browsers and hosting caches always load the
   newest file after an upload. */
function asset_url($path)
{
    $file = dirname(__DIR__) . '/' . $path;
    $v = is_file($file) ? filemtime($file) : time();
    return media($path) . '?v=' . $v;
}

