<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_admin();
$sub = load_submission((int) get('id'));
if (!$sub) {
    flash('error', 'Submission not found.');
    redirect('admin/entries.php');
}
$pageTitle = 'Submission ' . $sub['submission_uid'];
$activeNav = 'parents';
$logs = db_all('SELECT l.*, a.username FROM submission_logs l LEFT JOIN admins a ON a.id = l.admin_id WHERE l.submission_id = ? ORDER BY l.id DESC LIMIT 50', [$sub['id']]);
$print = get('print') === '1';
$payments = db_all('SELECT * FROM payments WHERE submission_id = ? ORDER BY id DESC', [$sub['id']]);

// child columns (union of fields in order)
$childCols = [];
foreach ($sub['children'] as $c) {
    foreach ($c['values'] as $v) {
        $childCols[$v['field_name']] = $v['field_label'];
    }
}
function show_value(array $v)
{
    if ($v['field_type'] === 'file' && $v['value']) {
        $u = url($v['value']);
        $isImg = preg_match('/\.(jpe?g|png|gif|webp)$/i', $v['value']);
        return ($isImg ? '<a href="' . e($u) . '" target="_blank"><img src="' . e($u) . '" class="img-thumbnail me-2" style="max-height:80px" alt=""></a>' : '') . '<a href="' . e($u) . '" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i> ' . e(basename($v['value'])) . '</a>';
    }
    if ($v['field_type'] === 'richtext') {
        return sanitize_html($v['value']);
    }
    if ($v['field_type'] === 'ticket' && $v['value'] !== '') {
        return '<span class="badge ticket-badge">' . e($v['value']) . '</span>';
    }
    $val = format_value($v['value']);
    return $val === '' ? '<span class="text-muted">&mdash;</span>' : nl2br(e($val));
}
$extraHead = $print ? '<style>.sidebar,.topbar,.admin-footer,.no-print{display:none!important}.main{margin:0!important}</style>' : '';
require __DIR__ . '/_header.php';
?>
<div class="d-flex flex-wrap gap-2 align-items-center mb-3 no-print">
  <a class="btn btn-sm btn-light" href="<?= e(url('admin/entries.php?view=parents')) ?>"><i class="bi bi-arrow-left me-1"></i>Back</a>
  <div class="ms-auto d-flex flex-wrap gap-2">
    <select class="form-select form-select-sm w-auto" id="statusSel">
      <?php foreach (['new', 'confirmed', 'pending', 'cancelled'] as $st): ?><option value="<?= $st ?>"<?= $sub['status'] === $st ? ' selected' : '' ?>><?= ucfirst($st) ?></option><?php endforeach; ?>
    </select>
    <a class="btn btn-sm btn-primary" href="<?= e(url('admin/edit.php?id=' . $sub['id'])) ?>"><i class="bi bi-pencil me-1"></i>Edit</a>
    <a class="btn btn-sm btn-success" href="<?= e(url('admin/export.php?view=combined&format=xlsx&form_id=' . $sub['form_id'] . '&sid=' . $sub['submission_uid'])) ?>"><i class="bi bi-file-earmark-excel me-1"></i>Export</a>
    <button class="btn btn-sm btn-light" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>
    <button class="btn btn-sm btn-outline-danger" data-delete-submission="<?= (int) $sub['id'] ?>" data-back="<?= e(url('admin/entries.php?view=parents')) ?>"><i class="bi bi-trash me-1"></i>Delete</button>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="card card-soft mb-3">
      <div class="card-header bg-transparent d-flex align-items-center">
        <div><div class="fw-semibold"><?= e(trim($sub['first_name'] . ' ' . $sub['last_name'])) ?: 'Submission' ?></div><div class="small text-muted"><?= e($sub['form_title']) ?> &middot; <?= e($sub['submission_uid']) ?></div></div>
        <span class="badge status-<?= e($sub['status']) ?> ms-auto"><?= e(ucfirst($sub['status'])) ?></span>
      </div>
      <div class="card-body p-0">
        <table class="table table-borderless detail-table mb-0">
          <?php foreach ($sub['values'] as $v): ?>
            <tr><th><?= e($v['field_label'] ?: $v['field_name']) ?></th><td><?= show_value($v) ?></td></tr>
          <?php endforeach; ?>
          <tr><th>Number of tickets / members</th><td><?= (int) $sub['ticket_count'] ?></td></tr>
        </table>
      </div>
    </div>

    <div class="card card-soft">
      <div class="card-header bg-transparent fw-semibold"><i class="bi bi-people me-1"></i>Child records (<?= count($sub['children']) ?>)</div>
      <?php if (!$sub['children']): ?>
        <div class="card-body text-muted small">No child records for this submission.</div>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 data-table">
          <thead><tr><th>#</th><th>Child ID</th><?php foreach ($childCols as $l): ?><th><?= e($l) ?></th><?php endforeach; ?><th>Parent</th><th class="no-print"></th></tr></thead>
          <tbody>
          <?php foreach ($sub['children'] as $c): $vals = []; foreach ($c['values'] as $v) { $vals[$v['field_name']] = $v; } ?>
            <tr>
              <td><?= (int) $c['group_index'] ?></td><td>#<?= (int) $c['id'] ?></td>
              <?php foreach ($childCols as $k => $l): ?><td><?= isset($vals[$k]) ? show_value($vals[$k]) : '' ?></td><?php endforeach; ?>
              <td class="small"><?= e(trim($sub['first_name'] . ' ' . $sub['last_name'])) ?><br><span class="text-muted"><?= e($sub['email']) ?> &middot; <?= e($sub['phone']) ?></span></td>
              <td class="text-end no-print"><button class="btn btn-sm btn-light text-danger" data-delete-child="<?= (int) $c['id'] ?>"><i class="bi bi-trash"></i></button></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card card-soft mb-3">
      <div class="card-header bg-transparent fw-semibold"><i class="bi bi-person-check me-1"></i>Attendance</div>
      <ul class="list-group list-group-flush small">
        <?php
        $attPeople = [['parent', $sub['id'], trim($sub['first_name'] . ' ' . $sub['last_name']), 'Registrant', $sub['ticket_number'], $sub['attended_at'], $sub['attended_by']]];
        foreach ($sub['children'] as $c) {
            $attPeople[] = ['child', $c['id'], trim($c['first_name'] . ' ' . $c['last_name']), $c['relationship'] ?: 'Member ' . $c['group_index'], $c['ticket_number'], $c['attended_at'], $c['attended_by']];
        }
        foreach ($attPeople as $ap): ?>
        <li class="list-group-item d-flex align-items-center gap-2">
          <div class="flex-grow-1 min-w-0"><b><?= e($ap[2] ?: '(no name)') ?></b> <span class="text-muted">&middot; <?= e($ap[3]) ?><?= $ap[4] !== '' && $ap[4] !== null ? ' &middot; #' . e($ap[4]) : '' ?></span>
            <div><?= $ap[5] ? '<span class="text-success fw-semibold"><i class="bi bi-check2"></i> Attended</span> <span class="text-muted">' . e(fmt_date($ap[5])) . ($ap[6] !== '' ? ' &middot; by ' . e($ap[6]) : '') . '</span>' : '<span class="text-muted">Not attended</span>' ?></div></div>
          <button class="btn btn-sm btn-light no-print js-att" data-type="<?= $ap[0] ?>" data-id="<?= (int) $ap[1] ?>" data-on="<?= $ap[5] ? '0' : '1' ?>" title="<?= $ap[5] ? 'Undo attendance' : 'Mark as attended' ?>"><i class="bi <?= $ap[5] ? 'bi-arrow-counterclockwise' : 'bi-check2-square' ?>"></i></button>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div class="card card-soft mb-3">
      <div class="card-header bg-transparent fw-semibold">Details</div>
      <ul class="list-group list-group-flush small">
        <li class="list-group-item d-flex justify-content-between"><span class="text-muted">Submitted</span><span><?= e(fmt_date($sub['created_at'])) ?></span></li>
        <li class="list-group-item d-flex justify-content-between"><span class="text-muted">Last updated</span><span><?= e(fmt_date($sub['updated_at'])) ?: '&mdash;' ?></span></li>
        <li class="list-group-item d-flex justify-content-between"><span class="text-muted">IP address</span><span><?= e($sub['ip']) ?></span></li>
        <li class="list-group-item"><span class="text-muted d-block">Browser</span><span class="text-break"><?= e($sub['user_agent']) ?></span></li>
      </ul>
    </div>
    <div class="card card-soft mb-3">
      <div class="card-header bg-transparent fw-semibold d-flex align-items-center"><i class="bi bi-credit-card me-1"></i>Payment
        <span class="badge pay-<?= e($sub['payment_status']) ?> ms-auto"><?= e($sub['payment_status'] === 'none' ? 'Not required' : ucfirst($sub['payment_status'])) ?></span></div>
      <div class="card-body small">
        <?php if ($sub['payment_status'] !== 'none'): ?>
          <div class="d-flex justify-content-between mb-1"><span class="text-muted">Amount</span><b><?= e(money($sub['amount'], $sub['currency'] ?: 'USD')) ?></b></div>
          <div class="d-flex justify-content-between mb-2"><span class="text-muted">Method</span><span><?= e(payment_method_labels()[$sub['payment_method']] ?? $sub['payment_method']) ?></span></div>
        <?php endif; ?>
        <?php foreach ($payments as $p): ?>
          <div class="border rounded p-2 mb-2"><div class="d-flex justify-content-between"><b><?= e($p['method_label'] ?: (payment_method_labels()[$p['method']] ?? $p['method'])) ?></b><span class="badge pay-<?= e($p['status']) ?>"><?= e(ucfirst($p['status'])) ?></span></div>
            <div class="text-muted"><?= e(money($p['amount'], $p['currency'])) ?> &middot; <?= e(fmt_date($p['created_at'])) ?></div>
            <?php if ($p['transaction_id']): ?><div class="text-break">Txn: <code><?= e($p['transaction_id']) ?></code></div><?php endif; ?>
            <?php if ($p['note']): ?><div class="text-muted"><?= e($p['note']) ?></div><?php endif; ?></div>
        <?php endforeach; ?>
        <div class="no-print d-flex flex-wrap gap-1 mt-2">
          <button class="btn btn-sm btn-success js-pay" data-st="paid"><i class="bi bi-check2-circle me-1"></i>Mark paid</button>
          <button class="btn btn-sm btn-light js-pay" data-st="pending">Pending</button>
          <button class="btn btn-sm btn-light js-pay" data-st="refunded">Refunded</button>
          <button class="btn btn-sm btn-light text-danger js-pay" data-st="cancelled">Cancelled</button>
        </div>
      </div>
    </div>
    <div class="card card-soft no-print">
      <div class="card-header bg-transparent fw-semibold">Activity log</div>
      <ul class="list-group list-group-flush small log-list">
        <?php foreach ($logs as $l): ?>
          <li class="list-group-item"><div class="d-flex justify-content-between"><b><?= e(ucwords(str_replace('_', ' ', $l['action']))) ?></b><span class="text-muted"><?= e(fmt_date($l['created_at'])) ?></span></div><div class="text-muted"><?= e($l['details']) ?><?= $l['username'] ? ' &middot; by ' . e($l['username']) : '' ?></div></li>
        <?php endforeach; ?>
        <?php if (!$logs): ?><li class="list-group-item text-muted">No activity.</li><?php endif; ?>
      </ul>
    </div>
  </div>
