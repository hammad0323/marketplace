<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$pageTitle = 'Ticket Management';
$activeNav = 'tickets';
require_admin();

$pools = ticket_pools();
$poolId = (int) get('pool', $pools ? (string) $pools[0]['id'] : '1');
$pool = ticket_pool($poolId) ?: ($pools ? ticket_pool($pools[0]['id']) : null);
$poolId = $pool ? (int) $pool['id'] : 0;

if (is_post()) {
    csrf_check();
    $pid = (int) post('pool_id');
    $act = post('action');
    if ($act === 'create_pool') {
        $new = ticket_pool_create(post('name'), post('prefix'), post('pad', '4'));
        $n = (post('start') !== '' && post('end') !== '') ? tickets_generate((int) post('start'), (int) post('end'), $new) : 0;
        flash('success', 'Ticket pool "' . post('name') . '" created with ' . $n . ' ticket numbers. Select it in a Ticket Number field (Form Builder).');
        redirect('admin/tickets.php?pool=' . $new);
    } elseif ($act === 'update_pool' && ticket_pool($pid)) {
        db_exec('UPDATE ticket_pools SET name = ? WHERE id = ?', [mb_substr(post('name') ?: 'Ticket Pool', 0, 120), $pid]);
        if (!db_val('SELECT COUNT(*) FROM ticket_numbers WHERE pool_id = ?', [$pid])) {
            db_exec('UPDATE ticket_pools SET prefix = ?, pad = ? WHERE id = ?', [preg_replace('/[^A-Za-z0-9\-]/', '', mb_substr(post('prefix'), 0, 10)), max(1, min(10, (int) post('pad'))), $pid]);
        }
        flash('success', 'Pool updated.');
    } elseif ($act === 'delete_pool' && ticket_pool($pid)) {
        if (db_val("SELECT COUNT(*) FROM ticket_numbers WHERE pool_id = ? AND status = 'assigned'", [$pid])) {
            flash('error', 'This pool has registered tickets. Release them (or delete the submissions) before deleting the pool.');
        } elseif ((int) db_val('SELECT COUNT(*) FROM ticket_pools') <= 1) {
            flash('error', 'You need at least one ticket pool.');
        } else {
            db_exec('DELETE FROM ticket_numbers WHERE pool_id = ?', [$pid]);
            db_exec('DELETE FROM ticket_pools WHERE id = ?', [$pid]);
            flash('success', 'Pool deleted. Ticket fields that used it fall back to the first pool - update them in the Form Builder.');
            redirect('admin/tickets.php');
        }
    } elseif ($act === 'generate' && ticket_pool($pid)) {
        $n = tickets_generate((int) post('start'), (int) post('end'), $pid);
        flash('success', $n . ' new ticket number(s) added to the pool.');
    } elseif ($act === 'delete_available' && ($pl = ticket_pool($pid))) {
        $start = (int) post('start');
        $end = (int) post('end');
        $nums = [];
        for ($i = $start; $i <= $end && $i - $start <= 20000; $i++) {
            $nums[] = ticket_format($pl, $i);
        }
        $n = 0;
        foreach (array_chunk($nums, 500) as $chunk) {
            $n += (int) db_exec("DELETE FROM ticket_numbers WHERE pool_id = ? AND status = 'available' AND ticket_number IN (" . db_in($chunk) . ')', array_merge([$pid], $chunk));
        }
        flash('success', $n . ' available ticket number(s) removed from the pool.');
    }
    redirect('admin/tickets.php?pool=' . $pid);
}

