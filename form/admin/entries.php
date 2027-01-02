<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/entries.php';
require_admin();

$view = entries_view(get('view', 'parents'));
$f = entries_filters();
$sort = get('sort', 'id');
$dir = get('dir', 'desc');
$perPage = (int) get('per_page', setting('per_page', '25'));
$perPage = in_array($perPage, [10, 25, 50, 100, 250], true) ? $perPage : 25;
$page = max(1, (int) get('page', '1'));
list($rows, $total) = entries_query($view, $f, $sort, $dir, $page, $perPage);
$pages = max(1, (int) ceil($total / $perPage));
$allCols = entries_columns($view, (int) $f['form_id']);
$selCols = entries_selected_columns($allCols, get('cols'));
$data = entries_rows($view, $rows, (int) $f['form_id']);

// children for hierarchical view
$kids = [];
if ($view === 'parents' && $rows) {
    $ids = array_column($rows, 'id');
    foreach (db_all('SELECT * FROM child_submissions WHERE submission_id IN (' . db_in($ids) . ') ORDER BY group_index', $ids) as $c) {
        $kids[$c['submission_id']][] = $c;
    }
}
$forms = db_all('SELECT id, title FROM forms ORDER BY title');
$relationships = array_column(db_all("SELECT DISTINCT relationship FROM child_submissions WHERE relationship <> '' ORDER BY relationship"), 'relationship');

$titles = ['parents' => 'Parent Entries', 'children' => 'Child Entries', 'combined' => 'Combined Data (Spreadsheet View)'];
$pageTitle = $titles[$view];
$activeNav = $view;
$advancedOpen = false;
foreach (['payment_status', 'sid', 'first_name', 'last_name', 'email', 'phone', 'reference', 'age', 'ticket', 'relationship', 'tickets_min', 'tickets_max'] as $k) {
    if ($f[$k] !== '') {
        $advancedOpen = true;
    }
}

function th($label, $key, $sort, $dir)
{
    $active = $sort === $key;
    $nd = $active && strtolower($dir) === 'asc' ? 'desc' : 'asc';
    $icon = $active ? (strtolower($dir) === 'asc' ? 'bi-sort-up' : 'bi-sort-down') : 'bi-arrow-down-up opacity-25';
    return '<th class="text-nowrap"><a class="sort-link" href="?' . e(entries_qs(['sort' => $key, 'dir' => $nd, 'page' => null])) . '">' . e($label) . ' <i class="bi ' . $icon . '"></i></a></th>';
}

require __DIR__ . '/_header.php';
?>
<ul class="nav nav-pills view-tabs mb-3">
  <li class="nav-item"><a class="nav-link<?= $view === 'parents' ? ' active' : '' ?>" href="?<?= e(entries_qs(['view' => 'parents', 'page' => null, 'sort' => null, 'dir' => null, 'cols' => null])) ?>"><i class="bi bi-diagram-3 me-1"></i>Parent-Child (hierarchical)</a></li>
  <li class="nav-item"><a class="nav-link<?= $view === 'children' ? ' active' : '' ?>" href="?<?= e(entries_qs(['view' => 'children', 'page' => null, 'sort' => null, 'dir' => null, 'cols' => null])) ?>"><i class="bi bi-people me-1"></i>Child entries</a></li>
  <li class="nav-item"><a class="nav-link<?= $view === 'combined' ? ' active' : '' ?>" href="?<?= e(entries_qs(['view' => 'combined', 'page' => null, 'sort' => null, 'dir' => null, 'cols' => null])) ?>"><i class="bi bi-table me-1"></i>Combined spreadsheet</a></li>
</ul>

