<?php
/**
 * Bulk product ordering: drag & drop products of a category into the order
 * customers should see them (website "Recommended" sort), then save once.
 */
require __DIR__ . '/includes/init.php';
admin_require('products');

if (is_post()) {
    csrf_check();
    $act = input('act');
    $ids = array_values(array_unique(array_filter(array_map('intval', input_arr('order')))));
    if ($act === 'save' && $ids) {
        db_tx(function () use ($ids) {
            foreach ($ids as $i => $pid) db_exec('UPDATE products SET sort_order = ? WHERE id = ?', [$i + 1, $pid]);
        });
        json_out(['ok' => true, 'message' => 'Order saved for ' . count($ids) . ' products.']);
    }
    if ($act === 'reset' && $ids) {
        db_exec('UPDATE products SET sort_order = 0 WHERE id IN (' . in_placeholders($ids) . ')', $ids);
        json_out(['ok' => true, 'message' => 'Order cleared. These products now use automatic sorting.']);
    }
    json_error('Nothing to save.');
}

$cat = input_int('cat');
$status = input('status') === 'all' ? 'all' : 'active';
$where = ['p.deleted_at IS NULL'];
$params = [];
if ($status === 'active') $where[] = "p.status = 'active'";
elseif ($status === 'all') $where[] = "p.status <> 'archived'";
if ($cat) {
    $catIds = category_descendant_ids($cat, false);
    $where[] = 'p.id IN (SELECT product_id FROM product_categories WHERE category_id IN (' . in_placeholders($catIds) . '))';
    $params = array_merge($params, $catIds);
}
$limit = 500;
$rows = db_all("SELECT p.id, p.name, p.sku, p.price, p.sale_price, p.status, p.sort_order, p.is_featured, p.sales_count,
    (SELECT thumb FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, sort_order LIMIT 1) AS thumb,
    (SELECT name FROM categories WHERE id = p.primary_category_id) AS cat_name
    FROM products p WHERE " . implode(' AND ', $where) . "
    ORDER BY (p.sort_order = 0), p.sort_order ASC, p.is_featured DESC, p.sales_count DESC, p.id DESC LIMIT $limit", $params);
$catOpts = [];
foreach (category_options() as $o) $catOpts[$o['id']] = $o['label'];

admin_header('Sort Products', 'product-sort');
?>
<div class="card mb-3"><div class="card-body">
  <form class="a-filter mb-2">
    <?= a_sel('cat', $catOpts, $cat, 'All products') ?>
    <?= a_sel('status', ['all' => 'Active + inactive'], $status === 'all' ? 'all' : '', 'Active only') ?>
    <noscript><button class="btn btn-sm btn-light">Show</button></noscript>
  </form>
  <p class="small text-muted mb-0">
    Drag <i class="bi bi-grip-vertical"></i> rows (or use the arrows) to arrange products, then click <strong>Save order</strong>.
    The website shows them in this order when the <strong>Recommended</strong> sort is selected (the default on shop, category and brand pages —
    change it in <a href="<?= aurl('settings.php') ?>">Website Settings</a>). Products shared between categories have one order number, so the last saved order wins.
  </p>
</div></div>

<?php if (!$rows): ?>
  <div class="card card-body text-muted">No products in this category.</div>
<?php else: ?>
<div class="d-flex flex-wrap gap-2 align-items-center mb-2 position-sticky bg-light py-2" style="top:56px;z-index:5">
  <button class="btn btn-brand" id="saveOrder"><i class="bi bi-save me-1"></i>Save order</button>
  <div class="btn-group btn-group-sm">
    <button class="btn btn-outline-secondary js-sort" data-by="name">A → Z</button>
    <button class="btn btn-outline-secondary js-sort" data-by="price">Price ↑</button>
    <button class="btn btn-outline-secondary js-sort" data-by="price-desc">Price ↓</button>
    <button class="btn btn-outline-secondary js-sort" data-by="sales">Best selling</button>
  </div>
  <button class="btn btn-sm btn-outline-danger" id="resetOrder" title="Remove manual order for these products">Clear order</button>
  <span class="small text-muted ms-auto"><?= count($rows) ?> products<?= count($rows) >= $limit ? ' (first ' . $limit . ' shown)' : '' ?> · <span class="js-dirty text-warning d-none">unsaved changes</span></span>
</div>
<div class="card"><table class="table align-middle mb-0" id="sortTable">
  <thead><tr><th style="width:40px"></th><th style="width:50px">#</th><th></th><th>Product</th><th>Category</th><th class="text-end">Price</th><th style="width:150px"></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $i => $p): $price = effective_price($p['price'], $p['sale_price']); ?>
  <tr draggable="true" data-id="<?= (int) $p['id'] ?>" data-name="<?= e(mb_strtolower($p['name'])) ?>" data-price="<?= e($price) ?>" data-sales="<?= (int) $p['sales_count'] ?>" class="<?= $p['status'] !== 'active' ? 'opacity-50' : '' ?>">
    <td class="drag-handle fs-5"><i class="bi bi-grip-vertical"></i></td>
    <td class="fw-bold js-pos"><?= $i + 1 ?></td>
    <td><img src="<?= e(upload_url($p['thumb'])) ?>" class="a-thumb" alt="" loading="lazy"></td>
    <td><?= e($p['name']) ?><br><small class="text-muted"><?= e($p['sku']) ?><?= $p['sort_order'] ? '' : ' · <span class="text-warning">not ordered yet</span>' ?><?= $p['status'] !== 'active' ? ' · ' . e($p['status']) : '' ?></small></td>
    <td class="small"><?= e($p['cat_name']) ?></td>
    <td class="text-end small"><?= money($price) ?></td>
    <td class="text-end text-nowrap">
      <button class="btn btn-sm btn-light js-top" title="Move to top"><i class="bi bi-chevron-double-up"></i></button>
      <button class="btn btn-sm btn-light js-up" title="Up"><i class="bi bi-chevron-up"></i></button>
      <button class="btn btn-sm btn-light js-down" title="Down"><i class="bi bi-chevron-down"></i></button>
      <button class="btn btn-sm btn-light js-bottom" title="Move to bottom"><i class="bi bi-chevron-double-down"></i></button>
    </td>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif;
admin_footer(); ?>
<script>
$(function () {
  var $tb = $('#sortTable tbody'), dragged = null;
  $('select[name=cat], select[name=status]').attr('onchange', null).on('change', function () { if (!dirty() || confirm('Discard unsaved changes?')) this.form.submit(); });
  function dirty(v) { if (v === undefined) return !$('.js-dirty').hasClass('d-none'); $('.js-dirty').toggleClass('d-none', !v); }
  function renumber() { $tb.children('tr').each(function (i) { $(this).find('.js-pos').text(i + 1); }); dirty(true); }
  $tb.on('dragstart', 'tr', function (e) { dragged = this; $(this).addClass('sortable-ghost'); e.originalEvent.dataTransfer.effectAllowed = 'move'; });
  $tb.on('dragend', 'tr', function () { $(this).removeClass('sortable-ghost'); dragged = null; renumber(); });
  $tb.on('dragover', 'tr', function (e) {
    if (!dragged || dragged === this) return; e.preventDefault();
    var r = this.getBoundingClientRect();
    if (e.originalEvent.clientY - r.top > r.height / 2) $(this).after(dragged); else $(this).before(dragged);
  });
  $tb.on('click', '.js-up', function () { var r = $(this).closest('tr'); r.prev().before(r); renumber(); });
  $tb.on('click', '.js-down', function () { var r = $(this).closest('tr'); r.next().after(r); renumber(); });
  $tb.on('click', '.js-top', function () { $tb.prepend($(this).closest('tr')); renumber(); });
  $tb.on('click', '.js-bottom', function () { $tb.append($(this).closest('tr')); renumber(); });
  $('.js-sort').on('click', function () {
    var by = $(this).data('by'), rows = $tb.children('tr').get();
    rows.sort(function (a, b) {
      var A = $(a).data(), B = $(b).data();
      if (by === 'name') return String(A.name).localeCompare(String(B.name));
      if (by === 'price') return A.price - B.price;
      if (by === 'price-desc') return B.price - A.price;
      return B.sales - A.sales;
    });
    $tb.append(rows); renumber();
  });
  function ids() { return $tb.children('tr').map(function () { return $(this).data('id'); }).get(); }
  $('#saveOrder').on('click', function () {
    var $b = $(this).prop('disabled', true);
    FSA.post('product-sort.php', { act: 'save', order: ids() }).done(function (d) { FSA.toast(d.message); dirty(false); }).always(function () { $b.prop('disabled', false); });
  });
  $('#resetOrder').on('click', function () {
    if (!confirm('Clear the manual order for all products in this list?')) return;
    FSA.post('product-sort.php', { act: 'reset', order: ids() }).done(function (d) { FSA.toast(d.message); setTimeout(function () { location.reload(); }, 600); });
  });
  window.addEventListener('beforeunload', function (e) { if (dirty()) { e.preventDefault(); e.returnValue = ''; } });
});
</script>
