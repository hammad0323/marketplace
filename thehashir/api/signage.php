<?php
/**
 * Endpoints used by the digital signage system (Screen Studio, TV player, web display).
 *
 *   GET  /api/signage/feed?venue=ID[&days=7]   Public JSON: profile, prayer times (today + next days),
 *                                              Jumu'ah, announcements, events & programs. Read-only, cacheable.
 *   GET  /api/signage/search?q=                Public JSON: find mosques/organizations by name or city (widget picker).
 *   POST /api/signage/verify                   Server-to-server, HMAC-signed with SIGNAGE_SECRET: checks a portal
 *                                              username/password and returns the venue. Used for "Sign in with The Hashir".
 *
 * Nothing here changes the database except migrating a legacy password to a hash after a successful
 * verify (same rule as the portal login, PASSWORD_MIGRATE_ON_LOGIN).
 */
$action = isset($seg[2]) ? $seg[2] : '';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Signature');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function abs_media($path)
{
    $m = media($path);
    return preg_match('#^https?://#i', $m) ? $m : SITE_URL . $m;
}

function get_venue_any_public($id)
{
    return db_one('SELECT ' . VENUE_COLS . ' FROM th_venue v ' . VENUE_JOINS . ' WHERE v.venue_id = ?', 'i', array((int)$id));
}

/** "6:07 AM" / "13:05:00" -> "13:05" (24 h). '' for empty or 00:00 placeholders. */
function sg_hm($t)
{
    $f = fmt_time($t);
    if ($f === '') {
        return '';
    }
    $ts = strtotime('2000-01-01 ' . $f);
    return $ts ? date('H:i', $ts) : '';
}

function sg_prayer_day($row)
{
    if (!$row) {
        return null;
    }
    $times = array();
    foreach (array('fajr', 'dhuhr', 'asr', 'maghrib', 'isha') as $p) {
        $times[$p] = array('adhan' => sg_hm($row[$p . '_azan']), 'iqamah' => sg_hm($row[$p . '_iqama']));
    }
    $times['sunrise'] = sg_hm($row['sunrise']);
    $times['sunset'] = sg_hm($row['sunset']);
    return array('date' => $row['georgian_date'], 'day' => date('l', strtotime($row['georgian_date'])), 'islamic_date' => trim((string)$row['islamic_date']), 'times' => $times);
}

if ($action === 'feed') {
    $id = int_param('venue');
    $v = $id ? get_venue($id) : null;
    if (!$v) {
        json_out(array('ok' => false, 'message' => 'Unknown or unpublished profile.'), 404);
    }
    $tz = venue_timezone($v);
    $today = today_in($tz);
    $days = max(1, min(14, int_param('days', 7)));
    $end = date('Y-m-d', strtotime($today . ' +' . ($days - 1) . ' days'));
    $rows = array();
    foreach (db_all('SELECT * FROM prayer_timings WHERE venue_id = ? AND georgian_date BETWEEN ? AND ? ORDER BY georgian_date, id', 'iss', array($id, $today, $end)) as $r) {
        $rows[$r['georgian_date']] = $r; // newest row of a date wins
    }
    $prayerDays = array();
    foreach ($rows as $r) {
        $prayerDays[] = sg_prayer_day($r);
    }
    $j = jummah_for_profile($id, $today, $tz);
    $jSessions = array();
    foreach ($j['sessions'] as $s) {
        $jSessions[] = array('khutbah' => sg_hm($s['khutbah']), 'salah' => sg_hm($s['iqama']), 'imam' => $s['imam'], 'place' => $s['place']);
    }
    $ann = array();
    foreach (venue_announcements($id, $tz) as $a) {
        $ann[] = array('title' => clean_text($a['news_title']), 'body' => excerpt($a['news_description'], 400), 'image' => !empty($a['news_image']) ? abs_media('images/announcement/' . $a['news_image']) : '',
            'date' => valid_date($a['created_date']) ? $a['created_date'] : '');
    }
    $events = array();
    $programs = array();
    foreach (details_for_venue($id, 0, 0, 60) as $d) {
        $cats = detail_categories($d);
        $item = array('title' => trim($d['details_title']), 'when' => detail_when($d), 'start_date' => valid_date($d['start_date']) ? $d['start_date'] : '',
            'end_date' => valid_date($d['end_date']) ? $d['end_date'] : '', 'day' => trim((string)$d['detail_day']), 'time' => trim((string)$d['detail_time']),
            'category' => $cats ? $cats[0]['name'] : '', 'summary' => excerpt($d['description'], 220), 'image' => detail_image($d) !== '' ? abs_media('images/details_picture/' . $d['profile_image_1']) : '',
            'audience' => trim(audience_gender($d['gender_id']) . (audience_ages($d['age_group_id']) !== '' ? ' · ' . audience_ages($d['age_group_id']) : ''), ' ·'));
        if ((int)$d['grand_category_id'] === 1) {
            $events[] = $item;
        } elseif ((int)$d['grand_category_id'] === 2) {
            $programs[] = $item;
        }
    }
    usort($events, function ($a, $b) { return strcmp($a['start_date'] ?: '9999', $b['start_date'] ?: '9999'); });
    require_once __DIR__ . '/../includes/prayer_calc.php';
    $hijri = hijri_date_text($today);
    if ($hijri === '' && $prayerDays && $prayerDays[0]['date'] === $today) {
        $hijri = $prayerDays[0]['islamic_date'];
    }
    $street = trim((string)$v['street_address']);
    $social = array();
    foreach (venue_social($v) as $s) {
        $social[str_replace('_link', '', $s['key'])] = $s['url'];
    }
    header('Cache-Control: public, max-age=120');
    json_out(array(
        'ok' => true,
        'generated_at' => gmdate('c'),
        'venue' => array(
            'id' => $id, 'name' => trim($v['venue_title']), 'aka' => clean_text($v['venue_aka']), 'type' => (int)$v['role_id'] === 1 ? 'mosque' : 'organization',
            'logo' => venue_logo($v) !== '' ? abs_media('images/venue-images/' . $v['profile_image']) : '',
            'cover' => venue_cover($v) !== '' ? abs_media('images/venue-cover/' . $v['back_image']) : '',
            'address' => $street, 'city' => trim((string)$v['city_title']), 'state' => trim((string)$v['state_title']), 'country' => trim((string)$v['country_title']), 'postal_code' => trim((string)$v['postal_code']),
            'phone' => trim((string)$v['phone_number']), 'email' => filter_var(trim((string)$v['email_address']), FILTER_VALIDATE_EMAIL) ? trim($v['email_address']) : '',
            'website' => safe_url($v['website_link']), 'profile_url' => abs_url(venue_url($v)), 'social' => $social, 'timezone' => $tz,
        ),
        'today' => $today,
        'hijri_date' => $hijri,
        'prayer_days' => $prayerDays,
        'jummah' => array('sessions' => $jSessions, 'valid_until' => $j['to'], 'stale' => (bool)$j['stale']),
        'announcements' => $ann,
        'events' => array_slice($events, 0, 20),
        'programs' => array_slice($programs, 0, 20),
    ));
}

