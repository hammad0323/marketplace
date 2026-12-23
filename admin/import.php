<?php
/**
 * Bulk product import (CSV or Excel .xlsx) with validation preview,
 * bulk price/stock updates, and product export.
 */
require __DIR__ . '/includes/init.php';
require __DIR__ . '/includes/product-lib.php';
admin_require('import');

const IMPORT_COLUMNS = ['sku', 'name', 'name_urdu', 'category', 'brand', 'price', 'sale_price', 'cost_price', 'stock', 'unit', 'unit_value', 'barcode', 'isbn',
    'short_description', 'description', 'keywords', 'tags', 'low_stock_threshold', 'is_featured', 'is_rashan_item', 'status', 'image_url', 'sort_order', 'video_url'];

/** Read an .xlsx first sheet into rows (no external library). */
function xlsx_rows(string $file): array
{
    $zip = new ZipArchive();
    if ($zip->open($file) !== true) throw new RuntimeException('Could not open the Excel file.');
    $shared = [];
    if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
        $sx = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
        foreach ($sx->si as $si) {
            $t = '';
            if (isset($si->t)) $t = (string) $si->t;
            else foreach ($si->r as $r) $t .= (string) $r->t;
            $shared[] = $t;
        }
    }
    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if ($sheet === false) throw new RuntimeException('The Excel file has no first worksheet.');
    $sx = simplexml_load_string($sheet, 'SimpleXMLElement', LIBXML_NONET);
    $rows = [];
    foreach ($sx->sheetData->row as $row) {
        $r = [];
        foreach ($row->c as $c) {
            $ref = (string) $c['r'];
            $col = 0;
            foreach (str_split(preg_replace('/\d+/', '', $ref)) as $ch) $col = $col * 26 + (ord($ch) - 64);
            $type = (string) $c['t'];
            $val = $type === 's' ? ($shared[(int) $c->v] ?? '') : ($type === 'inlineStr' ? (string) $c->is->t : (string) $c->v);
            $r[$col - 1] = $val;
        }
        if ($r) {
            $max = max(array_keys($r));
            $full = [];
            for ($i = 0; $i <= $max; $i++) $full[] = $r[$i] ?? '';
            $rows[] = $full;
        }
    }
    return $rows;
}

