<?php
/**
 * Live mosque data for the dynamic widgets, read from the existing Hashir
 * tables. Nothing here is copied into a screen's configuration: widgets
 * always show the current values from the database.
 *
 *   prayer_timings      daily azan / iqama (primary source, same as the app)
 *   th_daily_prayers    fallback when a date has no prayer_timings row
 *   th_jummah_prayers   Jummah slots with a from/to validity range
 *   th_venue (+ city/state/country)  mosque details and logo
 *   th_announcement     mosque announcements
 *   th_details          events (1), programs (2), services (3)
 */

const DS_PRAYER_KEYS = ['fajr', 'sunrise', 'dhuhr', 'asr', 'sunset', 'maghrib', 'isha'];
const DS_GRAND_CATEGORY = ['event' => 1, 'program' => 2, 'service' => 3];

function ds_time_is_blank($v): bool
{
    if ($v === null) {
        return true;
    }
    $v = trim((string) $v);
    return $v === '' || preg_match('/^0{1,2}:0{2}(:0{2})?$/', $v) === 1;
}

/** "6:13" / "06:13:00" -> "06:13"; blank -> null. */
function ds_hhmm($v): ?string
{
    if (ds_time_is_blank($v)) {
        return null;
    }
    if (!preg_match('/^(\d{1,2}):(\d{2})/', trim((string) $v), $m)) {
        return null;
    }
    return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
}

/**
 * Many prayer_timings rows store afternoon/evening times in 12-hour form with
 * no AM/PM ("02:58" for Asr, "06:07" for Isha), while others use 24-hour form
 * ("15:45"). Each prayer has a known part of the day, so the hour is
 * corrected per prayer: Fajr/Sunrise stay in the morning, Dhuhr hours before
 * 10 are afternoon (1:00 -> 13:00), and Asr to Isha are always afternoon or
 * evening. 24-hour values pass through unchanged. Output is always 24-hour
 * "HH:MM"; displays format it as 12- or 24-hour themselves.
 */
function ds_to_24h(string $prayer, $raw): ?string
{
    if (ds_time_is_blank($raw) || !preg_match('/^\s*(\d{1,2}):(\d{2})(?::\d{2})?\s*([AaPp][Mm])?/', (string) $raw, $m)) {
        return null;
    }
    $h = (int) $m[1];
    $min = (int) $m[2];
    $meridiem = isset($m[3]) ? strtoupper($m[3]) : null;
    if ($meridiem === 'PM' && $h < 12) {
        $h += 12;
    } elseif ($meridiem === 'AM' && $h === 12) {
        $h = 0;
    } elseif ($meridiem === null) {
        if ($prayer === 'dhuhr' && $h < 10) {
            $h += 12;
        } elseif (in_array($prayer, ['asr', 'sunset', 'maghrib', 'isha'], true) && $h < 12) {
            $h += 12;
        }
    }
    return sprintf('%02d:%02d', $h % 24, $min);
}

function ds_prayer_row_to_times(array $r, string $source): array
{
    if ($source === 'daily') {
        // th_daily_prayers uses zuhr_* and has no sunrise/sunset.
        $r['dhuhr_azan'] = $r['zuhr_azan'] ?? null;
        $r['dhuhr_iqama'] = $r['zuhr_iqama'] ?? null;
    }
    $times = [];
    foreach (DS_PRAYER_KEYS as $key) {
        $azan = in_array($key, ['sunrise', 'sunset'], true) ? ($r[$key] ?? null) : ($r["{$key}_azan"] ?? null);
        $iqama = in_array($key, ['sunrise', 'sunset'], true) ? null : ($r["{$key}_iqama"] ?? null);
        $azan = ds_to_24h($key, $azan);
        if ($azan === null) {
            continue;
        }
        $times[$key] = ['azan' => $azan, 'iqama' => ds_to_24h($key, $iqama)];
    }
    return $times;
}

