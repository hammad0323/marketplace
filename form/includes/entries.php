<?php
/**
 * Entries query builder used by the Parent / Child / Combined views and exports.
 * Every filter uses prepared-statement parameters.
 */

function entries_filter_keys()
{
    return ['form_id', 'sid', 'first_name', 'last_name', 'email', 'phone', 'reference', 'age', 'ticket', 'relationship',
        'date_from', 'date_to', 'tickets_min', 'tickets_max', 'status', 'payment_status', 'q'];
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
            'relationship' => 'c.relationship', 'parent_name' => 's.first_name', 'email' => 's.email', 'date' => 'c.created_at', 'form' => 'fm.title'];
    }
    if ($view === 'combined') {
        return ['id' => 's.id', 'parent_name' => 's.first_name', 'email' => 's.email', 'phone' => 's.phone', 'reference' => 's.reference',
            'child_first' => 'IF(c.id IS NULL, s.first_name, c.first_name)', 'child_last' => 'IF(c.id IS NULL, s.last_name, c.last_name)', 'relationship' => 'c.relationship',
            'ticket' => 'IF(c.id IS NULL, s.ticket_number, c.ticket_number)', 'date' => 's.created_at', 'form' => 'fm.title'];
    }
    return ['id' => 's.id', 'form' => 'fm.title', 'first_name' => 's.first_name', 'last_name' => 's.last_name', 'email' => 's.email', 'phone' => 's.phone',
        'reference' => 's.reference', 'age' => 'CAST(s.age AS UNSIGNED)', 'tickets' => 's.ticket_count', 'ticket' => 's.ticket_number', 'date' => 's.created_at', 'status' => 's.status', 'payment' => 's.payment_status', 'amount' => 's.amount'];
}

