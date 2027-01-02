<?php
/**
 * Volunteer ticket verification & attendance tracking.
 * Works directly on the existing registration records (form_submissions = registrant,
 * child_submissions = additional members). No registration data is copied.
 */

function checkin_page_by_slug($slug)
{
    return db_row('SELECT * FROM checkin_pages WHERE slug = ?', [preg_replace('/[^a-z0-9-]/', '', strtolower((string) $slug))]);
}

function checkin_form_ids(array $page)
{
    $ids = array_values(array_filter(array_map('intval', explode(',', (string) $page['form_ids']))));
    if (!$ids) {
        $t = db_val("SELECT id FROM forms WHERE slug = 'ticket-registration'");
        $ids = $t ? [(int) $t] : [];
    }
    return $ids;
}

function checkin_url(array $page)
{
    return url('checkin.php?p=' . rawurlencode($page['slug']));
}

function checkin_unique_slug($slug, $exceptId = 0)
{
    $base = slugify($slug);
    $slug = $base;
    $i = 2;
    while (db_val('SELECT id FROM checkin_pages WHERE slug = ? AND id <> ?', [$slug, (int) $exceptId])) {
        $slug = $base . '-' . $i++;
    }
    return $slug;
}

/** Paid / Unpaid label from the registration's existing payment status. */
function checkin_payment_label($status)
{
    if ($status === 'paid') {
        return ['paid', 'Paid'];
    }
    if ($status === 'none' || $status === '' || $status === null) {
        return ['unpaid', 'Unpaid (no payment recorded)'];
    }
    return ['unpaid', 'Unpaid (' . ucfirst($status) . ')'];
}

function checkin_digits($s)
{
    return preg_replace('/\D/', '', (string) $s);
}

/** SQL expression: phone with spaces, dashes, brackets, dots and + removed. */
function checkin_phone_sql($col)
{
    return "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE($col, ' ', ''), '-', ''), '(', ''), ')', ''), '+', ''), '.', '')";
}

/**
 * Search registrations of the page's forms.
 * $by: ticket | phone | first_name | last_name
 * Returns a list of registrations, each with its people (registrant + members) and which ones matched.
 */
