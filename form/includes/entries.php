<?php
/**
 * Entries query builder used by the Parent / Child / Combined views and exports.
 * Every filter uses prepared-statement parameters.
 */

function entries_filter_keys()
{
    return ['form_id', 'sid', 'first_name', 'last_name', 'email', 'phone', 'reference', 'age', 'ticket', 'relationship',
        'date_from', 'date_to', 'tickets_min', 'tickets_max', 'status', 'payment_status', 'attendance', 'paid', 'q'];
}

function entries_filters()
{
    $f = [];
    foreach (entries_filter_keys() as $k) {
        $f[$k] = get($k);
    }
    return $f;
}

function entries_view($v)
{
    return in_array($v, ['parents', 'children', 'combined'], true) ? $v : 'parents';
}

/** Build the FROM + WHERE part. */
function entries_sql($view, array $f, array &$params)
{
    $params = [];
    if ($view === 'children') {
        $from = 'FROM child_submissions c JOIN form_submissions s ON s.id = c.submission_id JOIN forms fm ON fm.id = s.form_id';
    } elseif ($view === 'combined') {
        // one row for the parent (registrant) + one row per member
        $from = 'FROM form_submissions s JOIN forms fm ON fm.id = s.form_id'
            . ' JOIN (SELECT id AS sub_id, NULL AS child_id, 0 AS ord FROM form_submissions'
            . ' UNION ALL SELECT submission_id, id, group_index FROM child_submissions) r ON r.sub_id = s.id'
            . ' LEFT JOIN child_submissions c ON c.id = r.child_id';
    } else {
        $from = 'FROM form_submissions s JOIN forms fm ON fm.id = s.form_id';
    }
    $w = ['1=1'];
    $like = function ($v) {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $v) . '%';
    };
    // child-or-parent matcher
    $both = function ($col, $val, $op = 'LIKE') use ($view, &$params, $like) {
        $v = $op === 'LIKE' ? $like($val) : $val;
        if ($view === 'children') {
            $params[] = $v;
            return "c.$col $op ?";
        }
        if ($view === 'combined') {
            $params[] = $v;
            $params[] = $v;
            return "(s.$col $op ? OR c.$col $op ?)";
        }
        $params[] = $v;
        $params[] = $v;
        return "(s.$col $op ? OR EXISTS (SELECT 1 FROM child_submissions cx WHERE cx.submission_id = s.id AND cx.$col $op ?))";
    };

    if ($f['form_id'] !== '') {
        $w[] = 's.form_id = ?';
        $params[] = (int) $f['form_id'];
    }
    if ($f['sid'] !== '') {
        $w[] = '(s.id = ? OR s.submission_uid = ?)';
        $params[] = (int) preg_replace('/\D/', '', $f['sid']);
        $params[] = strtoupper($f['sid']);
    }
    if ($f['first_name'] !== '') {
        $w[] = $both('first_name', $f['first_name']);
    }
    if ($f['last_name'] !== '') {
        $w[] = $both('last_name', $f['last_name']);
    }
    foreach (['email', 'phone', 'reference'] as $k) {
        if ($f[$k] !== '') {
            $w[] = "s.$k LIKE ?";
            $params[] = $like($f[$k]);
        }
    }
    if ($f['age'] !== '') {
        $w[] = 's.age = ?';
        $params[] = $f['age'];
    }
    if ($f['ticket'] !== '') {
        if ($view === 'children') {
            $w[] = 'c.ticket_number LIKE ?';
            $params[] = $like($f['ticket']);
        } else {
            $w[] = $both('ticket_number', $f['ticket']);
        }
    }
    if ($f['relationship'] !== '') {
        if ($view === 'parents') {
            $w[] = 'EXISTS (SELECT 1 FROM child_submissions cr WHERE cr.submission_id = s.id AND cr.relationship = ?)';
        } else {
            $w[] = 'c.relationship = ?';
        }
        $params[] = $f['relationship'];
    }
    if ($f['date_from'] !== '' && strtotime($f['date_from'])) {
        $w[] = 's.created_at >= ?';
        $params[] = date('Y-m-d 00:00:00', strtotime($f['date_from']));
    }
    if ($f['date_to'] !== '' && strtotime($f['date_to'])) {
        $w[] = 's.created_at <= ?';
        $params[] = date('Y-m-d 23:59:59', strtotime($f['date_to']));
    }
    if ($f['tickets_min'] !== '') {
        $w[] = 's.ticket_count >= ?';
        $params[] = (int) $f['tickets_min'];
    }
    if ($f['tickets_max'] !== '') {
        $w[] = 's.ticket_count <= ?';
        $params[] = (int) $f['tickets_max'];
    }
    if (in_array($f['status'], ['new', 'confirmed', 'pending', 'cancelled'], true)) {
        $w[] = 's.status = ?';
        $params[] = $f['status'];
    }
    if (in_array($f['payment_status'], ['none', 'pending', 'paid', 'failed', 'cancelled', 'refunded'], true)) {
        $w[] = 's.payment_status = ?';
        $params[] = $f['payment_status'];
    }
    // attendance is per person: registrant row uses the submission, member rows the child record
    $attCol = $view === 'children' ? 'c.attended_at' : ($view === 'combined' ? 'IF(c.id IS NULL, s.attended_at, c.attended_at)' : 's.attended_at');
    if ($f['attendance'] === 'attended') {
        $w[] = "$attCol IS NOT NULL";
    } elseif ($f['attendance'] === 'not_attended') {
        $w[] = "$attCol IS NULL";
    }
    if ($f['paid'] === 'paid') {
        $w[] = "s.payment_status = 'paid'";
    } elseif ($f['paid'] === 'unpaid') {
        $w[] = "s.payment_status <> 'paid'";
    }
    if ($f['q'] !== '') {
        $q = $like($f['q']);
        $cols = ['s.submission_uid', 's.first_name', 's.last_name', 's.email', 's.phone', 's.reference', 's.ticket_number', "CONCAT(s.first_name, ' ', s.last_name)", 'fm.title'];
        $parts = [];
        foreach ($cols as $c) {
            $parts[] = "$c LIKE ?";
            $params[] = $q;
        }
        if ($view === 'parents') {
            $parts[] = "EXISTS (SELECT 1 FROM child_submissions cq WHERE cq.submission_id = s.id AND (cq.first_name LIKE ? OR cq.last_name LIKE ? OR cq.ticket_number LIKE ? OR CONCAT(cq.first_name, ' ', cq.last_name) LIKE ?))";
        } else {
            $parts[] = "(c.first_name LIKE ? OR c.last_name LIKE ? OR c.ticket_number LIKE ? OR CONCAT(c.first_name, ' ', c.last_name) LIKE ?)";
        }
        array_push($params, $q, $q, $q, $q);
        $w[] = '(' . implode(' OR ', $parts) . ')';
    }
    return $from . ' WHERE ' . implode(' AND ', $w);
}

