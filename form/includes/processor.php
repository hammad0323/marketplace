<?php
/**
 * Submission processing: server-side validation, conditional logic,
 * transactional saving of parent + child records and ticket locking.
 *
 * Input naming convention (shared with render.php / form.js):
 *   parent field     : f__{field_name}            (multi: f__{name}[])
 *   repeater count   : c__{repeater}__count
 *   child field      : c__{repeater}__{index}__{field_name}
 */

const FB_MAX_GROUPS_HARD = 100;

function input_key_parent($name)
{
    return 'f__' . $name;
}

function input_key_child($rep, $i, $name)
{
    return 'c__' . $rep . '__' . (int) $i . '__' . $name;
}

function raw_input($key)
{
    if (!isset($_POST[$key])) {
        return '';
    }
    $v = $_POST[$key];
    if (is_array($v)) {
        return array_values(array_filter(array_map(function ($x) {
            return is_string($x) ? trim($x) : '';
        }, $v), 'strlen'));
    }
    return trim((string) $v);
}

/** Does the field's conditional rule allow it to be shown? */
function cond_passes(array $f, array $ctx)
{
    $c = $f['config']['conditional'] ?? null;
    if (!is_array($c) || empty($c['enabled']) || empty($c['field'])) {
        return true;
    }
    $v = $ctx[$c['field']] ?? '';
    $arr = is_array($v) ? $v : ($v === '' ? [] : [(string) $v]);
    $s = implode(',', $arr);
    $t = (string) ($c['value'] ?? '');
    $lower = function ($x) {
        return mb_strtolower((string) $x);
    };
    $inArr = in_array($lower($t), array_map($lower, $arr), true);
    switch ($c['operator'] ?? 'is') {
        case 'is_not':       $m = !$inArr; break;
        case 'contains':     $m = $t !== '' && mb_stripos($s, $t) !== false; break;
        case 'not_contains': $m = $t === '' || mb_stripos($s, $t) === false; break;
        case 'empty':        $m = count($arr) === 0; break;
        case 'not_empty':    $m = count($arr) > 0; break;
        case 'gt':           $m = is_numeric($s) && is_numeric($t) && (float) $s > (float) $t; break;
        case 'lt':           $m = is_numeric($s) && is_numeric($t) && (float) $s < (float) $t; break;
        default:             $m = $inArr;
    }
    return ($c['action'] ?? 'show') === 'hide' ? !$m : $m;
}

