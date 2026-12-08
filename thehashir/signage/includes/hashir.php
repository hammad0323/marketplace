<?php
/**
 * The Hashir integration — reads the existing Hashir database directly (no copies of Hashir data).
 *
 *  Logins (source of truth stays in Hashir):
 *    - Mosques / organizations sign in with th_venue.username + th_venue.password.
 *    - Admins sign in with th_admin_table (user_name or admin_email + admin_password).
 *    Passwords are checked against those tables and changed there; nothing is stored here.
 *    Because every signage table points at users.user_id (foreign keys), each Hashir account has ONE
 *    small linking row in `users` (internal e-mail, random unusable password) plus a user_settings
 *    row 'hashir_venue_id' or 'hashir_admin_id'. Name and time zone are refreshed from Hashir at every login.
 *
 *  Mosque data for the Masjid widgets comes straight from th_venue, th_city/th_state/th_country,
 *  prayer_timings, th_jummah_prayers, th_announcement, th_details and th_categories.
 *
 *  Old screens made with the earlier display builder (th_display_screens / th_display_media) are converted
 *  into this editor's format once per mosque. The original rows are never modified.
 *
 * Config: HASHIR_DB_* (connection), HASHIR_URL / HASHIR_MEDIA_URL (links and images), HASHIR_ROOT_DIR
 * (folder of the Hashir website, for copying old display images), APP_SECRET (single sign-on from the portal),
 * HASHIR_PLAN_KEY, HASHIR_EMAIL_DOMAIN, HASHIR_PASSWORD_MIGRATE.
 */

const HASHIR_SETTING = 'hashir_venue_id';
const HASHIR_ADMIN_SETTING = 'hashir_admin_id';
const HASHIR_IMPORTED_SETTING = 'hashir_imported_screens';
const HASHIR_WIDGET_PREFIX = 'masjid_';

/** Signage is part of The Hashir and always runs on its database. */
function hashir_enabled(): bool
{
    return true;
}

function hashir_sso_enabled(): bool
{
    return strlen((string)APP_SECRET) >= 32 && !str_starts_with(APP_SECRET, 'change-me');
}

// ---------------------------------------------------------------------------
// Connection for The Hashir's own tables (same database; kept without the signage session settings
// — UTC time zone, strict mode — so Hashir data reads and saves exactly as on the website)
// ---------------------------------------------------------------------------
/** Absolute URL of a page of The Hashir portal on this server (signage lives in the site's /signage folder). */
function hashir_portal_url(string $path = ''): string
{
    if (!SIGNAGE_IN_HASHIR_SITE) return $path === 'forgot' ? HASHIR_FORGOT_URL : rtrim(SITE_URL, '/');
    $site = preg_replace('#/signage$#', '', rtrim(base_url(), '/'));
    return $site . PORTAL_PATH . ($path !== '' ? '/' . ltrim($path, '/') : '');
}

function hdb(): mysqli
{
    static $conn = null;
    if ($conn instanceof mysqli) return $conn;
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $conn = mysqli_init();
    $conn->options(MYSQLI_OPT_INT_AND_FLOAT_NATIVE, 1);
    $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 5);
    $conn->real_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME, (int)DB_PORT, DB_SOCKET !== '' ? DB_SOCKET : null);
    $conn->set_charset('utf8mb4');
    return $conn;
}

function hdb_run(string $sql, array $params = []): mysqli_stmt
{
    $stmt = hdb()->prepare($sql);
    if ($params) {
        $types = '';
        $vals = [];
        foreach ($params as $p) {
            if (is_int($p)) { $types .= 'i'; $vals[] = $p; }
            elseif (is_float($p)) { $types .= 'd'; $vals[] = $p; }
            else { $types .= 's'; $vals[] = $p === null ? null : (string)$p; }
        }
        $stmt->bind_param($types, ...$vals);
    }
    $stmt->execute();
    return $stmt;
}

function hdb_all(string $sql, array $params = []): array
{
    $res = hdb_run($sql, $params)->get_result();
    return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
}

function hdb_one(string $sql, array $params = []): ?array
{
    $rows = hdb_all($sql, $params);
    return $rows[0] ?? null;
}

// ---------------------------------------------------------------------------
// Passwords (same rules as The Hashir website: bcrypt/argon hashes, legacy MD5 or plain text)
// ---------------------------------------------------------------------------
/** @return array{0: bool, 1: bool} [matches, is_legacy_format] */
function hashir_password_check(string $input, ?string $stored): array
{
    $stored = (string)$stored;
    if ($input === '' || $stored === '') return [false, false];
    if (!empty(password_get_info($stored)['algo'])) return [password_verify($input, $stored), false];
    if (preg_match('/^[a-f0-9]{32}$/i', $stored) && hash_equals(strtolower($stored), md5($input))) return [true, true];
    return [hash_equals($stored, $input), true];
}