function checkin_search(array $page, $by, $q)
{
    $q = trim((string) $q);
    $formIds = checkin_form_ids($page);
    if ($q === '' || !$formIds) {
        return [];
    }
    $in = db_in($formIds);
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $params = $formIds;
    switch ($by) {
        case 'ticket':
            $w = "(s.ticket_number = ? OR TRIM(LEADING '0' FROM s.ticket_number) = TRIM(LEADING '0' FROM ?)
                   OR EXISTS (SELECT 1 FROM child_submissions c WHERE c.submission_id = s.id AND (c.ticket_number = ? OR TRIM(LEADING '0' FROM c.ticket_number) = TRIM(LEADING '0' FROM ?))))";
            array_push($params, $q, $q, $q, $q);
            break;
        case 'phone':
            $d = checkin_digits($q);
            if (strlen($d) < 4) {
                return [];
            }
            $w = checkin_phone_sql('s.phone') . ' LIKE ?';
            $params[] = '%' . $d . '%';
            break;
        case 'last_name':
            $w = '(s.last_name LIKE ? OR EXISTS (SELECT 1 FROM child_submissions c WHERE c.submission_id = s.id AND c.last_name LIKE ?))';
            array_push($params, $like, $like);
            break;
        default: // first_name
            $w = '(s.first_name LIKE ? OR EXISTS (SELECT 1 FROM child_submissions c WHERE c.submission_id = s.id AND c.first_name LIKE ?))';
            array_push($params, $like, $like);
            $by = 'first_name';
    }
    $subs = db_all("SELECT s.id, s.submission_uid, s.form_id, s.first_name, s.last_name, s.phone, s.ticket_number, s.status, s.payment_status, s.payment_method, s.amount, s.currency,
            s.attended_at, s.attended_by, f.title AS form_title
        FROM form_submissions s JOIN forms f ON f.id = s.form_id
        WHERE s.form_id IN ($in) AND s.status <> 'cancelled' AND $w ORDER BY s.id DESC LIMIT 25", $params);
    if (!$subs) {
        return [];
    }
    $ids = array_column($subs, 'id');
    $kids = [];
    foreach (db_all('SELECT id, submission_id, group_index, first_name, last_name, relationship, ticket_number, attended_at, attended_by FROM child_submissions WHERE submission_id IN (' . db_in($ids) . ') ORDER BY group_index', $ids) as $c) {
        $kids[$c['submission_id']][] = $c;
    }
    $qLow = mb_strtolower($q);
    $qNum = ltrim($q, '0');
    $matches = function ($p) use ($by, $qLow, $qNum) {
        if ($by === 'ticket') {
            return $p['ticket'] !== '' && (mb_strtolower($p['ticket']) === $qLow || ltrim($p['ticket'], '0') === $qNum);
        }
        if ($by === 'phone') {
            return $p['type'] === 'parent';
        }
        return mb_stripos($p[$by], $qLow) !== false;
    };
    $out = [];
    foreach ($subs as $s) {
        $people = [[
            'type' => 'parent', 'id' => (int) $s['id'], 'first_name' => $s['first_name'], 'last_name' => $s['last_name'],
            'role' => 'Registrant', 'ticket' => (string) $s['ticket_number'], 'attended_at' => $s['attended_at'], 'attended_by' => $s['attended_by'],
        ]];
        foreach ($kids[$s['id']] ?? [] as $c) {
            $people[] = ['type' => 'child', 'id' => (int) $c['id'], 'first_name' => $c['first_name'], 'last_name' => $c['last_name'],
                'role' => $c['relationship'] !== '' ? $c['relationship'] : 'Member ' . (int) $c['group_index'], 'ticket' => (string) $c['ticket_number'],
                'attended_at' => $c['attended_at'], 'attended_by' => $c['attended_by']];
        }
        foreach ($people as &$p) {
            $p['matched'] = $matches($p);
            $p['attended_at_fmt'] = $p['attended_at'] ? fmt_date($p['attended_at']) : '';
        }
        unset($p);
        list($payKey, $payLabel) = checkin_payment_label($s['payment_status']);
        $digits = checkin_digits($s['phone']);
        $out[] = [
            'uid' => $s['submission_uid'], 'form' => $s['form_title'],
            'registrant' => trim($s['first_name'] . ' ' . $s['last_name']),
            'phone' => $digits !== '' ? str_repeat('•', max(0, strlen($digits) - 4)) . substr($digits, -4) : '',
            'payment' => $payKey, 'payment_label' => $payLabel,
            'people' => $people,
        ];
    }
    return $out;
}

/** Mark one ticket holder as attended. Returns [status, message, row]. status: ok | already | error */
function checkin_mark(array $page, $type, $id, $volunteer)
{
    $formIds = checkin_form_ids($page);
    $id = (int) $id;
    $volunteer = mb_substr(trim((string) $volunteer), 0, 120) ?: 'Volunteer';
    if ($type === 'child') {
        $row = db_row('SELECT c.id, c.submission_id, c.first_name, c.last_name, c.attended_at, c.attended_by, s.form_id FROM child_submissions c JOIN form_submissions s ON s.id = c.submission_id WHERE c.id = ?', [$id]);
        $table = 'child_submissions';
    } else {
        $row = db_row('SELECT id, id AS submission_id, first_name, last_name, attended_at, attended_by, form_id FROM form_submissions WHERE id = ?', [$id]);
        $table = 'form_submissions';
    }
    if (!$row || !in_array((int) $row['form_id'], $formIds, true)) {
        return ['error', 'Registration not found.', null];
    }
    // the WHERE attended_at IS NULL makes a double click / two volunteers at once safe
    $n = db_exec("UPDATE $table SET attended_at = NOW(), attended_by = ? WHERE id = ? AND attended_at IS NULL", [$volunteer, $id]);
    $fresh = db_row("SELECT attended_at, attended_by FROM $table WHERE id = ?", [$id]);
    $name = trim($row['first_name'] . ' ' . $row['last_name']);
    if (!$n) {
        return ['already', $name . ' was already marked as attended on ' . fmt_date($fresh['attended_at']) . ($fresh['attended_by'] ? ' by ' . $fresh['attended_by'] : '') . '.', $fresh];
    }
    log_submission($row['submission_id'], 'attended', $name . ' marked as attended by ' . $volunteer . ' (' . $page['name'] . ')');
    return ['ok', $name . ' is now marked as attended.', $fresh];
}