function import_read(array $file): array
{
    if ($file['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Upload failed.');
    if ($file['size'] > 10 * 1024 * 1024) throw new RuntimeException('File is larger than 10 MB.');
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($ext === 'xlsx') return xlsx_rows($file['tmp_name']);
    if (!in_array($ext, ['csv', 'txt'], true)) throw new RuntimeException('Please upload a .csv or .xlsx file.');
    $rows = [];
    $fh = fopen($file['tmp_name'], 'r');
    $first = fgets($fh);
    $delim = substr_count((string) $first, ';') > substr_count((string) $first, ',') ? ';' : ',';
    rewind($fh);
    while (($r = fgetcsv($fh, 0, $delim)) !== false) $rows[] = $r;
    fclose($fh);
    if ($rows) $rows[0][0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $rows[0][0]);
    return $rows;
}

/**
 * Unpack an import ZIP (one CSV/XLSX file + product photos) into a private folder.
 * Returns [sheet file array for import_read(), folder]. Only image files and the sheet are extracted.
 */
function import_unzip(array $file): array
{
    if ($file['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Upload failed.');
    if ($file['size'] > 60 * 1024 * 1024) throw new RuntimeException('ZIP file is larger than 60 MB. Split it into smaller ZIPs.');
    $zip = new ZipArchive();
    if ($zip->open($file['tmp_name']) !== true) throw new RuntimeException('Could not open the ZIP file.');
    import_tmp_cleanup();
    $dir = FS_ROOT . '/logs/import-tmp/' . bin2hex(random_bytes(8));
    if (!mkdir($dir, 0750, true)) throw new RuntimeException('Could not create a temporary folder in logs/.');
    $sheet = null; $images = 0;
    for ($i = 0; $i < min($zip->numFiles, 3000); $i++) {
        $st = $zip->statIndex($i);
        $name = $st['name'];
        if (substr($name, -1) === '/' || strpos($name, '__MACOSX') !== false) continue;
        $base = basename(str_replace('\\', '/', $name));
        if ($base === '' || $base[0] === '.') continue;
        $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
        $isSheet = in_array($ext, ['csv', 'xlsx'], true);
        if (!$isSheet && !in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) continue;
        if ($st['size'] > ($isSheet ? 10 : MAX_UPLOAD_MB) * 1024 * 1024) continue;
        if ($isSheet && $sheet) continue;                      // first sheet wins
        $safe = $isSheet ? 'sheet.' . $ext : import_image_key($base);
        $data = $zip->getFromIndex($i);
        if ($data === false) continue;
        file_put_contents($dir . '/' . $safe, $data);
        if ($isSheet) $sheet = ['name' => $base, 'tmp_name' => $dir . '/' . $safe, 'size' => strlen($data), 'error' => UPLOAD_ERR_OK];
        else $images++;
    }
    $zip->close();
    if (!$sheet) throw new RuntimeException('The ZIP must contain a .csv or .xlsx file with the products.');
    return [$sheet, $dir, $images];
}

/** True when a URL is http(s) and its host resolves to a public IP address. */
function import_public_url(string $url): bool
{
    if (!preg_match('#^https?://#i', $url)) return false;
    $host = parse_url($url, PHP_URL_HOST);
    if (!$host) return false;
    $ip = gethostbyname($host);
    return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
}

/**
 * Download a product photo from a web link. Sends browser-like headers (many shops refuse
 * requests without them) and follows up to 3 redirects, each checked to be a public host.
 * Returns [bytes, null] or [null, reason].
 */
function import_fetch_image(string $url): array
{
    $max = MAX_UPLOAD_MB * 1024 * 1024;
    $headers = ['User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
                'Accept: image/avif,image/webp,image/apng,image/*,*/*;q=0.8', 'Accept-Language: en-US,en;q=0.9'];
    for ($hop = 0; $hop < 4; $hop++) {
        if (!import_public_url($url)) return [null, 'image link is not a public web address'];
        $host = parse_url($url, PHP_URL_HOST);
        $h = array_merge($headers, ['Referer: ' . parse_url($url, PHP_URL_SCHEME) . '://' . $host . '/']);
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 20,
                CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => $h, CURLOPT_HEADER => false, CURLOPT_ENCODING => '',
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS]);
            $bin = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $next = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            $err = curl_error($ch);
            curl_close($ch);
            if ($bin === false) return [null, 'download failed (' . $err . ')'];
        } else {
            $ctx = stream_context_create(['http' => ['timeout' => 20, 'follow_location' => 0, 'ignore_errors' => true, 'header' => implode("\r\n", $h)]]);
            $bin = @file_get_contents($url, false, $ctx, 0, $max + 1);
            if ($bin === false) return [null, 'download failed (your hosting may block downloads: allow_url_fopen)'];
            $code = 0; $next = '';
            foreach ($http_response_header ?? [] as $line) {
                if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) $code = (int) $m[1];
                if (stripos($line, 'Location:') === 0) $next = trim(substr($line, 9));
            }
            if ($next !== '' && !preg_match('#^https?://#i', $next)) {
                $base = parse_url($url, PHP_URL_SCHEME) . '://' . $host;
                $next = $next[0] === '/' ? $base . $next : $base . '/' . $next;
            }
        }
        if ($code >= 300 && $code < 400 && $next !== '') { $url = $next; continue; }
        if ($code !== 200) return [null, 'the website answered HTTP ' . $code];
        if (strlen($bin) > $max) return [null, 'image is larger than ' . MAX_UPLOAD_MB . ' MB'];
        return [$bin, null];
    }
    return [null, 'too many redirects'];
}