/** Validate + read one field. Returns value (string|array|null). Adds to $errors[$key]. */
function collect_field_value(array $f, $key, &$errors, $existing = null)
{
    $type = $f['type'];
    $c = $f['config'];
    $label = $f['label'] !== '' ? $f['label'] : $f['name'];
    $required = !empty($c['required']);
    $custom = trim((string) ($c['error_message'] ?? ''));

    if ($type === 'file') {
        $file = $_FILES[$key] ?? null;
        $has = $file && is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (!$has) {
            if ($existing) {
                return $existing;
            }
            if ($required) {
                $errors[$key] = $custom ?: $label . ' is required.';
            }
            return '';
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            $errors[$key] = 'File upload failed for ' . $label . '.';
            return '';
        }
        $maxMb = (float) ($c['max_size_mb'] ?? 5) ?: 5;
        if ($file['size'] > $maxMb * 1048576) {
            $errors[$key] = $label . ': file is larger than ' . $maxMb . ' MB.';
            return '';
        }
        $allowed = array_filter(array_map('trim', explode(',', strtolower($c['file_types'] ?? 'jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,txt'))));
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $blocked = ['php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phar', 'pl', 'py', 'cgi', 'asp', 'aspx', 'jsp', 'sh', 'exe', 'js', 'html', 'htm', 'svg', 'htaccess'];
        if (!$ext || in_array($ext, $blocked, true) || ($allowed && !in_array($ext, $allowed, true))) {
            $errors[$key] = $label . ': file type not allowed. Allowed: ' . implode(', ', $allowed);
            return '';
        }
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) && function_exists('getimagesize') && !@getimagesize($file['tmp_name'])) {
            $errors[$key] = $label . ': the file is not a valid image.';
            return '';
        }
        return ['__upload' => $file, 'ext' => $ext];
    }

    $raw = raw_input($key);

    if (is_multi_type($type)) {
        $vals = is_array($raw) ? $raw : ($raw === '' ? [] : [$raw]);
        if (!$vals) {
            if ($required) {
                $errors[$key] = $custom ?: 'Please select at least one option for ' . $label . '.';
            }
            return [];
        }
        $allowedVals = array_column(field_options($f), 'value');
        foreach ($vals as $v) {
            if (!in_array($v, $allowedVals, true)) {
                $errors[$key] = 'Invalid option selected for ' . $label . '.';
                return [];
            }
        }
        return $vals;
    }

    if (is_array($raw)) {
        $raw = implode(', ', $raw);
    }
    if ($type === 'richtext') {
        $raw = sanitize_html($raw);
        $plain = trim(strip_tags($raw));
        if ($plain === '') {
            $raw = '';
        }
    }

    if ($raw === '') {
        if ($required && $type !== 'hidden') {
            $errors[$key] = $custom ?: $label . ' is required.';
        }
        return '';
    }

    $len = mb_strlen($type === 'richtext' ? strip_tags($raw) : $raw);
    if ($len > 20000) {
        $errors[$key] = $label . ' is too long.';
        return '';
    }
    $minL = (int) ($c['min_length'] ?? 0);
    $maxL = (int) ($c['max_length'] ?? 0);
    if (in_array($type, ['text', 'first_name', 'last_name', 'full_name', 'textarea', 'richtext', 'email', 'phone', 'hidden'], true)) {
        if ($minL && $len < $minL) {
            $errors[$key] = $custom ?: $label . ' must be at least ' . $minL . ' characters.';
        } elseif ($maxL && $len > $maxL) {
            $errors[$key] = $custom ?: $label . ' must not exceed ' . $maxL . ' characters.';
        } elseif (!$maxL && $type !== 'textarea' && $type !== 'richtext' && $len > 255) {
            $errors[$key] = $label . ' must not exceed 255 characters.';
        }
    }

    switch ($type) {
        case 'email':
            if (!filter_var($raw, FILTER_VALIDATE_EMAIL)) {
                $errors[$key] = $custom ?: 'Please enter a valid email address.';
            }
            break;
        case 'phone':
            if (!preg_match('/^[0-9+\-\s().]{6,25}$/', $raw) || preg_match_all('/\d/', $raw) < 6) {
                $errors[$key] = $custom ?: 'Please enter a valid phone number.';
            }
            break;
        case 'number':
            if (!is_numeric($raw)) {
                $errors[$key] = $custom ?: $label . ' must be a number.';
            } else {
                if (($c['min'] ?? '') !== '' && (float) $raw < (float) $c['min']) {
                    $errors[$key] = $custom ?: $label . ' must be at least ' . $c['min'] . '.';
                }
                if (($c['max'] ?? '') !== '' && (float) $raw > (float) $c['max']) {
                    $errors[$key] = $custom ?: $label . ' must not be more than ' . $c['max'] . '.';
                }
            }
            break;
        case 'date':
            $d = DateTime::createFromFormat('Y-m-d', $raw);
            if (!$d || $d->format('Y-m-d') !== $raw) {
                $errors[$key] = 'Please enter a valid date for ' . $label . '.';
            } else {
                if (!empty($c['min_date']) && $raw < $c['min_date']) {
                    $errors[$key] = $label . ' must be on or after ' . $c['min_date'] . '.';
                }
                if (!empty($c['max_date']) && $raw > $c['max_date']) {
                    $errors[$key] = $label . ' must be on or before ' . $c['max_date'] . '.';
                }
            }
            break;
        case 'select':
        case 'radio':
            if (!in_array($raw, array_column(field_options($f), 'value'), true)) {
                $errors[$key] = 'Invalid option selected for ' . $label . '.';
            }
            break;
        case 'ticket':
            if (!preg_match('/^[A-Za-z0-9\-]{1,20}$/', $raw)) {
                $errors[$key] = 'Invalid ticket number.';
            }
            break;
    }

    if (!isset($errors[$key])) {
        $rule = $c['validation'] ?? 'none';
        $ok = true;
        if ($rule === 'alpha') {
            $ok = (bool) preg_match('/^[\p{L}\s\'\-.]+$/u', $raw);
        } elseif ($rule === 'alphanumeric') {
            $ok = (bool) preg_match('/^[\p{L}\p{N}\s\-]+$/u', $raw);
        } elseif ($rule === 'numeric') {
            $ok = (bool) preg_match('/^[0-9]+$/', $raw);
        } elseif ($rule === 'url') {
            $ok = (bool) filter_var($raw, FILTER_VALIDATE_URL);
        } elseif ($rule === 'regex' && !empty($c['regex'])) {
            $pattern = '/' . str_replace('/', '\/', $c['regex']) . '/u';
            $ok = @preg_match($pattern, $raw) === 1;
        }
        if (!$ok) {
            $errors[$key] = $custom ?: (!empty($c['regex_message']) ? $c['regex_message'] : 'Please enter a valid value for ' . $label . '.');
        }
    }
    return $raw;
}