<?php
$quick = [
    'all' => ['All Registrations', ['attendance' => null, 'paid' => null], 'bi-list-ul'],
    'attended' => ['Attended', ['attendance' => 'attended', 'paid' => null], 'bi-person-check'],
    'not_attended' => ['Not Attended', ['attendance' => 'not_attended', 'paid' => null], 'bi-person-dash'],
    'paid' => ['Paid', ['paid' => 'paid', 'attendance' => null], 'bi-cash-coin'],
    'unpaid' => ['Unpaid', ['paid' => 'unpaid', 'attendance' => null], 'bi-exclamation-circle'],
];
$quickOn = $f['attendance'] !== '' ? $f['attendance'] : ($f['paid'] !== '' ? $f['paid'] : 'all');
if ($f['attendance'] !== '' && $f['paid'] !== '') {
    $quickOn = '';
}
?>
<div class="d-flex flex-wrap gap-2 mb-3 quick-filters">
  <?php foreach ($quick as $k => $q): ?>
    <a class="btn btn-sm <?= $quickOn === $k ? 'btn-primary' : 'btn-light border' ?>" href="?<?= e(entries_qs($q[1] + ['page' => null])) ?>"><i class="bi <?= $q[2] ?> me-1"></i><?= $q[0] ?></a>
  <?php endforeach; ?>
</div>