/** Safe, case-insensitive file key for a photo name written in the image column. */
function import_image_key(string $name): string
{
    $name = strtolower(basename(str_replace('\\', '/', trim($name))));
    return preg_replace('/[^a-z0-9._-]+/', '-', $name);
}

/** Remove import folders older than one day. */
function import_tmp_cleanup(): void
{
    foreach (glob(FS_ROOT . '/logs/import-tmp/*', GLOB_ONLYDIR) ?: [] as $d) {
        if (filemtime($d) < time() - 86400) { array_map('unlink', glob($d . '/*') ?: []); @rmdir($d); }
    }
}

/** Map rows to associative arrays using the header row. */
function import_assoc(array $rows): array
{
    if (!$rows) return [];
    $head = array_map(function ($h) { return strtolower(trim(str_replace([' ', '-'], '_', (string) $h))); }, array_shift($rows));
    $out = [];
    foreach ($rows as $i => $r) {
        if (!array_filter($r, function ($x) { return trim((string) $x) !== ''; })) continue;
        $a = [];
        foreach ($head as $k => $h) if ($h !== '') $a[$h] = trim((string) ($r[$k] ?? ''));
        $a['_line'] = $i + 2;
        $out[] = $a;
    }
    return $out;
}

/** Resolve a category by "Books > School Books > Class 5" path or name. Creates missing ones if allowed. */
function import_category(string $path, bool $create): ?int
{
    if ($path === '') return null;
    $parts = array_map('trim', preg_split('/\s*[>\/|]\s*/', $path));
    $parent = null;
    foreach ($parts as $name) {
        if ($name === '') continue;
        $found = null;
        foreach (category_children($parent, false) as $c) if (mb_strtolower($c['name']) === mb_strtolower($name)) { $found = (int) $c['id']; break; }
        if (!$found && count($parts) === 1) {
            foreach (categories_all() as $c) if (mb_strtolower($c['name']) === mb_strtolower($name)) { $found = (int) $c['id']; break; }
        }
        if (!$found) {
            if (!$create) return null;
            $found = db_insert('INSERT INTO categories (parent_id, name, slug) VALUES (?, ?, ?)', [$parent, mb_substr($name, 0, 150), unique_slug('categories', $name)]);
            categories_all(true);
        }
        $parent = $found;
    }
    return $parent;
}

function import_validate(array $r, string $mode): array
{
    $errs = [];
    if ($mode === 'update') {
        if (($r['sku'] ?? '') === '') $errs[] = 'SKU is required';
        elseif (!db_val('SELECT id FROM products WHERE sku = ? AND deleted_at IS NULL', [$r['sku']]) && !db_val('SELECT id FROM product_variations WHERE sku = ?', [$r['sku']])) $errs[] = 'SKU not found';
        if (($r['video_url'] ?? '') !== '' && !video_embed_url($r['video_url'])) $errs[] = 'video_url must be a YouTube or Vimeo link';
        foreach (['price', 'sale_price', 'cost_price', 'stock', 'sort_order'] as $n) if (($r[$n] ?? '') !== '' && !is_numeric(str_replace(',', '', $r[$n]))) $errs[] = "$n must be a number";
        return $errs;
    }
    if (($r['name'] ?? '') === '') $errs[] = 'name is required';
    if (($r['price'] ?? '') === '' || !is_numeric(str_replace(',', '', $r['price']))) $errs[] = 'price must be a number';
    foreach (['sale_price', 'cost_price', 'stock', 'low_stock_threshold', 'sort_order'] as $n) if (($r[$n] ?? '') !== '' && !is_numeric(str_replace(',', '', $r[$n]))) $errs[] = "$n must be a number";
    if (($r['sale_price'] ?? '') !== '' && (float) $r['sale_price'] >= (float) ($r['price'] ?? 0)) $errs[] = 'sale_price must be lower than price';
    if (($r['unit'] ?? '') !== '' && !array_key_exists(strtolower($r['unit']), units_list())) $errs[] = 'unknown unit "' . $r['unit'] . '"';
    if (($r['category'] ?? '') === '') $errs[] = 'category is required';
    if (($r['video_url'] ?? '') !== '' && !video_embed_url($r['video_url'])) $errs[] = 'video_url must be a YouTube or Vimeo link';
    return $errs;
}

