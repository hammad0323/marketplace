<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$pageTitle = 'Volunteer Check-in';
$activeNav = 'checkin';
require_admin();

$forms = db_all('SELECT id, title, slug FROM forms ORDER BY id');
$formTitles = array_column($forms, 'title', 'id');

if (is_post()) {
    csrf_check();
    $id = (int) post('id');
    $action = post('action');
    if ($action === 'save') {
        $name = post('name');
        if ($name === '') {
            flash('error', 'Please enter a page name.');
            redirect('admin/checkin.php' . ($id ? '?edit=' . $id : '?new=1'));
        }
        $slug = checkin_unique_slug(post('slug') !== '' ? post('slug') : $name, $id);
        $fids = array_values(array_intersect(array_map('intval', (array) ($_POST['form_ids'] ?? [])), array_map('intval', array_column($forms, 'id'))));
        $enabled = post('enabled') ? 1 : 0;
        $code = (string) ($_POST['code'] ?? '');
        $existing = $id ? db_row('SELECT * FROM checkin_pages WHERE id = ?', [$id]) : null;
        if ($code !== '' && mb_strlen($code) < 4) {
            flash('error', 'The access code must be at least 4 characters.');
            redirect('admin/checkin.php' . ($id ? '?edit=' . $id : '?new=1'));
        }
        if ($code === '' && (!$existing || $existing['code_hash'] === '')) {
            flash('error', 'Please set an access code for volunteers.');
            redirect('admin/checkin.php' . ($id ? '?edit=' . $id : '?new=1'));
        }
        $hash = $code !== '' ? password_hash($code, PASSWORD_DEFAULT) : $existing['code_hash'];
        if ($existing) {
            db_exec('UPDATE checkin_pages SET name = ?, slug = ?, enabled = ?, code_hash = ?, form_ids = ? WHERE id = ?', [$name, $slug, $enabled, $hash, implode(',', $fids), $id]);
        } else {
            $id = db_exec('INSERT INTO checkin_pages (name, slug, enabled, code_hash, form_ids, created_at) VALUES (?, ?, ?, ?, ?, NOW())', [$name, $slug, $enabled, $hash, implode(',', $fids)]);
        }
        flash('success', 'Check-in page saved.' . ($code !== '' && $existing ? ' The new access code is active; volunteers must enter it again.' : ''));
        redirect('admin/checkin.php');
    } elseif ($action === 'toggle') {
        db_exec('UPDATE checkin_pages SET enabled = 1 - enabled WHERE id = ?', [$id]);
        flash('success', 'Check-in page updated.');
    } elseif ($action === 'delete') {
        db_exec('DELETE FROM checkin_pages WHERE id = ?', [$id]);
        flash('success', 'Check-in page deleted. Attendance records stay on the registrations.');
    }
    redirect('admin/checkin.php');
}

$editId = (int) get('edit');
$edit = $editId ? db_row('SELECT * FROM checkin_pages WHERE id = ?', [$editId]) : null;
$showForm = $edit || get('new');
$pages = db_all('SELECT * FROM checkin_pages ORDER BY id');
$defaultForm = (int) db_val("SELECT id FROM forms WHERE slug = 'ticket-registration'");

/** attendance counts for a page's forms (registrants + members) */
function checkin_stats(array $page)
{
    $ids = checkin_form_ids($page);
    if (!$ids) {
        return [0, 0];
    }
    $in = db_in($ids);
    $p = db_row("SELECT COUNT(*) total, SUM(attended_at IS NOT NULL) att FROM form_submissions WHERE form_id IN ($in) AND status <> 'cancelled'", $ids);
    $c = db_row("SELECT COUNT(*) total, SUM(c.attended_at IS NOT NULL) att FROM child_submissions c JOIN form_submissions s ON s.id = c.submission_id WHERE s.form_id IN ($in) AND s.status <> 'cancelled'", $ids);
    return [(int) $p['total'] + (int) $c['total'], (int) $p['att'] + (int) $c['att']];
}
require __DIR__ . '/_header.php';
?>
<?php if ($showForm): $sel = $edit ? array_map('intval', explode(',', $edit['form_ids'])) : [$defaultForm]; ?>
<div class="card card-soft" style="max-width:760px">
  <div class="card-body p-4">
    <h2 class="h5 mb-3"><?= $edit ? 'Edit check-in page' : 'New check-in page' ?></h2>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
      <div class="mb-3"><label class="form-label fw-semibold">Page name</label>
        <input class="form-control" name="name" id="ciName" required value="<?= e($edit['name'] ?? 'Event Check-in') ?>" placeholder="e.g. AlKitab Event 2027 Check-in">
        <div class="form-text">Shown at the top of the volunteer page.</div></div>
      <div class="mb-3"><label class="form-label fw-semibold">Link (URL)</label>
        <div class="input-group"><span class="input-group-text small"><?= e(url('checkin.php?p=')) ?></span>
          <input class="form-control" name="slug" id="ciSlug" value="<?= e($edit['slug'] ?? '') ?>" placeholder="created from the name" pattern="[a-z0-9-]*"></div>
        <div class="form-text">Made automatically from the page name. Change it to get a new link; the old link then stops working.</div></div>
      <div class="mb-3"><label class="form-label fw-semibold">Volunteer access code</label>
        <input class="form-control" type="text" name="code" minlength="4" <?= $edit && $edit['code_hash'] !== '' ? '' : 'required' ?> placeholder="<?= $edit && $edit['code_hash'] !== '' ? 'A code is set. Leave empty to keep it, or type a new one.' : 'e.g. 2027EVENT' ?>">
        <div class="form-text">Share this code only with your volunteers. It is stored encrypted, so it can't be shown again, only replaced. Changing it logs out every volunteer.</div></div>
      <div class="mb-3"><label class="form-label fw-semibold">Registrations to search</label>
        <select class="form-select js-select2-admin" name="form_ids[]" multiple data-placeholder="Choose forms">
          <?php foreach ($forms as $f): ?><option value="<?= (int) $f['id'] ?>" <?= in_array((int) $f['id'], $sel, true) ? 'selected' : '' ?>><?= e($f['title']) ?></option><?php endforeach; ?>
        </select><div class="form-text">Volunteers can only find people registered through these forms. Default: Ticket Registration Form.</div></div>
      <div class="form-check form-switch mb-4"><input class="form-check-input" type="checkbox" role="switch" id="ciOn" name="enabled" value="1" <?= !$edit || (int) $edit['enabled'] === 1 ? 'checked' : '' ?>>
        <label class="form-check-label" for="ciOn">Page enabled (turn off to block access for all volunteers)</label></div>
      <div class="d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>Save</button><a class="btn btn-light" href="<?= e(url('admin/checkin.php')) ?>">Cancel</a></div>
    </form>
  </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var n = document.getElementById('ciName'), s = document.getElementById('ciSlug'), touched = s.value !== '';
  function slug(t) { return t.toLowerCase().normalize('NFKD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 90); }
  s.addEventListener('input', function () { touched = true; s.value = s.value.toLowerCase().replace(/[^a-z0-9-]/g, '-'); });
  n.addEventListener('input', function () { if (!touched) { s.value = slug(n.value); } });
  if (!touched) { s.value = slug(n.value); }
});
</script>
<?php else: ?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <p class="text-muted mb-0 me-auto">Volunteers open the link, enter the access code, search by ticket number, phone or name, see the payment status and mark people as attended. Attendance shows in <a href="<?= e(url('admin/entries.php?view=combined')) ?>">Combined Data</a>.</p>
  <a class="btn btn-sm btn-primary text-nowrap" href="<?= e(url('admin/checkin.php?new=1')) ?>"><i class="bi bi-plus-lg me-1"></i>New check-in page</a>