function entries_sorts($view)
{
    if ($view === 'children') {
        return ['id' => 'c.id', 'parent' => 's.id', 'ticket' => 'c.ticket_number', 'first_name' => 'c.first_name', 'last_name' => 'c.last_name',
            'relationship' => 'c.relationship', 'parent_name' => 's.first_name', 'email' => 's.email', 'date' => 'c.created_at', 'form' => 'fm.title', 'attended' => 'c.attended_at'];
    }
    if ($view === 'combined') {
        return ['id' => 's.id', 'parent_name' => 's.first_name', 'email' => 's.email', 'phone' => 's.phone', 'reference' => 's.reference',
            'child_first' => 'IF(c.id IS NULL, s.first_name, c.first_name)', 'child_last' => 'IF(c.id IS NULL, s.last_name, c.last_name)', 'relationship' => 'c.relationship',
            'ticket' => 'IF(c.id IS NULL, s.ticket_number, c.ticket_number)', 'date' => 's.created_at', 'form' => 'fm.title', 'attended' => 'IF(c.id IS NULL, s.attended_at, c.attended_at)'];
    }
    return ['id' => 's.id', 'form' => 'fm.title', 'first_name' => 's.first_name', 'last_name' => 's.last_name', 'email' => 's.email', 'phone' => 's.phone',
        'reference' => 's.reference', 'age' => 'CAST(s.age AS UNSIGNED)', 'tickets' => 's.ticket_count', 'ticket' => 's.ticket_number', 'date' => 's.created_at', 'status' => 's.status', 'payment' => 's.payment_status', 'amount' => 's.amount', 'attended' => 's.attended_at'];
}