$boolv = function ($v) { return in_array(strtolower(trim((string) $v)), ['1', 'yes', 'y', 'true'], true) ? 1 : 0; };

// ---------- Downloads ----------
if (input('download') === 'template') {
    csv_download('fahim-products-template.csv', IMPORT_COLUMNS, [
        ['FS-9001', 'Mathematics Text Book Class 5', '', 'Books > School Books > Class 5', 'Sindh Text Book Board', '300', '', '240', '25', 'book', '', '', '9789690000000', 'Latest syllabus', '', 'maths math', 'class 5, maths', '5', '0', '0', 'active', '', '1', 'https://www.youtube.com/watch?v=XXXXXXXXXXX'],
        ['FS-9002', 'Basmati Rice 5kg', 'باسمتی چاول', 'Groceries > Flour & Rice', 'Guard', '2500', '2400', '2100', '30', 'kg', '5', '8961234567890', '', '', '', 'chawal rice', 'rice', '5', '1', '1', 'active', '', '2', ''],
    ]);
}
if (input('download') === 'export') {
    $rows = db_all("SELECT p.*, b.name AS brand FROM products p LEFT JOIN brands b ON b.id = p.brand_id WHERE p.deleted_at IS NULL ORDER BY p.id");
    $data = [];
    foreach ($rows as $p) {
        $path = $p['primary_category_id'] ? implode(' > ', array_column(category_path((int) $p['primary_category_id']), 'name')) : '';
        $img = db_val('SELECT image FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order LIMIT 1', [$p['id']]);
        $data[] = [$p['sku'], $p['name'], $p['name_urdu'], $path, $p['brand'], $p['price'], $p['sale_price'], $p['cost_price'], $p['has_variations'] ? '' : stock_get((int) $p['id'], 0),
            $p['unit'], $p['unit_value'], $p['barcode'], $p['isbn'], $p['short_description'], $p['description'], $p['keywords'], implode(', ', db_col('SELECT tag FROM product_tags WHERE product_id = ?', [$p['id']])),
            $p['low_stock_threshold'], $p['is_featured'], $p['is_rashan_item'], $p['status'], $img ? abs_url(upload_url($img)) : '', $p['sort_order'], $p['video_url']];
        foreach (product_variations((int) $p['id'], false) as $v) {
            $data[] = [$v['sku'], $p['name'] . ' - ' . $v['name'], '', $path, $p['brand'], $v['price'], $v['sale_price'], $v['cost_price'], $v['stock'], $p['unit'], '', $v['barcode'], '', '(variation)', '', '', '', '', '', '', $v['is_active'] ? 'active' : 'inactive', '', '', ''];
        }
    }
    csv_download('fahim-products-' . date('Y-m-d') . '.csv', IMPORT_COLUMNS, $data);
}