</div>
<?php
$extraFoot = '<script>$(".js-att").on("click", function(){ var b = $(this), on = String(b.data("on")); Swal.fire({title: on === "1" ? "Mark as attended?" : "Undo attendance?", icon:"question", showCancelButton:true, confirmButtonText:"Yes"}).then(function(r){ if(!r.isConfirmed) return; FB.post({action:"set_attendance", type:b.data("type"), id:b.data("id"), on:on}).done(function(x){ if(x.ok) location.reload(); else Swal.fire("Error", x.message, "error"); }); }); });'
    . '$("#statusSel").on("change", function(){ FB.post({action:"set_status", id:' . (int) $sub['id'] . ', status:this.value}).done(function(r){ FB.toast(r.ok?"success":"error", r.message); }); });'
    . '$(".js-pay").on("click", function(){ var st = $(this).data("st"); Swal.fire({title:"Mark payment as " + st + "?", input:"text", inputPlaceholder:"Transaction / cheque number (optional)", showCancelButton:true, confirmButtonText:"Save"}).then(function(r){ if(!r.isConfirmed) return; FB.post({action:"set_payment", id:' . (int) $sub['id'] . ', status:st, txn:r.value||"", method:' . json_encode($sub['payment_method'] ?: 'bank') . '}).done(function(x){ if(x.ok) location.reload(); else Swal.fire("Error", x.message, "error"); }); }); });'
    . ($print ? 'window.addEventListener("load", function(){ setTimeout(function(){ window.print(); }, 300); });' : '') . '</script>';
require __DIR__ . '/_footer.php';
