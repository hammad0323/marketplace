<?php
/**
 * Bulk product uploader: photos or a ZIP → products, with optional background
 * clean-up (built-in studio clean-up or remove.bg) processed one image at a time.
 */
require __DIR__ . '/_inc/bootstrap.php';
require_admin('products.edit');
@set_time_limit(300);

const BULK_MAX_IMAGES = 150;
const BULK_MAX_IMAGE_BYTES = 15 * 1024 * 1024;
const BULK_MAX_ZIP_BYTES = 400 * 1024 * 1024;
const BULK_IMAGE_EXT = ['jpg', 'jpeg', 'png', 'webp'];
const BULK_VIDEO_EXT = ['mp4', 'm4v', 'webm', 'mov'];

if (input('template', '', 'get') === '1') {
    csv_download('beglet-products-template.csv',
        ['folder', 'name', 'category', 'price', 'sale_price', 'stock', 'short_description', 'description', 'status'],
        [['sunflower-clutch', 'Sunflower Handle Clutch', 'handle-clutches', '5500', '', '4', 'Sunflowers painted on a brown clutch with a carry handle.', '', 'published'],
         ['ship-gift-set', 'Voyager Ship 4-in-1 Gift Set', 'gift-sets', '8500', '7990', '6', 'Long wallet, two card wallets and a key chain in a gift box.', '', 'draft']]);
}

$removebgKey = decrypt_secret(setting('removebg_api_key', ''));

function bulk_rmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($dir);
}

