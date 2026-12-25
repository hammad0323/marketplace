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
/** Turn a link typed in the admin into a URL that also works when the
    site is installed in a sub-folder. "/" or "index.php" = home page. */
function link_url(string $link): string {
    $link = trim($link);
    if ($link === '' || $link === '#') return '#';
    if ($link === '/' || $link === 'index.php' || $link === './') return base_path();
    if (preg_match('~^([a-z][a-z0-9+.-]*:|#|//|/)~i', $link)) return $link;   // tel:, https://, #anchor, /absolute
    return base_path() . ltrim($link, '/');
}
/** File name of the page being shown, e.g. "contact.php" ("" for the home page) */
function current_page(): string {
    $f = basename($_SERVER['SCRIPT_NAME'] ?? '');
    return in_array($f, ['index.php', 'index1.php', ''], true) ? '' : $f;
}
function is_current_link(string $link): bool {
    $link = trim($link);
    if ($link === '' || $link === '#' || preg_match('~^[a-z]+:~i', $link)) return false;
    $file = basename(parse_url($link, PHP_URL_PATH) ?: '');
    if (in_array($link, ['/', './', 'index.php'], true)) $file = '';
    $cur = current_page();
    if ($cur === 'service.php') $cur = 'services.php';   // a service detail page lights up "Services"
    return $file === $cur && strpos($link, '#') === false;
}
/** Render an <a> for menu/footer links. While links are disabled they do nothing. */
function nav_a(array $item, string $class = ''): string {
    $label = e($item['label'] ?? '');
    $link  = trim($item['link'] ?? '#');
    if (menu_disabled() || $link === '' || $link === '#') {
        return '<a href="#" class="' . e($class) . ' is-disabled" aria-disabled="true" data-disabled>' . $label . '</a>';
    }
    if ($class === 'auto') $class = is_current_link($link) ? 'active' : '';
    return '<a href="' . e(link_url($link)) . '" class="' . e($class) . '"' . ($class === 'active' ? ' aria-current="page"' : '') . '>' . $label . '</a>';
}
/** Buttons from DB (slides / sections) */
function btn_href(string $link): string {
    return link_url($link);
}
function btn_attrs(string $link): string {
    $l = btn_href($link);
    return $l === '#' ? 'href="#" data-disabled' : 'href="' . e($l) . '"';
}
/** Link to one service's own page */
function service_url(array $sv): string { return base_path() . 'service.php?s=' . rawurlencode($sv['slug']); }
function service_by_slug(string $slug): ?array {
    $st = db()->prepare('SELECT * FROM services WHERE slug = ? AND is_active = 1');
    $st->execute([$slug]);
    return $st->fetch() ?: null;
}

/* ---------- Stars ---------- */
function stars(int $n): string {
    $o = '';
    for ($i = 1; $i <= 5; $i++) $o .= '<i class="bi ' . ($i <= $n ? 'bi-star-fill' : 'bi-star') . '"></i>';
    return $o;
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


/* ---------- Public forms ---------- */
function front_csrf(): string {
    if (empty($_SESSION['front_csrf'])) $_SESSION['front_csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['front_csrf'];
}