function entries_select($view)
{
    if ($view === 'children') {
        return 'SELECT c.*, s.submission_uid, s.first_name AS p_first, s.last_name AS p_last, s.email AS p_email, s.phone AS p_phone, s.reference AS p_reference, s.status, fm.title AS form_title';
    }
    if ($view === 'combined') {
        return 'SELECT s.id AS sid, s.form_id, s.submission_uid, s.first_name, s.last_name, s.email, s.phone, s.reference, s.age, s.ticket_number AS p_ticket, s.ticket_count, s.status, s.payment_status, s.payment_method, s.amount, s.currency, s.created_at,
            fm.title AS form_title, c.id AS cid, r.ord AS group_index,
            IF(c.id IS NULL, s.first_name, c.first_name) AS c_first, IF(c.id IS NULL, s.last_name, c.last_name) AS c_last,
            IF(c.id IS NULL, \'Main registrant\', c.relationship) AS relationship, IF(c.id IS NULL, s.ticket_number, c.ticket_number) AS c_ticket';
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

/** Build header + data rows for export. */
function entries_table_data($view, array $rows, $formId = 0)
{
    $tree = $formId ? load_form_fields($formId) : [];
    $parentFields = [];
    $childFields = [];
    foreach ($tree as $f) {
        if ($f['type'] === 'repeater') {
            foreach ($f['children'] as $ch) {
                if (!is_layout_type($ch['type'])) {
                    $childFields[$ch['name']] = $ch['label'] ?: $ch['name'];
                }
            }
        } elseif (!is_layout_type($f['type'])) {
            $parentFields[$f['name']] = $f['label'] ?: $f['name'];
        }
    }
    $dynamic = $formId && ($parentFields || $childFields);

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
    list($pv, $cv) = $dynamic ? entries_value_maps($sids, $cids) : [[], []];

    $head = [];
    $data = [];
    if ($view === 'parents') {
        if ($dynamic) {
            $head = array_merge(['Submission ID', 'Form'], array_values($parentFields), ['Number of Tickets', 'Submission Date', 'Status', 'Payment Status', 'Payment Method', 'Amount', 'Currency']);
        } else {
            $head = ['Submission ID', 'Form', 'First Name', 'Last Name', 'Email', 'Phone', 'Reference', 'Age', 'Ticket Number', 'Number of Tickets', 'Submission Date', 'Status', 'Payment Status', 'Payment Method', 'Amount', 'Currency'];
        }
        foreach ($rows as $r) {
            if ($dynamic) {
                $line = [$r['submission_uid'], $r['form_title']];
                foreach ($parentFields as $k => $l) {
                    $line[] = $pv[$r['id']][$k] ?? '';
                }
                array_push($line, (int) $r['ticket_count'], $r['created_at'], ucfirst($r['status']));
            } else {
                $line = [$r['submission_uid'], $r['form_title'], $r['first_name'], $r['last_name'], $r['email'], $r['phone'], $r['reference'], $r['age'], $r['ticket_number'], (int) $r['ticket_count'], $r['created_at'], ucfirst($r['status'])];
            }
            array_push($line, entries_pay_label($r['payment_status']), payment_method_labels()[$r['payment_method']] ?? '', $r['payment_status'] === 'none' ? '' : (float) $r['amount'], $r['currency']);
            $data[] = $line;
        }
    } elseif ($view === 'children') {
        if ($dynamic) {
            $head = array_merge(['Child ID', 'Parent Submission ID', 'Form', 'Group #'], array_values($childFields), ['Parent Name', 'Parent Email', 'Parent Phone', 'Parent Reference', 'Submission Date']);
        } else {
            $head = ['Child ID', 'Parent Submission ID', 'Form', 'Group #', 'Ticket Number', 'First Name', 'Last Name', 'Relationship', 'Parent Name', 'Parent Email', 'Parent Phone', 'Parent Reference', 'Submission Date'];
        }
        foreach ($rows as $r) {
            $line = [$r['id'], $r['submission_uid'], $r['form_title'], $r['group_index']];
            if ($dynamic) {
                foreach ($childFields as $k => $l) {
                    $line[] = $cv[$r['id']][$k] ?? '';
                }
            } else {
                array_push($line, $r['ticket_number'], $r['first_name'], $r['last_name'], $r['relationship']);
            }
            array_push($line, trim($r['p_first'] . ' ' . $r['p_last']), $r['p_email'], $r['p_phone'], $r['p_reference'], $r['created_at']);
            $data[] = $line;
        }
    } else {
        if ($dynamic) {
            $head = ['Submission ID', 'Form', 'Submission Date', 'Status', 'Payment Status', 'Amount'];
            foreach ($parentFields as $l) {
                $head[] = 'Parent ' . $l;
            }
            $head[] = 'Person #';
            foreach ($childFields as $l) {
                $head[] = 'Person ' . $l;
            }
        } else {
            $head = ['Submission ID', 'Form', 'Parent Name', 'Parent Email', 'Parent Phone', 'Parent Reference', 'Parent Age', 'Person #', 'First Name', 'Last Name', 'Relationship', 'Ticket Number', 'Submission Date', 'Status', 'Payment Status', 'Amount'];
        }
        foreach ($rows as $r) {
            if ($dynamic) {
                $line = [$r['submission_uid'], $r['form_title'], $r['created_at'], ucfirst($r['status']), entries_pay_label($r['payment_status']), $r['payment_status'] === 'none' ? '' : money($r['amount'], $r['currency'] ?: 'USD')];
                foreach ($parentFields as $k => $l) {
                    $line[] = $pv[$r['sid']][$k] ?? '';
                }
                $line[] = $r['cid'] ? $r['group_index'] : 'Main';
                foreach ($childFields as $k => $l) {
                    if ($r['cid']) {
                        $line[] = $cv[$r['cid']][$k] ?? '';
                    } else { // registrant's own row
                        $line[] = $k === 'relationship' ? 'Main registrant' : ($pv[$r['sid']][$k] ?? '');
                    }
                }
            } else {
                $line = [$r['submission_uid'], $r['form_title'], trim($r['first_name'] . ' ' . $r['last_name']), $r['email'], $r['phone'], $r['reference'], $r['age'],
                    $r['cid'] ? $r['group_index'] : 'Main', $r['c_first'] ?? '', $r['c_last'] ?? '', $r['relationship'] ?? '', $r['c_ticket'] ?? '', $r['created_at'], ucfirst($r['status']), entries_pay_label($r['payment_status']), $r['payment_status'] === 'none' ? '' : money($r['amount'], $r['currency'] ?: 'USD')];
            }
            $data[] = $line;
        }
    }
    return [$head, $data];
}

/** Query string helper keeping current filters. */
function entries_qs(array $over = [])
{
    $q = [];
    foreach (array_merge(entries_filter_keys(), ['view', 'sort', 'dir', 'per_page']) as $k) {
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
