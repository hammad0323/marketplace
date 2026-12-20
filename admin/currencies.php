<?php
/**
 * Currencies & country prices.
 *  - One base currency (PKR). All prices, delivery rates and coupons are entered in it.
 *  - Other currencies show converted prices (rate + rounding), or the product's own
 *    price for that currency when one is entered on the product page.
 *  - Each currency lists the countries whose visitors see it automatically.
 */
require __DIR__ . '/_inc/bootstrap.php';
require_admin('settings.general');
$errors = [];

if (is_post()) {
    require_csrf();
    $action = input('action');
    if ($action === 'settings') {
        $fb = strtoupper(input('currency_fallback'));
        save_setting('currency_fallback', currency_by_code($fb) ? $fb : base_currency()['code'], 'currency');
        save_setting('currency_auto_detect', input_bool('currency_auto_detect') ? '1' : '0', 'currency');
        save_setting('currency_switcher', input_bool('currency_switcher') ? '1' : '0', 'currency');
        save_setting('geo_lookup_service', input('geo_lookup_service') === 'ipapi' ? 'ipapi' : 'none', 'currency');
        audit_log('currency_settings_saved', 'settings', null, []);
        flash('success', 'Currency settings saved.');
        redirect(admin_url('currencies'));
    }
    if ($action === 'save') {
        $orig = strtoupper(input('original_code'));
        $existing = $orig !== '' ? currency_by_code($orig) : null;
        $code = $existing ? $existing['code'] : strtoupper(preg_replace('/[^A-Za-z]/', '', input('code')));
        $isBase = $existing && (int) $existing['is_base'];
        $d = [
            'name' => mb_substr(input('name'), 0, 60),
            'symbol' => mb_substr(input('symbol'), 0, 8),
            'symbol_position' => input('symbol_position') === 'after' ? 'after' : 'before',
            'decimals' => input_int('decimals') === 0 ? 0 : 2,
            'rate_to_base' => $isBase ? 1 : round((float) input('rate_to_base'), 6),
            'rounding' => in_array(input('rounding'), ['none', 'whole', 'ninety_nine'], true) ? input('rounding') : 'whole',
            'is_active' => $isBase ? 1 : (input_bool('is_active') ? 1 : 0),
            'sort_order' => input_int('sort_order'),
        ];
        $cc = [];
        foreach (array_unique(array_filter(preg_split('/[\s,]+/', strtoupper(input('countries'))))) as $c) {
            if (!preg_match('/^[A-Z]{2}$/', $c)) {
                $errors[] = 'Country codes must be two letters (e.g. US, GB): ' . $c;
            } else {
                $cc[] = $c;
            }
        }
        $d['countries'] = implode(',', $cc) ?: null;
        if (!preg_match('/^[A-Z]{3}$/', $code)) {
            $errors[] = 'Currency code must be three letters (ISO 4217, e.g. USD).';
        }
        if ($d['name'] === '' || $d['symbol'] === '') {
            $errors[] = 'Name and symbol are required.';
        }
        if (!$isBase && $d['rate_to_base'] <= 0) {
            $errors[] = 'Exchange rate must be greater than zero.';
        }
        if (!$existing && currency_by_code($code)) {
            $errors[] = 'That currency already exists.';
        }
        // A country may belong to one currency only.
        foreach (currencies(false) as $other) {
            if ($other['code'] === $code) {
                continue;
            }
            $dup = array_intersect($cc, array_filter(explode(',', (string) $other['countries'])));
            if ($dup) {
                $errors[] = implode(', ', $dup) . ' already uses ' . $other['code'] . '. Remove it there first.';
            }
        }
        if (!$errors) {
            if ($existing) {
                db_update('currencies', $d, 'code = ?', [$code]);
            } else {
                db_insert('currencies', $d + ['code' => $code, 'is_base' => 0]);
            }
            if ($isBase) {
                // Keep the legacy settings in step (used by emails/tools before the upgrade).
                save_setting('currency_code', $code, 'general');
                save_setting('currency_symbol', $d['symbol'], 'general');
                save_setting('currency_position', $d['symbol_position'], 'general');
                save_setting('currency_decimals', (string) $d['decimals'], 'general');
            }
            audit_log('currency_saved', 'currency', null, ['code' => $code, 'rate' => $d['rate_to_base'], 'active' => $d['is_active']]);
            flash('success', $code . ' saved.');
            redirect(admin_url('currencies'));
        }
    }
    if ($action === 'delete') {
        $c = currency_by_code(input('code'));
        if (!$c || (int) $c['is_base']) {
            flash('error', 'The base currency cannot be deleted.');
        } elseif ((int) db_val('SELECT COUNT(*) FROM orders WHERE currency = ?', [$c['code']])) {
            flash('error', $c['code'] . ' has orders, so it cannot be deleted. Switch it off instead.');
        } else {
            db_exec('DELETE FROM currencies WHERE code = ?', [$c['code']]);
            audit_log('currency_deleted', 'currency', null, ['code' => $c['code']]);
            flash('success', $c['code'] . ' deleted, with its product prices.');
        }
        redirect(admin_url('currencies'));
    }
}