function entries_select($view)
{
    if ($view === 'children') {
        return 'SELECT c.*, s.submission_uid, s.first_name AS p_first, s.last_name AS p_last, s.email AS p_email, s.phone AS p_phone, s.reference AS p_reference, s.status, s.payment_status, fm.title AS form_title';
    }
    if ($view === 'combined') {
        return 'SELECT s.id AS sid, s.form_id, s.submission_uid, s.first_name, s.last_name, s.email, s.phone, s.reference, s.age, s.ticket_number AS p_ticket, s.ticket_count, s.status, s.payment_status, s.payment_method, s.amount, s.currency, s.created_at,
            fm.title AS form_title, c.id AS cid, r.ord AS group_index,
            IF(c.id IS NULL, s.first_name, c.first_name) AS c_first, IF(c.id IS NULL, s.last_name, c.last_name) AS c_last,
            IF(c.id IS NULL, \'Main registrant\', c.relationship) AS relationship, IF(c.id IS NULL, s.ticket_number, c.ticket_number) AS c_ticket,
            IF(c.id IS NULL, s.attended_at, c.attended_at) AS attended_at, IF(c.id IS NULL, s.attended_by, c.attended_by) AS attended_by';
    }
    return 'SELECT s.*, fm.title AS form_title';
}

/** Run the query. Returns [rows, total]. $limit = 0 means all (exports). */
function entries_query($view, array $f, $sort, $dir, $page = 1, $limit = 25)
{
    $params = [];
    $from = entries_sql($view, $f, $params);
    $sorts = entries_sorts($view);
    $order = isset($sorts[$sort]) ? $sorts[$sort] : ($view === 'children' ? 'c.id' : 's.id');
    $dir = strtolower($dir) === 'asc' ? 'ASC' : 'DESC';
    $orderSql = " ORDER BY $order $dir";
    if ($view === 'combined') {
        $orderSql .= ', r.ord ASC';
    } elseif ($view === 'children') {
        $orderSql .= ', c.group_index ASC';
    }
    $total = (int) db_val('SELECT COUNT(*) ' . $from, $params);
    $sql = entries_select($view) . ' ' . $from . $orderSql;
    if ($limit > 0) {
        $sql .= ' LIMIT ' . (int) $limit . ' OFFSET ' . (int) (max(1, $page) - 1) * (int) $limit;
    } else {
        $sql .= ' LIMIT 50000';
    }
    return [db_all($sql, $params), $total];
}

/** Parent + child value maps for a set of rows (used by exports with dynamic columns). */
function entries_value_maps(array $submissionIds, array $childIds)
{
    $pv = [];
    $cv = [];
    foreach (array_chunk(array_values(array_unique($submissionIds)), 1000) as $chunk) {
        foreach (db_all('SELECT submission_id, field_name, field_type, value FROM form_submission_values WHERE submission_id IN (' . db_in($chunk) . ')', $chunk) as $r) {
            $pv[$r['submission_id']][$r['field_name']] = $r['field_type'] === 'file' && $r['value'] ? url($r['value']) : ($r['field_type'] === 'richtext' ? trim(strip_tags($r['value'])) : format_value($r['value']));
        }
    }
    foreach (array_chunk(array_values(array_unique(array_filter($childIds))), 1000) as $chunk) {
        foreach (db_all('SELECT child_id, field_name, field_type, value FROM child_submission_values WHERE child_id IN (' . db_in($chunk) . ')', $chunk) as $r) {
            $cv[$r['child_id']][$r['field_name']] = $r['field_type'] === 'file' && $r['value'] ? url($r['value']) : ($r['field_type'] === 'richtext' ? trim(strip_tags($r['value'])) : format_value($r['value']));
        }
    }
    return [$pv, $cv];
}

/** Field definitions of a form split into parent fields and repeater (member) fields. */
function entries_form_fields($formId)
{
    $parent = [];
    $child = [];
    if (!$formId) {
        return [$parent, $child];
    }
    foreach (load_form_fields($formId) as $f) {
        if ($f['type'] === 'repeater') {
            foreach ($f['children'] as $ch) {
                if (!is_layout_type($ch['type'])) {
                    $child[$ch['name']] = ['label' => $ch['label'] ?: $ch['name'], 'type' => $ch['type']];
                }
            }
        } elseif (!is_layout_type($f['type'])) {
            $parent[$f['name']] = ['label' => $f['label'] ?: $f['name'], 'type' => $f['type']];
        }
    }
    return [$parent, $child];
}

/**
 * All columns available for a view: key => [label, default visible, sort key].
 * With a form selected, every custom field of that form becomes a column too
 * (p:name = parent field, c:name = member / child field).
 */
function entries_columns($view, $formId = 0)
{
    list($pf, $cf) = entries_form_fields($formId);
    $dyn = $formId && ($pf || $cf);
    $col = function ($label, $default, $sort = null) {
        return ['label' => $label, 'default' => $default, 'sort' => $sort];
    };
    $cols = [];
    if ($view === 'children') {
        $cols['child_id'] = $col('Child ID', true, 'id');
        $cols['uid'] = $col('Parent Submission ID', true, 'parent');
        $cols['form'] = $col('Form', !$formId, 'form');
        $cols['group'] = $col('Group #', true);
        foreach (['ticket' => 'Ticket Number', 'first_name' => 'First Name', 'last_name' => 'Last Name', 'relationship' => 'Relationship'] as $k => $l) {
            $cols[$k] = $col($l, !$dyn, $k);
        }
        foreach ($cf as $k => $f) {
            $cols['c:' . $k] = $col($f['label'], true);
        }
        $cols['parent_name'] = $col('Parent Name', true, 'parent_name');
        $cols['parent_email'] = $col('Parent Email', true, 'email');
        $cols['parent_phone'] = $col('Parent Phone', true);
        $cols['parent_reference'] = $col('Parent Reference', !$dyn);
        foreach ($pf as $k => $f) {
            $cols['p:' . $k] = $col('Parent ' . $f['label'], false);
        }
        $cols['date'] = $col('Submission Date', true, 'date');
        $cols['payment_status'] = $col('Payment Status', true);
        $cols['attendance'] = $col('Attendance', true, 'attended');
        $cols['attended_by'] = $col('Marked by (volunteer)', true);
        $cols['attended_at'] = $col('Attended at', false, 'attended');
        return $cols;
    }
    if ($view === 'combined') {
        $cols['uid'] = $col('Submission ID', true, 'id');
        $cols['form'] = $col('Form', !$formId, 'form');
        $cols['parent_name'] = $col('Parent Name', !$dyn, 'parent_name');
        $cols['parent_email'] = $col('Parent Email', !$dyn, 'email');
        $cols['parent_phone'] = $col('Parent Phone', !$dyn, 'phone');
        $cols['parent_reference'] = $col('Parent Reference', !$dyn, 'reference');
        $cols['parent_age'] = $col('Parent Age', false);
        foreach ($pf as $k => $f) {
            if ($f['type'] !== 'payment') {
                $cols['p:' . $k] = $col('Parent ' . $f['label'], true);
            }
        }
        $cols['person'] = $col('Person', true);
        foreach (['first_name' => 'First Name', 'last_name' => 'Last Name', 'relationship' => 'Relationship', 'ticket' => 'Ticket Number'] as $k => $l) {
            $cols[$k] = $col($l, !$dyn || !$cf, $k === 'first_name' ? 'child_first' : ($k === 'last_name' ? 'child_last' : $k));
        }
        foreach ($cf as $k => $f) {
            $cols['c:' . $k] = $col('Person ' . $f['label'], true);
        }
    } else {
        $cols['uid'] = $col('Submission ID', true, 'id');
        $cols['form'] = $col('Form', !$formId, 'form');
        foreach (['first_name' => 'First Name', 'last_name' => 'Last Name', 'email' => 'Email', 'phone' => 'Phone', 'reference' => 'Reference', 'age' => 'Age', 'ticket' => 'Ticket Number'] as $k => $l) {
            $cols[$k] = $col($l, !$dyn, $k);
        }
        foreach ($pf as $k => $f) {
            $cols['p:' . $k] = $col($f['label'], true);
        }
        $cols['tickets'] = $col('Number of Tickets', true, 'tickets');
    }
    $cols['date'] = $col('Submission Date', true, 'date');
    $cols['status'] = $col('Status', true, $view === 'parents' ? 'status' : null);
    $cols['payment_status'] = $col('Payment Status', true, $view === 'parents' ? 'payment' : null);
    $cols['payment_method'] = $col('Payment Method', false);
    $cols['amount'] = $col('Amount', $view === 'parents', $view === 'parents' ? 'amount' : null);
    $cols['attendance'] = $col($view === 'parents' ? 'Attendance (registrant)' : 'Attendance', true, 'attended');
    $cols['attended_by'] = $col('Marked by (volunteer)', true);
    $cols['attended_at'] = $col('Attended at', false, 'attended');
    return $cols;
}

/** Selected column keys (from ?cols=a,b,c) or the defaults. */
function entries_selected_columns(array $all, $param)
{
    $sel = [];
    foreach (array_filter(array_map('trim', explode(',', (string) $param))) as $k) {
        if (isset($all[$k])) {
            $sel[] = $k;
        }
    }
    if (!$sel) {
        foreach ($all as $k => $c) {
            if ($c['default']) {
                $sel[] = $k;
            }
        }
    }
    return $sel;
}

/** Rows as key => plain value (used for both the screen and exports). */
function entries_rows($view, array $rows, $formId = 0)
{
    list($pf, $cf) = entries_form_fields($formId);
    $sids = [];
    $cids = [];
    foreach ($rows as $r) {
        $sids[] = $view === 'combined' ? $r['sid'] : ($view === 'children' ? $r['submission_id'] : $r['id']);
        if ($view === 'children') {
            $cids[] = $r['id'];
        } elseif ($view === 'combined' && $r['cid']) {
            $cids[] = $r['cid'];
        }
    }
    list($pv, $cv) = ($pf || $cf) ? entries_value_maps($sids, $cids) : [[], []];
    $payLabel = function ($r) {
        return payment_method_labels()[$r['payment_method'] ?? ''] ?? ($r['payment_method'] ?? '');
    };
    $out = [];
    foreach ($rows as $r) {
        $o = ['_raw' => $r];
        if ($view === 'children') {
            $sid = $r['submission_id'];
            $o += ['_sid' => $sid, '_cid' => $r['id'], 'child_id' => $r['id'], 'uid' => $r['submission_uid'], 'form' => $r['form_title'], 'group' => $r['group_index'],
                'ticket' => $r['ticket_number'], 'first_name' => $r['first_name'], 'last_name' => $r['last_name'], 'relationship' => $r['relationship'],
                'parent_name' => trim($r['p_first'] . ' ' . $r['p_last']), 'parent_email' => $r['p_email'], 'parent_phone' => $r['p_phone'], 'parent_reference' => $r['p_reference'], 'date' => $r['created_at']];
            foreach ($cf as $k => $f) {
                $o['c:' . $k] = $cv[$r['id']][$k] ?? '';
            }
        } elseif ($view === 'combined') {
            $sid = $r['sid'];
            $o += ['_sid' => $sid, '_cid' => $r['cid'], 'uid' => $r['submission_uid'], 'form' => $r['form_title'], 'parent_name' => trim($r['first_name'] . ' ' . $r['last_name']),
                'parent_email' => $r['email'], 'parent_phone' => $r['phone'], 'parent_reference' => $r['reference'], 'parent_age' => $r['age'],
                'person' => $r['cid'] ? 'Member ' . $r['group_index'] : 'Main', 'first_name' => $r['c_first'], 'last_name' => $r['c_last'], 'relationship' => $r['relationship'], 'ticket' => $r['c_ticket'],
                'date' => $r['created_at'], 'status' => ucfirst($r['status']), 'payment_status' => entries_pay_label($r['payment_status']), 'payment_method' => $payLabel($r),
                'amount' => $r['payment_status'] === 'none' ? '' : money($r['amount'], $r['currency'] ?: 'USD')];
            foreach ($cf as $k => $f) {
                // the registrant's own row reuses parent values with the same field name
                $o['c:' . $k] = $r['cid'] ? ($cv[$r['cid']][$k] ?? '') : ($k === 'relationship' ? 'Main registrant' : ($pv[$sid][$k] ?? ''));
            }
        } else {
            $sid = $r['id'];
            $o += ['_sid' => $sid, '_cid' => null, 'uid' => $r['submission_uid'], 'form' => $r['form_title'], 'first_name' => $r['first_name'], 'last_name' => $r['last_name'],
                'email' => $r['email'], 'phone' => $r['phone'], 'reference' => $r['reference'], 'age' => $r['age'], 'ticket' => $r['ticket_number'], 'tickets' => (int) $r['ticket_count'],
                'date' => $r['created_at'], 'status' => ucfirst($r['status']), 'payment_status' => entries_pay_label($r['payment_status']), 'payment_method' => $payLabel($r),
                'amount' => $r['payment_status'] === 'none' ? '' : money($r['amount'], $r['currency'] ?: 'USD')];
        }
        foreach ($pf as $k => $f) {
            $o['p:' . $k] = $pv[$sid][$k] ?? '';
        }
        $o['attendance'] = !empty($r['attended_at']) ? 'Attended' : 'Not attended';
        $o['attended_by'] = !empty($r['attended_at']) ? (string) $r['attended_by'] : '';
        $o['attended_at'] = !empty($r['attended_at']) ? fmt_date($r['attended_at']) : '';
        if ($view === 'children') {
            $o['payment_status'] = entries_pay_label($r['payment_status']);
        }
        $out[] = $o;
    }
    return $out;
}

/** Header labels + data rows for export, limited to the chosen columns. */
function entries_table_data($view, array $rows, $formId = 0, $colsParam = '')
{
    $all = entries_columns($view, $formId);
    $sel = entries_selected_columns($all, $colsParam);
    $head = [];
    foreach ($sel as $k) {
        $head[] = $all[$k]['label'];
    }
    $data = [];
    foreach (entries_rows($view, $rows, $formId) as $o) {
        $line = [];
        foreach ($sel as $k) {
            $line[] = $o[$k] ?? '';
        }
        $data[] = $line;
    }
    return [$head, $data];
}

/** HTML for one table cell. */
function entries_cell($key, array $o)
{
    $v = $o[$key] ?? '';
    $raw = $o['_raw'];
    switch ($key) {
        case 'uid':
            return '<a class="fw-semibold" href="' . e(url('admin/view.php?id=' . $o['_sid'])) . '">' . e($v) . '</a>';
        case 'child_id':
            return '#' . (int) $v;
        case 'ticket':
            return $v !== '' && $v !== null ? '<span class="badge ticket-badge">' . e($v) . '</span>' : '';
        case 'status':
            return '<span class="badge status-' . e($raw['status']) . '">' . e(ucfirst($raw['status'])) . '</span>';
        case 'payment_status':
            return ($raw['payment_status'] ?? 'none') === 'none' ? '<span class="text-muted small">&mdash;</span>' : '<span class="badge pay-' . e($raw['payment_status']) . '">' . e(ucfirst($raw['payment_status'])) . '</span>';
        case 'attendance':
            return !empty($raw['attended_at']) ? '<span class="badge text-bg-success"><i class="bi bi-check2"></i> Attended</span>' : '<span class="badge text-bg-light border text-muted">Not attended</span>';
        case 'person':
            return $v === 'Main' ? '<span class="badge text-bg-primary">Main</span>' : e($v);
        case 'date':
            return '<span class="small text-nowrap">' . e(fmt_date($v)) . '</span>';
        case 'tickets':
            return '<span class="badge rounded-pill text-bg-light border">' . (int) $v . '</span>';
    }
    if (is_string($v) && preg_match('#^https?://\S+$#', $v)) {
        return '<a href="' . e($v) . '" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i> ' . e(basename(parse_url($v, PHP_URL_PATH))) . '</a>';
    }
    return e(mb_strlen((string) $v) > 120 ? mb_substr((string) $v, 0, 117) . '...' : $v);
}

/** Query string helper keeping current filters. */
function entries_qs(array $over = [])
{
    $q = [];
    foreach (array_merge(entries_filter_keys(), ['view', 'sort', 'dir', 'per_page', 'cols']) as $k) {
        if (isset($_GET[$k]) && $_GET[$k] !== '' && !is_array($_GET[$k])) {
            $q[$k] = $_GET[$k];
        }
    }
    foreach ($over as $k => $v) {
        if ($v === null) {
            unset($q[$k]);
        } else {
            $q[$k] = $v;
        }
    }
    return http_build_query($q);
}

function entries_pay_label($st)
{
    return $st === 'none' || $st === '' || $st === null ? 'Not required' : ucfirst($st);
}