// ---------------------------------------------------------------------------
// Hashir accounts
// ---------------------------------------------------------------------------
function hashir_state_timezone(?string $state): string
{
    static $map = [
        'ontario' => 'America/Toronto', 'quebec' => 'America/Toronto', 'alberta' => 'America/Edmonton', 'new brunswick' => 'America/Moncton',
        'prince edward island' => 'America/Halifax', 'nova scotia' => 'America/Halifax', 'newfoundland and labrador' => 'America/St_Johns',
        'british columbia' => 'America/Vancouver', 'saskatchewan' => 'America/Regina', 'manitoba' => 'America/Winnipeg',
        'texas' => 'America/Chicago', 'arizona' => 'America/Phoenix', 'washington' => 'America/Los_Angeles', 'california' => 'America/Los_Angeles',
        'oregon' => 'America/Los_Angeles', 'nevada' => 'America/Los_Angeles', 'minnesota' => 'America/Chicago', 'illinois' => 'America/Chicago',
        'alabama' => 'America/Chicago', 'mississippi' => 'America/Chicago', 'missouri' => 'America/Chicago', 'nebraska' => 'America/Chicago',
        'arkansas' => 'America/Chicago', 'north dakota' => 'America/Chicago', 'oklahoma' => 'America/Chicago', 'iowa' => 'America/Chicago',
        'kansas' => 'America/Chicago', 'louisiana' => 'America/Chicago', 'tennessee' => 'America/Chicago', 'wisconsin' => 'America/Chicago',
        'south dakota' => 'America/Chicago', 'montana' => 'America/Denver', 'new mexico' => 'America/Denver', 'wyoming' => 'America/Denver',
        'utah' => 'America/Denver', 'colorado' => 'America/Denver', 'idaho' => 'America/Boise', 'alaska' => 'America/Anchorage',
        'hawaii' => 'Pacific/Honolulu', 'puerto rico' => 'America/Puerto_Rico', 'michigan' => 'America/Detroit', 'indiana' => 'America/Indiana/Indianapolis',
    ];
    $k = mb_strtolower(trim((string)$state));
    return $map[$k] ?? HASHIR_DEFAULT_TIMEZONE;
}