/** Map well-known fields to the summary columns used for fast search / tables. */
function core_map(array $f, $value, array &$core)
{
    if (is_array($value)) {
        $value = implode(', ', $value);
    }
    $value = (string) $value;
    if ($value === '') {
        return;
    }
    $t = $f['type'];
    $n = $f['name'];
    $set = function ($k, $v) use (&$core) {
        if (!isset($core[$k]) || $core[$k] === '') {
            $core[$k] = $v;
        }
    };
    if ($t === 'first_name' || $n === 'first_name') {
        $set('first_name', $value);
    } elseif ($t === 'last_name' || $n === 'last_name') {
        $set('last_name', $value);
    } elseif ($t === 'full_name' || $n === 'full_name') {
        $parts = preg_split('/\s+/', $value, 2);
        $set('first_name', $parts[0]);
        $set('last_name', $parts[1] ?? '');
    } elseif ($t === 'email' || $n === 'email') {
        $set('email', $value);
    } elseif ($t === 'phone' || $n === 'phone') {
        $set('phone', $value);
    } elseif ($t === 'ticket') {
        $set('ticket_number', $value);
    } elseif (in_array($n, ['reference', 'age', 'relationship'], true)) {
        $set($n, $value);
    }
}

/**
 * Read & validate the whole POST for a form.
 * $existing (admin edit) = ['values' => [name => value], 'children' => [rep => [i => [name => value]]]]
 */
function process_submission_input(array $form, array $tree, $existing = null)
{
    $errors = [];
    $values = [];
    $core = ['ticket_count' => 0];
    $reps = [];
    $tickets = [];

    $ctx = [];
    foreach ($tree as $f) {
        if (!is_layout_type($f['type']) && $f['type'] !== 'repeater') {
            $ctx[$f['name']] = raw_input(input_key_parent($f['name']));
        }
    }

    foreach ($tree as $f) {
        if (is_layout_type($f['type'])) {
            continue;
        }
        if (!cond_passes($f, $ctx)) {
            continue;
        }
        if ($f['type'] === 'payment') {
            $opt = payment_option(form_settings($form), raw_input('payment_method'));
            $values[$f['name']] = ['field' => $f, 'value' => $opt ? $opt['label'] : ''];
            continue;
        }
        if ($f['type'] === 'repeater') {
            $c = $f['config'];
            $min = max(0, (int) ($c['min_groups'] ?? 0));
            $max = min(FB_MAX_GROUPS_HARD, max($min, (int) ($c['max_groups'] ?? 10) ?: 10));
            $countKey = 'c__' . $f['name'] . '__count';
            $count = (int) raw_input($countKey);
            $numLabel = ($c['number_label'] ?? '') !== '' ? $c['number_label'] : $f['label'];
            if (raw_input($countKey) === '' && !empty($c['required']) && $min > 0) {
                $errors[$countKey] = $numLabel . ' is required.';
            } elseif ($count < $min) {
                $errors[$countKey] = $numLabel . ' must be at least ' . $min . '.';
            } elseif ($count > $max) {
                $errors[$countKey] = $numLabel . ' cannot be more than ' . $max . '.';
            }
            $count = max(0, min($count, $max));
            $groups = [];
            for ($i = 0; $i < $count; $i++) {
                $gctx = $ctx;
                foreach ($f['children'] as $ch) {
                    if (!is_layout_type($ch['type'])) {
                        $gctx[$ch['name']] = raw_input(input_key_child($f['name'], $i, $ch['name']));
                    }
                }
                $gvals = [];
                $gcore = [];
                foreach ($f['children'] as $ch) {
                    if (is_layout_type($ch['type']) || $ch['type'] === 'payment' || !cond_passes($ch, $gctx)) {
                        continue;
                    }
                    $key = input_key_child($f['name'], $i, $ch['name']);
                    $old = $existing['children'][$f['name']][$i][$ch['name']] ?? null;
                    $v = collect_field_value($ch, $key, $errors, $ch['type'] === 'file' ? $old : null);
                    $gvals[$ch['name']] = ['field' => $ch, 'value' => $v];
                    core_map($ch, $v, $gcore);
                    if ($ch['type'] === 'ticket' && is_string($v) && $v !== '') {
                        $tickets[] = ['ticket' => $v, 'pool' => (int) ($ch['config']['pool_id'] ?? 1) ?: 1, 'key' => $key, 'rep' => $f['name'], 'index' => $i];
                    }
                }
                $groups[] = ['values' => $gvals, 'core' => $gcore];
            }
            $reps[$f['name']] = ['field' => $f, 'count' => $count, 'groups' => $groups];
            $core['ticket_count'] += $count;
            continue;
        }
        $key = input_key_parent($f['name']);
        $old = $existing['values'][$f['name']] ?? null;
        $v = collect_field_value($f, $key, $errors, $f['type'] === 'file' ? $old : null);
        $values[$f['name']] = ['field' => $f, 'value' => $v];
        core_map($f, $v, $core);
        if ($f['type'] === 'ticket' && is_string($v) && $v !== '') {
            $tickets[] = ['ticket' => $v, 'pool' => (int) ($f['config']['pool_id'] ?? 1) ?: 1, 'key' => $key, 'rep' => null, 'index' => null];
        }
    }

    // duplicate tickets inside the same submission
    $seen = [];
    foreach ($tickets as $t) {
        $k = $t['pool'] . '|' . $t['ticket'];
        if (isset($seen[$k])) {
            $errors[$t['key']] = 'Ticket ' . $t['ticket'] . ' is selected more than once. Each ticket can only be used once.';
        }
        $seen[$k] = true;
    }

    return ['errors' => $errors, 'values' => $values, 'core' => $core, 'repeaters' => $reps, 'tickets' => $tickets];
}

