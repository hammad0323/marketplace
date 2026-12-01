<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require_admin();

$stats = [
    'forms'      => (int) db_val('SELECT COUNT(*) FROM forms'),
    'active'     => (int) db_val("SELECT COUNT(*) FROM forms WHERE status = 'active'"),
    'subs'       => (int) db_val('SELECT COUNT(*) FROM form_submissions'),
    'children'   => (int) db_val('SELECT COUNT(*) FROM child_submissions'),
    'today'      => (int) db_val('SELECT COUNT(*) FROM form_submissions WHERE created_at >= CURDATE()'),
];
$ts = ticket_stats();
$revenue = db_all("SELECT currency, SUM(amount) total FROM form_submissions WHERE payment_status = 'paid' GROUP BY currency");
$pendingPay = (int) db_val("SELECT COUNT(*) FROM form_submissions WHERE payment_status = 'pending'");
$revText = $revenue ? implode(' + ', array_map(function ($r) { return money($r['total'], $r['currency'] ?: 'USD'); }, $revenue)) : money(0, 'USD');

// Chart series
$daily = [];
for ($i = 29; $i >= 0; $i--) {
    $daily[date('Y-m-d', strtotime("-$i day"))] = 0;
}
foreach (db_all('SELECT DATE(created_at) d, COUNT(*) c FROM form_submissions WHERE created_at >= (CURDATE() - INTERVAL 29 DAY) GROUP BY DATE(created_at)') as $r) {
    $daily[$r['d']] = (int) $r['c'];
}
$weekly = [];
for ($i = 11; $i >= 0; $i--) {
    $monday = strtotime('monday this week', strtotime("-$i week"));
    $weekly[date('Y-m-d', $monday)] = 0;
}
foreach (db_all("SELECT DATE(DATE_SUB(created_at, INTERVAL WEEKDAY(created_at) DAY)) w, COUNT(*) c FROM form_submissions WHERE created_at >= (CURDATE() - INTERVAL 12 WEEK) GROUP BY w") as $r) {
    if (isset($weekly[$r['w']])) {
        $weekly[$r['w']] = (int) $r['c'];
    }
}
$monthly = [];
for ($i = 11; $i >= 0; $i--) {
    $monthly[date('Y-m', strtotime(date('Y-m-01') . " -$i month"))] = 0;
}
foreach (db_all("SELECT DATE_FORMAT(created_at, '%Y-%m') m, COUNT(*) c FROM form_submissions WHERE created_at >= (DATE_FORMAT(CURDATE(), '%Y-%m-01') - INTERVAL 11 MONTH) GROUP BY m") as $r) {
    if (isset($monthly[$r['m']])) {
        $monthly[$r['m']] = (int) $r['c'];
    }
}
$chart = [
    'day'   => ['labels' => array_map(function ($d) { return date('d M', strtotime($d)); }, array_keys($daily)), 'data' => array_values($daily)],
    'week'  => ['labels' => array_map(function ($d) { return 'Wk ' . date('d M', strtotime($d)); }, array_keys($weekly)), 'data' => array_values($weekly)],
    'month' => ['labels' => array_map(function ($d) { return date('M Y', strtotime($d . '-01')); }, array_keys($monthly)), 'data' => array_values($monthly)],
];
$byForm = db_all('SELECT f.title, COUNT(s.id) c FROM forms f LEFT JOIN form_submissions s ON s.form_id = f.id GROUP BY f.id ORDER BY c DESC LIMIT 6');
$recent = db_all('SELECT s.*, f.title form_title FROM form_submissions s JOIN forms f ON f.id = s.form_id ORDER BY s.id DESC LIMIT 8');

