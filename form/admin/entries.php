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
  <li class="nav-item"><a class="nav-link<?= $view === 'parents' ? ' active' : '' ?>" href="?<?= e(entries_qs(['view' => 'parents', 'page' => null, 'sort' => null, 'dir' => null])) ?>"><i class="bi bi-diagram-3 me-1"></i>Parent-Child (hierarchical)</a></li>
  <li class="nav-item"><a class="nav-link<?= $view === 'children' ? ' active' : '' ?>" href="?<?= e(entries_qs(['view' => 'children', 'page' => null, 'sort' => null, 'dir' => null])) ?>"><i class="bi bi-people me-1"></i>Child entries</a></li>
  <li class="nav-item"><a class="nav-link<?= $view === 'combined' ? ' active' : '' ?>" href="?<?= e(entries_qs(['view' => 'combined', 'page' => null, 'sort' => null, 'dir' => null])) ?>"><i class="bi bi-table me-1"></i>Combined spreadsheet</a></li>
</ul>

<form method="get" class="card card-soft mb-3 filter-card">
  <input type="hidden" name="view" value="<?= e($view) ?>">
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
  <div class="table-responsive">
  <?php if ($view === 'parents'): ?>
    <table class="table table-hover align-middle mb-0 data-table">
      <thead><tr><th style="width:36px"></th><?= th('ID', 'id', $sort, $dir) . th('Form', 'form', $sort, $dir) . th('First Name', 'first_name', $sort, $dir) . th('Last Name', 'last_name', $sort, $dir) . th('Email', 'email', $sort, $dir) . th('Phone', 'phone', $sort, $dir) . th('Reference', 'reference', $sort, $dir) . th('Age', 'age', $sort, $dir) . th('Ticket', 'ticket', $sort, $dir) . th('Tickets', 'tickets', $sort, $dir) . th('Date', 'date', $sort, $dir) . th('Status', 'status', $sort, $dir) . th('Payment', 'payment', $sort, $dir) ?><th class="text-end">Actions</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="15" class="text-center text-muted py-5">No records match your filters.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r): $ch = $kids[$r['id']] ?? []; ?>
        <tr class="parent-row">
          <td><?php if ($ch): ?><button class="btn btn-sm btn-light btn-expand" data-bs-toggle="collapse" data-bs-target="#kids<?= (int) $r['id'] ?>" aria-expanded="false"><i class="bi bi-chevron-right"></i></button><?php endif; ?></td>
          <td class="text-nowrap"><a class="fw-semibold" href="<?= e(url('admin/view.php?id=' . $r['id'])) ?>"><?= e($r['submission_uid']) ?></a></td>
          <td class="small"><?= e($r['form_title']) ?></td>
          <td><?= e($r['first_name']) ?></td><td><?= e($r['last_name']) ?></td>
          <td class="small"><?= e($r['email']) ?></td><td class="text-nowrap small"><?= e($r['phone']) ?></td>
          <td class="small"><?= e($r['reference']) ?></td><td><?= e($r['age']) ?></td>
          <td><?= $r['ticket_number'] !== '' ? '<span class="badge ticket-badge">' . e($r['ticket_number']) . '</span>' : '' ?></td>
          <td class="text-center"><span class="badge rounded-pill text-bg-light border"><?= (int) $r['ticket_count'] ?></span></td>
          <td class="text-nowrap small"><?= e(fmt_date($r['created_at'])) ?></td>
          <td><span class="badge status-<?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span></td>
          <td class="text-nowrap"><?php if ($r['payment_status'] !== 'none'): ?><span class="badge pay-<?= e($r['payment_status']) ?>"><?= e(ucfirst($r['payment_status'])) ?></span><div class="small text-muted"><?= e(money($r['amount'], $r['currency'] ?: 'USD')) ?></div><?php else: ?><span class="text-muted small">&mdash;</span><?php endif; ?></td>
          <td class="text-end text-nowrap">
            <a class="btn btn-sm btn-light" href="<?= e(url('admin/view.php?id=' . $r['id'])) ?>" title="View"><i class="bi bi-eye"></i></a>
            <a class="btn btn-sm btn-light" href="<?= e(url('admin/edit.php?id=' . $r['id'])) ?>" title="Edit"><i class="bi bi-pencil"></i></a>
            <a class="btn btn-sm btn-light" href="<?= e(url('admin/export.php?view=combined&format=xlsx&form_id=' . $r['form_id'] . '&sid=' . $r['submission_uid'])) ?>" title="Export"><i class="bi bi-download"></i></a>
            <a class="btn btn-sm btn-light" href="<?= e(url('admin/view.php?id=' . $r['id'] . '&print=1')) ?>" target="_blank" title="Print"><i class="bi bi-printer"></i></a>
            <button class="btn btn-sm btn-light text-danger" data-delete-submission="<?= (int) $r['id'] ?>" title="Delete"><i class="bi bi-trash"></i></button>
          </td>
        </tr>
        <?php if ($ch): ?>
        <tr class="child-wrap"><td colspan="15" class="p-0 border-0">
          <div class="collapse" id="kids<?= (int) $r['id'] ?>">
            <div class="child-panel">
              <div class="small text-muted mb-2"><i class="bi bi-person-fill me-1"></i><b><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></b> &middot; <?= e($r['email']) ?> &middot; <?= e($r['phone']) ?> &middot; <?= count($ch) ?> member<?= count($ch) === 1 ? '' : 's' ?></div>
              <table class="table table-sm mb-0 child-table">
                <thead><tr><th>#</th><th>Child ID</th><th>Ticket</th><th>First Name</th><th>Last Name</th><th>Relationship</th></tr></thead>
                <tbody>
                <?php foreach ($ch as $c): ?>
                  <tr><td><?= (int) $c['group_index'] ?></td><td>#<?= (int) $c['id'] ?></td><td><?= $c['ticket_number'] !== '' ? '<span class="badge ticket-badge">' . e($c['ticket_number']) . '</span>' : '<span class="text-muted">&mdash;</span>' ?></td><td><?= e($c['first_name']) ?></td><td><?= e($c['last_name']) ?></td><td><?= e($c['relationship']) ?></td></tr>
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
  <?php elseif ($view === 'children'): ?>
    <table class="table table-hover align-middle mb-0 data-table">
      <thead><tr><?= th('Child ID', 'id', $sort, $dir) . th('Parent ID', 'parent', $sort, $dir) . th('Ticket', 'ticket', $sort, $dir) . th('First Name', 'first_name', $sort, $dir) . th('Last Name', 'last_name', $sort, $dir) . th('Relationship', 'relationship', $sort, $dir) . th('Parent Name', 'parent_name', $sort, $dir) . th('Parent Email', 'email', $sort, $dir) ?><th>Parent Phone</th><?= th('Form', 'form', $sort, $dir) . th('Date', 'date', $sort, $dir) ?><th></th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="12" class="text-center text-muted py-5">No child records match your filters.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td>#<?= (int) $r['id'] ?></td>
          <td class="text-nowrap"><a href="<?= e(url('admin/view.php?id=' . $r['submission_id'])) ?>"><?= e($r['submission_uid']) ?></a></td>
          <td><?= $r['ticket_number'] !== '' ? '<span class="badge ticket-badge">' . e($r['ticket_number']) . '</span>' : '' ?></td>
          <td><?= e($r['first_name']) ?></td><td><?= e($r['last_name']) ?></td><td><?= e($r['relationship']) ?></td>
          <td><?= e(trim($r['p_first'] . ' ' . $r['p_last'])) ?></td><td class="small"><?= e($r['p_email']) ?></td><td class="small text-nowrap"><?= e($r['p_phone']) ?></td>
          <td class="small"><?= e($r['form_title']) ?></td><td class="small text-nowrap"><?= e(fmt_date($r['created_at'])) ?></td>
          <td class="text-end text-nowrap"><a class="btn btn-sm btn-light" href="<?= e(url('admin/view.php?id=' . $r['submission_id'])) ?>"><i class="bi bi-eye"></i></a> <button class="btn btn-sm btn-light text-danger" data-delete-child="<?= (int) $r['id'] ?>"><i class="bi bi-trash"></i></button></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php else: ?>
    <table class="table table-hover table-bordered align-middle mb-0 data-table sheet-table">
      <thead><tr><?= th('Submission', 'id', $sort, $dir) ?><th>Form</th><?= th('Parent Name', 'parent_name', $sort, $dir) . th('Parent Email', 'email', $sort, $dir) . th('Parent Phone', 'phone', $sort, $dir) . th('Parent Reference', 'reference', $sort, $dir) ?><th>Parent Ticket</th><th>#</th><?= th('Child First Name', 'child_first', $sort, $dir) . th('Child Last Name', 'child_last', $sort, $dir) . th('Relationship', 'relationship', $sort, $dir) . th('Ticket Number', 'ticket', $sort, $dir) . th('Date', 'date', $sort, $dir) ?></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="13" class="text-center text-muted py-5">No records match your filters.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr<?= $r['cid'] ? '' : ' class="table-light"' ?>>
          <td class="text-nowrap"><a href="<?= e(url('admin/view.php?id=' . $r['sid'])) ?>"><?= e($r['submission_uid']) ?></a></td>
          <td class="small"><?= e($r['form_title']) ?></td>
          <td><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></td><td class="small"><?= e($r['email']) ?></td><td class="small text-nowrap"><?= e($r['phone']) ?></td><td class="small"><?= e($r['reference']) ?></td>
          <td><?= e($r['p_ticket']) ?></td>
          <td><?= $r['cid'] ? (int) $r['group_index'] : '<span class="text-muted small">parent only</span>' ?></td>
          <td><?= e($r['c_first']) ?></td><td><?= e($r['c_last']) ?></td><td><?= e($r['relationship']) ?></td>
          <td><?= !empty($r['c_ticket']) ? '<span class="badge ticket-badge">' . e($r['c_ticket']) . '</span>' : '' ?></td>
          <td class="small text-nowrap"><?= e(fmt_date($r['created_at'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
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
<?php
$extraFoot = '<script>$(document).on("show.bs.collapse hide.bs.collapse", ".child-wrap .collapse", function(e){ $("[data-bs-target=\'#"+this.id+"\'] i").toggleClass("bi-chevron-right", e.type==="hide").toggleClass("bi-chevron-down", e.type==="show"); });</script>';
require __DIR__ . '/_footer.php';
