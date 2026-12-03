<?php
/**
 * Ticket pools + availability management.
 * Each pool is an independent range (e.g. "Gala 2026" 0001-0700, "VIP" V-001-V-050).
 * A Ticket Number field chooses its pool. Ticket numbers are ALWAYS strings.
 */

function ticket_pools()
{
    return db_all("SELECT p.*, (SELECT COUNT(*) FROM ticket_numbers t WHERE t.pool_id = p.id) total,
        (SELECT COUNT(*) FROM ticket_numbers t WHERE t.pool_id = p.id AND t.status = 'available') available,
        (SELECT COUNT(*) FROM ticket_numbers t WHERE t.pool_id = p.id AND t.status = 'assigned') assigned,
        (SELECT COUNT(*) FROM ticket_numbers t WHERE t.pool_id = p.id AND t.status = 'unavailable') unavailable,
        (SELECT MIN(ticket_number) FROM ticket_numbers t WHERE t.pool_id = p.id) first_no,
        (SELECT MAX(ticket_number) FROM ticket_numbers t WHERE t.pool_id = p.id) last_no
        FROM ticket_pools p ORDER BY p.id");
}

function ticket_pool($id)
{
    return db_row('SELECT * FROM ticket_pools WHERE id = ?', [(int) $id]);
}

function ticket_pool_create($name, $prefix, $pad)
{
    return db_exec('INSERT INTO ticket_pools (name, prefix, pad, created_at) VALUES (?, ?, ?, NOW())',
        [mb_substr(trim($name) ?: 'Ticket Pool', 0, 120), preg_replace('/[^A-Za-z0-9\-]/', '', mb_substr($prefix, 0, 10)), max(1, min(10, (int) $pad))]);
}

function ticket_format(array $pool, $n)
{
    return $pool['prefix'] . str_pad((string) (int) $n, max(1, (int) $pool['pad']), '0', STR_PAD_LEFT);
}

/** Kept for compatibility: format with the main pool. */
function ticket_pad($n)
{
    $pool = ticket_pool(1) ?: ['prefix' => '', 'pad' => setting('ticket_pad', '4')];
    return ticket_format($pool, $n);
}

/** Create ticket numbers start..end in a pool (existing ones are skipped). Returns count added. */
function tickets_generate($start, $end, $poolId = 1)
{
    $pool = ticket_pool($poolId);
    $start = (int) $start;
    $end = (int) $end;
    if (!$pool || $start < 0 || $end < $start || $end - $start > 20000) {
        return 0;
    }
    $added = 0;
    $batch = [];
    for ($i = $start; $i <= $end; $i++) {
        $batch[] = (int) $pool['id'];
        $batch[] = ticket_format($pool, $i);
        if (count($batch) === 1000 || $i === $end) {
            $sql = 'INSERT IGNORE INTO ticket_numbers (pool_id, ticket_number, status) VALUES ' . implode(',', array_fill(0, count($batch) / 2, "(?, ?, 'available')"));
            $added += (int) db_exec($sql, $batch);
            $batch = [];
        }
    }
    return $added;
}

/** All ticket numbers in a pool (sorted). */
function tickets_pool($poolId = 1)
{
    return array_column(db_all('SELECT ticket_number FROM ticket_numbers WHERE pool_id = ? ORDER BY LENGTH(ticket_number), ticket_number', [(int) $poolId]), 'ticket_number');
}

/** Numbers that cannot be chosen in a pool. Optionally ignore a submission's own tickets. */
function tickets_taken($exceptSubmissionId = 0, $poolId = 1)
{
    return array_column(db_all(
        "SELECT ticket_number FROM ticket_numbers WHERE pool_id = ? AND ((status = 'unavailable') OR (status = 'assigned' AND (submission_id IS NULL OR submission_id <> ?)))",
        [(int) $poolId, (int) $exceptSubmissionId]
    ), 'ticket_number');
}

/** Pool ids used by ticket fields in a field tree. */
function tree_ticket_pools(array $tree)
{
    $ids = [];
    foreach (flatten_fields($tree) as $f) {
        if ($f['type'] === 'ticket') {
            $ids[(int) ($f['config']['pool_id'] ?? 1) ?: 1] = true;
        }
    }
    return array_keys($ids);
}

/** Data for the public form JS: {poolId: {pool:[...], taken:[...]}} */
function tickets_js_data(array $tree, $exceptSubmissionId = 0)
{
    $out = [];
    foreach (tree_ticket_pools($tree) as $pid) {
        $out[$pid] = ['pool' => tickets_pool($pid), 'taken' => tickets_taken($exceptSubmissionId, $pid)];
    }
    return $out;
}

function tickets_taken_map(array $poolIds, $exceptSubmissionId = 0)
{
    $out = [];
    foreach ($poolIds as $pid) {
        $out[(int) $pid] = tickets_taken($exceptSubmissionId, (int) $pid);
    }
    return $out;
}

function ticket_stats($poolId = 0)
{
    $rows = $poolId
        ? db_all('SELECT status, COUNT(*) c FROM ticket_numbers WHERE pool_id = ? GROUP BY status', [(int) $poolId])
        : db_all('SELECT status, COUNT(*) c FROM ticket_numbers GROUP BY status');
    $out = ['available' => 0, 'assigned' => 0, 'unavailable' => 0, 'total' => 0];
    foreach ($rows as $r) {
        $out[$r['status']] = (int) $r['c'];
        $out['total'] += (int) $r['c'];
    }
    return $out;
}

/** Remove a ticket number from the submission data that holds it (core column + value rows). */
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
function ticket_release($ticket, $poolId = 1)
{
    db_begin();
    try {
        $row = db_row('SELECT * FROM ticket_numbers WHERE pool_id = ? AND ticket_number = ? FOR UPDATE', [(int) $poolId, $ticket]);
        if (!$row) {
            db_rollback();
            return [false, 'Ticket not found.'];
        }
        if ($row['submission_id']) {
            ticket_clear_from_submission($ticket, $row['submission_id'], $row['child_submission_id']);
            log_submission($row['submission_id'], 'ticket_released', 'Ticket ' . $ticket . ' released by admin');
        }
        db_exec('DELETE FROM ticket_assignments WHERE pool_id = ? AND ticket_number = ?', [(int) $poolId, $ticket]);
        db_exec("UPDATE ticket_numbers SET status = 'available', submission_id = NULL, child_submission_id = NULL, assigned_at = NULL WHERE id = ?", [(int) $row['id']]);
        db_commit();
        return [true, 'Ticket ' . $ticket . ' is now available.'];
    } catch (Throwable $e) {
        db_rollback();
        return [false, $e->getMessage()];
    }
}

function ticket_set_unavailable($ticket, $note = '', $poolId = 1)
{
    $row = db_row('SELECT id, status FROM ticket_numbers WHERE pool_id = ? AND ticket_number = ?', [(int) $poolId, $ticket]);
    if (!$row) {
        return [false, 'Ticket not found.'];
    }
    if ($row['status'] === 'assigned') {
        return [false, 'Ticket is assigned to a submission. Release it first.'];
    }
    db_exec("UPDATE ticket_numbers SET status = 'unavailable', note = ? WHERE id = ?", [mb_substr($note, 0, 255), (int) $row['id']]);
    return [true, 'Ticket ' . $ticket . ' marked as unavailable.'];
}

function ticket_set_available($ticket, $poolId = 1)
{
    $row = db_row('SELECT id, status FROM ticket_numbers WHERE pool_id = ? AND ticket_number = ?', [(int) $poolId, $ticket]);
    if (!$row) {
        return [false, 'Ticket not found.'];
    }
    if ($row['status'] === 'assigned') {
        return ticket_release($ticket, $poolId);
    }
    db_exec("UPDATE ticket_numbers SET status = 'available', note = '' WHERE id = ?", [(int) $row['id']]);
    return [true, 'Ticket ' . $ticket . ' is now available.'];
}

/**
 * Admin: manually assign a ticket to a parent submission or one of its child records.
 * Any ticket the target already holds (in the same pool) is released first.
 */
function ticket_assign_admin($ticket, $submissionId, $childId = 0, $poolId = 1)
{
    $submissionId = (int) $submissionId;
    $childId = (int) $childId;
    $poolId = (int) $poolId ?: 1;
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
        $t = db_row('SELECT * FROM ticket_numbers WHERE pool_id = ? AND ticket_number = ? FOR UPDATE', [$poolId, $ticket]);
        if (!$t) {
            throw new RuntimeException('Ticket ' . $ticket . ' does not exist in this pool.');
        }
        if ($t['status'] !== 'available') {
            throw new RuntimeException('Ticket ' . $ticket . ' is not available (' . $t['status'] . ').');
        }
        $old = $child ? $child['ticket_number'] : $sub['ticket_number'];
        if ($old !== '' && $old !== null) {
            $oldRow = $child
                ? db_row('SELECT id, pool_id FROM ticket_numbers WHERE child_submission_id = ? AND ticket_number = ?', [$childId, $old])
                : db_row('SELECT id, pool_id FROM ticket_numbers WHERE submission_id = ? AND child_submission_id IS NULL AND ticket_number = ?', [$submissionId, $old]);
            if ($oldRow) {
                db_exec('DELETE FROM ticket_assignments WHERE pool_id = ? AND ticket_number = ?', [(int) $oldRow['pool_id'], $old]);
                db_exec("UPDATE ticket_numbers SET status = 'available', submission_id = NULL, child_submission_id = NULL, assigned_at = NULL WHERE id = ?", [(int) $oldRow['id']]);
            }
        }
        db_exec("INSERT INTO ticket_assignments (pool_id, ticket_number, submission_id, child_submission_id, form_id, assigned_by, created_at) VALUES (?, ?, ?, ?, ?, 'admin', NOW())",
            [$poolId, $ticket, $submissionId, $childId ?: null, (int) $sub['form_id']]);
        db_exec("UPDATE ticket_numbers SET status = 'assigned', submission_id = ?, child_submission_id = ?, assigned_at = NOW() WHERE id = ?",
            [$submissionId, $childId ?: null, (int) $t['id']]);
        if ($child) {
            db_exec('UPDATE child_submissions SET ticket_number = ? WHERE id = ?', [$ticket, $childId]);
            db_exec("UPDATE child_submission_values SET value = ? WHERE child_id = ? AND field_type = 'ticket'", [$ticket, $childId]);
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
