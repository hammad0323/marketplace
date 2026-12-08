<?php
/**
 * Web app bootstrap (server-rendered core PHP pages).
 * Pages are thin PHP shells: PHP handles the session, access control and
 * layout; data comes from the same REST API the mobile app uses, so business
 * rules (limits, permissions, ownership, template access) live in one place.
 */
declare(strict_types=1);
define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/config/config.php';
require APP_ROOT . '/config/constants.php';
require APP_ROOT . '/config/database.php';
require APP_ROOT . '/includes/response.php';
require APP_ROOT . '/includes/functions.php';
require APP_ROOT . '/includes/auth.php';
require APP_ROOT . '/includes/permissions.php';
require APP_ROOT . '/includes/video_optimize.php';
require APP_ROOT . '/includes/hashir.php';

// One login for The Hashir and its digital screens: the same PHP session as the Hashir portal and Super Admin
// (cookie "thsid", same path). A mosque signed in to the portal is signed in here too, and signing out of either
// signs out of both.
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_set_cookie_params(['lifetime' => 0, 'path' => BASE_PATH . '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
session_name('thsid');
session_start();
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/** URL prefix of the backend folder (works at domain root or in a sub-folder). */
function web_base(): string
{
    if (APP_URL !== '') return rtrim(APP_URL, '/');
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    $pos = strpos($script, '/web/');
    return $pos === false ? '' : substr($script, 0, $pos);
}
function web_url(string $path): string { return web_base() . '/web/' . ltrim($path, '/'); }

/** URL of a file in web/assets with its modification time, so browsers never mix old and new scripts after an update. */
function web_asset(string $file): string
{
    $file = ltrim(str_replace('..', '', $file), '/');
    $v = @filemtime(__DIR__ . '/assets/' . $file) ?: 1;
    return web_base() . '/web/assets/' . $file . '?v=' . $v;
}

/** URL of a page of The Hashir website, e.g. hashir_site_url('/portal/dashboard'). */
function hashir_site_url(string $path = ''): string
{
    if (!SIGNAGE_IN_HASHIR_SITE) return rtrim(SITE_URL, '/') . '/' . ltrim($path, '/');
    return BASE_PATH . '/' . ltrim($path, '/');
}

/**
 * The Hashir account signed in to this browser: ['venue', id] (mosque/organization portal) or ['admin', id]
 * (Super Admin), or null. Same idle timeout as the Hashir back office, and using signage keeps it alive.
 */
function hashir_session_account(): ?array
{
    foreach (['admin', 'venue'] as $key) {
        if (empty($_SESSION[$key]['id'])) continue;
        $last = (int)($_SESSION[$key]['last'] ?? 0);
        if ($last && $last < time() - SESSION_IDLE_MINUTES * 60) { unset($_SESSION[$key]); continue; }
        $_SESSION[$key]['last'] = time();
        return [$key, (int)$_SESSION[$key]['id']];
    }
    return null;
}

/** Current signed-in user (fresh from DB), or null. Follows the Hashir session; validates the stored API token. */
function web_user(bool $fresh = false): ?array
{
    static $u = false;
    if ($fresh) $u = false;
    if ($u !== false) return $u;
    // Standalone only: an existing signage e-mail account (not a Hashir account) signed in on web/login.php
    if (!SIGNAGE_IN_HASHIR_SITE && !empty($_SESSION['signage_user']) && !empty($_SESSION['api_token'])) {
        $row = db_one('SELECT u.*, r.role_key FROM th_signage_api_tokens t JOIN th_signage_users u ON u.user_id = t.user_id JOIN th_signage_roles r ON r.role_id = u.role_id
                        WHERE t.token_hash = ? AND t.revoked_at IS NULL AND t.expires_at > UTC_TIMESTAMP()', [sha256($_SESSION['api_token'])]);
        if ($row && (int)$row['user_id'] === (int)$_SESSION['signage_user'] && !user_account_problem($row)) return $u = $row;
        $_SESSION = [];
        return $u = null;
    }
    $acct = hashir_session_account();
    if (!$acct) { unset($_SESSION['api_token']); return $u = null; }
    [$kind, $id] = $acct;
    $tok = $_SESSION['api_token'] ?? null;
    if ($tok) {
        $row = db_one('SELECT u.*, r.role_key FROM th_signage_api_tokens t JOIN th_signage_users u ON u.user_id = t.user_id JOIN th_signage_roles r ON r.role_id = u.role_id
                        WHERE t.token_hash = ? AND t.revoked_at IS NULL AND t.expires_at > UTC_TIMESTAMP()', [sha256($tok)]);
        $same = $row && ($kind === 'venue' ? hashir_venue_of_user((int)$row['user_id']) === $id : hashir_admin_of_user((int)$row['user_id']) === $id);
        if ($same && !user_account_problem($row)) return $u = $row;
        unset($_SESSION['api_token']);   // the Hashir session now belongs to another account
    }
    // First visit in this Hashir session: open (or create) the account's signage workspace
    if ($kind === 'venue') {
        $v = hashir_venue($id);
        if (!$v) return $u = null;
        $user = hashir_link_venue($v);
    } else {
        $a = hdb_one('SELECT admin_id, admin_name, user_name, admin_status FROM th_admin_table WHERE admin_id = ?', [$id]);
        if (!$a || (int)$a['admin_status'] !== 1) return $u = null;
        $user = hashir_link_admin($a);
    }
    if (user_account_problem($user)) return $u = null;
    [$token] = issue_user_token((int)$user['user_id'], 'Hashir ' . ($kind === 'venue' ? 'portal' : 'Super Admin'));
    $_SESSION['api_token'] = $token;
    db_run('UPDATE th_signage_users SET last_login_at = UTC_TIMESTAMP() WHERE user_id = ?', [$user['user_id']]);
    log_activity((int)$user['user_id'], 'auth.login', 'user', (int)$user['user_id'], 'Opened from The Hashir ' . ($kind === 'venue' ? 'portal' : 'Super Admin'));
    return $u = db_one('SELECT u.*, r.role_key FROM th_signage_users u JOIN th_signage_roles r USING (role_id) WHERE u.user_id = ?', [(int)$user['user_id']]);
}

/** Not signed in: go to The Hashir's own login (portal for mosques, /manage for admins), then come back here. */
function web_require_login(bool $admin = false): array
{
    $u = web_user();
    if (!$u && !SIGNAGE_IN_HASHIR_SITE) { header('Location: ' . web_url('login.php')); exit; }
    if (!$u) {
        $back = $_SERVER['REQUEST_URI'] ?? web_url('dashboard.php');
        if ($admin) { $_SESSION['after_login'] = $back; header('Location: ' . hashir_site_url(ADMIN_PATH . '/login')); }
        else { $_SESSION['after_login_portal'] = $back; header('Location: ' . hashir_site_url(PORTAL_PATH . '/login')); }
        exit;
    }
    if ($admin && $u['role_key'] !== ROLE_SUPER_ADMIN) { header('Location: ' . web_url('dashboard.php')); exit; }
    return $u;
}

function web_csrf(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = random_token(16);
    return $_SESSION['csrf'];
}
function web_check_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Invalid form token. Reload the page and try again.'); }
}
