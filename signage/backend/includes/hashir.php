<?php
/**
 * The Hashir integration.
 *
 *  - Account link: a signage user is linked to a Hashir mosque/organization through the existing
 *    user_settings table (setting_key 'hashir_venue_id'). No table or column is added.
 *  - Single sign-on: The Hashir portal sends a signed, one-time, 2-minute token to web/sso.php.
 *  - "Sign in with The Hashir": the app/web send the portal username + password here; this server asks
 *    The Hashir (HMAC-signed request) to verify them. Passwords are never stored on the signage side.
 *  - Masjid widgets (masjid_*) read live data from The Hashir through api/hashir/feed.php (cached).
 *
 * Config (config/config.php or config.local.php): HASHIR_URL, HASHIR_SECRET, HASHIR_PLAN_KEY.
 */

const HASHIR_SETTING = 'hashir_venue_id';
const HASHIR_WIDGET_PREFIX = 'masjid_';

function hashir_enabled(): bool
{
    return HASHIR_URL !== '' && strlen((string)HASHIR_SECRET) >= 32;
}

function hashir_b64url_decode(string $s): string
{
    $s = strtr($s, '-_', '+/');
    return (string)base64_decode($s . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
}

/** Linked Hashir venue id of a signage user (0 = not linked). */
function hashir_venue_of_user(int $userId): int
{
    static $cache = [];
    if (!array_key_exists($userId, $cache)) {
        $cache[$userId] = (int)db_val('SELECT setting_value FROM user_settings WHERE user_id = ? AND setting_key = ?', [$userId, HASHIR_SETTING]);
    }
    return $cache[$userId];
}

/** Signage user linked to a Hashir venue, or null. */
function hashir_user_of_venue(int $venueId): ?array
{
    return db_one("SELECT u.*, r.role_key FROM user_settings s JOIN users u ON u.user_id = s.user_id JOIN roles r ON r.role_id = u.role_id
                    WHERE s.setting_key = ? AND s.setting_value = ? AND u.deleted_at IS NULL ORDER BY u.user_id LIMIT 1", [HASHIR_SETTING, (string)$venueId]);
}

/**
 * Find or create the signage account for a Hashir venue.
 * $venue: ['id', 'name', 'email', 'timezone', 'type'].
 */
function hashir_link_account(array $venue): array
{
    $vid = (int)$venue['id'];
    if ($vid <= 0) fail('Invalid profile', 400, 'VALIDATION');
    $u = hashir_user_of_venue($vid);
    if ($u) {
        // Keep the business name in step with The Hashir
        if (!empty($venue['name']) && $u['business_name'] !== $venue['name']) {
            db_run('UPDATE users SET business_name = ? WHERE user_id = ?', [mb_substr($venue['name'], 0, 150), $u['user_id']]);
            $u['business_name'] = $venue['name'];
        }
        return $u;
    }
    $email = strtolower(trim((string)($venue['email'] ?? '')));
    // Use the profile email when it is free; otherwise a unique internal address (accounts sign in through The Hashir)
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || db_val('SELECT user_id FROM users WHERE email = ?', [$email])) {
        $email = 'venue-' . $vid . '@' . HASHIR_EMAIL_DOMAIN;
    }
    $tz = (string)($venue['timezone'] ?? 'UTC');
    if (!in_array($tz, timezone_identifiers_list(), true)) $tz = 'UTC';
    $roleId = (int)db_val("SELECT role_id FROM roles WHERE role_key = 'user'");
    db_begin();
    try {
        $uid = db_insert('INSERT INTO users (role_id, full_name, email, password_hash, business_name, timezone, status) VALUES (?, ?, ?, ?, ?, ?, ?)', [
            $roleId, mb_substr((string)$venue['name'] ?: 'Masjid', 0, 150), $email, password_hash(random_token(24), PASSWORD_DEFAULT),
            mb_substr((string)$venue['name'], 0, 150), $tz, 'active',
        ]);
        db_run('INSERT INTO user_settings (user_id, setting_key, setting_value) VALUES (?, ?, ?)', [$uid, HASHIR_SETTING, (string)$vid]);
        $planId = (int)db_val("SELECT plan_id FROM plans WHERE plan_key = ? AND status = 'active'", [HASHIR_PLAN_KEY]);
        if ($planId) {
            db_run("INSERT INTO user_subscriptions (user_id, plan_id, start_date, status, notes) VALUES (?, ?, CURRENT_DATE, 'active', 'The Hashir masjid account')", [$uid, $planId]);
        }
        db_commit();
    } catch (Throwable $e) {
        db_rollback();
        throw $e;
    }
    log_activity($uid, 'hashir.account_linked', 'user', $uid, 'Account created from The Hashir', ['venue_id' => $vid]);
    return db_one('SELECT u.*, r.role_key FROM users u JOIN roles r USING (role_id) WHERE u.user_id = ?', [$uid]);
}

/** Verify a token from The Hashir portal. Returns the payload or null. Each token works once. */
function hashir_verify_sso(string $token): ?array
{
    if (!hashir_enabled() || !preg_match('/^([A-Za-z0-9_-]{20,2000})\.([A-Za-z0-9_-]{20,100})$/', $token, $m)) return null;
    $expect = rtrim(strtr(base64_encode(hash_hmac('sha256', $m[1], HASHIR_SECRET, true)), '+/', '-_'), '=');
    if (!hash_equals($expect, $m[2])) return null;
    $p = json_decode(hashir_b64url_decode($m[1]), true);
    if (!is_array($p) || empty($p['v']) || empty($p['exp']) || (int)$p['exp'] < time() || (int)$p['iat'] > time() + 60 || empty($p['nonce'])) return null;
    // One-time use: remember the nonce in the existing rate_limits table until it expires
    $bucket = 'hashir_sso:' . substr(preg_replace('/[^a-f0-9]/', '', (string)$p['nonce']), 0, 40);
    $win = gmdate('Y-m-d H:i:s', intdiv(time(), 900) * 900);
    if (db_val('SELECT hits FROM rate_limits WHERE bucket_key = ?', [$bucket])) return null;
    db_run('INSERT INTO rate_limits (bucket_key, window_start, hits) VALUES (?, ?, 1)', [$bucket, $win]);
    return $p;
}

/** Ask The Hashir to verify portal credentials. Returns the venue array or throws with a user-facing message. */
function hashir_verify_credentials(string $username, string $password): array
{
    if (!hashir_enabled()) fail('Sign in with The Hashir is not configured', 503, 'NOT_CONFIGURED');
    $body = json_encode(['username' => $username, 'password' => $password, 'ts' => time()]);
    $res = hashir_http(HASHIR_URL . '/api/signage/verify', $body, ['X-Signature: ' . hash_hmac('sha256', $body, HASHIR_SECRET)]);
    $j = json_decode((string)$res['body'], true);
    if ($res['status'] === 200 && is_array($j) && !empty($j['ok']) && !empty($j['venue']['id'])) return $j['venue'];
    if ($res['status'] === 0) fail('The Hashir is not reachable right now. Please try again.', 503, 'HASHIR_UNAVAILABLE');
    fail(is_array($j) && !empty($j['message']) ? (string)$j['message'] : 'The Hashir username or password is incorrect.', $res['status'] === 429 ? 429 : 401, 'INVALID_CREDENTIALS');
}

/** Minimal HTTP client (curl, falls back to streams). POST when $body is given. */
function hashir_http(string $url, ?string $body = null, array $headers = [], int $timeout = 8): array
{
    $headers[] = 'Accept: application/json';
    if ($body !== null) $headers[] = 'Content-Type: application/json';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'SignageHashir/1.0']);
        if ($body !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, $body); }
        $out = curl_exec($ch);
        $status = $out === false ? 0 : (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['status' => $status, 'body' => $out === false ? '' : (string)$out];
    }
    $ctx = stream_context_create(['http' => ['method' => $body !== null ? 'POST' : 'GET', 'header' => implode("\r\n", $headers), 'content' => (string)$body, 'timeout' => $timeout, 'ignore_errors' => true]]);
    $out = @file_get_contents($url, false, $ctx);
    $status = 0;
    foreach ($http_response_header ?? [] as $h) if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) $status = (int)$m[1];
    return ['status' => $out === false ? 0 : $status, 'body' => (string)$out];
}

/** Fill an empty venue_id of a masjid widget with the owner's linked venue. */
function hashir_fill_venue(string $widgetType, array $cfg, int $userId): array
{
    if (strpos($widgetType, HASHIR_WIDGET_PREFIX) !== 0) return $cfg;
    if (empty($cfg['venue_id'])) {
        $vid = hashir_venue_of_user($userId);
        if ($vid) $cfg['venue_id'] = $vid;
    }
    return $cfg;
}

/** Sign a user in on the web app (same session format as web/login.php). */
function hashir_web_sign_in(array $u, string $via): void
{
    session_regenerate_id(true);
    [$token] = issue_user_token((int)$u['user_id'], 'Web browser (The Hashir)');
    $_SESSION['api_token'] = $token;
    db_run('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE user_id = ?', [$u['user_id']]);
    log_activity((int)$u['user_id'], 'auth.login', 'user', (int)$u['user_id'], 'Signed in (' . $via . ')');
}