$list = currencies(false);
$base = base_currency();
$editCode = strtoupper(input('edit', '', 'get'));
$edit = $editCode === 'NEW' ? ['code' => '', 'name' => '', 'symbol' => '', 'symbol_position' => 'before', 'decimals' => 2, 'rate_to_base' => '', 'rounding' => 'whole', 'countries' => '', 'is_base' => 0, 'is_active' => 1, 'sort_order' => 50]
    : ($editCode !== '' ? currency_by_code($editCode) : null);
if ($errors && is_post()) {
    $edit = ['code' => input('code') ?: input('original_code'), 'is_base' => 0] + $_POST;
}
$manual = [];
foreach (db_all('SELECT currency, COUNT(*) n FROM product_prices GROUP BY currency') as $r) {
    $manual[$r['currency']] = (int) $r['n'];
}
$sample = (float) (db_val("SELECT regular_price FROM products WHERE status = 'published' ORDER BY id LIMIT 1") ?: 5000);
admin_header('Currencies & country prices', 'currencies');
?>
<?php foreach ($errors as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
<div class="row g-3">
  <div class="col-xl-8">
    <div class="card mb-3">
      <div class="card-header d-flex justify-content-between align-items-center"><span>Currencies</span><a class="btn btn-sm btn-primary" href="<?= e(admin_url('currencies', ['edit' => 'new'])) ?>"><i class="bi bi-plus-lg"></i> Add currency</a></div>
      <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>Currency</th><th>Countries</th><th class="text-end">1 unit =</th><th>Rounding</th><th class="text-end">Example</th><th>Own prices</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($list as $c): ?>
          <tr>
            <td><strong><?= e($c['code']) ?></strong> <span class="text-muted"><?= e($c['symbol']) ?></span><br><small class="text-muted"><?= e($c['name']) ?><?= (int) $c['is_base'] ? ' · base' : '' ?></small></td>
            <td><small><?= (int) $c['is_base'] && !$c['countries'] ? 'PK' : e(str_replace(',', ', ', (string) $c['countries'])) ?></small></td>
            <td class="text-end"><?= (int) $c['is_base'] ? '—' : e(money($c['rate_to_base'], $base['code'])) ?></td>
            <td><small><?= e(['none' => 'Exact', 'whole' => 'Whole number', 'ninety_nine' => 'Ends in .99'][$c['rounding']]) ?></small></td>
            <td class="text-end"><small><?= e(money($sample, $base['code'])) ?> → <?= e(money(convert_price($sample, $c), $c['code'])) ?></small></td>
            <td><small><?= (int) ($manual[$c['code']] ?? 0) ?> product<?= ($manual[$c['code']] ?? 0) === 1 ? '' : 's' ?></small></td>
            <td><?= (int) $c['is_active'] || (int) $c['is_base'] ? '<span class="badge text-bg-success">On</span>' : '<span class="badge text-bg-secondary">Off</span>' ?></td>
            <td class="text-end text-nowrap">
              <a class="btn btn-sm btn-outline-secondary" href="<?= e(admin_url('currencies', ['edit' => $c['code']])) ?>">Edit</a>
              <?php if (!(int) $c['is_base']): ?>
                <form method="post" class="d-inline" data-confirm="Delete <?= e($c['code']) ?> and its product prices?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="code" value="<?= e($c['code']) ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <div class="card-body small text-muted border-top">
        Prices, delivery rates and coupon amounts are entered in <strong><?= e($base['code']) ?></strong>. Other currencies are converted with the rate here, unless a product has its own price for that currency
        (set on the product's page under <em>Prices by currency</em>). Exchange rates are <strong>not</strong> updated automatically — review them regularly.
      </div>
    </div>

    <?php if ($edit): $isBase = (int) ($edit['is_base'] ?? 0); ?>
    <div class="card mb-3" id="edit"><div class="card-header"><?= $editCode === 'NEW' || ($errors && !input('original_code')) ? 'Add currency' : 'Edit ' . e($edit['code']) ?></div><div class="card-body">
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="original_code" value="<?= e($editCode === 'NEW' ? '' : ($edit['code'] ?? '')) ?>">
        <div class="row">
          <div class="col-md-3"><?= f_text('code', 'Code (ISO)', $edit['code'] ?? '', ['maxlength' => 3, 'required' => true, 'readonly' => $editCode !== 'NEW' && !($errors && !input('original_code')), 'placeholder' => 'USD']) ?></div>
          <div class="col-md-5"><?= f_text('name', 'Name', $edit['name'] ?? '', ['maxlength' => 60, 'required' => true, 'placeholder' => 'US Dollar']) ?></div>
          <div class="col-md-2"><?= f_text('symbol', 'Symbol', $edit['symbol'] ?? '', ['maxlength' => 8, 'required' => true, 'placeholder' => 'US$']) ?></div>
          <div class="col-md-2"><?= f_select('symbol_position', 'Symbol', ['before' => 'Before', 'after' => 'After'], $edit['symbol_position'] ?? 'before') ?></div>
          <?php if (!$isBase): ?>
            <div class="col-md-4"><?= f_number('rate_to_base', '1 ' . ($edit['code'] ?: 'unit') . ' = how many ' . $base['code'] . '?', $edit['rate_to_base'] ?? '', ['min' => '0.000001', 'step' => 'any', 'required' => true], 'E.g. if 1 USD = 280 PKR, enter 280.') ?></div>
          <?php endif; ?>
          <div class="col-md-4"><?= f_select('rounding', 'Rounding of converted prices', ['whole' => 'Whole number (40)', 'ninety_nine' => 'Ends in .99 (39.99)', 'none' => 'Exact (39.64)'], $edit['rounding'] ?? 'whole') ?></div>
          <div class="col-md-2"><?= f_select('decimals', 'Decimals', ['2' => '2', '0' => '0'], (string) ($edit['decimals'] ?? 2)) ?></div>
          <div class="col-md-2"><?= f_number('sort_order', 'Order', $edit['sort_order'] ?? 0, ['step' => 1]) ?></div>
          <div class="col-12"><?= f_text('countries', 'Countries that see this currency automatically', str_replace(',', ', ', (string) ($edit['countries'] ?? '')), ['placeholder' => 'US, PR'], 'Two-letter country codes, comma separated (US, CA, AE, GB, SA, QA…). Visitors from other countries see the fallback currency set on the right.') ?></div>
          <?php if (!$isBase): ?><div class="col-12"><?= f_check('is_active', 'Active (shown on the store)', (int) ($edit['is_active'] ?? 1)) ?></div><?php endif; ?>
        </div>
        <?= f_submit('Save currency') ?> <a class="btn btn-link" href="<?= e(admin_url('currencies')) ?>">Cancel</a>
      </form>
    </div></div>
    <?php endif; ?>
  </div>

  <div class="col-xl-4">
    <div class="card mb-3"><div class="card-header">Visitor currency</div><div class="card-body">
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="settings">
        <?= f_check('currency_auto_detect', 'Detect the visitor\'s country and show their currency', setting_bool('currency_auto_detect', true)) ?>
        <?= f_select('currency_fallback', 'Currency for other countries', array_map(fn($c) => $c['code'] . ' — ' . $c['name'], currencies()), setting('currency_fallback', 'USD'), [], 'Used for visitors from a country not listed under any currency. Pakistani visitors and search engines always see ' . $base['code'] . '.') ?>
        <?= f_check('currency_switcher', 'Show a currency selector in the header', setting_bool('currency_switcher', true), 'A visitor\'s own choice always wins over detection.') ?>
        <?= f_select('geo_lookup_service', 'How to find the visitor\'s country', ['none' => 'Visitor\'s IP address, using the built-in IP database (recommended)', 'ipapi' => 'Built-in IP database, then ask ipapi.co if it has no answer'], setting('geo_lookup_service', 'none'), [], 'The country is looked up from the visitor\'s IP address in a database stored on your own server (no data is sent anywhere). If the site is behind Cloudflare, its country header is used first. Visitors whose country can\'t be found see ' . $base['code'] . '. The ipapi.co option sends unmatched IP addresses to ipapi.co (about 1,000 free lookups a day); mention it in your privacy policy if you turn it on.') ?>
        <?= f_submit() ?>
      </form>
      <hr>
      <p class="small mb-1"><strong>Detected for you now:</strong> <?= e(detect_country() ?: 'unknown') ?> → <?= e(currency_for_country(detect_country())['code']) ?></p>
      <p class="small text-muted mb-0">Payments: Cash on delivery, JazzCash and Easypaisa only accept <?= e($base['code']) ?>. Orders in other currencies use <a href="<?= e(admin_url('payments')) ?>">Bank transfer / payment link</a>. Delivery abroad needs an international zone in <a href="<?= e(admin_url('shipping')) ?>">Shipping</a>.</p>
    </div></div>
  </div>
</div>
<?php admin_footer();