/** prayer_times.php shape: {date, available, islamic_date, day, prayer_times:{key:{azan,iqama}}}. */
function ds_prayer_days(int $venueId, string $fromDate, int $days): array
{
    $toDate = date('Y-m-d', strtotime($fromDate . ' +' . max(0, $days - 1) . ' days'));
    $byDate = [];
    foreach (db_all(
        'SELECT * FROM prayer_timings WHERE venue_id = ? AND georgian_date BETWEEN ? AND ? ORDER BY georgian_date, id',
        'iss',
        [$venueId, $fromDate, $toDate]
    ) as $r) {
        $byDate[$r['georgian_date']] = $byDate[$r['georgian_date']] ?? ['row' => $r, 'source' => 'timings'];
    }
    if (count($byDate) < $days) {
        foreach (db_all(
            'SELECT * FROM th_daily_prayers WHERE venue_id = ? AND prayer_date BETWEEN ? AND ? ORDER BY prayer_date, id',
            'iss',
            [$venueId, $fromDate, $toDate]
        ) as $r) {
            $byDate[$r['prayer_date']] = $byDate[$r['prayer_date']] ?? ['row' => $r, 'source' => 'daily'];
        }
    }

    $out = [];
    for ($i = 0; $i < $days; $i++) {
        $date = date('Y-m-d', strtotime($fromDate . " +$i days"));
        $entry = $byDate[$date] ?? null;
        $times = $entry ? ds_prayer_row_to_times($entry['row'], $entry['source']) : [];
        $out[] = [
            'date' => $date,
            'available' => $times !== [],
            'islamic_date' => $entry && !empty($entry['row']['islamic_date']) ? $entry['row']['islamic_date'] : null,
            'day' => $entry && !empty($entry['row']['day']) ? $entry['row']['day'] : date('l', strtotime($date)),
            'prayer_times' => $times === [] ? (object) [] : $times,
        ];
    }
    return $out;
}

function ds_prayer_day(int $venueId, string $date): array
{
    return ds_prayer_days($venueId, $date, 1)[0];
}

/**
 * Jummah slots valid on $date (jummah.php shape). With $days > 1 every slot
 * overlapping the window is returned with its from/to so an offline player
 * can pick the right ones for future Fridays itself.
 */
function ds_jummah(int $venueId, string $date, int $days = 1): array
{
    $to = date('Y-m-d', strtotime($date . ' +' . max(0, $days - 1) . ' days'));
    $rows = db_all(
        'SELECT * FROM th_jummah_prayers WHERE venue_id = ? AND from_date <= ? AND to_date >= ? ORDER BY from_date, azan_time',
        'iss',
        [$venueId, $to, $date]
    );
    $out = [];
    foreach ($rows as $r) {
        if (ds_time_is_blank($r['azan_time'])) {
            continue;
        }
        $out[] = [
            'id' => (int) $r['id'],
            'azan_time' => ds_to_24h('dhuhr', $r['azan_time']),
            'iqama_time' => ds_to_24h('dhuhr', $r['iqama_time']) ?? '',
            'place' => $r['place'] !== '' ? $r['place'] : null,
            'imam_name' => $r['imam_name'] !== '' ? $r['imam_name'] : null,
            'from_date' => $r['from_date'],
            'to_date' => $r['to_date'],
        ];
    }
    return $out;
}