<form method="get" class="card card-soft mb-3 filter-card">
  <input type="hidden" name="view" value="<?= e($view) ?>">
  <?php foreach (['attendance', 'paid'] as $hk): if ($f[$hk] !== ''): ?><input type="hidden" name="<?= $hk ?>" value="<?= e($f[$hk]) ?>"><?php endif; endforeach; ?>
  <div class="card-body pb-2">
    <div class="row g-2 align-items-end">
      <div class="col-md-4"><label class="form-label small mb-1">Search</label><div class="input-group input-group-sm"><span class="input-group-text"><i class="bi bi-search"></i></span><input class="form-control" name="q" value="<?= e($f['q']) ?>" placeholder="Name, email, phone, ticket, ID..."></div></div>
      <div class="col-md-3"><label class="form-label small mb-1">Form</label><select class="form-select form-select-sm" name="form_id"><option value="">All forms</option><?php foreach ($forms as $fo): ?><option value="<?= (int) $fo['id'] ?>"<?= $f['form_id'] == $fo['id'] ? ' selected' : '' ?>><?= e($fo['title']) ?></option><?php endforeach; ?></select></div>
      <div class="col-6 col-md-2"><label class="form-label small mb-1">From</label><input class="form-control form-control-sm" type="date" name="date_from" value="<?= e($f['date_from']) ?>"></div>
      <div class="col-6 col-md-2"><label class="form-label small mb-1">To</label><input class="form-control form-control-sm" type="date" name="date_to" value="<?= e($f['date_to']) ?>"></div>
      <div class="col-md-1 d-grid"><button class="btn btn-sm btn-primary">Filter</button></div>
    </div>
    <div class="collapse<?= $advancedOpen ? ' show' : '' ?>" id="advFilters">
      <div class="row g-2 mt-1">
        <div class="col-6 col-md-2"><label class="form-label small mb-1">Submission ID</label><input class="form-control form-control-sm" name="sid" value="<?= e($f['sid']) ?>" placeholder="FB-000001"></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1">First name</label><input class="form-control form-control-sm" name="first_name" value="<?= e($f['first_name']) ?>"></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1">Last name</label><input class="form-control form-control-sm" name="last_name" value="<?= e($f['last_name']) ?>"></div>
        <div class="col-6 col-md-3"><label class="form-label small mb-1">Email</label><input class="form-control form-control-sm" name="email" value="<?= e($f['email']) ?>"></div>
        <div class="col-6 col-md-3"><label class="form-label small mb-1">Phone</label><input class="form-control form-control-sm" name="phone" value="<?= e($f['phone']) ?>"></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1">Reference</label><input class="form-control form-control-sm" name="reference" value="<?= e($f['reference']) ?>"></div>
        <div class="col-6 col-md-1"><label class="form-label small mb-1">Age</label><input class="form-control form-control-sm" name="age" value="<?= e($f['age']) ?>"></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1">Ticket number</label><input class="form-control form-control-sm" name="ticket" value="<?= e($f['ticket']) ?>"></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1">Relationship</label><select class="form-select form-select-sm" name="relationship"><option value="">Any</option><?php foreach ($relationships as $r): ?><option<?= $f['relationship'] === $r ? ' selected' : '' ?>><?= e($r) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-1"><label class="form-label small mb-1">Tickets &ge;</label><input class="form-control form-control-sm" type="number" name="tickets_min" value="<?= e($f['tickets_min']) ?>"></div>
        <div class="col-6 col-md-1"><label class="form-label small mb-1">Tickets &le;</label><input class="form-control form-control-sm" type="number" name="tickets_max" value="<?= e($f['tickets_max']) ?>"></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1">Payment</label><select class="form-select form-select-sm" name="payment_status"><option value="">Any</option><?php foreach (['paid' => 'Paid', 'pending' => 'Pending', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'refunded' => 'Refunded', 'none' => 'Not required'] as $k => $v): ?><option value="<?= $k ?>"<?= $f['payment_status'] === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1">Status</label><select class="form-select form-select-sm" name="status"><option value="">Any</option><?php foreach (['new', 'confirmed', 'pending', 'cancelled'] as $st): ?><option value="<?= $st ?>"<?= $f['status'] === $st ? ' selected' : '' ?>><?= ucfirst($st) ?></option><?php endforeach; ?></select></div>
      </div>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
      <button type="button" class="btn btn-link btn-sm px-0" data-bs-toggle="collapse" data-bs-target="#advFilters"><i class="bi bi-funnel me-1"></i>Advanced filters</button>
      <a class="btn btn-link btn-sm text-secondary" href="?view=<?= e($view) ?>"><i class="bi bi-x-circle me-1"></i>Reset filters</a>
      <div class="ms-auto d-flex align-items-center gap-2">
        <span class="small text-muted"><?= number_format($total) ?> record<?= $total === 1 ? '' : 's' ?></span>
        <select class="form-select form-select-sm w-auto" name="per_page" onchange="this.form.submit()"><?php foreach ([10, 25, 50, 100, 250] as $pp): ?><option value="<?= $pp ?>"<?= $perPage === $pp ? ' selected' : '' ?>><?= $pp ?> / page</option><?php endforeach; ?></select>
        <div class="dropdown">
          <button type="button" class="btn btn-sm btn-success dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-download me-1"></i>Export</button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><h6 class="dropdown-header">Exports the filtered records</h6></li>
            <li><a class="dropdown-item" href="<?= e(url('admin/export.php?' . entries_qs(['format' => 'xlsx']))) ?>"><i class="bi bi-file-earmark-excel me-2 text-success"></i>Excel (.xlsx)</a></li>
            <li><a class="dropdown-item" href="<?= e(url('admin/export.php?' . entries_qs(['format' => 'csv']))) ?>"><i class="bi bi-filetype-csv me-2"></i>CSV</a></li>
            <li><a class="dropdown-item" href="<?= e(url('admin/export.php?' . entries_qs(['format' => 'pdf']))) ?>" target="_blank"><i class="bi bi-file-earmark-pdf me-2 text-danger"></i>PDF</a></li>
            <li><a class="dropdown-item" href="<?= e(url('admin/export.php?' . entries_qs(['format' => 'print']))) ?>" target="_blank"><i class="bi bi-printer me-2"></i>Printable view</a></li>
            <?php if ($f['form_id'] === ''): ?><li><hr class="dropdown-divider"></li><li><span class="dropdown-item-text small text-muted" style="max-width:260px">Tip: choose a form in the filter to export <b>all</b> of its custom fields as columns.</span></li><?php endif; ?>
          </ul>
        </div>
      </div>
    </div>
  </div>
</form>

