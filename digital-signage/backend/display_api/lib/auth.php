<?php
/**
 * Authentication.
 *
 *  - Mosque (venue) accounts: th_venue.username / password, sessions in
 *    th_display_auth_tokens (unchanged from the existing display API, so
 *    tokens already stored in the mobile app keep working).
 *  - Super admins: th_admin_table, sessions in th_display_admin_tokens. An
 *    admin acts on one mosque at a time by sending the X-Venue-Id header.
 *  - Display devices: th_display_devices.device_token (player endpoints only).
 */

function ds_generate_token(): string
{
    return bin2hex(random_bytes(32));
}

/**
 * Verifies a stored password without rewriting it. th_venue / th_admin_table
 * passwords are shared with the main thehashir.com site, which may compare
 * them as plain text, so this API never upgrades the stored value.
 */
function ds_password_matches(?string $stored, string $supplied): bool
{
    if ($stored === null || $stored === '' || $supplied === '') {
        return false;
    }
    if (preg_match('/^\$2[aby]\$|^\$argon2/', $stored)) {
        return password_verify($supplied, $stored);
    }
    if (preg_match('/^[a-f0-9]{32}$/i', $stored)) {
        return hash_equals(strtolower($stored), md5($supplied)) || hash_equals($stored, $supplied);
    }
    return hash_equals($stored, $supplied);
}

/** Simple brute-force guard based on the audit log: max 10 failures per IP per 15 minutes. */
function ds_login_throttle(): void
{
    $row = db_one(
        "SELECT COUNT(*) c FROM th_display_audit_logs
          WHERE action = 'auth.login_failed' AND ip_address = ? AND created_at > (NOW() - INTERVAL 15 MINUTE)",
        's',
        [ds_client_ip()]
    );
    if ((int) ($row['c'] ?? 0) >= 10) {
        ds_error('Too many failed sign-in attempts. Please wait 15 minutes and try again.', [], 429);
    }
}

function ds_bearer_token(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if ($header === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp($k, 'Authorization') === 0) {
                $header = $v;
            }
        }
    }
    if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i', trim($header), $m)) {
        return null;
    }
    return strtolower($m[1]);
}

/**
 * Authenticates the caller. Returns:
 *   ['actor' => 'venue'|'admin', 'venue_id' => ?int, 'admin_id' => ?int, 'token' => string]
 * Exits with 401 when missing/invalid/expired.
 */
function ds_auth(): array
{
    static $session = null;
    if ($session !== null) {
        return $session;
    }
    $token = ds_bearer_token();
    if ($token === null) {
        ds_error('Missing or malformed Authorization header.', [], 401);
    }

    $row = db_one('SELECT venue_id, expires_at FROM th_display_auth_tokens WHERE token = ? LIMIT 1', 's', [$token]);
    if ($row !== null) {
        if (strtotime($row['expires_at']) < time()) {
            ds_error('Session expired. Please sign in again.', [], 401);
        }
        db_exec('UPDATE th_display_auth_tokens SET last_used_at = NOW() WHERE token = ?', 's', [$token]);
        [, , $enabled] = ds_venue_limits((int) $row['venue_id']);
        if (!$enabled) {
            ds_error('Digital signage is disabled for this mosque. Please contact The Hashir.', [], 403);
        }
        $session = ['actor' => 'venue', 'venue_id' => (int) $row['venue_id'], 'admin_id' => null, 'token' => $token];
        $GLOBALS['ds_audit_actor'] = $session;
        return $session;
    }

    $row = db_one('SELECT admin_id, expires_at FROM th_display_admin_tokens WHERE token = ? LIMIT 1', 's', [$token]);
    if ($row !== null) {
        if (strtotime($row['expires_at']) < time()) {
            ds_error('Session expired. Please sign in again.', [], 401);
        }
        db_exec('UPDATE th_display_admin_tokens SET last_used_at = NOW() WHERE token = ?', 's', [$token]);
        $venueId = ds_int($_SERVER['HTTP_X_VENUE_ID'] ?? ($_GET['venue_id'] ?? null));
        if ($venueId !== null && db_one('SELECT venue_id FROM th_venue WHERE venue_id = ?', 'i', [$venueId]) === null) {
            ds_error('Unknown mosque.', ['venue_id' => 'Not found'], 404);
        }
        $session = ['actor' => 'admin', 'venue_id' => $venueId, 'admin_id' => (int) $row['admin_id'], 'token' => $token];
        $GLOBALS['ds_audit_actor'] = $session;
        return $session;
    }

    ds_error('Invalid session. Please sign in again.', [], 401);
    return [];
}

/** Like ds_auth() but guarantees a mosque context (admins must pick one). Returns the venue id. */
function ds_auth_venue(): int
{
    $s = ds_auth();
    if ($s['venue_id'] === null) {
        ds_error('Select a mosque first.', ['venue_id' => 'Required for admin sessions'], 422);
    }
    return $s['venue_id'];
}

function ds_require_admin(): array
{
    $s = ds_auth();
    if ($s['actor'] !== 'admin') {
        ds_error('Only The Hashir administrators can do this.', [], 403);
    }
    return $s;
}

function ds_venue_row(int $venueId): ?array
{
    return db_one('SELECT * FROM th_venue WHERE venue_id = ? LIMIT 1', 'i', [$venueId]);
}

/** The {venue_id, venue_title, profile_image, city_id} block login.php returns (VenueSession.fromJson). */
function ds_venue_session_json(array $v): array
{
    return [
        'venue_id' => (int) $v['venue_id'],
        'venue_title' => $v['venue_title'] ?? '',
        'profile_image' => $v['profile_image'] ?: null,
        'profile_image_url' => ds_typed_image_url($v['profile_image'] ?? null, DS_VENUE_IMAGE_BASE_URL),
        'city_id' => $v['city_id'] !== null ? (int) $v['city_id'] : null,
    ];
}