/** Parse products.csv into [lowercased key => row]. */
function bulk_read_csv(string $path): array
{
    $out = [];
    if (($fh = fopen($path, 'r')) === false) {
        return $out;
    }
    $head = fgetcsv($fh);
    if (!$head) {
        return $out;
    }
    $head = array_map(fn($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $head);
    while (($row = fgetcsv($fh)) !== false) {
        $r = array_combine($head, array_pad(array_slice($row, 0, count($head)), count($head), ''));
        $key = strtolower(trim($r['folder'] ?? ($r['file'] ?? '')));
        if ($key !== '') {
            $out[preg_replace('/\.[a-z0-9]{3,4}$/', '', $key)] = array_map('trim', $r);
        }
    }
    fclose($fh);
    return $out;
}

if (is_post()) {
    require_csrf();
    $action = input('action');

    if ($action === 'save_key') {
        require_admin('settings.general');
        if (!empty($_POST['clear_key'])) {
            save_setting('removebg_api_key', '', 'integrations');
            flash('success', 'remove.bg API key removed.');
        } elseif (input('removebg_api_key') !== '') {
            if (app_key_is_default()) {
                flash('error', 'Set a unique APP_KEY in your configuration before saving API keys.');
            } else {
                save_setting('removebg_api_key', encrypt_secret(input('removebg_api_key')), 'integrations');
                flash('success', 'remove.bg API key saved (encrypted).');
            }
        }
        audit_log('removebg_key_updated', 'settings');
        redirect(admin_url('bulk-upload'));
    }

    // ---------------------------------------------------------------- upload
    $batch = bin2hex(random_bytes(8));
    $tmpDir = STORAGE_PATH . '/cache/bulk-' . $batch;
    @mkdir($tmpDir, 0750, true);
    $items = [];
    $csv = [];
    $errors = [];
    foreach (uploaded_files('files') as $f) {
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            $errors[] = $f['name'] . ': ' . upload_error_message((int) $f['error']);
            continue;
        }
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if ($ext === 'zip') {
            $zip = new ZipArchive();
            if ($zip->open($f['tmp_name']) !== true) {
                $errors[] = $f['name'] . ': not a valid ZIP file.';
                continue;
            }
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $st = $zip->statIndex($i);
                $name = str_replace('\\', '/', $st['name']);
                if (substr($name, -1) === '/' || strpos($name, '__MACOSX/') !== false || preg_match('#(^|/)\.#', $name)) {
                    continue;
                }
                $base = basename($name);
                $e = strtolower(pathinfo($base, PATHINFO_EXTENSION));
                $total += $st['size'];
                if ($total > BULK_MAX_ZIP_BYTES) {
                    $errors[] = 'The ZIP is larger than ' . (BULK_MAX_ZIP_BYTES / 1024 / 1024) . ' MB once extracted — split it into smaller ZIPs.';
                    break;
                }
                $parts = explode('/', trim(dirname($name), './'));
                $folder = $parts ? end($parts) : '';
                // Never trust names from the archive: write to our own generated file name.
                $dest = $tmpDir . '/' . count($items) . '-' . bin2hex(random_bytes(4)) . '.' . preg_replace('/[^a-z0-9]/', '', $e);
                if ($base === 'products.csv' || $e === 'csv') {
                    if ($st['size'] < 2 * 1024 * 1024 && file_put_contents($dest, $zip->getFromIndex($i)) !== false) {
                        $csv += bulk_read_csv($dest);
                    }
                    continue;
                }
                $isVideo = in_array($e, BULK_VIDEO_EXT, true);
                if (!$isVideo && !in_array($e, BULK_IMAGE_EXT, true)) {
                    continue;
                }
                if ($isVideo && $st['size'] > video_upload_limit()) {
                    $errors[] = $base . ': video larger than ' . round(video_upload_limit() / 1048576) . ' MB, skipped.';
                    continue;
                }
                if (!$isVideo && $st['size'] > BULK_MAX_IMAGE_BYTES) {
                    $errors[] = $base . ': larger than 15 MB, skipped.';
                    continue;
                }
                $stream = $zip->getStream($st['name']);
                if (!$stream || file_put_contents($dest, $stream) === false) {
                    $errors[] = $base . ': could not be extracted.';
                    continue;
                }
                $items[] = ['path' => $dest, 'name' => $base, 'folder' => $folder === '.' ? '' : $folder, 'video' => $isVideo];
            }
            $zip->close();
        } elseif ($ext === 'csv') {
            $csv += bulk_read_csv($f['tmp_name']);
        } elseif (in_array($ext, BULK_IMAGE_EXT, true) || in_array($ext, BULK_VIDEO_EXT, true)) {
            $dest = $tmpDir . '/' . count($items) . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (move_uploaded_file($f['tmp_name'], $dest)) {
                $items[] = ['path' => $dest, 'name' => $f['name'], 'folder' => '', 'video' => in_array($ext, BULK_VIDEO_EXT, true)];
            }
        } else {
            $errors[] = $f['name'] . ': unsupported file type.';
        }
    }
    if (!$items) {
        bulk_rmdir($tmpDir);
        flash('error', 'No photos or videos were found. ' . implode(' ', $errors));
        redirect(admin_url('bulk-upload'));
    }
    if (count($items) > BULK_MAX_IMAGES) {
        $errors[] = 'Only the first ' . BULK_MAX_IMAGES . ' photos were imported — upload the rest in another batch.';
        $items = array_slice($items, 0, BULK_MAX_IMAGES);
    }
    usort($items, fn($a, $b) => strnatcasecmp($a['folder'] . '/' . $a['name'], $b['folder'] . '/' . $b['name']));

    // Group photos into products.
    $grouping = input('grouping', 'folder');
    $groups = [];
    foreach ($items as $it) {
        $stem = strtolower(preg_replace('/\.[a-z0-9]{3,4}$/i', '', $it['name']));
        switch ($grouping) {
            case 'name':
                $key = preg_replace('/[-_ ]*\(?\d{1,2}\)?$/', '', $stem);
                break;
            case 'single':
                $key = $stem;
                break;
            default: // folder, falling back to the file name for loose photos
                $key = $it['folder'] !== '' ? strtolower($it['folder']) : $stem;
        }
        $groups[$key][] = $it;
    }

    $mode = in_array(input('background'), ['studio', 'removebg'], true) ? input('background') : 'none';
    if ($mode === 'removebg' && $removebgKey === '') {
        $mode = 'studio';
        $errors[] = 'No remove.bg key is saved, so the built-in studio clean-up was used.';
    }
    $target = input('target') === 'existing' ? 'existing' : 'new';
    $existing = $target === 'existing' ? db_one('SELECT * FROM products WHERE id = ?', [input_int('product_id')]) : null;
    if ($target === 'existing' && !$existing) {
        bulk_rmdir($tmpDir);
        flash('error', 'Choose the product to add photos to.');
        redirect(admin_url('bulk-upload'));
    }
    $defaultCat = input_int('category_id');
    if ($target === 'new' && !db_val('SELECT COUNT(*) FROM categories WHERE id = ?', [$defaultCat])) {
        bulk_rmdir($tmpDir);
        flash('error', 'Choose a category for the new products.');
        redirect(admin_url('bulk-upload'));
    }
    $status = input('status') === 'published' ? 'published' : 'draft';
    $price = max(0, (float) input_float('price', 0));
    $stock = max(0, input_int('stock', 0));
    $isNew = input_bool('is_new_arrival');
    $catBySlug = array_change_key_case(array_column(db_all('SELECT id, slug FROM categories'), 'id', 'slug'));
    $catByName = array_change_key_case(array_column(db_all('SELECT id, name FROM categories'), 'id', 'name'));

    $created = [];
    $jobs = 0;
    foreach ($groups as $key => $photos) {
        $row = $csv[$key] ?? [];
        try {
            $pid = db_tx(function () use ($target, $existing, $row, $key, $photos, $defaultCat, $catBySlug, $catByName, $status, $price, $stock, $isNew) {
                if ($target === 'existing') {
                    return (int) $existing['id'];
                }
                $name = ($row['name'] ?? '') !== '' ? mb_substr($row['name'], 0, 190) : (imaging_name_from_file($photos[0]['folder'] !== '' ? $photos[0]['folder'] : $photos[0]['name']) ?: 'New Product');
                $cat = $defaultCat;
                if (($row['category'] ?? '') !== '') {
                    $c = strtolower($row['category']);
                    $cat = $catBySlug[$c] ?? ($catByName[$c] ?? $defaultCat);
                }
                $p = is_numeric($row['price'] ?? '') ? (float) $row['price'] : $price;
                $sale = is_numeric($row['sale_price'] ?? '') && (float) $row['sale_price'] > 0 && (float) $row['sale_price'] < $p ? (float) $row['sale_price'] : null;
                $st = in_array($row['status'] ?? '', ['draft', 'published'], true) ? $row['status'] : $status;
                if ($p <= 0) {
                    $st = 'draft';   // never publish a product without a price
                }
                $id = db_insert('products', [
                    'category_id' => $cat, 'name' => $name, 'slug' => unique_slug('products', slugify($name)),
                    'sku' => 'BG-UP-' . strtoupper(bin2hex(random_bytes(3))),
                    'short_description' => mb_substr($row['short_description'] ?? '', 0, 500) ?: null,
                    'description' => sanitize_html($row['description'] ?? '') ?: null,
                    'regular_price' => $p, 'sale_price' => $sale, 'track_stock' => 1, 'low_stock_threshold' => 2,
                    'is_new_arrival' => $isNew, 'status' => $st, 'published_at' => $st === 'published' ? now() : null,
                ]);
                db_exec("UPDATE products SET sku = ? WHERE id = ?", ['BG-UP-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT), $id]);
                $qty = is_numeric($row['stock'] ?? '') ? max(0, (int) $row['stock']) : $stock;
                db_insert('product_inventory', ['product_id' => $id, 'variant_id' => null, 'quantity' => 0]);
                if ($qty) {
                    inventory_adjust($id, null, $qty, 'initial', null, 'Bulk upload');
                }
                return $id;
            });
        } catch (Throwable $e) {
            $errors[] = $key . ': ' . $e->getMessage();
            continue;
        }
        $sort = (int) db_val('SELECT COALESCE(MAX(sort_order), 0) FROM product_images WHERE product_id = ?', [$pid]);
        $hasMain = (int) db_val('SELECT COUNT(*) FROM product_images WHERE product_id = ? AND is_main = 1', [$pid]);
        $pname = (string) db_val('SELECT name FROM products WHERE id = ?', [$pid]);
        $vsort = (int) db_val('SELECT COALESCE(MAX(sort_order), 0) FROM product_videos WHERE product_id = ?', [$pid]);
        foreach (array_filter($photos, fn($x) => !empty($x['video'])) as $vf) {
            [$vpath, $vmime, $verr] = store_video_file($vf['path']);
            if ($verr) {
                $errors[] = $vf['name'] . ': ' . $verr;
                continue;
            }
            db_insert('product_videos', ['product_id' => $pid, 'file_path' => $vpath, 'mime_type' => $vmime, 'file_size' => (int) filesize(ROOT_PATH . '/' . $vpath), 'sort_order' => ++$vsort]);
        }
        $photos = array_values(array_filter($photos, fn($x) => empty($x['video'])));
        foreach ($photos as $k => $ph) {
            [$path, $err] = store_image_file($ph['path'], 'products', 2400, BULK_MAX_IMAGE_BYTES);
            if ($err) {
                $errors[] = $ph['name'] . ': ' . $err;
                continue;
            }
            $imgId = db_insert('product_images', [
                'product_id' => $pid, 'file_path' => $path, 'alt_text' => $pname . ($k ? ' — view ' . ($k + 1) : ''),
                'is_main' => !$hasMain && $k === 0 ? 1 : 0, 'sort_order' => ++$sort,
            ]);
            if ($mode !== 'none') {
                db_insert('media_jobs', ['batch' => $batch, 'product_id' => $pid, 'image_id' => $imgId, 'source_path' => $path, 'mode' => $mode]);
                $jobs++;
            }
        }
        $created[$pid] = $pid;
    }
    bulk_rmdir($tmpDir);
    $_SESSION['bulk_batches'][$batch] = ['products' => array_values($created), 'errors' => $errors, 'target' => $target, 'mode' => $mode];
    audit_log('bulk_upload', 'product', null, ['batch' => $batch, 'products' => count($created), 'images' => count($items), 'mode' => $mode, 'target' => $target]);
    redirect(admin_url('bulk-upload', ['batch' => $batch]));
}

// -------------------------------------------------------------------- views
$batch = preg_match('/^[a-f0-9]{16}$/', input('batch', '', 'get')) ? input('batch', '', 'get') : null;
admin_header('Bulk upload', 'bulk-upload');

if ($batch):
    $info = $_SESSION['bulk_batches'][$batch] ?? ['products' => db_col('SELECT DISTINCT product_id FROM media_jobs WHERE batch = ?', [$batch]), 'errors' => [], 'target' => 'new', 'mode' => 'studio'];
    $jobs = db_all('SELECT j.*, i.file_path FROM media_jobs j JOIN product_images i ON i.id = j.image_id WHERE j.batch = ? ORDER BY j.id', [$batch]);
    $products = $info['products'] ? db_all('SELECT p.id, p.name, p.status, p.regular_price, c.name category FROM products p JOIN categories c ON c.id = p.category_id WHERE p.id IN (' . db_in($info['products']) . ') ORDER BY p.id', $info['products']) : [];
    $queued = array_values(array_filter($jobs, fn($j) => $j['status'] === 'queued'));
?>
  <?php foreach ($info['errors'] as $er): ?><div class="alert alert-warning py-2"><?= e($er) ?></div><?php endforeach; ?>
  <div class="card mb-3"><div class="card-body">
    <h2 class="h6"><?= count($products) ?> product(s) <?= $info['target'] === 'existing' ? 'updated' : 'created' ?></h2>
    <?php if ($jobs): ?>
      <p class="mb-2">Cleaning up backgrounds: <strong data-done><?= count($jobs) - count($queued) ?></strong> of <?= count($jobs) ?> photos <span class="text-muted small">(keep this page open — each photo takes a few seconds)</span></p>
      <div class="progress mb-3" style="height:10px"><div class="progress-bar" data-bar style="width: <?= count($jobs) ? round((count($jobs) - count($queued)) / count($jobs) * 100) : 100 ?>%"></div></div>
    <?php endif; ?>
    <div class="gallery-admin mb-3">
      <?php foreach ($jobs as $j): ?>
        <div class="gallery-admin__item" data-job="<?= (int) $j['id'] ?>" data-status="<?= e($j['status']) ?>">
          <img src="<?= e(media_url($j['file_path'])) ?>" alt="">
          <small class="d-block mt-1" data-msg><?= $j['status'] === 'queued' ? 'Waiting…' : e($j['status'] === 'done' ? 'Done' : 'Kept original: ' . $j['message']) ?></small>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="table-responsive"><table class="table align-middle">
      <thead><tr><th>Product</th><th>Category</th><th>Price</th><th>Status</th><th></th></tr></thead>
      <tbody><?php foreach ($products as $p): ?>
        <tr><td><?= e($p['name']) ?></td><td><?= e($p['category']) ?></td><td><?= (float) $p['regular_price'] > 0 ? e(money($p['regular_price'])) : '<span class="text-danger">Set a price</span>' ?></td><td><?= badge($p['status']) ?></td>
          <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= e(admin_url('product-edit', ['id' => $p['id']])) ?>">Edit</a></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <p class="small text-muted mb-0">Names come from your folder or file names (or products.csv). Review each product — price, description, status — then publish. Drafts are not visible in the shop.</p>
    <a class="btn btn-light mt-3" href="<?= e(admin_url('bulk-upload')) ?>">Upload more</a>
  </div></div>
  <script>
  document.addEventListener('DOMContentLoaded', function () {
    var items = [].slice.call(document.querySelectorAll('[data-job][data-status="queued"]')), total = document.querySelectorAll('[data-job]').length, done = total - items.length;
    function next() {
      var el = items.shift(); if (!el) return;
      el.querySelector('[data-msg]').textContent = 'Processing…';
      $.post(ADMIN.base + '/admin/bulk-process', { job_id: el.dataset.job, csrf_token: ADMIN.csrf }).done(function (r) {
        el.querySelector('[data-msg]').textContent = r.status === 'done' ? 'Done' : 'Kept original: ' + r.message;
        if (r.image) el.querySelector('img').src = r.image + '?t=' + Date.now();
      }).fail(function (x) { el.querySelector('[data-msg]').textContent = 'Error: ' + ((x.responseJSON && x.responseJSON.message) || 'request failed'); })
      .always(function () { done++; document.querySelector('[data-done]').textContent = done; document.querySelector('[data-bar]').style.width = Math.round(done / total * 100) + '%'; next(); });
    }
    next();
  });
  </script>
<?php else:
    $limits = 'Server limits: ' . ini_get('upload_max_filesize') . ' per file, ' . ini_get('post_max_size') . ' per upload, ' . ini_get('max_file_uploads') . ' files at once.';
    $recent = db_all('SELECT batch, COUNT(*) n, SUM(status = \'done\') done, SUM(status = \'failed\') failed, MIN(created_at) created FROM media_jobs GROUP BY batch ORDER BY created DESC LIMIT 8');
?>
<div class="row g-3">
  <div class="col-xl-8">
    <form class="card" method="post" enctype="multipart/form-data" id="bulkForm"><?= csrf_field() ?><input type="hidden" name="action" value="upload">
      <div class="card-header">Upload product photos</div>
      <div class="card-body">
        <div class="mb-3">
          <label class="form-label" for="files">Photos or a ZIP file</label>
          <input class="form-control" type="file" id="files" name="files[]" multiple required accept=".jpg,.jpeg,.png,.webp,.mp4,.m4v,.webm,.mov,.zip,.csv">
          <div class="form-text">JPG, PNG or WebP up to 15 MB each, or one ZIP with up to <?= BULK_MAX_IMAGES ?> photos. <?= e($limits) ?> For many photos, use a ZIP.</div>
        </div>
        <div class="mb-3">
          <label class="form-label">What should these photos become?</label>
          <div class="form-check"><input class="form-check-input" type="radio" name="target" id="tNew" value="new" checked><label class="form-check-label" for="tNew">New products</label></div>
          <div class="form-check"><input class="form-check-input" type="radio" name="target" id="tEx" value="existing"><label class="form-check-label" for="tEx">More photos for an existing product</label></div>
        </div>
        <div data-for="existing" hidden><?= f_select('product_id', 'Product', ['' => '— Choose —'] + product_options(), '') ?></div>
        <div data-for="new">
          <?= f_select('grouping', 'How are photos grouped into products?', [
              'folder' => 'Each folder inside the ZIP is one product (recommended)',
              'name' => 'Photos with the same name are one product (rose-clutch-1.jpg, rose-clutch-2.jpg)',
              'single' => 'Every photo is a separate product',
          ], 'folder') ?>
          <div class="row">
            <div class="col-md-6"><?= f_select('category_id', 'Category (unless products.csv says otherwise)', category_options(false), '') ?></div>
            <div class="col-md-3"><?= f_number('price', 'Default price', '', ['min' => 0], 'Blank = set later (kept as draft)') ?></div>
            <div class="col-md-3"><?= f_number('stock', 'Stock per product', 1, ['min' => 0, 'step' => 1]) ?></div>
            <div class="col-md-6"><?= f_select('status', 'Status', ['draft' => 'Draft — review before it shows in the shop', 'published' => 'Published immediately (needs a price)'], 'draft') ?></div>
            <div class="col-md-6 pt-md-4"><?= f_check('is_new_arrival', 'Show in "New Arrivals"', true) ?></div>
          </div>
        </div>
        <label class="form-label">Background</label>
        <div class="form-check"><input class="form-check-input" type="radio" name="background" id="bgStudio" value="studio" checked><label class="form-check-label" for="bgStudio"><strong>Studio clean-up (built-in, free)</strong> — removes a plain white or light background and places the product on the Beglet studio background with a soft shadow. Best for photos shot on a plain backdrop.</label></div>
        <div class="form-check"><input class="form-check-input" type="radio" name="background" id="bgAi" value="removebg" <?= $removebgKey === '' ? 'disabled' : '' ?>><label class="form-check-label" for="bgAi"><strong>AI removal with remove.bg</strong> — works on any background, including busy ones<?= $removebgKey === '' ? ' <span class="badge text-bg-light">add an API key first</span>' : '' ?>.</label></div>
        <div class="form-check mb-3"><input class="form-check-input" type="radio" name="background" id="bgNone" value="none"><label class="form-check-label" for="bgNone">Keep photos exactly as they are</label></div>
      </div>
      <div class="card-footer bg-white"><button class="btn btn-primary" data-upload-btn><i class="bi bi-cloud-upload"></i> Upload & create</button></div>
    </form>
  </div>
  <div class="col-xl-4">
    <div class="card mb-3"><div class="card-header">How to prepare a ZIP</div><div class="card-body small">
      <p>Put each product's photos in its own folder. The folder name becomes the product name; the first photo (alphabetically) becomes the main image. Videos (MP4, WebM or MOV) in the same folder are added to that product's gallery.</p>
<pre class="bg-light p-2 rounded mb-2">my-upload.zip
├── Sunflower Handle Clutch/
│   ├── 1-front.jpg
│   ├── 2-open.jpg
│   └── video.mp4
├── Voyager Ship Gift Set/
│   └── box.jpg
└── products.csv   (optional)</pre>
      <p class="mb-1">Optional <code>products.csv</code> sets names, categories, prices, stock and descriptions — match its <code>folder</code> column to the folder (or file) name.</p>
      <a href="?template=1" class="btn btn-sm btn-outline-primary"><i class="bi bi-download"></i> Download CSV template</a>
    </div></div>
    <?php if (can('settings.general')): ?>
    <div class="card mb-3"><div class="card-header">remove.bg API key</div><div class="card-body small">
      <p>For AI background removal on any photo. Create a key at remove.bg (each photo uses one of your remove.bg credits). The key is stored encrypted and never shown again.</p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save_key">
        <input class="form-control form-control-sm mb-2" type="password" name="removebg_api_key" autocomplete="new-password" placeholder="<?= $removebgKey !== '' ? '•••••••• saved — paste to replace' : 'Paste API key' ?>">
        <?php if ($removebgKey !== ''): ?><label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="clear_key" value="1"> Remove saved key</label><?php endif; ?>
        <button class="btn btn-sm btn-outline-primary">Save</button></form>
    </div></div>
    <?php endif; ?>
    <?php if ($recent): ?>
    <div class="card"><div class="card-header">Recent uploads</div><ul class="list-group list-group-flush small">
      <?php foreach ($recent as $r): ?><li class="list-group-item d-flex justify-content-between"><a href="?batch=<?= e($r['batch']) ?>"><?= e(format_date($r['created'], true)) ?></a><span><?= (int) $r['done'] ?>/<?= (int) $r['n'] ?> cleaned<?= $r['failed'] ? ', ' . (int) $r['failed'] . ' kept' : '' ?></span></li><?php endforeach; ?>
    </ul></div>
    <?php endif; ?>
  </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  function sync() { var ex = document.getElementById('tEx').checked; document.querySelector('[data-for=existing]').hidden = !ex; document.querySelector('[data-for=new]').hidden = ex; }
  document.querySelectorAll('[name=target]').forEach(function (r) { r.addEventListener('change', sync); }); sync();
  document.getElementById('bulkForm').addEventListener('submit', function () { var b = document.querySelector('[data-upload-btn]'); b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Uploading…'; });
});
</script>
<?php endif;
admin_footer();