<div class="card card-soft">
  <div class="card-header bg-transparent d-flex flex-wrap align-items-center gap-2 py-2">
    <span class="small text-muted"><i class="bi bi-layout-three-columns me-1"></i><?= count($selCols) ?> of <?= count($allCols) ?> columns shown<?= $f['form_id'] === '' ? ' &middot; choose a form in the filter to add its custom fields as columns' : '' ?></span>
    <span id="bulkBar" class="d-none align-items-center gap-2"><span class="small fw-semibold" id="bulkCount"></span>
      <button type="button" class="btn btn-sm btn-danger" id="bulkDelete"><i class="bi bi-trash me-1"></i>Delete selected</button>
      <button type="button" class="btn btn-sm btn-link text-secondary px-1" id="bulkClear">Clear</button></span>
    <button type="button" class="btn btn-sm btn-outline-primary ms-auto" data-bs-toggle="modal" data-bs-target="#colModal"><i class="bi bi-layout-three-columns me-1"></i>Choose columns</button>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0 data-table<?= $view === 'combined' ? ' table-bordered sheet-table' : '' ?>">
      <thead><tr>
        <th class="no-print" style="width:34px"><input class="form-check-input" type="checkbox" id="bulkAll" title="Select all on this page"></th>
        <?php if ($view === 'parents'): ?><th style="width:36px"></th><?php endif; ?>
        <?php foreach ($selCols as $k): $c = $allCols[$k]; ?>
          <?= $c['sort'] ? th($c['label'], $c['sort'], $sort, $dir) : '<th class="text-nowrap">' . e($c['label']) . '</th>' ?>
        <?php endforeach; ?>
        <?php if ($view !== 'combined'): ?><th class="text-end">Actions</th><?php endif; ?>
      </tr></thead>
      <tbody>
      <?php $span = count($selCols) + 3; ?>
      <?php if (!$data): ?><tr><td colspan="<?= $span ?>" class="text-center text-muted py-5">No records match your filters.</td></tr><?php endif; ?>
      <?php foreach ($data as $o): $r = $o['_raw']; ?>
        <?php $ch = $view === 'parents' ? ($kids[$r['id']] ?? []) : []; ?>
        <?php $bk = $view === 'children' || ($view === 'combined' && $o['_cid']) ? 'child' : 'sub'; $bid = $bk === 'child' ? (int) $o['_cid'] : (int) $o['_sid']; ?>
        <tr class="<?= $view === 'combined' ? ($o['_cid'] ? 'sheet-member' : 'sheet-main') : ($view === 'parents' ? 'parent-row' : '') ?>">
          <td class="no-print"><input class="form-check-input bulk-cb" type="checkbox" data-kind="<?= $bk ?>" data-sid="<?= (int) $o['_sid'] ?>" value="<?= $bid ?>" aria-label="Select"></td>
          <?php if ($view === 'parents'): ?><td><?php if ($ch): ?><button class="btn btn-sm btn-light btn-expand" data-bs-toggle="collapse" data-bs-target="#kids<?= (int) $r['id'] ?>" aria-expanded="false"><i class="bi bi-chevron-right"></i></button><?php endif; ?></td><?php endif; ?>
          <?php foreach ($selCols as $k): ?><td><?= entries_cell($k, $o) ?></td><?php endforeach; ?>
          <?php if ($view === 'parents'): ?>
          <td class="text-end text-nowrap">
            <a class="btn btn-sm btn-light" href="<?= e(url('admin/view.php?id=' . $r['id'])) ?>" title="View"><i class="bi bi-eye"></i></a>
            <a class="btn btn-sm btn-light" href="<?= e(url('admin/edit.php?id=' . $r['id'])) ?>" title="Edit"><i class="bi bi-pencil"></i></a>
            <a class="btn btn-sm btn-light" href="<?= e(url('admin/export.php?view=combined&format=xlsx&form_id=' . $r['form_id'] . '&sid=' . $r['submission_uid'])) ?>" title="Export"><i class="bi bi-download"></i></a>
            <a class="btn btn-sm btn-light" href="<?= e(url('admin/view.php?id=' . $r['id'] . '&print=1')) ?>" target="_blank" title="Print"><i class="bi bi-printer"></i></a>
            <button class="btn btn-sm btn-light text-danger" data-delete-submission="<?= (int) $r['id'] ?>" title="Delete"><i class="bi bi-trash"></i></button>
          </td>
          <?php elseif ($view === 'children'): ?>
          <td class="text-end text-nowrap"><a class="btn btn-sm btn-light" href="<?= e(url('admin/view.php?id=' . $r['submission_id'])) ?>"><i class="bi bi-eye"></i></a> <button class="btn btn-sm btn-light text-danger" data-delete-child="<?= (int) $r['id'] ?>"><i class="bi bi-trash"></i></button></td>
          <?php endif; ?>
        </tr>
        <?php if ($ch): ?>
        <tr class="child-wrap"><td colspan="<?= $span ?>" class="p-0 border-0">
          <div class="collapse" id="kids<?= (int) $r['id'] ?>">
            <div class="child-panel">
              <div class="small text-muted mb-2"><i class="bi bi-person-fill me-1"></i><b><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></b> &middot; <?= e($r['email']) ?> &middot; <?= e($r['phone']) ?> &middot; <?= count($ch) ?> member<?= count($ch) === 1 ? '' : 's' ?></div>
              <table class="table table-sm mb-0 child-table">
                <thead><tr><th>#</th><th>Child ID</th><th>Ticket</th><th>First Name</th><th>Last Name</th><th>Relationship</th><th>Attendance</th></tr></thead>
                <tbody>
                <?php foreach ($ch as $c): ?>
                  <tr><td><?= (int) $c['group_index'] ?></td><td>#<?= (int) $c['id'] ?></td><td><?= $c['ticket_number'] !== '' ? '<span class="badge ticket-badge">' . e($c['ticket_number']) . '</span>' : '<span class="text-muted">&mdash;</span>' ?></td><td><?= e($c['first_name']) ?></td><td><?= e($c['last_name']) ?></td><td><?= e($c['relationship']) ?></td><td><?= $c['attended_at'] ? '<span class="badge text-bg-success"><i class="bi bi-check2"></i> Attended</span> <span class="small text-muted">' . e(fmt_date($c['attended_at'])) . ($c['attended_by'] !== '' ? ' &middot; ' . e($c['attended_by']) : '') . '</span>' : '<span class="badge text-bg-light border text-muted">Not attended</span>' ?></td></tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </td></tr>
        <?php endif; ?>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
  <div class="card-footer bg-transparent d-flex flex-wrap align-items-center gap-2">
    <span class="small text-muted">Page <?= $page ?> of <?= $pages ?></span>
    <nav class="ms-auto"><ul class="pagination pagination-sm mb-0">
      <li class="page-item<?= $page <= 1 ? ' disabled' : '' ?>"><a class="page-link" href="?<?= e(entries_qs(['page' => $page - 1])) ?>">&laquo;</a></li>
      <?php for ($p = max(1, $page - 3); $p <= min($pages, $page + 3); $p++): ?>
        <li class="page-item<?= $p === $page ? ' active' : '' ?>"><a class="page-link" href="?<?= e(entries_qs(['page' => $p])) ?>"><?= $p ?></a></li>
      <?php endfor; ?>
      <li class="page-item<?= $page >= $pages ? ' disabled' : '' ?>"><a class="page-link" href="?<?= e(entries_qs(['page' => $page + 1])) ?>">&raquo;</a></li>
    </ul></nav>
  </div>
  <?php endif; ?>
