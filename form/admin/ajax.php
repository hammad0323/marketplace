<?php
/**
 * Admin AJAX endpoint (JSON). All actions require login + CSRF token.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_admin(true);
if (!is_post()) {
    json_out(['ok' => false, 'message' => 'POST required'], 405);
}
csrf_check(true);
$action = post('action');

switch ($action) {
    case 'save_fields':
        $form = get_form((int) post('form_id'));
        if (!$form) {
            json_out(['ok' => false, 'message' => 'Form not found']);
        }
        $tree = json_decode((string) ($_POST['fields'] ?? '[]'), true);
        if (!is_array($tree)) {
            json_out(['ok' => false, 'errors' => ['Invalid field data.']]);
        }
        json_out(save_form_fields($form['id'], $tree));

    case 'ticket_action':
        $ticket = post('ticket');
        $op = post('op');
        $pool = (int) post('pool', '1') ?: 1;
        if ($op === 'release') {
            list($ok, $msg) = ticket_release($ticket, $pool);
        } elseif ($op === 'unavailable') {
            list($ok, $msg) = ticket_set_unavailable($ticket, post('note'), $pool);
        } elseif ($op === 'available') {
            list($ok, $msg) = ticket_set_available($ticket, $pool);
        } elseif ($op === 'assign') {
            list($ok, $msg) = ticket_assign_admin($ticket, (int) post('submission_id'), (int) post('child_id'), $pool);
        } else {
            $ok = false;
            $msg = 'Unknown action';
        }
        json_out(['ok' => $ok, 'message' => $msg, 'stats' => ticket_stats($pool)]);

    case 'ticket_info':
        $t = db_row('SELECT t.*, s.submission_uid, s.first_name, s.last_name, s.email, s.phone, f.title form_title, c.first_name cf, c.last_name cl, c.relationship
            FROM ticket_numbers t LEFT JOIN form_submissions s ON s.id = t.submission_id LEFT JOIN forms f ON f.id = s.form_id
            LEFT JOIN child_submissions c ON c.id = t.child_submission_id WHERE t.pool_id = ? AND t.ticket_number = ?', [(int) post('pool', '1') ?: 1, post('ticket')]);
        json_out(['ok' => (bool) $t, 'ticket' => $t]);

    case 'submission_children':
        $sid = (int) post('submission_id');
        $s = db_row('SELECT id, submission_uid, first_name, last_name, ticket_number FROM form_submissions WHERE id = ? OR submission_uid = ?', [$sid, post('submission_id')]);
        $kids = $s ? db_all('SELECT id, group_index, first_name, last_name, relationship, ticket_number FROM child_submissions WHERE submission_id = ? ORDER BY group_index', [$s['id']]) : [];
        json_out(['ok' => (bool) $s, 'submission' => $s, 'children' => $kids]);

    case 'delete_submission':
        $ok = delete_submission((int) post('id'));
        json_out(['ok' => $ok, 'message' => $ok ? 'Submission deleted.' : 'Could not delete submission.']);

    case 'delete_child':
        $sid = delete_child((int) post('id'));
        json_out(['ok' => (bool) $sid, 'message' => $sid ? 'Child record deleted.' : 'Could not delete.']);

    case 'set_status':
        $st = post('status');
        if (!in_array($st, ['new', 'confirmed', 'pending', 'cancelled'], true)) {
            json_out(['ok' => false, 'message' => 'Invalid status']);
        }
        db_exec('UPDATE form_submissions SET status = ? WHERE id = ?', [$st, (int) post('id')]);
        log_submission((int) post('id'), 'status', 'Status changed to ' . $st);
        json_out(['ok' => true, 'message' => 'Status updated.']);

    case 'set_payment':
        $sid = (int) post('id');
        $st = post('status');
        if (!in_array($st, ['pending', 'paid', 'failed', 'cancelled', 'refunded'], true)) {
            json_out(['ok' => false, 'message' => 'Invalid payment status']);
        }
        $sub = db_row('SELECT * FROM form_submissions WHERE id = ?', [$sid]);
        if (!$sub) {
            json_out(['ok' => false, 'message' => 'Submission not found']);
        }
        $pay = payment_latest($sid);
        if (!$pay) {
            $form = get_form($sub['form_id']);
            $fs = form_settings($form);
            $amount = post('amount') !== '' ? (float) post('amount') : ((float) $sub['amount'] ?: payment_amount($fs, $sub['ticket_count']));
            $pid = payment_create_record($sid, 'manual', $amount, strtoupper($fs['payment']['currency'] ?: 'USD'), post('method') ?: 'Manual payment');
            $pay = db_row('SELECT * FROM payments WHERE id = ?', [$pid]);
        }
        payment_set_status($pay['id'], $st, post('txn'), null, post('note') ?: 'Updated by admin');
        json_out(['ok' => true, 'message' => 'Payment marked as ' . $st . '.']);

    case 'set_attendance':
        // admin correction: mark / undo attendance of the registrant or one member
        $type = post('type') === 'child' ? 'child_submissions' : 'form_submissions';
        $pid = (int) post('id');
        $row = db_row("SELECT id, first_name, last_name, " . ($type === 'child_submissions' ? 'submission_id' : 'id AS submission_id') . " FROM $type WHERE id = ?", [$pid]);
        if (!$row) {
            json_out(['ok' => false, 'message' => 'Record not found']);
        }
        $name = trim($row['first_name'] . ' ' . $row['last_name']);
        $admin = current_admin();
        $by = 'Admin: ' . ($admin['username'] ?? 'admin');
        if (post('on') === '1') {
            db_exec("UPDATE $type SET attended_at = NOW(), attended_by = ? WHERE id = ? AND attended_at IS NULL", [$by, $pid]);
            log_submission($row['submission_id'], 'attended', $name . ' marked as attended by ' . $by);
        } else {
            db_exec("UPDATE $type SET attended_at = NULL, attended_by = '' WHERE id = ?", [$pid]);
            log_submission($row['submission_id'], 'attendance_removed', $name . ' attendance removed by ' . $by);
        }
        json_out(['ok' => true, 'message' => 'Attendance updated.']);

    case 'bulk_delete':
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
        $cids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['child_ids'] ?? [])))));
        $n = 0;
        $m = 0;
        foreach ($cids as $cid) {
            // skip members whose whole registration is being deleted anyway
            $psid = (int) db_val('SELECT submission_id FROM child_submissions WHERE id = ?', [$cid]);
            if ($psid && !in_array($psid, $ids, true)) {
                $m += delete_child($cid) ? 1 : 0;
            }
        }
        foreach ($ids as $id) {
            $n += delete_submission($id) ? 1 : 0;
        }
        $msg = [];
        if ($n || !$m) {
            $msg[] = $n . ' registration' . ($n === 1 ? '' : 's');
        }
        if ($m) {
            $msg[] = $m . ' member record' . ($m === 1 ? '' : 's');
        }
        json_out(['ok' => true, 'message' => implode(' and ', $msg) . ' deleted.']);
}

json_out(['ok' => false, 'message' => 'Unknown action'], 400);
