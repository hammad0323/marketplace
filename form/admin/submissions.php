<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$pageTitle = 'Form Submissions';
$activeNav = 'submissions';
require_admin();
$forms = db_all("SELECT f.id, f.title, f.slug, f.status,
    (SELECT COUNT(*) FROM form_submissions s WHERE s.form_id = f.id) subs,
    (SELECT COUNT(*) FROM child_submissions c WHERE c.form_id = f.id) kids,
    (SELECT COUNT(*) FROM form_submissions s WHERE s.form_id = f.id AND s.created_at >= CURDATE()) today,
    (SELECT COUNT(*) FROM form_submissions s WHERE s.form_id = f.id AND s.created_at >= (CURDATE() - INTERVAL 7 DAY)) week,
    (SELECT MAX(created_at) FROM form_submissions s WHERE s.form_id = f.id) last_sub
    FROM forms f ORDER BY subs DESC, f.id");
require __DIR__ . '/_header.php';
?>
<p class="text-muted">Choose a form to see its submissions. Each form can be viewed hierarchically (parent with children), as child records, or as one combined spreadsheet.</p>
<div class="card card-soft">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0 data-table">
      <thead><tr><th>Form</th><th class="text-center">Entries</th><th class="text-center">Members</th><th class="text-center">Today</th><th class="text-center">Last 7 days</th><th>Last entry</th><th class="text-end">View</th></tr></thead>
      <tbody>
      <?php foreach ($forms as $f): ?>
        <tr>
          <td><div class="fw-semibold"><?= e($f['title']) ?></div><span class="badge <?= $f['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= e(ucfirst($f['status'])) ?></span></td>
          <td class="text-center fw-bold"><?= (int) $f['subs'] ?></td>
          <td class="text-center"><?= (int) $f['kids'] ?></td>
          <td class="text-center"><?= (int) $f['today'] ?></td>
          <td class="text-center"><?= (int) $f['week'] ?></td>
          <td class="small text-nowrap"><?= $f['last_sub'] ? e(fmt_date($f['last_sub'])) : '<span class="text-muted">&mdash;</span>' ?></td>
          <td class="text-end text-nowrap">
            <a class="btn btn-sm btn-primary" href="<?= e(url('admin/entries.php?view=parents&form_id=' . $f['id'])) ?>"><i class="bi bi-diagram-3 me-1"></i>Parents</a>
            <a class="btn btn-sm btn-light" href="<?= e(url('admin/entries.php?view=children&form_id=' . $f['id'])) ?>"><i class="bi bi-people me-1"></i>Children</a>
            <a class="btn btn-sm btn-light" href="<?= e(url('admin/entries.php?view=combined&form_id=' . $f['id'])) ?>"><i class="bi bi-table me-1"></i>Combined</a>
            <a class="btn btn-sm btn-success" href="<?= e(url('admin/export.php?view=combined&format=xlsx&form_id=' . $f['id'])) ?>" title="Export all"><i class="bi bi-file-earmark-excel"></i></a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require __DIR__ . '/_footer.php';
