<?php
/**
 * Ticket pool + availability management.
 * Ticket numbers are ALWAYS strings (leading zeros preserved).
 */

function ticket_pad($n)
{
    $pad = max(1, (int) setting('ticket_pad', '4'));
    return str_pad((string) (int) $n, $pad, '0', STR_PAD_LEFT);
}

/** Create ticket numbers start..end (existing ones are skipped). Returns count added. */
function tickets_generate($start, $end)
{
    $start = (int) $start;
    $end = (int) $end;
    if ($start < 0 || $end < $start || $end - $start > 20000) {
        return 0;
    }
    $added = 0;
    $batch = [];
    for ($i = $start; $i <= $end; $i++) {
        $batch[] = ticket_pad($i);
        if (count($batch) === 500 || $i === $end) {
            $sql = 'INSERT IGNORE INTO ticket_numbers (ticket_number, status) VALUES ' . implode(',', array_fill(0, count($batch), "(?, 'available')"));
            $added += (int) db_exec($sql, $batch);
            $batch = [];
        }
    }
    return $added;
}

/** All ticket numbers in the pool (sorted). */
function tickets_pool()
{
    return array_column(db_all('SELECT ticket_number FROM ticket_numbers ORDER BY LENGTH(ticket_number), ticket_number'), 'ticket_number');
}

/** Ticket numbers that cannot be chosen (assigned or unavailable). Optionally ignore a submission's own tickets. */
function tickets_taken($exceptSubmissionId = 0)
{
    return array_column(db_all(
        "SELECT ticket_number FROM ticket_numbers WHERE (status = 'unavailable') OR (status = 'assigned' AND (submission_id IS NULL OR submission_id <> ?))",
        [(int) $exceptSubmissionId]
    ), 'ticket_number');
}

function ticket_stats()
{
    $rows = db_all('SELECT status, COUNT(*) c FROM ticket_numbers GROUP BY status');
    $out = ['available' => 0, 'assigned' => 0, 'unavailable' => 0, 'total' => 0];
    foreach ($rows as $r) {
        $out[$r['status']] = (int) $r['c'];
        $out['total'] += (int) $r['c'];
    }
    return $out;
}

/**
 * Remove a ticket number from the submission data that holds it (core column + value rows).
 */
function ticket_clear_from_submission($ticket, $submissionId, $childId)
{
    if ($childId) {
        db_exec("UPDATE child_submissions SET ticket_number = '' WHERE id = ? AND ticket_number = ?", [(int) $childId, $ticket]);
        db_exec("UPDATE child_submission_values SET value = '' WHERE child_id = ? AND field_type = 'ticket' AND value = ?", [(int) $childId, $ticket]);
    } elseif ($submissionId) {
        db_exec("UPDATE form_submissions SET ticket_number = '' WHERE id = ? AND ticket_number = ?", [(int) $submissionId, $ticket]);
        db_exec("UPDATE form_submission_values SET value = '' WHERE submission_id = ? AND field_type = 'ticket' AND value = ?", [(int) $submissionId, $ticket]);
    }
}

/** Admin: release a ticket so it becomes available again. */
function ticket_release($ticket)
{
    db_begin();
    try {
        $row = db_row('SELECT * FROM ticket_numbers WHERE ticket_number = ? FOR UPDATE', [$ticket]);
        if (!$row) {
            db_rollback();
            return [false, 'Ticket not found.'];
        }
        if ($row['submission_id']) {
            ticket_clear_from_submission($ticket, $row['submission_id'], $row['child_submission_id']);
            log_submission($row['submission_id'], 'ticket_released', 'Ticket ' . $ticket . ' released by admin');
        }
        db_exec('DELETE FROM ticket_assignments WHERE ticket_number = ?', [$ticket]);
        db_exec("UPDATE ticket_numbers SET status = 'available', submission_id = NULL, child_submission_id = NULL, assigned_at = NULL WHERE ticket_number = ?", [$ticket]);
        db_commit();
        return [true, 'Ticket ' . $ticket . ' is now available.'];
    } catch (Throwable $e) {
        db_rollback();
        return [false, $e->getMessage()];
    }
}

function ticket_set_unavailable($ticket, $note = '')
{
    $row = db_row('SELECT status FROM ticket_numbers WHERE ticket_number = ?', [$ticket]);
    if (!$row) {
        return [false, 'Ticket not found.'];
    }
    if ($row['status'] === 'assigned') {
        return [false, 'Ticket is assigned to a submission. Release it first.'];
    }
    db_exec("UPDATE ticket_numbers SET status = 'unavailable', note = ? WHERE ticket_number = ?", [substr($note, 0, 255), $ticket]);
    return [true, 'Ticket ' . $ticket . ' marked as unavailable.'];
}

