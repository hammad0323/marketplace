<?php
require __DIR__ . '/includes/init.php';
admin_require('settings');
$groups = [
    'Store information' => [
        'site_name' => ['Store name', 'text'], 'site_tagline' => ['Tagline', 'text'], 'store_phone' => ['Phone', 'text'], 'store_whatsapp' => ['WhatsApp number', 'text'],
        'store_email' => ['Email', 'email'], 'store_address' => ['Address', 'text'], 'store_city' => ['City', 'text'], 'opening_hours' => ['Opening hours (display)', 'text'],
        'store_lat' => ['Map latitude', 'text'], 'store_lng' => ['Map longitude', 'text'], 'announcement' => ['Announcement bar text', 'text'],
    ],
    'Social links' => ['facebook_url' => ['Facebook URL', 'url'], 'instagram_url' => ['Instagram URL', 'url'], 'youtube_url' => ['YouTube URL', 'url'], 'tiktok_url' => ['TikTok URL', 'url']],
    'Orders & inventory' => [
        'order_prefix' => ['Order number prefix', 'text'], 'currency_symbol' => ['Currency symbol', 'text'], 'products_per_page' => ['Products per page', 'number'],
        'stock_policy' => ['When to deduct stock', 'select', ['placed' => 'When the order is placed (recommended)', 'confirmed' => 'When the order is confirmed', 'completed' => 'When the order is completed']],
    ],
    'Product display' => [
        'default_product_sort' => ['Default product sorting on shop, category & brand pages', 'select', [
            'manual' => 'Recommended (your display order from Sort Products)', 'popular' => 'Popularity (best sellers first)', 'newest' => 'Newest first',
            'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low', 'name' => 'Name A-Z', 'discount' => 'Biggest discount first']],
    ],
    'WhatsApp ordering' => [
        'whatsapp_order_enabled' => ['Show "Order on WhatsApp" button on product pages', 'bool'],
        'whatsapp_order_number' => ['WhatsApp number that receives orders (e.g. 03001234567)', 'text'],
        'whatsapp_order_message' => ['First line of the message', 'text'],
    ],
    'Monthly Rashan' => ['rashan_title' => ['Page title', 'text'], 'rashan_intro' => ['Intro text', 'textarea'], 'rashan_default_budget' => ['Default monthly budget', 'number']],
    'Notifications' => [
        'notify_email' => ['Send new-order emails to', 'email'], 'notify_whatsapp' => ['Send new-order WhatsApp to (number)', 'text'],
        'whatsapp_enabled' => ['Enable WhatsApp Cloud API sending', 'bool'], 'whatsapp_customer_updates' => ['Send order status updates to customers on WhatsApp', 'bool'],
    ],
    'Receipts & invoices' => ['pos_receipt_footer' => ['POS receipt footer', 'textarea'], 'invoice_footer' => ['Invoice footer', 'textarea']],
];
if (is_post() && input('act') === 'test_email') {
    csrf_check();
    $to = input('test_to');
    $ok = send_email($to, 'Test email from ' . setting('site_name', 'Fahim Store'), '<p>This is a test email from your store. If you can read this, customer emails are working.</p><p>Sent ' . e(date('d M Y h:i A')) . ' from ' . e(mail_from()) . '</p>');
    flash($ok ? 'success' : 'danger', $ok
        ? 'Test email handed to the mail server for ' . $to . '. If it does not arrive in a few minutes, check the spam folder and see the delivery tips below.'
        : 'Sending failed: ' . mail_last_error());
    redirect('admin/settings.php#email');
}
if (is_post()) {
    csrf_check();
    foreach ($groups as $fields) {
        foreach ($fields as $k => $f) {
            if ($f[1] === 'bool') setting_set($k, input_int($k));
            elseif ($f[1] === 'select') { if (isset($f[2][input($k)])) setting_set($k, input($k)); }
            elseif ($f[1] === 'number') setting_set($k, (string) max(0, input_float($k, 0.0) + 0));
            else setting_set($k, input($k));
        }
    }
    cache_clear();
    flash('success', 'Settings saved.');
    redirect('admin/settings.php');
}
admin_header('Website Settings', 'settings');
?>
<form method="post"><?= csrf_field() ?>
<div class="row g-3">
<?php foreach ($groups as $title => $fields): ?>
  <div class="col-lg-6"><div class="card h-100"><div class="card-header"><?= e($title) ?></div><div class="card-body">
  <?php foreach ($fields as $k => $f):
    if ($f[1] === 'bool') echo af_check($k, $f[0], setting($k) === '1');
    elseif ($f[1] === 'select') echo af_select($k, $f[0], $f[2], setting($k, array_key_first($f[2])), [], $k === 'stock_policy' ? 'Stock is always validated at checkout. Cancelling an order returns deducted stock automatically.' : ($k === 'default_product_sort' ? 'Customers can still change the sort themselves. Arrange the order in <a href="' . aurl('product-sort.php') . '">Sort Products</a> or with the "Order" column in Products → Bulk edit.' : ''));
    elseif ($f[1] === 'textarea') echo af_textarea($k, $f[0], setting($k), ['rows' => 2]);
    else echo af_text($k, $f[0], setting($k), ['type' => $f[1]]);
  endforeach; ?>
  <?php if ($title === 'Notifications'): ?><div class="small text-muted">API credentials (SMTP, WhatsApp token &amp; phone ID) are stored in <code>includes/config.php</code> — never in the database. Status: email <?= SMTP_HOST ? '<span class="text-success">SMTP configured</span>' : 'using PHP mail()' ?> · WhatsApp API <?= WHATSAPP_TOKEN ? '<span class="text-success">configured</span>' : '<span class="text-warning">not configured</span>' ?>.</div><?php endif; ?>
  </div></div></div>
<?php endforeach; ?>
</div>
<div class="mt-3"><button class="btn btn-brand btn-lg">Save settings</button></div>
</form>

<form method="post" class="card mt-4" id="email" style="max-width:820px"><div class="card-header">Test customer email</div><div class="card-body">
  <?= csrf_field() ?><input type="hidden" name="act" value="test_email">
  <div class="d-flex gap-2"><input type="email" name="test_to" class="form-control" placeholder="Your Gmail or any customer-style address" required aria-label="Test email address"><button class="btn btn-outline-brand text-nowrap">Send test</button></div>
  <p class="small text-muted mt-2 mb-1">Emails are sent from <strong><?= e(mail_from()) ?></strong> using <?= SMTP_HOST ? 'SMTP (' . e(SMTP_HOST) . ')' : 'PHP mail()' ?>.</p>
  <ul class="small text-muted mb-0">
    <li>Customers only get emails when they enter an email address at checkout (it is optional). The order page shows whether each email was sent or failed.</li>
    <li>If test emails reach your own mailbox but not Gmail/Yahoo: create a mailbox like <code>orders@<?= e(preg_replace('/^www\./', '', (string) parse_url(site_origin(), PHP_URL_HOST))) ?></code> in cPanel → Email Accounts and put it in <code>includes/config.local.php</code> as SMTP (most reliable), and make sure cPanel → <strong>Email Deliverability</strong> shows SPF and DKIM as valid.</li>
  </ul>
</div></form>
<?php admin_footer();
