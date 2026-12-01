<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$pageTitle = 'Ticket Management';
$activeNav = 'tickets';
require_admin();

if (is_post()) {
    csrf_check();
    if (post('action') === 'generate') {
        $n = tickets_generate((int) post('start'), (int) post('end'));
        flash('success', $n . ' new ticket number(s) added to the pool.');
    } elseif (post('action') === 'pad') {
        $pad = max(1, min(10, (int) post('pad')));
        set_setting('ticket_pad', (string) $pad);
        flash('success', 'New tickets will use ' . $pad . ' digits.');
    } elseif (post('action') === 'delete_available') {
        $start = (int) post('start');
        $end = (int) post('end');
        $n = db_exec("DELETE FROM ticket_numbers WHERE status = 'available' AND CAST(ticket_number AS UNSIGNED) BETWEEN ? AND ?", [$start, $end]);
        flash('success', $n . ' available ticket number(s) removed from the pool.');
    }
    redirect('admin/tickets.php');
}

$status = get('status');
$q = get('q');
$where = '1=1';
$params = [];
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
    WHERE $where ORDER BY LENGTH(t.ticket_number), t.ticket_number LIMIT 5000", $params);
$ts = ticket_stats();
require __DIR__ . '/_header.php';
?>
<div class="row g-3 mb-3">
  <?php foreach ([['Total tickets', $ts['total'], 'bi-ticket-perforated', 'teal', ''], ['Available', $ts['available'], 'bi-check-circle', 'emerald', 'available'], ['Registered', $ts['assigned'], 'bi-person-check', 'orange', 'assigned'], ['Unavailable', $ts['unavailable'], 'bi-slash-circle', 'pink', 'unavailable']] as $c): ?>
    <div class="col-6 col-lg-3"><a class="stat-card stat-<?= $c[3] ?>" href="?status=<?= $c[4] ?>"><div class="stat-icon"><i class="bi <?= $c[2] ?>"></i></div><div><div class="stat-value" data-stat="<?= $c[4] ?: 'total' ?>"><?= number_format($c[1]) ?></div><div class="stat-label"><?= $c[0] ?></div></div></a></div>
  <?php endforeach; ?>
</div>

<div class="row g-3">
  <div class="col-xl-9">
    <div class="card card-soft">
      <div class="card-header bg-transparent">
        <form class="d-flex flex-wrap gap-2 align-items-center" method="get">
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
            <button type="button" class="ticket-chip t-<?= e($t['status']) ?>" data-ticket="<?= e($t['ticket_number']) ?>" title="<?= e($t['ticket_number'] . ' - ' . ($t['status'] === 'assigned' ? 'Registered to ' . $who . ' (' . $t['submission_uid'] . ')' : ucfirst($t['status']) . ($t['note'] ? ': ' . $t['note'] : ''))) ?>"><?= e($t['ticket_number']) ?></button>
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
    <div class="card card-soft mb-3">
      <div class="card-header bg-transparent fw-semibold"><i class="bi bi-plus-square me-1"></i>Add ticket numbers</div>
      <div class="card-body">
        <form method="post" class="mb-3"><?= csrf_field() ?><input type="hidden" name="action" value="generate">
          <div class="row g-2"><div class="col-6"><label class="form-label small mb-1">From</label><input class="form-control form-control-sm" type="number" name="start" value="1" min="0"></div><div class="col-6"><label class="form-label small mb-1">To</label><input class="form-control form-control-sm" type="number" name="end" value="700" min="0"></div></div>
          <button class="btn btn-sm btn-outline-primary w-100 mt-2">Generate range</button>
          <div class="form-text">Existing numbers are skipped. Stored as text with <?= (int) setting('ticket_pad', '4') ?> digits (e.g. <?= e(ticket_pad(7)) ?>).</div>
        </form>
        <form method="post" class="d-flex gap-2 align-items-end mb-3"><?= csrf_field() ?><input type="hidden" name="action" value="pad">
          <div class="flex-fill"><label class="form-label small mb-1">Digits (leading zeros)</label><input class="form-control form-control-sm" type="number" name="pad" min="1" max="10" value="<?= e(setting('ticket_pad', '4')) ?>"></div><button class="btn btn-sm btn-light">Save</button></form>
        <form method="post" class="js-confirm" data-confirm="Remove AVAILABLE ticket numbers in this range from the pool? Registered tickets are never removed."><?= csrf_field() ?><input type="hidden" name="action" value="delete_available">
          <label class="form-label small mb-1">Remove available numbers</label>
          <div class="row g-2"><div class="col-6"><input class="form-control form-control-sm" type="number" name="start" placeholder="From"></div><div class="col-6"><input class="form-control form-control-sm" type="number" name="end" placeholder="To"></div></div>
          <button class="btn btn-sm btn-outline-danger w-100 mt-2">Remove from pool</button></form>
      </div>
    </div>
  </div>
</div>
<?php
$viewBase = json_encode(url('admin/view.php?id='));
$extraFoot = <<<JS
<script>
$(function(){
  var viewBase = $viewBase;
  function act(ticket, op, extra){ return FB.post($.extend({action:'ticket_action', ticket:ticket, op:op}, extra||{})).done(function(r){ if(r.ok){ FB.toast('success', r.message); setTimeout(function(){ location.reload(); }, 700);} else Swal.fire('Not possible', r.message, 'error'); }); }
  $('.ticket-grid').on('click', '.ticket-chip', function(){
    var t = $(this).data('ticket');
    FB.post({action:'ticket_info', ticket:t}).done(function(r){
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