/** Move pending uploads into /uploads and replace values with relative paths. */
function finalize_uploads(array &$parsed)
{
    $move = function (&$item) {
        if (is_array($item['value']) && isset($item['value']['__upload'])) {
            $file = $item['value']['__upload'];
            $dir = 'uploads/' . date('Y/m');
            if (!is_dir(APP_ROOT . '/' . $dir)) {
                @mkdir(APP_ROOT . '/' . $dir, 0755, true);
            }
            $name = bin2hex(random_bytes(12)) . '.' . $item['value']['ext'];
            if (!@move_uploaded_file($file['tmp_name'], APP_ROOT . '/' . $dir . '/' . $name)) {
                throw new RuntimeException('Could not store uploaded file. Check that /uploads is writable.');
            }
            $item['value'] = $dir . '/' . $name;
        }
    };
    foreach ($parsed['values'] as &$item) {
        $move($item);
    }
    unset($item);
    foreach ($parsed['repeaters'] as &$rep) {
        foreach ($rep['groups'] as &$g) {
            foreach ($g['values'] as &$item) {
                $move($item);
            }
            unset($item);
        }
        unset($g);
    }
    unset($rep);
}

function store_value($v)
{
    if (is_array($v)) {
        return json_encode(array_values($v), JSON_UNESCAPED_UNICODE);
    }
    return (string) $v;
}

/**
 * Save (insert or update) a parsed submission inside ONE transaction.
 * Ticket rows are locked with SELECT ... FOR UPDATE and protected by the
 * UNIQUE key on ticket_assignments.ticket_number, so two people can never
 * register the same ticket - even when submitting at the same moment.
 */