require __DIR__ . '/_header.php';
?>
<div class="row g-3 mb-4">
  <?php
  $cards = [
      ['Total Forms', $stats['forms'], 'bi-ui-checks-grid', 'teal', 'forms.php'],
      ['Active Forms', $stats['active'], 'bi-broadcast', 'green', 'forms.php?status=active'],
      ['Total Submissions', $stats['subs'], 'bi-inbox', 'blue', 'submissions.php'],
      ['Parent Entries', $stats['subs'], 'bi-diagram-3', 'indigo', 'entries.php?view=parents'],
      ['Child Entries', $stats['children'], 'bi-people', 'purple', 'entries.php?view=children'],
      ['Tickets Submitted', $ts['assigned'], 'bi-ticket-perforated', 'orange', 'tickets.php?status=assigned'],
      ['Available Tickets', $ts['available'], 'bi-ticket', 'emerald', 'tickets.php?status=available'],
      ['Submissions Today', $stats['today'], 'bi-calendar-check', 'pink', 'entries.php?view=parents&date_from=' . date('Y-m-d')],
      ['Payments Received', $revText, 'bi-cash-coin', 'green', 'entries.php?view=parents&payment_status=paid'],
      ['Payments Pending', $pendingPay, 'bi-hourglass-split', 'orange', 'entries.php?view=parents&payment_status=pending'],
  ];
  foreach ($cards as $c): ?>
    <div class="col-6 col-md-4 col-xl-3">
      <a class="stat-card stat-<?= $c[3] ?>" href="<?= e(url('admin/' . $c[4])) ?>">
        <div class="stat-icon"><i class="bi <?= $c[2] ?>"></i></div>
        <div><div class="stat-value"><?= is_int($c[1]) ? number_format($c[1]) : e($c[1]) ?></div><div class="stat-label"><?= e($c[0]) ?></div></div>
      </a>
    </div>
  <?php endforeach; ?>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-8">
    <div class="card card-soft h-100">
      <div class="card-header bg-transparent d-flex align-items-center">
        <h2 class="h6 mb-0 fw-semibold">Submission statistics</h2>
        <div class="btn-group btn-group-sm ms-auto" role="group" id="chartRange">
          <button class="btn btn-outline-primary active" data-range="day">Daily</button>
          <button class="btn btn-outline-primary" data-range="week">Weekly</button>
          <button class="btn btn-outline-primary" data-range="month">Monthly</button>
        </div>
      </div>
      <div class="card-body"><div style="height:300px"><canvas id="subsChart"></canvas></div></div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card card-soft h-100">
      <div class="card-header bg-transparent"><h2 class="h6 mb-0 fw-semibold">Submissions by form</h2></div>
      <div class="card-body"><div style="height:220px"><canvas id="formChart"></canvas></div>
        <div class="mt-3 small">
          <div class="d-flex justify-content-between mb-1"><span>Ticket pool</span><b><?= number_format($ts['total']) ?></b></div>
          <div class="progress" style="height:8px">
            <div class="progress-bar bg-warning" style="width:<?= $ts['total'] ? round($ts['assigned'] / $ts['total'] * 100, 1) : 0 ?>%"></div>
            <div class="progress-bar bg-secondary" style="width:<?= $ts['total'] ? round($ts['unavailable'] / $ts['total'] * 100, 1) : 0 ?>%"></div>
          </div>
          <div class="d-flex gap-3 mt-2 text-muted"><span><i class="bi bi-circle-fill text-warning"></i> Assigned <?= $ts['assigned'] ?></span><span><i class="bi bi-circle-fill text-secondary"></i> Unavailable <?= $ts['unavailable'] ?></span></div>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="card card-soft">
  <div class="card-header bg-transparent d-flex align-items-center">
    <h2 class="h6 mb-0 fw-semibold">Recent submissions</h2>
    <a class="ms-auto small" href="<?= e(url('admin/entries.php?view=parents')) ?>">View all</a>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0 data-table">
      <thead><tr><th>ID</th><th>Form</th><th>Name</th><th>Email</th><th>Phone</th><th class="text-center">Tickets</th><th>Date</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php if (!$recent): ?><tr><td colspan="9" class="text-center text-muted py-4">No submissions yet. Share your form link to start collecting entries.</td></tr><?php endif; ?>
      <?php foreach ($recent as $r): ?>
        <tr>
          <td><a href="<?= e(url('admin/view.php?id=' . $r['id'])) ?>" class="fw-semibold"><?= e($r['submission_uid']) ?></a></td>
          <td><?= e($r['form_title']) ?></td>
          <td><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></td>
          <td><?= e($r['email']) ?></td>
          <td><?= e($r['phone']) ?></td>
          <td class="text-center"><?= (int) $r['ticket_count'] ?></td>
          <td class="text-nowrap"><?= e(fmt_date($r['created_at'])) ?></td>
          <td><span class="badge status-<?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span></td>
          <td class="text-end"><a class="btn btn-sm btn-light" href="<?= e(url('admin/view.php?id=' . $r['id'])) ?>"><i class="bi bi-eye"></i></a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php
$extraFoot = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.js"></script><script>
(function(){
  var series = ' . json_encode($chart) . ';
  var byForm = ' . json_encode(['labels' => array_column($byForm, 'title'), 'data' => array_map('intval', array_column($byForm, 'c'))]) . ';
  var ctx = document.getElementById("subsChart");
  var chart = new Chart(ctx, {type:"line", data:{labels:series.day.labels, datasets:[{label:"Submissions", data:series.day.data, borderColor:"#0d9488", backgroundColor:"rgba(13,148,136,.12)", fill:true, tension:.35, pointRadius:3}]},
    options:{maintainAspectRatio:false, plugins:{legend:{display:false}}, scales:{y:{beginAtZero:true, ticks:{precision:0}}, x:{grid:{display:false}}}}});
  document.querySelectorAll("#chartRange button").forEach(function(b){ b.addEventListener("click", function(){
    document.querySelectorAll("#chartRange button").forEach(function(x){x.classList.remove("active");}); b.classList.add("active");
    var s = series[b.dataset.range]; chart.data.labels = s.labels; chart.data.datasets[0].data = s.data;
    chart.update(); }); });
  new Chart(document.getElementById("formChart"), {type:"doughnut", data:{labels:byForm.labels, datasets:[{data:byForm.data, backgroundColor:["#0d9488","#14b8a6","#5eead4","#0f766e","#99f6e4","#134e4a"], borderWidth:0}]},
    options:{maintainAspectRatio:false, cutout:"68%", plugins:{legend:{position:"bottom", labels:{boxWidth:10, font:{size:11}}}}}});
})();
</script>';
require __DIR__ . '/_footer.php';