// ---------- Import ----------
$preview = null;
$result = null;
if (is_post()) {
    csrf_check();
    $mode = input('mode') === 'update' ? 'update' : 'create';
    $createCats = input('create_categories') === '1';
    if (input('step') === 'preview') {
        try {
            $files = upload_files_list('file');
            if (!$files) throw new RuntimeException('Please choose a file.');
            $imgDir = null; $zipImages = 0;
            if (strtolower(pathinfo($files[0]['name'], PATHINFO_EXTENSION)) === 'zip') {
                [$sheet, $imgDir, $zipImages] = import_unzip($files[0]);
                $rows = import_assoc(import_read($sheet));
            } else {
                $rows = import_assoc(import_read($files[0]));
            }
            if (!$rows) throw new RuntimeException('The file has no data rows.');
            if (count($rows) > 5000) throw new RuntimeException('Please import at most 5000 rows at a time.');
            $seen = [];
            foreach ($rows as &$r) {
                $r['_errors'] = import_validate($r, $mode);
                $sku = $r['sku'] ?? '';
                if ($sku !== '') {
                    if (isset($seen[$sku])) $r['_errors'][] = 'duplicate SKU in file (line ' . $seen[$sku] . ')';
                    $seen[$sku] = $r['_line'];
                    $r['_exists'] = (bool) db_val('SELECT id FROM products WHERE sku = ? AND deleted_at IS NULL', [$sku]);
                }
                if ($mode === 'create' && !$createCats && ($r['category'] ?? '') !== '' && !import_category($r['category'], false)) $r['_errors'][] = 'category not found (enable "create missing categories")';
                $img = trim($r['image_url'] ?? '');
                if ($img !== '' && !preg_match('#^https?://#i', $img)) {
                    if (!$imgDir) $r['_errors'][] = 'image "' . $img . '" is a file name: upload a ZIP with the photos';
                    elseif (!is_file($imgDir . '/' . import_image_key($img))) $r['_errors'][] = 'photo "' . $img . '" not found in the ZIP';
                    else $r['_photo'] = true;
                }
                if ($mode === 'create' && ($r['barcode'] ?? '') !== '' && empty($r['_exists']) && product_code_conflict('', $r['barcode'])) $r['_errors'][] = 'barcode already used';
            }
            unset($r);
            $token = bin2hex(random_bytes(8));
            $_SESSION['import'][$token] = ['rows' => $rows, 'img_dir' => $imgDir, 'mode' => $mode, 'create_cats' => $createCats, 'update_existing' => input('update_existing') === '1'];
            $preview = ['token' => $token, 'rows' => $rows, 'mode' => $mode, 'zip_images' => $imgDir ? $zipImages : null];
        } catch (Throwable $e) {
            flash('danger', $e->getMessage());
            redirect('admin/import.php');
        }
    } elseif (input('step') === 'import') {
        $job = $_SESSION['import'][input('token')] ?? null;
        unset($_SESSION['import']);
        if (!$job) { flash('danger', 'Import session expired. Please upload again.'); redirect('admin/import.php'); }
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'photos' => 0, 'errors' => []];
        $num = function ($v) { return $v === '' || $v === null ? null : (float) str_replace(',', '', (string) $v); };
        foreach ($job['rows'] as $r) {
            if ($r['_errors']) { $result['skipped']++; continue; }
            try {
                if ($job['mode'] === 'update') {
                    $pid = (int) db_val('SELECT id FROM products WHERE sku = ? AND deleted_at IS NULL', [$r['sku']]);
                    $var = $pid ? null : db_row('SELECT id, product_id FROM product_variations WHERE sku = ?', [$r['sku']]);
                    $table = $pid ? 'products' : 'product_variations';
                    $tid = $pid ?: (int) $var['id'];
                    $sets = [];
                    foreach (['price', 'sale_price', 'cost_price'] as $col) if (($r[$col] ?? '') !== '') $sets[$col] = $num($r[$col]) ?: null;
                    if (isset($sets['price'])) $sets['price'] = (float) $sets['price'];
                    if ($pid && ($r['sort_order'] ?? '') !== '') $sets['sort_order'] = max(0, (int) $r['sort_order']);
                    if ($pid && ($r['video_url'] ?? '') !== '') $sets['video_url'] = mb_substr($r['video_url'], 0, 255);
                    if ($sets) db_update_row($table, $sets, 'id = ?', [$tid]);
                    if (($r['stock'] ?? '') !== '') stock_set($pid ?: (int) $var['product_id'], $pid ? 0 : $tid, (int) $num($r['stock']), 'Bulk import update', 'import');
                    $result['updated']++;
                    continue;
                }
                $existing = ($r['sku'] ?? '') !== '' ? (int) db_val('SELECT id FROM products WHERE sku = ? AND deleted_at IS NULL', [$r['sku']]) : 0;
                if ($existing && !$job['update_existing']) { $result['skipped']++; continue; }
                $cat = import_category($r['category'] ?? '', $job['create_cats']);
                $brand = null;
                if (($r['brand'] ?? '') !== '') {
                    $brand = (int) db_val('SELECT id FROM brands WHERE name = ? AND deleted_at IS NULL', [$r['brand']]) ?: db_insert('INSERT INTO brands (name, slug) VALUES (?, ?)', [mb_substr($r['brand'], 0, 120), unique_slug('brands', $r['brand'])]);
                }
                $d = ['name' => $r['name'], 'name_urdu' => $r['name_urdu'] ?? '', 'sku' => $r['sku'] ?? '', 'barcode' => $r['barcode'] ?? '', 'isbn' => $r['isbn'] ?? '',
                    'brand_id' => $brand, 'category_ids' => $cat ? [$cat] : [], 'primary_category_id' => $cat, 'price' => $num($r['price']), 'sale_price' => $num($r['sale_price'] ?? ''),
                    'cost_price' => $num($r['cost_price'] ?? '') ?? 0, 'unit' => strtolower($r['unit'] ?? '') ?: 'piece', 'unit_value' => $r['unit_value'] ?? '',
                    'short_description' => $r['short_description'] ?? '', 'description' => $r['description'] ?? '', 'keywords' => $r['keywords'] ?? '', 'tags' => $r['tags'] ?? '',
                    'low_stock_threshold' => ($r['low_stock_threshold'] ?? '') !== '' ? (int) $r['low_stock_threshold'] : 5, 'track_stock' => 1,
                    'is_featured' => $boolv($r['is_featured'] ?? 0), 'is_rashan_item' => $boolv($r['is_rashan_item'] ?? 0),
                    'status' => in_array(strtolower($r['status'] ?? ''), ['active', 'inactive'], true) ? strtolower($r['status']) : 'active',
                    'sort_order' => $r['sort_order'] ?? ''];
                if ($existing) {
                    $keep = db_row('SELECT slug, is_bestseller, min_order_qty, max_order_qty, weight_grams FROM products WHERE id = ?', [$existing]);
                    $d = array_merge($keep, $d);
                }
                $pid = product_save_core($existing, $d);
                if (is_string($pid)) throw new RuntimeException($pid);
                if (($r['video_url'] ?? '') !== '') db_exec('UPDATE products SET video_url = ? WHERE id = ?', [mb_substr($r['video_url'], 0, 255), $pid]);
                if (($r['stock'] ?? '') !== '') stock_set($pid, 0, (int) $num($r['stock']), $existing ? 'Bulk import update' : 'Opening stock (import)', 'import');
                else stock_ensure_row($pid, 0);
                // Photo from the uploaded ZIP
                $local = !empty($job['img_dir']) && trim($r['image_url'] ?? '') !== '' && !preg_match('#^https?://#i', $r['image_url'])
                    ? $job['img_dir'] . '/' . import_image_key($r['image_url']) : null;
                if ($local && is_file($local) && strpos(realpath($local), realpath(FS_ROOT . '/logs/import-tmp')) === 0
                    && !db_val('SELECT id FROM product_images WHERE product_id = ?', [$pid])) {
                    $up = upload_image(['name' => basename($local), 'tmp_name' => $local, 'error' => UPLOAD_ERR_OK, 'size' => filesize($local)], 'products', 1200, 400, true);
                    if ($up['ok']) { db_insert('INSERT INTO product_images (product_id, image, thumb, alt_text, is_primary) VALUES (?, ?, ?, ?, 1)', [$pid, $up['path'], $up['thumb'], $r['name']]); $result['photos']++; }
                    else $result['errors'][] = 'Line ' . $r['_line'] . ': photo skipped (' . $up['error'] . ')';
                }
                // Optional remote image (http/https only)
                $imgUrl = trim($r['image_url'] ?? '');
                if (preg_match('#^https?://#i', $imgUrl) && !db_val('SELECT id FROM product_images WHERE product_id = ?', [$pid])) {
                    [$bin, $why] = import_fetch_image($imgUrl);
                    if ($bin !== null) {
                        $tmp = tempnam(sys_get_temp_dir(), 'fsimg');
                        file_put_contents($tmp, $bin);
                        $up = upload_image(['name' => 'remote', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => strlen($bin)], 'products', 1200, 400, true);
                        @unlink($tmp);
                        if ($up['ok']) { db_insert('INSERT INTO product_images (product_id, image, thumb, alt_text, is_primary) VALUES (?, ?, ?, ?, 1)', [$pid, $up['path'], $up['thumb'], $r['name']]); $result['photos']++; }
                        else $why = $up['error'];
                    }
                    if ($why) $result['errors'][] = 'Line ' . $r['_line'] . ' (' . $r['name'] . '): photo not added: ' . $why;
                }
                product_rebuild_search($pid);
                $existing ? $result['updated']++ : $result['created']++;
            } catch (Throwable $e) {
                $result['skipped']++;
                $result['errors'][] = 'Line ' . $r['_line'] . ': ' . $e->getMessage();
            }
        }
        if (!empty($job['img_dir']) && is_dir($job['img_dir'])) { array_map('unlink', glob($job['img_dir'] . '/*') ?: []); @rmdir($job['img_dir']); }
        catalog_changed();
    }
}