function save_submission(array $form, array $parsed, $existingId = 0, $by = 'public', $token = null)
{
    $existingId = (int) $existingId;
    $core = $parsed['core'];
    $col = function ($k, $max = 190) use ($core) {
        return mb_substr((string) ($core[$k] ?? ''), 0, $max);
    };
    $keepAtt = [];

    db_begin();
    try {
        // 1) lock + verify tickets
        $conflicts = [];
        foreach ($parsed['tickets'] as $t) {
            $row = db_row('SELECT id, status, submission_id FROM ticket_numbers WHERE pool_id = ? AND ticket_number = ? FOR UPDATE', [$t['pool'], $t['ticket']]);
            if (!$row) {
                $conflicts[$t['key']] = 'Ticket ' . $t['ticket'] . ' is not a valid ticket number.';
            } elseif ($row['status'] === 'unavailable') {
                $conflicts[$t['key']] = 'Ticket ' . $t['ticket'] . ' is not available.';
            } elseif ($row['status'] === 'assigned' && (int) $row['submission_id'] !== $existingId) {
                $conflicts[$t['key']] = 'Ticket ' . $t['ticket'] . ' has already been registered. Please choose another ticket.';
            }
        }
        if ($conflicts) {
            db_rollback();
            return ['ok' => false, 'errors' => $conflicts, 'ticket_conflict' => true, 'message' => 'Some ticket numbers are no longer available.'];
        }

        finalize_uploads($parsed);

        // 2) parent row
        if ($existingId) {
            db_exec('DELETE FROM ticket_assignments WHERE submission_id = ?', [$existingId]);
            db_exec("UPDATE ticket_numbers SET status = 'available', submission_id = NULL, child_submission_id = NULL, assigned_at = NULL WHERE submission_id = ? AND status = 'assigned'", [$existingId]);
            // keep members' attendance through the edit (members are re-created below)
            $keepAtt = [];
            foreach (db_all('SELECT repeater_name, group_index, attended_at, attended_by FROM child_submissions WHERE submission_id = ? AND attended_at IS NOT NULL', [$existingId]) as $ka) {
                $keepAtt[$ka['repeater_name'] . '#' . $ka['group_index']] = $ka;
            }
            db_exec('DELETE FROM child_submissions WHERE submission_id = ?', [$existingId]);
            db_exec('DELETE FROM form_submission_values WHERE submission_id = ?', [$existingId]);
            db_exec(
                'UPDATE form_submissions SET first_name = ?, last_name = ?, email = ?, phone = ?, reference = ?, age = ?, ticket_number = ?, ticket_count = ? WHERE id = ?',
                [$col('first_name', 120), $col('last_name', 120), $col('email'), $col('phone', 60), $col('reference', 255), $col('age', 10), $col('ticket_number', 20), (int) $core['ticket_count'], $existingId]
            );
            $sid = $existingId;
            $uid = db_val('SELECT submission_uid FROM form_submissions WHERE id = ?', [$sid]);
        } else {
            $sid = db_exec(
                'INSERT INTO form_submissions (form_id, submission_uid, first_name, last_name, email, phone, reference, age, ticket_number, ticket_count, status, submit_token, ip, user_agent, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
                [(int) $form['id'], 'TMP' . bin2hex(random_bytes(6)), $col('first_name', 120), $col('last_name', 120), $col('email'), $col('phone', 60), $col('reference', 255), $col('age', 10),
                    $col('ticket_number', 20), (int) $core['ticket_count'], 'new', $token, client_ip(), mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255)]
            );
            $uid = 'FB-' . str_pad((string) $sid, 6, '0', STR_PAD_LEFT);
            db_exec('UPDATE form_submissions SET submission_uid = ? WHERE id = ?', [$uid, $sid]);
        }

        // 3) parent values
        foreach ($parsed['values'] as $name => $item) {
            $f = $item['field'];
            db_exec('INSERT INTO form_submission_values (submission_id, field_id, field_name, field_label, field_type, value) VALUES (?, ?, ?, ?, ?, ?)',
                [$sid, $f['id'] ?? null, $name, mb_substr($f['label'], 0, 255), $f['type'], store_value($item['value'])]);
        }

        // 4) children
        $childIds = [];
        foreach ($parsed['repeaters'] as $repName => $rep) {
            foreach ($rep['groups'] as $i => $g) {
                $gc = $g['core'];
                $cid = db_exec(
                    'INSERT INTO child_submissions (submission_id, form_id, repeater_name, group_index, first_name, last_name, relationship, ticket_number, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())',
                    [$sid, (int) $form['id'], $repName, $i + 1, mb_substr($gc['first_name'] ?? '', 0, 120), mb_substr($gc['last_name'] ?? '', 0, 120), mb_substr($gc['relationship'] ?? '', 0, 60), mb_substr($gc['ticket_number'] ?? '', 0, 20)]
                );
                $childIds[$repName][$i] = $cid;
                if (!empty($keepAtt[$repName . '#' . ($i + 1)])) {
                    $ka = $keepAtt[$repName . '#' . ($i + 1)];
                    db_exec('UPDATE child_submissions SET attended_at = ?, attended_by = ? WHERE id = ?', [$ka['attended_at'], $ka['attended_by'], $cid]);
                }
                foreach ($g['values'] as $name => $item) {
                    $f = $item['field'];
                    db_exec('INSERT INTO child_submission_values (child_id, field_id, field_name, field_label, field_type, value) VALUES (?, ?, ?, ?, ?, ?)',
                        [$cid, $f['id'] ?? null, $name, mb_substr($f['label'], 0, 255), $f['type'], store_value($item['value'])]);
                }
            }
        }

        // 5) assign tickets (UNIQUE constraint = final race-condition guard)
        foreach ($parsed['tickets'] as $t) {
            $cid = $t['rep'] !== null ? ($childIds[$t['rep']][$t['index']] ?? null) : null;
            db_exec('INSERT INTO ticket_assignments (pool_id, ticket_number, submission_id, child_submission_id, form_id, assigned_by, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())',
                [$t['pool'], $t['ticket'], $sid, $cid, (int) $form['id'], $by === 'admin' ? 'admin' : 'public']);
            db_exec("UPDATE ticket_numbers SET status = 'assigned', submission_id = ?, child_submission_id = ?, assigned_at = NOW() WHERE pool_id = ? AND ticket_number = ?", [$sid, $cid, $t['pool'], $t['ticket']]);
        }

        log_submission($sid, $existingId ? 'updated' : 'created', $existingId ? 'Submission edited by admin' : 'Submitted via ' . ($by === 'admin' ? 'admin' : 'public form'));
        db_commit();
        return ['ok' => true, 'id' => $sid, 'uid' => $uid];
    } catch (mysqli_sql_exception $e) {
        db_rollback();
        if ((int) $e->getCode() === 1062) {
            if (strpos($e->getMessage(), 'uq_sub_token') !== false) {
                return ['ok' => false, 'errors' => [], 'message' => 'This form was already submitted. Please reload the page to submit again.'];
            }
            return ['ok' => false, 'errors' => [], 'ticket_conflict' => true, 'message' => 'One of the selected tickets was just registered by someone else. Please choose another ticket.'];
        }
        log_error('save_submission: ' . $e->getMessage());
        return ['ok' => false, 'errors' => [], 'message' => 'Could not save your submission. Please try again.'];
    } catch (Throwable $e) {
        db_rollback();
        log_error('save_submission: ' . $e->getMessage());
        return ['ok' => false, 'errors' => [], 'message' => $e->getMessage()];
    }
}