/** profile.php "read_only" block (VenueProfile.fromJson) + absolute image URLs. */
function ds_venue_profile(int $venueId): array
{
    $v = db_one(
        'SELECT v.*, ci.city_title, st.state_title, co.country_title
           FROM th_venue v
           LEFT JOIN th_city ci ON ci.city_id = v.city_id
           LEFT JOIN th_state st ON st.state_id = ci.state_id
           LEFT JOIN th_country co ON co.country_id = ci.country_id
          WHERE v.venue_id = ? LIMIT 1',
        'i',
        [$venueId]
    );
    if ($v === null) {
        ds_error('Mosque not found.', [], 404);
    }
    $blank = fn($x) => ($x === null || trim((string) $x) === '') ? null : $x;
    return [
        'venue_id' => (int) $v['venue_id'],
        'venue_title' => $blank($v['venue_title']),
        'venue_aka' => $blank($v['venue_aka']),
        'street_address' => $blank($v['street_address']),
        'city' => $blank($v['city_title']),
        'state' => $blank($v['state_title']),
        'country' => $blank($v['country_title']),
        'postal_code' => $blank($v['postal_code']),
        'phone_number' => $blank($v['phone_number']),
        'email_address' => $blank($v['email_address']),
        'website_link' => $blank($v['website_link']),
        'profile_image' => $blank($v['profile_image']),
        'profile_image_url' => ds_typed_image_url($v['profile_image'], DS_VENUE_IMAGE_BASE_URL),
        'cover_image_url' => ds_typed_image_url($v['back_image'], DS_SITE_BASE_URL . '/images/venue-cover/'),
        'about_details' => $blank(strip_tags((string) $v['about_details'])),
        'url' => $blank($v['url']),
    ];
}

function ds_announcements(int $venueId, int $limit = 10): array
{
    $rows = db_all(
        'SELECT * FROM th_announcement WHERE venue_id = ? ORDER BY schedule_date DESC, news_id DESC LIMIT ?',
        'ii',
        [$venueId, $limit]
    );
    return array_map(fn($r) => [
        'id' => (int) $r['news_id'],
        'title' => $r['news_title'],
        'description' => trim(strip_tags((string) $r['news_description'])),
        'image' => ds_typed_image_url($r['news_image'], DS_ANNOUNCEMENT_IMAGE_BASE_URL),
        'date' => $r['schedule_date'],
    ], $rows);
}

/** Active (not expired) th_details rows of one type for a venue. */
function ds_listings(int $venueId, string $type, int $limit = 20): array
{
    $gc = DS_GRAND_CATEGORY[$type] ?? null;
    if ($gc === null) {
        return [];
    }
    $order = $type === 'event'
        ? "CASE WHEN d.start_date = '0000-00-00' THEN 1 ELSE 0 END, d.start_date ASC, d.detail_id DESC"
        : 'd.detail_id DESC';
    $rows = db_all(
        "SELECT d.*, cat.name AS category_name
           FROM th_details d
           LEFT JOIN th_categories cat ON cat.category_id = d.category_id
          WHERE d.venue_id = ? AND d.grand_category_id = ? AND d.status_verify = 1
            AND (d.expire_date >= CURDATE() OR d.expire_date = '0000-00-00')
          ORDER BY $order
          LIMIT ?",
        'iii',
        [$venueId, $gc, $limit]
    );
    $date = fn($d) => ($d === null || $d === '0000-00-00') ? null : $d;
    return array_map(fn($d) => [
        'id' => (int) $d['detail_id'],
        'title' => $d['details_title'],
        'category' => $d['category_name'],
        'description' => mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags((string) $d['description']))), 0, 400),
        'image' => ds_typed_image_url($d['profile_image_1'] ?: $d['profile_image_2'], DS_DETAILS_IMAGE_BASE_URL),
        'start_date' => $date($d['start_date']),
        'end_date' => $date($d['end_date']),
        'day' => $d['detail_day'] ?: null,
        'time' => $d['detail_time'] ?: null,
        'location' => $d['event_location'] ?: null,
    ], $rows);
}

/** Everything the mosque widgets need, in one block (venue_data.php and the player manifest). */
function ds_venue_bundle(int $venueId, int $prayerDays = 1): array
{
    $today = date('Y-m-d');
    return [
        'profile' => ds_venue_profile($venueId),
        'prayer_days' => ds_prayer_days($venueId, $today, $prayerDays),
        'jummah' => ds_jummah($venueId, $today, $prayerDays),
        'announcements' => ds_announcements($venueId, 10),
        'events' => ds_listings($venueId, 'event', 12),
        'programs' => ds_listings($venueId, 'program', 12),
        'services' => ds_listings($venueId, 'service', 20),
    ];
}