admin_header('Bulk Import / Export', 'import');
?>
<?php if ($result): ?>
<div class="alert alert-success"><strong>Import finished.</strong> Created: <?= $result['created'] ?> · Updated: <?= $result['updated'] ?> · Skipped: <?= $result['skipped'] ?> · Photos added: <?= (int) $result['photos'] ?></div>
<?php if ($result['errors']): ?><div class="alert alert-warning small"><?= implode('<br>', array_map('e', array_slice($result['errors'], 0, 50))) ?></div><?php endif; ?>
<?php endif; ?>

<?php if ($preview): $bad = count(array_filter($preview['rows'], function ($r) { return $r['_errors']; })); ?>
<div class="card mb-3">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span>Preview: <?= count($preview['rows']) ?> rows · <span class="text-success"><?= count($preview['rows']) - $bad ?> valid</span> · <span class="text-danger"><?= $bad ?> with errors (will be skipped)</span><?php if ($preview['zip_images'] !== null): ?> · <?= (int) $preview['zip_images'] ?> photos in ZIP<?php endif; ?></span>
    <form method="post" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="step" value="import"><input type="hidden" name="token" value="<?= e($preview['token']) ?>">
      <a href="<?= aurl('import.php') ?>" class="btn btn-light btn-sm">Cancel</a><button class="btn btn-brand btn-sm"<?= count($preview['rows']) === $bad ? ' disabled' : '' ?>>Import <?= count($preview['rows']) - $bad ?> valid rows</button></form>
  </div>
  <div class="table-responsive" style="max-height:60vh"><table class="table table-sm small mb-0">
    <thead><tr><th>Line</th><th>SKU</th><th>Name</th><th>Category</th><th>Price</th><th>Stock</th><th>Photo</th><th>Result</th></tr></thead><tbody>
    <?php foreach ($preview['rows'] as $r): ?>
    <tr class="<?= $r['_errors'] ? 'table-danger' : '' ?>"><td><?= (int) $r['_line'] ?></td><td><?= e($r['sku'] ?? '') ?></td><td><?= e($r['name'] ?? '') ?></td><td><?= e($r['category'] ?? '') ?></td><td><?= e($r['price'] ?? '') ?></td><td><?= e($r['stock'] ?? '') ?></td><td><?= !empty($r['_photo']) ? '<i class="bi bi-image text-success" title="from ZIP"></i>' : (preg_match('#^https?://#i', $r['image_url'] ?? '') ? '<i class="bi bi-link-45deg" title="link"></i>' : '—') ?></td>
      <td><?= $r['_errors'] ? '<span class="text-danger">' . e(implode('; ', $r['_errors'])) . '</span>' : (!empty($r['_exists']) ? '<span class="text-primary">' . ($preview['mode'] === 'update' ? 'will update' : 'existing SKU') . '</span>' : '<span class="text-success">' . ($preview['mode'] === 'update' ? 'will update' : 'new') . '</span>') ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