/** Delete a submission (children + values cascade) and release its tickets. */
function delete_submission($id)
{
    $id = (int) $id;
    $files = array_merge(
        array_column(db_all("SELECT value FROM form_submission_values WHERE submission_id = ? AND field_type = 'file'", [$id]), 'value'),
        array_column(db_all("SELECT v.value FROM child_submission_values v JOIN child_submissions c ON c.id = v.child_id WHERE c.submission_id = ? AND v.field_type = 'file'", [$id]), 'value')
    );
    db_begin();
    try {
        db_exec("UPDATE ticket_numbers SET status = 'available', submission_id = NULL, child_submission_id = NULL, assigned_at = NULL WHERE submission_id = ?", [$id]);
        db_exec('DELETE FROM form_submissions WHERE id = ?', [$id]);
        log_submission($id, 'deleted', 'Submission deleted, tickets released');
        db_commit();
    } catch (Throwable $e) {
        db_rollback();
        return false;
    }
    foreach ($files as $f) {
        if ($f && strpos($f, 'uploads/') === 0 && strpos($f, '..') === false) {
            @unlink(APP_ROOT . '/' . $f);
        }
    }
    return true;
}

/** Delete one child record, release its ticket, keep counts in sync. */
function delete_child($childId)
{
    $child = db_row('SELECT * FROM child_submissions WHERE id = ?', [(int) $childId]);
    if (!$child) {
        return false;
    }
    db_begin();
    try {
        db_exec("UPDATE ticket_numbers SET status = 'available', submission_id = NULL, child_submission_id = NULL, assigned_at = NULL WHERE child_submission_id = ?", [(int) $childId]);
        db_exec('DELETE FROM ticket_assignments WHERE child_submission_id = ?', [(int) $childId]);
        db_exec('DELETE FROM child_submissions WHERE id = ?', [(int) $childId]);
        db_exec('UPDATE form_submissions SET ticket_count = (SELECT COUNT(*) FROM child_submissions WHERE submission_id = ?) WHERE id = ?', [(int) $child['submission_id'], (int) $child['submission_id']]);
        log_submission($child['submission_id'], 'child_deleted', 'Child record #' . $childId . ' (' . trim($child['first_name'] . ' ' . $child['last_name']) . ') deleted');
        db_commit();
        return (int) $child['submission_id'];
    } catch (Throwable $e) {
        db_rollback();
        return false;
    }
}

