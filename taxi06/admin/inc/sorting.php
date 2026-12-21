<?php
/** Generic list actions: move up/down, toggle active, delete. Table names are fixed by the caller. */
function list_actions(string $table, string $back): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['action'])) return;
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $a = $_POST['action'];
    if ($a === 'toggle') {
        db()->prepare("UPDATE $table SET is_active = 1 - is_active WHERE id = ?")->execute([$id]);
        flash('Visibility updated.');
    } elseif ($a === 'delete') {
        db()->prepare("DELETE FROM $table WHERE id = ?")->execute([$id]);
        flash('Deleted.');
    } elseif ($a === 'up' || $a === 'down') {
        $rows = db()->query("SELECT id FROM $table ORDER BY sort_order, id")->fetchAll(PDO::FETCH_COLUMN);
        $i = array_search($id, array_map('intval', $rows));
        $j = $a === 'up' ? $i - 1 : $i + 1;
        if ($i !== false && isset($rows[$j])) { $t = $rows[$i]; $rows[$i] = $rows[$j]; $rows[$j] = $t; }
        $st = db()->prepare("UPDATE $table SET sort_order = ? WHERE id = ?");
        foreach ($rows as $k => $rid) $st->execute([$k + 1, $rid]);
    }
    if ($table === 'slides') write_sitemap();
    redirect($back);
}
function row_buttons(array $r, string $editUrl, bool $canDelete = true): string {
    $id = (int)$r['id']; $t = csrf_field();
    $o  = '<div class="d-flex gap-1 justify-content-end flex-wrap">';
    $o .= '<form method="post">' . $t . '<input type="hidden" name="id" value="' . $id . '"><button name="action" value="up" class="btn btn-sm btn-light" title="Move up"><i class="bi bi-arrow-up"></i></button></form>';
    $o .= '<form method="post">' . $t . '<input type="hidden" name="id" value="' . $id . '"><button name="action" value="down" class="btn btn-sm btn-light" title="Move down"><i class="bi bi-arrow-down"></i></button></form>';
    $o .= '<form method="post">' . $t . '<input type="hidden" name="id" value="' . $id . '"><button name="action" value="toggle" class="btn btn-sm ' . ($r['is_active'] ? 'btn-outline-success' : 'btn-outline-secondary') . '" title="Show / hide"><i class="bi ' . ($r['is_active'] ? 'bi-eye' : 'bi-eye-slash') . '"></i></button></form>';
    $o .= '<a href="' . e($editUrl) . '" class="btn btn-sm btn-dark"><i class="bi bi-pencil"></i> Edit</a>';
    if ($canDelete) $o .= '<form method="post">' . $t . '<input type="hidden" name="id" value="' . $id . '"><button name="action" value="delete" class="btn btn-sm btn-outline-danger" data-confirm="Delete this item?"><i class="bi bi-trash"></i></button></form>';
    return $o . '</div>';
}