function ticket_set_available($ticket)
{
    $row = db_row('SELECT status FROM ticket_numbers WHERE ticket_number = ?', [$ticket]);
    if (!$row) {
        return [false, 'Ticket not found.'];
    }
    if ($row['status'] === 'assigned') {
        return ticket_release($ticket);
    }
    db_exec("UPDATE ticket_numbers SET status = 'available', note = '' WHERE ticket_number = ?", [$ticket]);
    return [true, 'Ticket ' . $ticket . ' is now available.'];
}

/**
 * Admin: manually assign a ticket to a parent submission or one of its child records.
 * Any ticket the target already holds is released first.
 */
function ticket_assign_admin($ticket, $submissionId, $childId = 0)
{
    $submissionId = (int) $submissionId;
    $childId = (int) $childId;
    db_begin();
    try {
        $sub = db_row('SELECT id, form_id, ticket_number FROM form_submissions WHERE id = ? FOR UPDATE', [$submissionId]);
        if (!$sub) {
            throw new RuntimeException('Submission #' . $submissionId . ' not found.');
        }
        $child = null;
        if ($childId) {
            $child = db_row('SELECT id, ticket_number FROM child_submissions WHERE id = ? AND submission_id = ? FOR UPDATE', [$childId, $submissionId]);
            if (!$child) {
                throw new RuntimeException('Child record not found for this submission.');
            }
        }
        $t = db_row('SELECT * FROM ticket_numbers WHERE ticket_number = ? FOR UPDATE', [$ticket]);
        if (!$t) {
            throw new RuntimeException('Ticket ' . $ticket . ' does not exist in the pool.');
        }
        if ($t['status'] !== 'available') {
            throw new RuntimeException('Ticket ' . $ticket . ' is not available (' . $t['status'] . ').');
        }
        // release old ticket held by the target
        $old = $child ? $child['ticket_number'] : $sub['ticket_number'];
        if ($old !== '' && $old !== null) {
            db_exec('DELETE FROM ticket_assignments WHERE ticket_number = ?', [$old]);
            db_exec("UPDATE ticket_numbers SET status = 'available', submission_id = NULL, child_submission_id = NULL, assigned_at = NULL WHERE ticket_number = ?", [$old]);
        }
        db_exec("INSERT INTO ticket_assignments (ticket_number, submission_id, child_submission_id, form_id, assigned_by, created_at) VALUES (?, ?, ?, ?, 'admin', NOW())",
            [$ticket, $submissionId, $childId ?: null, (int) $sub['form_id']]);
        db_exec("UPDATE ticket_numbers SET status = 'assigned', submission_id = ?, child_submission_id = ?, assigned_at = NOW() WHERE ticket_number = ?",
            [$submissionId, $childId ?: null, $ticket]);
        if ($child) {
            db_exec('UPDATE child_submissions SET ticket_number = ? WHERE id = ?', [$ticket, $childId]);
            $n = db_exec("UPDATE child_submission_values SET value = ? WHERE child_id = ? AND field_type = 'ticket'", [$ticket, $childId]);
            if (!db_val("SELECT id FROM child_submission_values WHERE child_id = ? AND field_type = 'ticket'", [$childId])) {
                db_exec("INSERT INTO child_submission_values (child_id, field_name, field_label, field_type, value) VALUES (?, 'ticket_number', 'Ticket Number', 'ticket', ?)", [$childId, $ticket]);
            }
        } else {
            db_exec('UPDATE form_submissions SET ticket_number = ? WHERE id = ?', [$ticket, $submissionId]);
            db_exec("UPDATE form_submission_values SET value = ? WHERE submission_id = ? AND field_type = 'ticket'", [$ticket, $submissionId]);
            if (!db_val("SELECT id FROM form_submission_values WHERE submission_id = ? AND field_type = 'ticket'", [$submissionId])) {
                db_exec("INSERT INTO form_submission_values (submission_id, field_name, field_label, field_type, value) VALUES (?, 'ticket_number', 'Ticket Number', 'ticket', ?)", [$submissionId, $ticket]);
            }
        }
        log_submission($submissionId, 'ticket_assigned', 'Ticket ' . $ticket . ' assigned by admin' . ($childId ? ' to child #' . $childId : ''));
        db_commit();
        return [true, 'Ticket ' . $ticket . ' assigned to submission #' . $submissionId . '.'];
    } catch (Throwable $e) {
        db_rollback();
        return [false, $e->getMessage()];
    }
}