/** Venue row with its location (any verify status). */
function hashir_venue(int $venueId): ?array
{
    return hdb_one('SELECT v.*, c.city_title, s.state_title, co.country_title FROM th_venue v
        LEFT JOIN th_city c ON c.city_id = v.city_id LEFT JOIN th_state s ON s.state_id = c.state_id LEFT JOIN th_country co ON co.country_id = c.country_id
        WHERE v.venue_id = ?', [$venueId]);
}

/** Check a th_venue login. Returns the venue row or null. Migrates a legacy password to a hash when enabled. */
function hashir_login_venue(string $username, string $password): ?array
{
    if (!hashir_enabled() || $username === '' || $password === '') return null;
    foreach (hdb_all('SELECT venue_id, password FROM th_venue WHERE username = ? ORDER BY venue_id LIMIT 5', [$username]) as $r) {
        [$ok, $legacy] = hashir_password_check($password, $r['password']);
        if (!$ok) continue;
        if ($legacy && HASHIR_PASSWORD_MIGRATE === '1') {
            hdb_run('UPDATE th_venue SET password = ? WHERE venue_id = ?', [password_hash($password, PASSWORD_DEFAULT), (int)$r['venue_id']]);
        }
        return hashir_venue((int)$r['venue_id']);
    }
    return null;
}

/** Check a th_admin_table login (active admins only). Returns the admin row (without password) or null. */
function hashir_login_admin(string $login, string $password): ?array
{
    if (!hashir_enabled() || $login === '' || $password === '') return null;
    $a = hdb_one('SELECT admin_id, admin_name, user_name, admin_email, admin_password, admin_status FROM th_admin_table WHERE user_name = ? OR admin_email = ? LIMIT 1', [$login, $login]);
    if (!$a || (int)$a['admin_status'] !== 1) return null;
    [$ok, $legacy] = hashir_password_check($password, $a['admin_password']);
    if (!$ok) return null;
    if ($legacy && HASHIR_PASSWORD_MIGRATE === '1') {
        hdb_run('UPDATE th_admin_table SET admin_password = ? WHERE admin_id = ?', [password_hash($password, PASSWORD_DEFAULT), (int)$a['admin_id']]);
    }
    unset($a['admin_password']);
    return $a;
}

/** user_settings value for a user (cached per request). */
function hashir_setting_of_user(int $userId, string $key): int
{
    static $cache = [];
    $k = $userId . '|' . $key;
    if (!array_key_exists($k, $cache)) {
        $cache[$k] = (int)db_val('SELECT setting_value FROM th_signage_user_settings WHERE user_id = ? AND setting_key = ?', [$userId, $key]);
    }
    return $cache[$k];
}

function hashir_venue_of_user(int $userId): int
{
    return hashir_setting_of_user($userId, HASHIR_SETTING);
}

function hashir_admin_of_user(int $userId): int
{
    return hashir_setting_of_user($userId, HASHIR_ADMIN_SETTING);
}

function hashir_linked_user(string $key, int $id): ?array
{
    return db_one("SELECT u.*, r.role_key FROM th_signage_user_settings s JOIN th_signage_users u ON u.user_id = s.user_id JOIN th_signage_roles r ON r.role_id = u.role_id
                    WHERE s.setting_key = ? AND s.setting_value = ? AND u.deleted_at IS NULL ORDER BY u.user_id LIMIT 1", [$key, (string)$id]);
}

/** Create or refresh the linking row in `users` for a Hashir account. */
function hashir_ensure_user(string $key, int $id, string $name, string $timezone, string $roleKey, string $emailLocal): array
{
    $tz = in_array($timezone, timezone_identifiers_list(), true) ? $timezone : 'UTC';
    $name = mb_substr(trim($name) !== '' ? trim($name) : 'The Hashir', 0, 150);
    $u = hashir_linked_user($key, $id);
    if ($u) {
        if ($u['full_name'] !== $name || $u['business_name'] !== $name || $u['timezone'] !== $tz) {
            db_run('UPDATE th_signage_users SET full_name = ?, business_name = ?, timezone = ? WHERE user_id = ?', [$name, $name, $tz, $u['user_id']]);
        }
        return db_one('SELECT u.*, r.role_key FROM th_signage_users u JOIN th_signage_roles r USING (role_id) WHERE u.user_id = ?', [$u['user_id']]);
    }
    $roleId = (int)db_val('SELECT role_id FROM th_signage_roles WHERE role_key = ?', [$roleKey]);
    $email = $emailLocal . '@' . HASHIR_EMAIL_DOMAIN;   // internal address; contact details stay in The Hashir
    db_begin();
    try {
        $uid = db_insert('INSERT INTO th_signage_users (role_id, full_name, email, password_hash, business_name, timezone, status) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$roleId, $name, $email, password_hash(random_token(24), PASSWORD_DEFAULT), $name, $tz, 'active']);
        db_run('INSERT INTO th_signage_user_settings (user_id, setting_key, setting_value) VALUES (?, ?, ?)', [$uid, $key, (string)$id]);
        if ($roleKey !== ROLE_SUPER_ADMIN) {
            $planId = (int)db_val("SELECT plan_id FROM th_signage_plans WHERE plan_key = ? AND status = 'active'", [HASHIR_PLAN_KEY]);
            if ($planId) db_run("INSERT INTO th_signage_user_subscriptions (user_id, plan_id, start_date, status, notes) VALUES (?, ?, CURRENT_DATE, 'active', 'The Hashir masjid account')", [$uid, $planId]);
        }
        db_commit();
    } catch (Throwable $e) {
        db_rollback();
        throw $e;
    }
    log_activity($uid, 'hashir.account_linked', 'user', $uid, 'Linked to The Hashir', ['type' => $key, 'id' => $id]);
    return db_one('SELECT u.*, r.role_key FROM th_signage_users u JOIN th_signage_roles r USING (role_id) WHERE u.user_id = ?', [$uid]);
}

/** Linking row for a venue (array from hashir_venue()). */
function hashir_link_venue(array $v): array
{
    $u = hashir_ensure_user(HASHIR_SETTING, (int)$v['venue_id'], (string)$v['venue_title'], hashir_state_timezone($v['state_title'] ?? ''), 'user', 'venue-' . (int)$v['venue_id']);
    hashir_import_old_screens((int)$u['user_id'], (int)$v['venue_id']);
    return $u;
}

function hashir_link_admin(array $a): array
{
    return hashir_ensure_user(HASHIR_ADMIN_SETTING, (int)$a['admin_id'], (string)($a['admin_name'] ?: $a['user_name']), HASHIR_DEFAULT_TIMEZONE, ROLE_SUPER_ADMIN, 'admin-' . (int)$a['admin_id']);
}

/**
 * Sign in with Hashir credentials: admin (th_admin_table) or mosque (th_venue).
 * Returns the linking `users` row, or null when the credentials are not a Hashir account.
 */
function hashir_try_login(string $login, string $password): ?array
{
    if (!hashir_enabled()) return null;
    if ($a = hashir_login_admin($login, $password)) return hashir_link_admin($a);
    if ($v = hashir_login_venue($login, $password)) return hashir_link_venue($v);
    return null;
}

/**
 * Change the password of a Hashir-linked user in The Hashir. Returns null when the user is not linked,
 * otherwise true / error message.
 */
function hashir_change_password(int $userId, string $current, string $new)
{
    if (!hashir_enabled()) return null;
    if ($vid = hashir_venue_of_user($userId)) {
        $row = hdb_one('SELECT password FROM th_venue WHERE venue_id = ?', [$vid]);
        if (!$row || !hashir_password_check($current, $row['password'])[0]) return 'Your current password is incorrect';
        hdb_run('UPDATE th_venue SET password = ?, reset_token = NULL, token_expiry = NULL WHERE venue_id = ?', [password_hash($new, PASSWORD_DEFAULT), $vid]);
        return true;
    }
    if ($aid = hashir_admin_of_user($userId)) {
        $row = hdb_one('SELECT admin_password FROM th_admin_table WHERE admin_id = ?', [$aid]);
        if (!$row || !hashir_password_check($current, $row['admin_password'])[0]) return 'Your current password is incorrect';
        hdb_run('UPDATE th_admin_table SET admin_password = ? WHERE admin_id = ?', [password_hash($new, PASSWORD_DEFAULT), $aid]);
        return true;
    }
    return null;
}

// ---------------------------------------------------------------------------
// Single sign-on from The Hashir portal (signed, one-time, 2-minute token)
// ---------------------------------------------------------------------------
function hashir_b64url_decode(string $s): string
{
    $s = strtr($s, '-_', '+/');
    return (string)base64_decode($s . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
}

function hashir_verify_sso(string $token): ?array
{
    if (!hashir_sso_enabled() || !preg_match('/^([A-Za-z0-9_-]{20,2000})\.([A-Za-z0-9_-]{20,100})$/', $token, $m)) return null;
    $expect = rtrim(strtr(base64_encode(hash_hmac('sha256', $m[1], APP_SECRET, true)), '+/', '-_'), '=');
    if (!hash_equals($expect, $m[2])) return null;
    $p = json_decode(hashir_b64url_decode($m[1]), true);
    if (!is_array($p) || empty($p['v']) || empty($p['exp']) || (int)$p['exp'] < time() || (int)$p['iat'] > time() + 60 || empty($p['nonce'])) return null;
    $bucket = 'hashir_sso:' . substr(preg_replace('/[^a-f0-9]/', '', (string)$p['nonce']), 0, 40);
    if (db_val('SELECT hits FROM th_signage_rate_limits WHERE bucket_key = ?', [$bucket])) return null;   // one-time use
    db_run('INSERT INTO th_signage_rate_limits (bucket_key, window_start, hits) VALUES (?, ?, 1)', [$bucket, gmdate('Y-m-d H:i:s', intdiv(time(), 900) * 900)]);
    return $p;
}

/** Sign a user in on the web app (same session format as web/login.php). */
function hashir_web_sign_in(array $u, string $via): void
{
    session_regenerate_id(true);
    [$token] = issue_user_token((int)$u['user_id'], 'Web browser');
    $_SESSION['api_token'] = $token;
    db_run('UPDATE th_signage_users SET last_login_at = UTC_TIMESTAMP() WHERE user_id = ?', [$u['user_id']]);
    log_activity((int)$u['user_id'], 'auth.login', 'user', (int)$u['user_id'], 'Signed in (' . $via . ')');
}

// ---------------------------------------------------------------------------
// Masjid widget data, read directly from the Hashir tables
// ---------------------------------------------------------------------------
function hashir_media_url(string $folder, ?string $file): string
{
    $file = trim((string)$file);
    if ($file === '') return '';
    if (preg_match('#^https?://#i', $file)) return $file;
    return rtrim(HASHIR_MEDIA_URL, '/') . '/images/' . $folder . '/' . implode('/', array_map('rawurlencode', explode('/', ltrim($file, '/'))));
}

/** "6:07 AM" / "13:05:00" → "13:05". '' for empty and the 00:00 placeholder. */
function hashir_hm($t): string
{
    $t = trim((string)$t);
    if ($t === '' || preg_match('/^0?0:00(:00)?(\s*AM)?$/i', $t)) return '';
    $ts = strtotime('2000-01-01 ' . $t);
    return $ts ? date('H:i', $ts) : '';
}

function hashir_clean_text($html, int $max = 0): string
{
    $s = preg_replace('#<(br|/p|/div|/li|/h[1-6])\s*/?>#i', ' ', (string)$html);
    $s = trim(preg_replace('/\s+/u', ' ', str_replace("\xC2\xA0", ' ', html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
    if ($max && mb_strlen($s) > $max) $s = rtrim(mb_substr($s, 0, $max - 1), ' ,.;:-') . '…';
    return $s;
}

function hashir_hijri(string $date): string
{
    if (!class_exists('IntlDateFormatter')) return '';
    try {
        $f = new IntlDateFormatter('en_US@calendar=islamic-umalqura', IntlDateFormatter::LONG, IntlDateFormatter::NONE, 'UTC', IntlDateFormatter::TRADITIONAL, 'd MMMM y');
        $s = $f->format(new DateTime($date . ' 12:00:00', new DateTimeZone('UTC')));
        return $s ? preg_replace('/\s*AH$/', '', $s) : '';
    } catch (Throwable $e) {
        return '';
    }
}

/** Jumu'ah sessions valid on $date; otherwise the last schedule of the same season, flagged stale. */
function hashir_jummah(int $vid, string $date, string $tz): array
{
    $load = fn(string $d) => hdb_all('SELECT azan_time, iqama_time, place, imam_name, to_date FROM th_jummah_prayers WHERE venue_id = ? AND from_date <= ? AND to_date >= ? ORDER BY iqama_time, azan_time', [$vid, $d, $d]);
    $rows = $load($date);
    $stale = false;
    if (!$rows) {
        try { $dst = (new DateTime($date . ' 12:00', new DateTimeZone($tz)))->format('I') === '1'; } catch (Throwable $e) { $dst = false; }
        $last = hdb_one('SELECT MAX(to_date) d FROM th_jummah_prayers WHERE venue_id = ? AND type = ? AND to_date < ?', [$vid, $dst ? 0 : 1, $date]);
        if ($last && $last['d']) {
            $from = hdb_one('SELECT MAX(from_date) d FROM th_jummah_prayers WHERE venue_id = ? AND type = ? AND to_date = ?', [$vid, $dst ? 0 : 1, $last['d']]);
            $rows = $from ? $load($from['d']) : [];
            $stale = (bool)$rows;
        }
    }
    $out = [];
    $seen = [];
    foreach ($rows as $r) {
        $k = $r['azan_time'] . '|' . $r['iqama_time'] . '|' . $r['place'];
        $s = ['khutbah' => hashir_hm($r['azan_time']), 'salah' => hashir_hm($r['iqama_time']), 'imam' => trim((string)$r['imam_name']), 'place' => trim((string)$r['place'])];
        if (isset($seen[$k]) || ($s['khutbah'] === '' && $s['salah'] === '')) continue;
        $seen[$k] = true;
        $out[] = $s;
    }
    return ['sessions' => $out, 'valid_until' => $rows ? $rows[0]['to_date'] : '', 'stale' => $stale];
}

/**
 * Everything the Masjid widgets show for one published mosque/organization, or null.
 * Shape: venue, today, hijri_date, prayer_days[{date, day, islamic_date, times{fajr{adhan,iqamah}…, sunrise, sunset}}],
 * jummah{sessions, valid_until, stale}, announcements[], events[], programs[].
 */
function hashir_feed(int $vid, int $days = 8): ?array
{
    $v = hashir_venue($vid);
    if (!$v || (int)$v['verify_status'] !== 1) return null;
    $tz = hashir_state_timezone($v['state_title']);
    $today = (new DateTime('now', new DateTimeZone($tz)))->format('Y-m-d');
    $end = date('Y-m-d', strtotime($today . ' +' . max(0, $days - 1) . ' days'));

    $byDate = [];
    foreach (hdb_all('SELECT * FROM prayer_timings WHERE venue_id = ? AND georgian_date BETWEEN ? AND ? ORDER BY georgian_date, id', [$vid, $today, $end]) as $r) {
        $byDate[$r['georgian_date']] = $r;   // newest row of a date wins
    }
    $prayerDays = [];
    foreach ($byDate as $date => $r) {
        $t = [];
        foreach (['fajr', 'dhuhr', 'asr', 'maghrib', 'isha'] as $p) $t[$p] = ['adhan' => hashir_hm($r[$p . '_azan']), 'iqamah' => hashir_hm($r[$p . '_iqama'])];
        $t['sunrise'] = hashir_hm($r['sunrise']);
        $t['sunset'] = hashir_hm($r['sunset']);
        $prayerDays[] = ['date' => $date, 'day' => date('l', strtotime($date)), 'islamic_date' => trim((string)$r['islamic_date']), 'times' => $t];
    }

    $ann = [];
    foreach (hdb_all('SELECT news_title, news_description, news_image, created_date, schedule_date FROM th_announcement
            WHERE venue_id = ? AND (created_date >= DATE_SUB(?, INTERVAL 90 DAY) OR schedule_date >= ?) ORDER BY created_date DESC, news_id DESC LIMIT 12', [$vid, $today, $today]) as $a) {
        $ann[] = ['title' => hashir_clean_text($a['news_title']), 'body' => hashir_clean_text($a['news_description'], 400), 'image' => hashir_media_url('announcement', $a['news_image']),
            'date' => strpos((string)$a['created_date'], '0000') === 0 ? '' : (string)$a['created_date']];
    }

    $cats = [];
    foreach (hdb_all('SELECT category_id, TRIM(name) name FROM th_categories') as $c) $cats[(int)$c['category_id']] = $c['name'];
    $events = $programs = [];
    $rows = hdb_all("SELECT details_title, grand_category_id, category_id, start_date, end_date, detail_date, detail_day, detail_time, description, profile_image_1
        FROM th_details WHERE venue_id = ? AND status_verify = 1 AND grand_category_id IN (1, 2)
          AND (grand_category_id <> 1 OR ((expire_date < '1000-01-01' OR expire_date >= ?) AND (end_date < '1000-01-01' OR end_date >= ?)))
        ORDER BY start_date, details_title LIMIT 60", [$vid, $today, $today]);
    foreach ($rows as $d) {
        $valid = fn($x) => $x && strpos((string)$x, '0000') !== 0;
        $when = [];
        if ($valid($d['start_date'])) $when[] = date('D j M Y', strtotime($d['start_date'])) . ($valid($d['end_date']) && $d['end_date'] !== $d['start_date'] ? ' – ' . date('D j M Y', strtotime($d['end_date'])) : '');
        elseif (trim((string)$d['detail_date']) !== '') $when[] = trim($d['detail_date']);
        foreach (['detail_day', 'detail_time'] as $k) if (trim((string)$d[$k]) !== '') $when[] = trim($d[$k]);
        $first = (int)trim(explode(',', (string)$d['category_id'])[0]);
        $item = ['title' => trim($d['details_title']), 'when' => implode(' · ', $when), 'start_date' => $valid($d['start_date']) ? $d['start_date'] : '',
            'end_date' => $valid($d['end_date']) ? $d['end_date'] : '', 'day' => trim((string)$d['detail_day']), 'time' => trim((string)$d['detail_time']),
            'category' => $cats[$first] ?? '', 'summary' => hashir_clean_text($d['description'], 220), 'image' => hashir_media_url('details_picture', $d['profile_image_1'])];
        if ((int)$d['grand_category_id'] === 1) $events[] = $item; else $programs[] = $item;
    }

    $social = [];
    foreach (['facebook', 'instagram', 'youtube', 'twitter', 'tiktok', 'linkedin', 'whatsapp'] as $s) {
        $u = trim((string)($v[$s . '_link'] ?? ''));
        if ($u !== '' && $u !== '#') $social[$s] = preg_match('#^https?://#i', $u) ? $u : 'https://' . ltrim($u, '/');
    }
    $hijri = hashir_hijri($today);
    if ($hijri === '' && $prayerDays && $prayerDays[0]['date'] === $today) $hijri = $prayerDays[0]['islamic_date'];
    $slug = str_replace(' ', '-', trim(preg_replace('/\s+/u', ' ', (string)($v['url'] ?: $v['venue_title']))));
    $website = trim((string)$v['website_link']);
    return [
        'venue' => [
            'id' => $vid, 'name' => trim((string)$v['venue_title']), 'aka' => hashir_clean_text($v['venue_aka']), 'type' => (int)$v['role_id'] === 1 ? 'mosque' : 'organization',
            'logo' => hashir_media_url('venue-images', $v['profile_image']), 'cover' => hashir_media_url('venue-cover', $v['back_image']),
            'address' => trim((string)$v['street_address']), 'city' => trim((string)$v['city_title']), 'state' => trim((string)$v['state_title']),
            'country' => trim((string)$v['country_title']), 'postal_code' => trim((string)$v['postal_code']), 'phone' => trim((string)$v['phone_number']),
            'email' => filter_var(trim((string)$v['email_address']), FILTER_VALIDATE_EMAIL) ? trim($v['email_address']) : '',
            'website' => $website === '' || $website === '#' ? '' : (preg_match('#^https?://#i', $website) ? $website : 'https://' . $website),
            'profile_url' => rtrim(HASHIR_URL, '/') . ((int)$v['role_id'] === 1 ? '/mosques-details/' : '/organization-details/') . rawurlencode($slug) . '/' . $vid,
            'social' => $social, 'timezone' => $tz,
        ],
        'today' => $today,
        'hijri_date' => $hijri,
        'prayer_days' => $prayerDays,
        'jummah' => hashir_jummah($vid, $today, $tz),
        'announcements' => $ann,
        'events' => array_slice($events, 0, 20),
        'programs' => array_slice($programs, 0, 20),
    ];
}

function hashir_search(string $q): array
{
    $like = '%' . $q . '%';
    $out = [];
    foreach (hdb_all('SELECT v.venue_id, v.venue_title, v.role_id, v.profile_image, c.city_title, s.state_title FROM th_venue v
            LEFT JOIN th_city c ON c.city_id = v.city_id LEFT JOIN th_state s ON s.state_id = c.state_id
            WHERE v.verify_status = 1 AND (v.venue_title LIKE ? OR v.venue_aka LIKE ? OR c.city_title LIKE ? OR v.venue_id = ?)
            ORDER BY (v.venue_title LIKE ?) DESC, v.role_id = 1 DESC, v.venue_title LIMIT 20', [$like, $like, $like, ctype_digit($q) ? (int)$q : 0, $q . '%']) as $r) {
        $out[] = ['id' => (int)$r['venue_id'], 'name' => trim($r['venue_title']), 'city' => trim($r['city_title'] . ', ' . $r['state_title'], ', '),
            'type' => (int)$r['role_id'] === 1 ? 'mosque' : 'organization', 'logo' => hashir_media_url('venue-images', $r['profile_image'])];
    }
    return $out;
}

/** Fill an empty venue_id of a masjid widget with the owner's linked venue. */
function hashir_fill_venue(string $widgetType, array $cfg, int $userId): array
{
    if (strpos($widgetType, HASHIR_WIDGET_PREFIX) !== 0 || !empty($cfg['venue_id'])) return $cfg;
    $vid = hashir_venue_of_user($userId);
    if ($vid) $cfg['venue_id'] = $vid;
    return $cfg;
}

// ---------------------------------------------------------------------------
// Converting screens made with the earlier display builder (th_display_screens)
// ---------------------------------------------------------------------------
/** Copy an old th_display_media file into this media library once. Returns media_id or null. */
function hashir_import_media(int $userId, int $oldMediaId, array &$map): ?int
{
    if (isset($map[$oldMediaId])) return $map[$oldMediaId];
    $map[$oldMediaId] = null;
    if (HASHIR_ROOT_DIR === '') return null;
    $m = hdb_one("SELECT file_type, file_path, file_name, mime_type FROM th_display_media WHERE id = ? AND status = 'active'", [$oldMediaId]);
    if (!$m) return null;
    $root = realpath(HASHIR_ROOT_DIR);
    $src = $root ? realpath($root . '/' . ltrim((string)$m['file_path'], '/')) : false;
    if (!$src || strpos($src, $root) !== 0 || !is_file($src)) return null;
    $ext = strtolower(pathinfo($src, PATHINFO_EXTENSION));
    $type = $m['file_type'] === 'video' ? 'video' : 'image';
    if (!in_array($ext, $type === 'video' ? ['mp4'] : ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) return null;
    $name = random_token(16) . '.' . $ext;
    $rel = ($type === 'video' ? 'videos' : 'images') . '/' . gmdate('Y/m') . '/' . $name;
    $abs = storage_abs($rel);
    if (!is_dir(dirname($abs)) && !@mkdir(dirname($abs), 0775, true)) return null;
    if (!@copy($src, $abs)) return null;
    [$w, $h] = $type === 'image' ? (getimagesize($abs) ?: [null, null]) : [null, null];
    $thumb = $type === 'image' ? make_thumbnail($abs, (string)$m['mime_type'], 'thumbnails/' . gmdate('Y/m') . '/' . pathinfo($name, PATHINFO_FILENAME) . '.jpg') : null;
    $id = db_insert('INSERT INTO th_signage_media_library (user_id, file_name, original_name, file_path, thumbnail_path, file_type, mime_type, file_size, width, height, checksum_sha256) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$userId, $name, mb_substr((string)$m['file_name'], 0, 255), $rel, $thumb, $type, (string)$m['mime_type'], (int)filesize($abs), $w, $h, hash_file('sha256', $abs)]);
    return $map[$oldMediaId] = $id;
}

/** Old display layout (grid areas + percentage boxes) → this editor's document. */
function hashir_convert_old_layout(array $old, array $venue, int $userId, array &$mediaMap): array
{
    $cw = max(16, (int)($old['canvas']['width'] ?? 1920));
    $ch = max(16, (int)($old['canvas']['height'] ?? 1080));
    $grid = is_array($old['grid'] ?? null) ? $old['grid'] : ['cols' => 1, 'rows' => 1, 'areas' => []];
    $cols = max(1, (int)($grid['cols'] ?? 12));
    $rows = max(1, (int)($grid['rows'] ?? 12));
    $areas = [];
    foreach ((array)($grid['areas'] ?? []) as $a) {
        $areas[(string)$a['key']] = ['x' => $a['x'] / $cols, 'y' => $a['y'] / $rows, 'w' => $a['w'] / $cols, 'h' => $a['h'] / $rows, 'bg' => $a['background_color'] ?? null];
    }
    $full = ['x' => 0, 'y' => 0, 'w' => 1, 'h' => 1, 'bg' => null];
    $name = trim((string)$venue['venue_title']);
    $fill = fn($s) => str_replace(['{{mosque_name}}', '{{mosque_address}}', '{{mosque_city}}'], [$name, trim((string)$venue['street_address']), trim((string)$venue['city_title'])], (string)$s);
    $widgets = [];
    foreach ($areas as $a) {   // coloured areas become panels behind the widgets
        if (!empty($a['bg'])) $widgets[] = ['widget_type' => 'shape', 'widget_name' => 'Panel', 'position_x' => $a['x'], 'position_y' => $a['y'], 'width' => $a['w'], 'height' => $a['h'],
            'rotation' => 0, 'z_index' => 0, 'is_locked' => false, 'is_visible' => true, 'configuration' => ['shape' => 'rectangle', 'fill_color' => $a['bg'], 'border_radius' => 0]];
    }
    $vid = (int)$venue['venue_id'];
    foreach ((array)($old['widgets'] ?? []) as $w) {
        $p = (array)($w['properties'] ?? []);
        $a = $areas[(string)($w['area_key'] ?? '')] ?? $full;
        $box = ['x' => $a['x'] + $a['w'] * ((float)($w['x'] ?? 0) / 100), 'y' => $a['y'] + $a['h'] * ((float)($w['y'] ?? 0) / 100),
            'w' => max(0.01, $a['w'] * ((float)($w['w'] ?? 100) / 100)), 'h' => max(0.01, $a['h'] * ((float)($w['h'] ?? 100) / 100))];
        $style = array_filter(['color' => $p['font_color'] ?? null, 'font_family' => $p['font_family'] ?? null, 'background_color' => $p['background_color'] ?? null],
            fn($x) => $x !== null && $x !== '' && strtolower((string)$x) !== 'transparent');
        $type = null;
        $cfg = [];
        switch ((string)($w['type'] ?? '')) {
            case 'prayer_times':
                $show = (array)($p['prayers_to_show'] ?? ['fajr', 'dhuhr', 'asr', 'maghrib', 'isha']);
                $type = 'masjid_prayer_times';
                $cfg = ['venue_id' => $vid, 'title' => '', 'show_iqamah' => (bool)($p['show_iqama'] ?? true), 'highlight_next' => (bool)($p['highlight_next'] ?? true),
                    'show_sunrise' => in_array('sunrise', $show, true), 'show_date' => false, 'show_hijri' => false,
                    'display_style' => ($box['w'] * $cw) / max(1, $box['h'] * $ch) > 2 ? 'horizontal' : 'vertical'] + $style;
                break;
            case 'jummah':
                $type = 'masjid_jummah';
                $cfg = ['venue_id' => $vid, 'show_imam' => (bool)($p['show_imam'] ?? true)] + $style;
                break;
            case 'mosque_logo':
                $type = 'masjid_profile';
                $cfg = ['venue_id' => $vid, 'show_logo' => true, 'show_name' => false, 'show_address' => false, 'align' => ($p['align'] ?? 'center') === 'left' ? 'left' : (($p['align'] ?? '') === 'right' ? 'right' : 'center')];
                break;
            case 'mosque_info':
                $f = (array)($p['fields'] ?? ['name', 'address', 'city']);
                $type = 'masjid_profile';
                $cfg = ['venue_id' => $vid, 'show_logo' => false, 'show_name' => in_array('name', $f, true), 'show_address' => (bool)array_intersect(['address', 'city'], $f),
                    'show_contact' => in_array('phone', $f, true), 'show_website' => in_array('website', $f, true), 'align' => $p['align'] ?? 'left'] + $style;
                break;
            case 'clock':
                $type = 'clock';
                $cfg = ['format' => (string)($p['format'] ?? '12') === '24' ? '24h' : '12h', 'show_date' => (bool)($p['show_date'] ?? true), 'show_seconds' => (bool)($p['show_seconds'] ?? false),
                    'align' => $p['align'] ?? 'center'] + $style;
                if (!empty($p['font_size'])) $cfg['font_size'] = (int)$p['font_size'] * 2;
                break;
            case 'heading':
            case 'text':
                $type = $w['type'];
                $cfg = ['text' => $fill($p['text'] ?? ''), 'align' => $p['align'] ?? ($w['type'] === 'heading' ? 'center' : 'left')] + $style;
                if (!empty($p['font_size'])) $cfg['font_size'] = (int)$p['font_size'];
                if (!empty($p['font_weight'])) $cfg['font_weight'] = (int)$p['font_weight'];
                break;
            case 'ticker':
                $type = 'ticker';
                $msgs = array_values(array_filter(array_map('trim', preg_split('/\r?\n|\s\|\s/', $fill($p['text'] ?? '')))));
                $cfg = ['messages' => $msgs ?: ['Welcome'], 'speed' => (int)($p['speed'] ?? 80), 'direction' => ($p['direction'] ?? 'left') === 'right' ? 'right' : 'left'] + $style;
                break;
            case 'announcement':
                $type = 'announcement';
                $cfg = ['title' => $fill($p['title'] ?? ''), 'items' => [['title' => $fill($p['title'] ?? ''), 'body' => $fill($p['description'] ?? '')]]] + $style;
                break;
            case 'text_carousel':
                $items = [];
                foreach ((array)($p['slides'] ?? []) as $s) {
                    $items[] = is_array($s) ? ['title' => $fill($s['title'] ?? ''), 'body' => $fill($s['text'] ?? ($s['body'] ?? ($s['description'] ?? '')))] : ['title' => '', 'body' => $fill($s)];
                }
                $type = 'announcement';
                $cfg = ['title' => '', 'items' => $items ?: [['title' => '', 'body' => '']], 'rotate_seconds' => max(2, (int)round(($p['interval_ms'] ?? 5000) / 1000))] + $style;
                break;
            case 'image':
                $type = 'image';
                $cfg = ['media_id' => !empty($p['media_id']) ? hashir_import_media($userId, (int)$p['media_id'], $mediaMap) : null, 'fit' => $p['fit'] ?? 'cover'];
                break;
            case 'video':
                $mid = !empty($p['media_id']) ? hashir_import_media($userId, (int)$p['media_id'], $mediaMap) : null;
                $type = 'video';
                $cfg = ['items' => $mid ? [['media_id' => $mid]] : []];
                break;
            case 'carousel':
                $items = [];
                foreach ((array)($p['slides'] ?? []) as $s) {
                    $mid = is_array($s) && !empty($s['media_id']) ? hashir_import_media($userId, (int)$s['media_id'], $mediaMap) : null;
                    if ($mid) $items[] = ['media_id' => $mid, 'duration' => max(1, (int)round(($p['interval_ms'] ?? 5000) / 1000))];
                }
                $type = 'image_carousel';
                $cfg = ['items' => $items, 'fit' => $p['fit'] ?? 'cover', 'transition' => in_array($p['transition'] ?? 'fade', ['fade', 'slide', 'none'], true) ? $p['transition'] : 'fade'];
                break;
        }
        if ($type === null) continue;
        $widgets[] = ['widget_type' => $type, 'widget_name' => ucfirst(str_replace('_', ' ', (string)$w['type'])), 'position_x' => round($box['x'], 6), 'position_y' => round($box['y'], 6),
            'width' => round($box['w'], 6), 'height' => round($box['h'], 6), 'rotation' => 0, 'z_index' => (int)($w['z_index'] ?? 1) + 1,
            'is_locked' => false, 'is_visible' => ($w['visible'] ?? true) !== false, 'configuration' => $cfg];
    }
    $bg = (array)($old['background'] ?? []);
    $background = ['type' => 'color', 'value' => $bg['color'] ?? '#0B1B2B', 'media_id' => null, 'config' => ['opacity' => (float)($bg['opacity'] ?? 1)]];
    if (($bg['type'] ?? '') === 'image' && !empty($bg['image_media_id']) && ($mid = hashir_import_media($userId, (int)$bg['image_media_id'], $mediaMap))) {
        $background = ['type' => 'image', 'value' => (string)$mid, 'media_id' => $mid, 'config' => ['fit' => $bg['fit'] ?? 'cover', 'opacity' => (float)($bg['opacity'] ?? 1)]];
    }
    return ['orientation' => $cw >= $ch ? 'landscape' : 'portrait', 'width' => $cw, 'height' => $ch, 'background' => $background, 'widgets' => $widgets];
}

/** Convert the mosque's old display screens once (published ones are published here too). Returns the number imported. */
function hashir_import_old_screens(int $userId, int $venueId): int
{
    if (!hashir_enabled()) return 0;
    try {
        $old = hdb_all('SELECT id, name, configuration_json, status FROM th_display_screens WHERE venue_id = ? AND deleted_at IS NULL ORDER BY id', [$venueId]);
    } catch (Throwable $e) {
        return 0;   // th_display_screens not present
    }
    if (!$old) return 0;
    $done = json_decode((string)db_val('SELECT setting_value FROM th_signage_user_settings WHERE user_id = ? AND setting_key = ?', [$userId, HASHIR_IMPORTED_SETTING]), true) ?: [];
    $todo = array_filter($old, fn($s) => !in_array((int)$s['id'], $done, true));
    if (!$todo) return 0;
    $venue = hashir_venue($venueId);
    $limits = effective_limits($userId);
    $mediaMap = [];
    $n = 0;
    foreach ($todo as $s) {
        $cfg = json_decode((string)$s['configuration_json'], true);
        $done[] = (int)$s['id'];
        if (!is_array($cfg) || !$venue) continue;
        $doc = hashir_convert_old_layout($cfg, $venue, $userId, $mediaMap);
        db_begin();
        try {
            $sid = db_insert('INSERT INTO th_signage_screens (screen_uid, user_id, screen_name, description, orientation, width, height, background_type, background_value, background_config_json, default_duration)
                              VALUES (?, ?, ?, ?, ?, ?, ?, "color", "#17191C", "{}", 10)',
                [uuid4(), $userId, mb_substr(trim((string)$s['name']) ?: 'Screen', 0, 150), 'Imported from the earlier display builder (#' . (int)$s['id'] . ')', $doc['orientation'], $doc['width'], $doc['height']]);
            $screen = db_one('SELECT * FROM th_signage_screens WHERE screen_id = ?', [$sid]);
            write_layout($screen, ['background' => $doc['background'], 'widgets' => $doc['widgets']], $limits, true);
            if ($s['status'] === 'published') publish_screen(db_one('SELECT * FROM th_signage_screens WHERE screen_id = ?', [$sid]), $userId);
            db_commit();
            $n++;
        } catch (Throwable $e) {
            db_rollback();
            app_log('Old screen #' . $s['id'] . ' import failed: ' . $e->getMessage(), 'error.log');
        }
    }
    db_run('INSERT INTO th_signage_user_settings (user_id, setting_key, setting_value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
        [$userId, HASHIR_IMPORTED_SETTING, json_encode(array_values(array_unique($done)))]);
    if ($n) log_activity($userId, 'hashir.screens_imported', 'user', $userId, "Imported {$n} screen(s) from the earlier display builder");
    return $n;
}