/** Load a full submission: parent row, values, children with values. */
function load_submission($id)
{
    $s = db_row('SELECT s.*, f.title AS form_title, f.slug AS form_slug FROM form_submissions s JOIN forms f ON f.id = s.form_id WHERE s.id = ?', [(int) $id]);
    if (!$s) {
        return null;
    }
    $s['values'] = db_all('SELECT * FROM form_submission_values WHERE submission_id = ? ORDER BY id', [(int) $id]);
    $children = db_all('SELECT * FROM child_submissions WHERE submission_id = ? ORDER BY repeater_name, group_index, id', [(int) $id]);
    if ($children) {
        $ids = array_column($children, 'id');
        $vals = [];
        foreach (db_all('SELECT * FROM child_submission_values WHERE child_id IN (' . db_in($ids) . ') ORDER BY id', $ids) as $v) {
            $vals[$v['child_id']][] = $v;
        }
        foreach ($children as &$c) {
            $c['values'] = $vals[$c['id']] ?? [];
        }
        unset($c);
    }
    $s['children'] = $children;
    return $s;
}

/** Build the $existing structure used to pre-fill / keep files when editing. */
function submission_existing_map(array $sub)
{
    $map = ['values' => [], 'children' => []];
    foreach ($sub['values'] as $v) {
        $map['values'][$v['field_name']] = $v['value'];
    }
    $idx = [];
    foreach ($sub['children'] as $c) {
        $rep = $c['repeater_name'];
        $i = $idx[$rep] ?? 0;
        $idx[$rep] = $i + 1;
        foreach ($c['values'] as $v) {
            $map['children'][$rep][$i][$v['field_name']] = $v['value'];
        }
        $map['children'][$rep][$i]['__child_id'] = $c['id'];
    }
    return $map;
}

/** Send notification e-mails for a new submission. */
function notify_submission(array $form, $submissionId)
{
    $fs = form_settings($form);
    $sub = load_submission($submissionId);
    if (!$sub) {
        return;
    }
    $rows = '';
    foreach ($sub['values'] as $v) {
        $val = $v['field_type'] === 'file' && $v['value'] ? url($v['value']) : format_value($v['value']);
        $rows .= '<tr><td style="padding:6px 10px;border:1px solid #ddd;background:#f7f7f7"><b>' . e($v['field_label']) . '</b></td><td style="padding:6px 10px;border:1px solid #ddd">' . ($v['field_type'] === 'richtext' ? sanitize_html($v['value']) : e($val)) . '</td></tr>';
    }
    $kids = '';
    foreach ($sub['children'] as $i => $c) {
        $line = [];
        foreach ($c['values'] as $v) {
            $line[] = e($v['field_label']) . ': ' . e(format_value($v['value']));
        }
        $kids .= '<li>' . implode(' &middot; ', $line) . '</li>';
    }
    $html = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#222"><h2 style="margin:0 0 10px">' . e($form['title']) . '</h2>'
        . '<p>Submission <b>' . e($sub['submission_uid']) . '</b> received on ' . e(fmt_date($sub['created_at'])) . '.</p>'
        . '<table style="border-collapse:collapse">' . $rows . '</table>'
        . ($kids ? '<h3 style="margin:16px 0 6px">Additional members (' . count($sub['children']) . ')</h3><ol>' . $kids . '</ol>' : '') . '</div>';

    if ($fs['notify_admin'] === '1') {
        $to = $fs['notify_email'] ?: setting('admin_email');
        if ($to) {
            foreach (array_map('trim', explode(',', $to)) as $addr) {
                send_mail($addr, 'New submission: ' . $form['title'] . ' (' . $sub['submission_uid'] . ')', $html);
            }
        }
    }
    if ($fs['notify_submitter'] === '1' && $sub['email']) {
        send_mail($sub['email'], 'Your submission: ' . $form['title'], '<div style="font-family:Arial,sans-serif">' . sanitize_html($fs['success_message']) . '</div>' . $html);
    }
}
