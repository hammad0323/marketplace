<?php
/**
 * GET design_templates.php[?category=&orientation=&q=&include=documents]
 *   -> {categories:[{key,label,count}], templates:[...]}
 * The template gallery: built-in templates plus the mosque's own saved ones.
 * Documents are included for the mosque's own templates (they have no
 * pre-rendered thumbnail) or for everything with include=documents.
 */
require __DIR__ . '/lib/bootstrap.php';
ds_require_method('GET');
$venueId = ds_auth()['venue_id'];

$where = ["status = 'active'", 'deleted_at IS NULL'];
$types = '';
$params = [];
if ($venueId !== null) {
    $where[] = '(venue_id IS NULL OR venue_id = ?)';
    $types .= 'i';
    $params[] = $venueId;
} else {
    $where[] = 'venue_id IS NULL';
}
$orientation = $_GET['orientation'] ?? '';
if (in_array($orientation, ['landscape', 'portrait'], true)) {
    $where[] = 'orientation = ?';
    $types .= 's';
    $params[] = $orientation;
}
$q = ds_str($_GET['q'] ?? null, 80);
if ($q !== null) {
    $where[] = '(name LIKE ? OR tags LIKE ? OR description LIKE ?)';
    $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
    $types .= 'sss';
    array_push($params, $like, $like, $like);
}
$rows = db_all(
    'SELECT * FROM th_display_design_templates WHERE ' . implode(' AND ', $where) . ' ORDER BY venue_id IS NULL, sort_order, name',
    $types,
    $params
);
$all = ($_GET['include'] ?? '') === 'documents';
$category = $_GET['category'] ?? '';
$list = [];
$counts = [];
foreach ($rows as $r) {
    $t = ds_template_json($r, $all || $r['venue_id'] !== null || !$r['thumbnail']);
    $counts[$t['category']] = ($counts[$t['category']] ?? 0) + 1;
    if ($category === '' || $category === $t['category']) {
        $list[] = $t;
    }
}
$cats = [];
foreach (DS_TEMPLATE_CATEGORIES as $key => $label) {
    if (!empty($counts[$key])) {
        $cats[] = ['key' => $key, 'label' => $label, 'count' => $counts[$key]];
    }
}
ds_success(['categories' => $cats, 'templates' => $list]);