if ($action === 'search') {
    $q = str_param('q', 80);
    if (mb_strlen($q, 'UTF-8') < 2) {
        json_out(array('ok' => true, 'results' => array()));
    }
    $like = '%' . $q . '%';
    $rows = db_all('SELECT v.venue_id, v.venue_title, v.role_id, v.profile_image, c.city_title, s.state_title FROM th_venue v
        LEFT JOIN th_city c ON c.city_id = v.city_id LEFT JOIN th_state s ON s.state_id = c.state_id
        WHERE v.verify_status = 1 AND (v.venue_title LIKE ? OR v.venue_aka LIKE ? OR c.city_title LIKE ? OR v.venue_id = ?)
        ORDER BY (v.venue_title LIKE ?) DESC, v.role_id = 1 DESC, v.venue_title LIMIT 20', 'sssis', array($like, $like, $like, ctype_digit($q) ? (int)$q : 0, $q . '%'));
    $out = array();
    foreach ($rows as $r) {
        $out[] = array('id' => (int)$r['venue_id'], 'name' => trim($r['venue_title']), 'city' => trim($r['city_title'] . ', ' . $r['state_title'], ', '),
            'type' => (int)$r['role_id'] === 1 ? 'mosque' : 'organization', 'logo' => venue_logo($r) !== '' ? abs_media('images/venue-images/' . $r['profile_image']) : '');
    }
    header('Cache-Control: public, max-age=300');
    json_out(array('ok' => true, 'results' => $out));
}

if ($action === 'verify') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || SIGNAGE_SECRET === '') {
        json_out(array('ok' => false, 'message' => 'Not available.'), 404);
    }
    $raw = (string)file_get_contents('php://input');
    $sig = isset($_SERVER['HTTP_X_SIGNATURE']) ? (string)$_SERVER['HTTP_X_SIGNATURE'] : '';
    if (strlen($raw) > 4000 || !hash_equals(hash_hmac('sha256', $raw, SIGNAGE_SECRET), $sig)) {
        json_out(array('ok' => false, 'message' => 'Bad signature.'), 401);
    }
    $in = json_decode($raw, true);
    if (!is_array($in) || empty($in['ts']) || abs(time() - (int)$in['ts']) > 300) {
        json_out(array('ok' => false, 'message' => 'Request expired.'), 401);
    }
    $user = trim((string)(isset($in['username']) ? $in['username'] : ''));
    $pass = (string)(isset($in['password']) ? $in['password'] : '');
    $block = login_blocked_message('venue', $user);
    if ($block !== '') {
        json_out(array('ok' => false, 'message' => $block), 429);
    }
    $found = null;
    foreach (db_all('SELECT venue_id, venue_title, role_id, username, password, email_address, verify_status FROM th_venue WHERE username = ? ORDER BY venue_id LIMIT 5', 's', array($user)) as $r) {
        $c = password_check($pass, $r['password']);
        if ($c[0]) {
            $found = $r;
            if ($c[1] && PASSWORD_MIGRATE_ON_LOGIN) {
                db_exec('UPDATE th_venue SET password = ? WHERE venue_id = ?', 'si', array(password_make($pass), (int)$r['venue_id']));
            }
            break;
        }
    }
    if (!$found) {
        login_failed('venue', $user);
        json_out(array('ok' => false, 'message' => 'The Hashir username or password is incorrect.'), 401);
    }
    login_succeeded('venue', $user);
    log_activity('venue', (int)$found['venue_id'], 'signage.sign_in', 'venue', (int)$found['venue_id']);
    $full = get_venue_any_public((int)$found['venue_id']);
    json_out(array('ok' => true, 'venue' => array(
        'id' => (int)$found['venue_id'], 'name' => trim($found['venue_title']), 'type' => (int)$found['role_id'] === 1 ? 'mosque' : 'organization',
        'email' => filter_var(trim((string)$found['email_address']), FILTER_VALIDATE_EMAIL) ? trim($found['email_address']) : '',
        'timezone' => $full ? venue_timezone($full) : DEFAULT_TIMEZONE, 'verified' => (int)$found['verify_status'] === 1,
    )));
}

json_out(array('ok' => false, 'message' => 'Unknown endpoint.'), 404);
