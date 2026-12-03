<?php
/**
 * Export filtered entries: xlsx | csv | pdf | print
 * Uses the same filters as entries.php, without pagination.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/entries.php';
require APP_ROOT . '/includes/xlsx.php';
require_admin();

$view = entries_view(get('view', 'parents'));
$format = get('format', 'csv');
$f = entries_filters();
list($rows, $total) = entries_query($view, $f, get('sort', 'id'), get('dir', 'desc'), 1, 0);
list($head, $data) = entries_table_data($view, $rows, (int) $f['form_id'], get('cols'));

$names = ['parents' => 'parent-entries', 'children' => 'child-entries', 'combined' => 'combined-data'];
$fname = $names[$view];
if ($f['form_id'] !== '' && ($form = get_form((int) $f['form_id']))) {
    $fname = $form['slug'] . '-' . $fname;
}
$fname .= '-' . date('Y-m-d-His');

/** Neutralise spreadsheet formula injection. */
function safe_cell($v)
{
    if (is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) && !preg_match('/^-?\d+(\.\d+)?$/', $v)) {
        return "'" . $v;
    }
    return $v;
}
log_submission(null, 'export', strtoupper($format) . ' export of ' . $view . ' (' . count($data) . ' rows)');

if ($format === 'xlsx' && class_exists('ZipArchive')) {
    $file = xlsx_build($head, $data, ucfirst($view));
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $fname . '.xlsx"');
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: no-store');
    readfile($file);
    @unlink($file);
    exit;
}

if ($format === 'csv' || $format === 'xlsx') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fname . '.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $head);
    foreach ($data as $r) {
        $r = array_map('safe_cell', $r);
        // ticket numbers keep their leading zeros in Excel
        fputcsv($out, array_map(function ($v) {
            return is_string($v) && preg_match('/^0\d+$/', $v) ? '="' . $v . '"' : $v;
        }, $r));
    }
    fclose($out);
    exit;
}

// pdf + print share one HTML page
$title = ['parents' => 'Parent Entries', 'children' => 'Child Entries', 'combined' => 'Combined Data'][$view];
if (!empty($form)) {
    $title = $form['title'] . ' - ' . $title;
}
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title><?= e($title) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
body{font-family:Arial,Helvetica,sans-serif;font-size:11px;color:#222;margin:20px}
h1{font-size:18px;margin:0 0 4px} .meta{color:#666;margin-bottom:12px}
table{border-collapse:collapse;width:100%} th,td{border:1px solid #ccc;padding:5px 6px;text-align:left;vertical-align:top}
th{background:#0d9488;color:#fff;font-weight:600} tr:nth-child(even) td{background:#f6f8f8}
.bar{margin-bottom:14px} .bar button{background:#0d9488;color:#fff;border:0;padding:8px 14px;border-radius:6px;cursor:pointer;margin-right:6px}
@media print{.bar{display:none} body{margin:0} @page{size:landscape;margin:10mm}}
</style></head>
<body>
<div class="bar"><button onclick="window.print()">Print</button><?php if ($format === 'pdf'): ?><button id="pdfBtn">Download PDF</button><?php endif; ?></div>
<h1><?= e($title) ?></h1>
<div class="meta"><?= e(setting('site_name')) ?> &middot; <?= count($data) ?> records &middot; Generated <?= e(date('d M Y H:i')) ?></div>
<table id="exportTable"><thead><tr><?php foreach ($head as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead>
<tbody><?php foreach ($data as $r): ?><tr><?php foreach ($r as $v): ?><td><?= e($v) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
<?php if (!$data): ?><tr><td colspan="<?= count($head) ?>">No records.</td></tr><?php endif; ?></tbody></table>
<?php if ($format === 'pdf'): ?>
<script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jspdf-autotable@3.8.2/dist/jspdf.plugin.autotable.min.js"></script>
<script>
function makePdf(){
  var doc = new window.jspdf.jsPDF({orientation:'landscape', unit:'pt', format:'a4'});
  doc.setFontSize(14); doc.text(<?= json_encode($title) ?>, 30, 30);
  doc.setFontSize(8); doc.text(<?= json_encode(count($data) . ' records - generated ' . date('d M Y H:i')) ?>, 30, 44);
  doc.autoTable({html:'#exportTable', startY:54, styles:{fontSize:7, cellPadding:3}, headStyles:{fillColor:[13,148,136]}, margin:{left:20,right:20}});
  doc.save(<?= json_encode($fname . '.pdf') ?>);
}
document.getElementById('pdfBtn').addEventListener('click', makePdf);
window.addEventListener('load', function(){ if (window.jspdf) makePdf(); });
</script>
<?php else: ?>
<script>window.addEventListener('load', function(){ setTimeout(function(){ window.print(); }, 300); });</script>
<?php endif; ?>
</body></html>