</div>
<div class="modal fade" id="colModal" tabindex="-1"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Choose columns</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <p class="small text-muted">Ticked columns are shown in the table <b>and</b> used for Excel / CSV / PDF / print downloads. Drag to change the order.</p>
    <div class="d-flex gap-2 mb-2"><button type="button" class="btn btn-sm btn-light" id="colAll">Select all</button><button type="button" class="btn btn-sm btn-light" id="colNone">Select none</button><button type="button" class="btn btn-sm btn-light" id="colReset">Default</button></div>
    <ul class="list-group" id="colList">
      <?php $order = array_merge($selCols, array_values(array_diff(array_keys($allCols), $selCols))); ?>
      <?php foreach ($order as $k): $c = $allCols[$k]; ?>
        <li class="list-group-item d-flex align-items-center gap-2 py-2" data-key="<?= e($k) ?>" data-default="<?= $c['default'] ? '1' : '0' ?>"><i class="bi bi-grip-vertical text-muted col-handle" style="cursor:grab"></i>
          <input class="form-check-input m-0" type="checkbox" id="col_<?= e(md5($k)) ?>"<?= in_array($k, $selCols, true) ? ' checked' : '' ?>><label class="form-check-label flex-fill small" for="col_<?= e(md5($k)) ?>"><?= e($c['label']) ?><?= strpos($k, ':') !== false ? ' <span class="badge text-bg-light border">form field</span>' : '' ?></label></li>
      <?php endforeach; ?>
    </ul>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-primary" id="colApply">Apply</button></div>