$status = get('status');
$q = get('q');
$where = 't.pool_id = ?';
$params = [$poolId];
if (in_array($status, ['available', 'assigned', 'unavailable'], true)) {
    $where .= ' AND t.status = ?';
    $params[] = $status;
}
if ($q !== '') {
    $where .= ' AND (t.ticket_number LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ? OR c.first_name LIKE ? OR c.last_name LIKE ? OR s.submission_uid LIKE ?)';
    for ($i = 0; $i < 6; $i++) {
        $params[] = '%' . $q . '%';
    }
}
$tickets = db_all("SELECT t.ticket_number, t.status, t.submission_id, t.note, s.submission_uid, s.first_name, s.last_name, c.first_name cf, c.last_name cl
    FROM ticket_numbers t LEFT JOIN form_submissions s ON s.id = t.submission_id LEFT JOIN child_submissions c ON c.id = t.child_submission_id
    WHERE $where ORDER BY LENGTH(t.ticket_number), t.ticket_number LIMIT 20000", $params);
$ts = ticket_stats($poolId);
// which forms use which pool
$usage = [];
foreach (db_all("SELECT f.id, f.title, ff.config FROM form_fields ff JOIN forms f ON f.id = ff.form_id WHERE ff.field_type = 'ticket'") as $u) {
    $cfg = json_decode($u['config'], true) ?: [];
    $usage[(int) ($cfg['pool_id'] ?? 1) ?: 1][$u['id']] = $u['title'];
}
require __DIR__ . '/_header.php';
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <ul class="nav nav-pills view-tabs">
    <?php foreach ($pools as $pl): ?>
      <li class="nav-item"><a class="nav-link<?= (int) $pl['id'] === $poolId ? ' active' : '' ?>" href="?pool=<?= (int) $pl['id'] ?>"><i class="bi bi-ticket-perforated me-1"></i><?= e($pl['name']) ?> <span class="badge rounded-pill <?= (int) $pl['id'] === $poolId ? 'bg-light text-dark' : 'text-bg-light border' ?>"><?= e($pl['first_no'] ? $pl['first_no'] . '–' . $pl['last_no'] : 'empty') ?></span></a></li>
    <?php endforeach; ?>
  </ul>
  <button class="btn btn-sm btn-primary ms-auto" data-bs-toggle="modal" data-bs-target="#poolModal"><i class="bi bi-plus-lg me-1"></i>New ticket pool</button>
</div>
<?php if ($pool): ?>
<div class="alert alert-light border small d-flex flex-wrap gap-3 align-items-center">
  <span><b>Pool:</b> <?= e($pool['name']) ?> &middot; format <code><?= e(ticket_format($pool, 1)) ?></code></span>
  <span><b>Used by:</b> <?= !empty($usage[$poolId]) ? e(implode(', ', $usage[$poolId])) : '<span class="text-muted">no form yet &mdash; choose this pool in a Ticket Number field in the Form Builder</span>' ?></span>
</div>
<?php endif; ?>
<div class="row g-3 mb-3">
  <?php foreach ([['Total tickets', $ts['total'], 'bi-ticket-perforated', 'teal', ''], ['Available', $ts['available'], 'bi-check-circle', 'emerald', 'available'], ['Registered', $ts['assigned'], 'bi-person-check', 'orange', 'assigned'], ['Unavailable', $ts['unavailable'], 'bi-slash-circle', 'pink', 'unavailable']] as $c): ?>
    <div class="col-6 col-lg-3"><a class="stat-card stat-<?= $c[3] ?>" href="?pool=<?= $poolId ?>&status=<?= $c[4] ?>"><div class="stat-icon"><i class="bi <?= $c[2] ?>"></i></div><div><div class="stat-value" data-stat="<?= $c[4] ?: 'total' ?>"><?= number_format($c[1]) ?></div><div class="stat-label"><?= $c[0] ?></div></div></a></div>
  <?php endforeach; ?>
</div>

<div class="row g-3">
  <div class="col-xl-9">
    <div class="card card-soft">
      <div class="card-header bg-transparent">
        <form class="d-flex flex-wrap gap-2 align-items-center" method="get"><input type="hidden" name="pool" value="<?= $poolId ?>">
          <input class="form-control form-control-sm" style="max-width:260px" name="q" value="<?= e($q) ?>" placeholder="Ticket, name or submission ID">
          <select class="form-select form-select-sm w-auto" name="status" onchange="this.form.submit()"><option value="">All statuses</option><?php foreach (['available', 'assigned', 'unavailable'] as $st): ?><option value="<?= $st ?>"<?= $status === $st ? ' selected' : '' ?>><?= $st === 'assigned' ? 'Registered' : ucfirst($st) ?></option><?php endforeach; ?></select>
          <button class="btn btn-sm btn-light"><i class="bi bi-search"></i></button>
          <div class="ms-auto small d-flex gap-3"><span><i class="bi bi-square-fill t-available"></i> Available</span><span><i class="bi bi-square-fill t-assigned"></i> Registered</span><span><i class="bi bi-square-fill t-unavailable"></i> Unavailable</span></div>
        </form>
      </div>
      <div class="card-body">
        <?php if (!$tickets): ?><div class="text-center text-muted py-4">No tickets found.</div><?php endif; ?>
        <div class="ticket-grid">
          <?php foreach ($tickets as $t): $who = $t['cf'] !== null ? trim($t['cf'] . ' ' . $t['cl']) : trim(($t['first_name'] ?? '') . ' ' . ($t['last_name'] ?? '')); ?>
            <button type="button" class="ticket-chip t-<?= e($t['status']) ?>" data-pool="<?= $poolId ?>" data-ticket="<?= e($t['ticket_number']) ?>" title="<?= e($t['ticket_number'] . ' - ' . ($t['status'] === 'assigned' ? 'Registered to ' . $who . ' (' . $t['submission_uid'] . ')' : ucfirst($t['status']) . ($t['note'] ? ': ' . $t['note'] : ''))) ?>"><?= e($t['ticket_number']) ?></button>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
  <div class="col-xl-3">
    <div class="card card-soft mb-3">
      <div class="card-header bg-transparent fw-semibold"><i class="bi bi-person-plus me-1"></i>Manually assign ticket</div>
      <div class="card-body">
        <div class="mb-2"><label class="form-label small mb-1">Ticket</label><select class="form-select form-select-sm js-select2-admin" id="asTicket" data-placeholder="Choose available ticket"><option></option><?php foreach ($tickets as $t) { if ($t['status'] === 'available') { echo '<option>' . e($t['ticket_number']) . '</option>'; } } ?></select></div>
        <div class="mb-2"><label class="form-label small mb-1">Submission ID</label><div class="input-group input-group-sm"><input class="form-control" id="asSub" placeholder="FB-000001 or 1"><button class="btn btn-light" id="asLoad" type="button">Load</button></div></div>
        <div class="mb-2"><label class="form-label small mb-1">Assign to</label><select class="form-select form-select-sm" id="asChild" disabled><option value="0">Load a submission first</option></select></div>
        <button class="btn btn-sm btn-primary w-100" id="asGo" disabled>Assign ticket</button>
      </div>
    </div>
    <?php if ($pool): ?>
    <div class="card card-soft mb-3">
      <div class="card-header bg-transparent fw-semibold"><i class="bi bi-plus-square me-1"></i>Add numbers to this pool</div>
      <div class="card-body">
        <form method="post" class="mb-3"><?= csrf_field() ?><input type="hidden" name="action" value="generate"><input type="hidden" name="pool_id" value="<?= $poolId ?>">
          <div class="row g-2"><div class="col-6"><label class="form-label small mb-1">From</label><input class="form-control form-control-sm" type="number" name="start" value="1" min="0"></div><div class="col-6"><label class="form-label small mb-1">To</label><input class="form-control form-control-sm" type="number" name="end" value="100" min="0"></div></div>
          <button class="btn btn-sm btn-outline-primary w-100 mt-2">Generate range</button>
          <div class="form-text">Existing numbers are skipped. Example: <?= e(ticket_format($pool, 7)) ?>.</div>
        </form>
        <form method="post" class="js-confirm" data-confirm="Remove AVAILABLE ticket numbers in this range from this pool? Registered tickets are never removed."><?= csrf_field() ?><input type="hidden" name="action" value="delete_available"><input type="hidden" name="pool_id" value="<?= $poolId ?>">
          <label class="form-label small mb-1">Remove available numbers</label>
          <div class="row g-2"><div class="col-6"><input class="form-control form-control-sm" type="number" name="start" placeholder="From"></div><div class="col-6"><input class="form-control form-control-sm" type="number" name="end" placeholder="To"></div></div>
          <button class="btn btn-sm btn-outline-danger w-100 mt-2">Remove from pool</button></form>
      </div>
    </div>
    <div class="card card-soft mb-3">
      <div class="card-header bg-transparent fw-semibold"><i class="bi bi-gear me-1"></i>Pool settings</div>
      <div class="card-body">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="update_pool"><input type="hidden" name="pool_id" value="<?= $poolId ?>">
          <div class="mb-2"><label class="form-label small mb-1">Name</label><input class="form-control form-control-sm" name="name" value="<?= e($pool['name']) ?>"></div>
          <?php $locked = $ts['total'] > 0; ?>
          <div class="row g-2 mb-2"><div class="col-6"><label class="form-label small mb-1">Prefix</label><input class="form-control form-control-sm" name="prefix" value="<?= e($pool['prefix']) ?>"<?= $locked ? ' disabled' : '' ?>></div><div class="col-6"><label class="form-label small mb-1">Digits</label><input class="form-control form-control-sm" type="number" name="pad" min="1" max="10" value="<?= (int) $pool['pad'] ?>"<?= $locked ? ' disabled' : '' ?>></div></div>
          <?php if ($locked): ?><div class="form-text mb-2">Prefix and digits are locked once numbers exist.</div><?php endif; ?>
          <button class="btn btn-sm btn-light w-100">Save</button>
        </form>
        <form method="post" class="js-confirm mt-2" data-confirm="Delete this pool and all of its AVAILABLE ticket numbers?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_pool"><input type="hidden" name="pool_id" value="<?= $poolId ?>"><button class="btn btn-sm btn-outline-danger w-100">Delete pool</button></form>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<div class="modal fade" id="poolModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content"><?= csrf_field() ?><input type="hidden" name="action" value="create_pool">
  <div class="modal-header"><h5 class="modal-title">New ticket pool</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <p class="small text-muted">Use a separate pool for each event / form with its own ticket range. Numbers are unique inside a pool.</p>
    <div class="mb-3"><label class="form-label">Pool name</label><input class="form-control" name="name" required placeholder="e.g. Annual Dinner 2027"></div>
    <div class="row g-2 mb-3"><div class="col-6"><label class="form-label">Prefix <span class="text-muted small">(optional)</span></label><input class="form-control" name="prefix" placeholder="e.g. VIP-" maxlength="10"></div><div class="col-6"><label class="form-label">Digits</label><input class="form-control" type="number" name="pad" value="4" min="1" max="10"></div></div>
    <div class="row g-2"><div class="col-6"><label class="form-label">From</label><input class="form-control" type="number" name="start" value="1" min="0"></div><div class="col-6"><label class="form-label">To</label><input class="form-control" type="number" name="end" value="500" min="0"></div></div>
  </div>
  <div class="modal-footer"><button class="btn btn-primary">Create pool</button></div>
</form></div></div>
<?php
$viewBase = json_encode(url('admin/view.php?id='));
$poolIdJs = (int) $poolId;
$extraFoot = <<<JS
<script>
$(function(){
  var viewBase = $viewBase;
  var poolId = $poolIdJs;
  function act(ticket, op, extra){ return FB.post($.extend({action:'ticket_action', ticket:ticket, op:op, pool:poolId}, extra||{})).done(function(r){ if(r.ok){ FB.toast('success', r.message); setTimeout(function(){ location.reload(); }, 700);} else Swal.fire('Not possible', r.message, 'error'); }); }
  $('.ticket-grid').on('click', '.ticket-chip', function(){
    var t = $(this).data('ticket');
    FB.post({action:'ticket_info', ticket:t, pool:poolId}).done(function(r){
      if(!r.ok) return; var k = r.ticket, html = '', buttons = {};
      var esc = function(s){ return $('<div>').text(s||'').html(); };
      if (k.status === 'assigned') {
        html = '<div class="text-start small"><p class="mb-1"><b>Registered to:</b> ' + esc(k.cf ? (k.cf + ' ' + k.cl + ' (' + (k.relationship||'member') + ')') : (k.first_name + ' ' + k.last_name)) + '</p>'
          + '<p class="mb-1"><b>Submission:</b> <a href="' + viewBase + k.submission_id + '">' + esc(k.submission_uid) + '</a> &middot; ' + esc(k.form_title) + '</p>'
          + '<p class="mb-1"><b>Contact:</b> ' + esc(k.email) + ' &middot; ' + esc(k.phone) + '</p><p class="mb-0 text-muted">Assigned ' + esc(k.assigned_at) + '</p></div>';
        Swal.fire({title:'Ticket ' + t, html:html, icon:'info', showDenyButton:true, denyButtonText:'Release ticket', confirmButtonText:'Close'}).then(function(x){
          if (x.isDenied) Swal.fire({icon:'warning', title:'Release ticket ' + t + '?', text:'It will be removed from the submission and become available for others.', showCancelButton:true, confirmButtonText:'Release', confirmButtonColor:'#dc3545'}).then(function(y){ if(y.isConfirmed) act(t,'release'); });
        });
      } else if (k.status === 'unavailable') {
        Swal.fire({title:'Ticket ' + t, html:'<p class="small">Marked unavailable' + (k.note ? ': ' + esc(k.note) : '') + '</p>', icon:'warning', showDenyButton:true, denyButtonText:'Make available', denyButtonColor:'#0d9488', confirmButtonText:'Close'}).then(function(x){ if(x.isDenied) act(t,'available'); });
      } else {
        Swal.fire({title:'Ticket ' + t, html:'<p class="small">This ticket is available.</p>', icon:'success', input:'text', inputPlaceholder:'Reason (optional)', showDenyButton:true, denyButtonText:'Mark unavailable', confirmButtonText:'Close'}).then(function(x){ if(x.isDenied) act(t,'unavailable',{note: Swal.getInput() ? Swal.getInput().value : ''}); });
      }
    });
  });
  $('#asLoad').on('click', function(){
    FB.post({action:'submission_children', submission_id: $('#asSub').val()}).done(function(r){
      var \$c = $('#asChild').empty();
      if(!r.ok){ \$c.append('<option value="0">Submission not found</option>').prop('disabled', true); $('#asGo').prop('disabled', true); return; }
      $('#asSub').data('sid', r.submission.id);
      \$c.append($('<option value="0">').text('Parent: ' + r.submission.first_name + ' ' + r.submission.last_name + (r.submission.ticket_number ? ' (has ' + r.submission.ticket_number + ')' : '')));
      r.children.forEach(function(ch){ \$c.append($('<option>').val(ch.id).text('#' + ch.group_index + ' ' + ch.first_name + ' ' + ch.last_name + (ch.ticket_number ? ' (has ' + ch.ticket_number + ')' : ''))); });
      \$c.prop('disabled', false); $('#asGo').prop('disabled', false);
    });
  });
  $('#asGo').on('click', function(){
    var t = $('#asTicket').val(); if(!t){ Swal.fire('Choose a ticket','','info'); return; }
    act(t, 'assign', {submission_id: $('#asSub').data('sid'), child_id: $('#asChild').val()});
  });
});
</script>
JS;
require __DIR__ . '/_footer.php';