</div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-lg-7">
    <form method="post" enctype="multipart/form-data" class="card">
      <div class="card-header">Import products</div>
      <div class="card-body">
        <?= csrf_field() ?><input type="hidden" name="step" value="preview">
        <div class="mb-3">
          <label class="form-label">What do you want to do?</label>
          <div class="form-check"><input class="form-check-input" type="radio" name="mode" value="create" id="mC" checked><label class="form-check-label" for="mC"><strong>Add new products</strong> (full product rows)</label></div>
          <div class="form-check"><input class="form-check-input" type="radio" name="mode" value="update" id="mU"><label class="form-check-label" for="mU"><strong>Bulk update prices &amp; stock</strong> (only <code>sku</code> + any of <code>price, sale_price, cost_price, stock, sort_order</code>)</label></div>
        </div>
        <div class="mb-3"><label class="form-label" for="impFile">CSV, Excel (.xlsx) or ZIP file</label><input type="file" name="file" id="impFile" class="form-control" accept=".csv,.xlsx,.zip,text/csv,application/zip" required>
          <div class="form-text">ZIP = one CSV/Excel file + the product photos. Write the photo's file name (e.g. <code>pen-717i.jpg</code>) in the <code>image_url</code> column.</div></div>
        <?= af_check('create_categories', 'Create missing categories automatically (use "Books > School Books > Class 5")', true) ?>
        <?= af_check('update_existing', 'If a SKU already exists, update that product instead of skipping', false) ?>
        <button class="btn btn-brand mt-2"><i class="bi bi-eye me-1"></i>Validate &amp; preview</button>
      </div>
    </form>
  </div>
  <div class="col-lg-5">
    <div class="card mb-3"><div class="card-header">Templates &amp; export</div><div class="card-body">
      <a href="?download=template" class="btn btn-outline-brand w-100 mb-2"><i class="bi bi-download me-1"></i>Download CSV template</a>
      <a href="?download=export" class="btn btn-outline-secondary w-100"><i class="bi bi-file-earmark-arrow-down me-1"></i>Export all products (CSV)</a>
      <p class="small text-muted mt-3 mb-0">Tip: edit the export in Excel and re-import it with <em>"update existing"</em> ticked to bulk edit products. Excel files must have the header row in the first sheet.</p>
    </div></div>
    <div class="card"><div class="card-header">Columns</div><div class="card-body small">
      <p><code><?= implode('</code>, <code>', IMPORT_COLUMNS) ?></code></p>
      <ul class="mb-0"><li><strong>Required:</strong> name, price, category</li><li><strong>unit:</strong> <?= e(implode(', ', array_keys(units_list()))) ?></li><li><strong>is_featured / is_rashan_item:</strong> 1 or 0</li><li><strong>image_url:</strong> optional public image link, or a photo file name from the ZIP</li><li><strong>video_url:</strong> optional YouTube or Vimeo link (upload video files in the product editor)</li><li><strong>sort_order:</strong> optional display order on the website (1 = first, empty/0 = automatic)</li><li>SKU is generated when empty. Duplicate SKUs/barcodes are reported.</li></ul>
    </div></div>
  </div>
</div>
<?php admin_footer();