</div></div></div>
<?php
$colsJs = json_encode(['view' => $view, 'form' => $f['form_id'], 'hasParam' => get('cols') !== '']);
$extraFoot = '<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script><script>
(function(){
  var C = ' . $colsJs . ', store = "fb_cols_" + C.view + "_" + (C.form || "all");
  function getStore(){ try { return localStorage.getItem(store); } catch(e) { return null; } }
  function setStore(v){ try { if (v) localStorage.setItem(store, v); else localStorage.removeItem(store); } catch(e) {} }
  if (!C.hasParam && getStore()) { var u = new URL(location.href); u.searchParams.set("cols", getStore()); location.replace(u.toString()); return; }
  if (window.Sortable) new Sortable(document.getElementById("colList"), {handle: ".col-handle", animation: 150});
  $("#colAll").on("click", function(){ $("#colList input").prop("checked", true); });
  $("#colNone").on("click", function(){ $("#colList input").prop("checked", false); });
  $("#colReset").on("click", function(){ setStore(""); var u = new URL(location.href); u.searchParams.delete("cols"); location.href = u.toString(); });
  $("#colApply").on("click", function(){
    var keys = $("#colList li").filter(function(){ return $(this).find("input").prop("checked"); }).map(function(){ return $(this).data("key"); }).get();
    if (!keys.length) { Swal.fire("Choose at least one column", "", "info"); return; }
    setStore(keys.join(",")); var u = new URL(location.href); u.searchParams.set("cols", keys.join(",")); u.searchParams.delete("page"); location.href = u.toString();
  });
})();
</script><script>$(document).on("show.bs.collapse hide.bs.collapse", ".child-wrap .collapse", function(e){ $("[data-bs-target=\'#"+this.id+"\'] i").toggleClass("bi-chevron-right", e.type==="hide").toggleClass("bi-chevron-down", e.type==="show"); });</script>';
$extraFoot .= <<<'JS'
<script>
(function () {
  var $cbs = $('.bulk-cb');
  function sel() { return $cbs.filter(':checked'); }
  function refresh() {
    var n = sel().length;
    $('#bulkBar').toggleClass('d-none', !n).toggleClass('d-flex', !!n);
    $('#bulkCount').text(n + ' selected');
    $('#bulkAll').prop('checked', n > 0 && n === $cbs.length).prop('indeterminate', n > 0 && n < $cbs.length);
  }
  $('#bulkAll').on('change', function () { $cbs.prop('checked', this.checked); refresh(); });
  $cbs.on('change', refresh);
  $('#bulkClear').on('click', function () { $cbs.prop('checked', false); refresh(); });
  $('#bulkDelete').on('click', function () {
    var subs = [], kids = [];
    sel().each(function () { (this.dataset.kind === 'child' ? kids : subs).push(this.value); });
    var parts = [];
    if (subs.length) { parts.push('<b>' + subs.length + ' registration' + (subs.length === 1 ? '' : 's') + '</b> (with all their members)'); }
    if (kids.length) { parts.push('<b>' + kids.length + ' member record' + (kids.length === 1 ? '' : 's') + '</b>'); }
    Swal.fire({ icon: 'warning', title: 'Delete selected?', html: 'This permanently deletes ' + parts.join(' and ') + '.<br>Their tickets become available again. This cannot be undone.',
      showCancelButton: true, confirmButtonText: 'Delete', confirmButtonColor: '#dc3545' }).then(function (r) {
      if (!r.isConfirmed) { return; }
      FB.post({ action: 'bulk_delete', ids: subs, child_ids: kids }).done(function (res) {
        if (res.ok) { FB.toast('success', res.message); setTimeout(function () { location.reload(); }, 700); } else { Swal.fire('Error', res.message, 'error'); }
      });
    });
  });
})();
</script>
JS;
require __DIR__ . '/_footer.php';