</div>
<div class="row g-3">
<?php if (!$pages): ?><div class="col-12"><div class="card card-soft p-5 text-center text-muted">No check-in page yet. Click <b>New check-in page</b> to create one.</div></div><?php endif; ?>
<?php foreach ($pages as $pg): list($tot, $att) = checkin_stats($pg); $link = checkin_url($pg); $on = (int) $pg['enabled'] === 1; ?>
  <div class="col-md-6 col-xl-4">
    <div class="card card-soft h-100"><div class="card-body">
      <div class="d-flex align-items-start gap-2 mb-2">
        <div class="form-card-icon"><i class="bi bi-person-check"></i></div>
        <div class="flex-grow-1 min-w-0"><h3 class="h6 fw-semibold mb-1 text-truncate"><a class="text-reset" href="<?= e(url('admin/checkin.php?edit=' . $pg['id'])) ?>"><?= e($pg['name']) ?></a></h3>
          <div class="small text-muted text-truncate"><?= e($link) ?></div></div>
        <span class="badge <?= $on ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $on ? 'Enabled' : 'Disabled' ?></span>
      </div>
      <div class="d-flex flex-wrap gap-1 mb-2">
        <?php foreach (checkin_form_ids($pg) as $fid): ?><span class="badge bg-info-subtle text-info-emphasis"><?= e($formTitles[$fid] ?? 'missing form') ?></span><?php endforeach; ?>
        <?php if ($pg['code_hash'] === ''): ?><span class="badge text-bg-warning">No access code</span><?php endif; ?>
      </div>
      <div class="small mb-1"><b><?= $att ?></b> of <b><?= $tot ?></b> ticket holders attended</div>
      <div class="progress mb-3" style="height:6px"><div class="progress-bar bg-success" style="width:<?= $tot ? round($att / $tot * 100) : 0 ?>%"></div></div>
      <div class="d-flex flex-wrap gap-1">
        <a class="btn btn-sm btn-primary" href="<?= e(url('admin/checkin.php?edit=' . $pg['id'])) ?>"><i class="bi bi-pencil-square me-1"></i>Edit</a>
        <a class="btn btn-sm btn-light" href="<?= e($link) ?>" target="_blank" title="Open"><i class="bi bi-box-arrow-up-right"></i></a>
        <button class="btn btn-sm btn-light" data-copy="<?= e($link) ?>" title="Copy link"><i class="bi bi-link-45deg"></i></button>
        <a class="btn btn-sm btn-light" href="<?= e(url('admin/entries.php?view=combined&form_id=' . (checkin_form_ids($pg)[0] ?? '') . '&attendance=attended')) ?>" title="Attended list"><i class="bi bi-list-check"></i></a>
        <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $pg['id'] ?>"><button class="btn btn-sm btn-light" name="action" value="toggle" title="<?= $on ? 'Disable' : 'Enable' ?>"><i class="bi <?= $on ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i></button></form>
        <form method="post" class="d-inline js-confirm ms-auto" data-confirm="Delete this check-in page? The link stops working. Attendance already recorded is kept."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $pg['id'] ?>"><button class="btn btn-sm btn-light text-danger" name="action" value="delete" title="Delete"><i class="bi bi-trash"></i></button></form>
      </div>
    </div></div>
  </div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/_footer.php';
