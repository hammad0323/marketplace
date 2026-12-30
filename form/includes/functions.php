<?php
/**
 * Core helper functions: database, output escaping, settings, CSRF,
 * sessions, flash messages, public form tokens and rate limiting.
 */

/* ------------------------------------------------------------------
 * Database (MySQLi, prepared statements only)
 * ------------------------------------------------------------------ */

function db()
{
    global $DB;
    return $DB;
}

function db_connect(array $cfg)
{
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $link = mysqli_init();
    mysqli_real_connect($link, $cfg['db_host'], $cfg['db_user'], $cfg['db_pass'], $cfg['db_name'], (int) $cfg['db_port']);
    mysqli_set_charset($link, 'utf8mb4');
    mysqli_query($link, "SET time_zone = '" . date('P') . "'");
    return $link;
}

/** Prepare + bind + execute. Types are detected automatically. */
function db_run($sql, array $params = [])
{
    $stmt = mysqli_prepare(db(), $sql);
    if ($params) {
        $types = '';
        $vals = [];
        foreach ($params as $p) {
            if (is_bool($p)) {
                $p = $p ? 1 : 0;
            }
            $types .= is_int($p) ? 'i' : (is_float($p) ? 'd' : 's');
            $vals[] = $p;
        }
        mysqli_stmt_bind_param($stmt, $types, ...$vals);
    }
    mysqli_stmt_execute($stmt);
    return $stmt;
}

function db_all($sql, array $params = [])
{
    $stmt = db_run($sql, $params);
    $res = mysqli_stmt_get_result($stmt);
    $rows = $res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : [];
    mysqli_stmt_close($stmt);
    return $rows;
}

function db_row($sql, array $params = [])
{
    $rows = db_all($sql, $params);
    return $rows ? $rows[0] : null;
}

function db_val($sql, array $params = [])
{
    $row = db_row($sql, $params);
    return $row ? reset($row) : null;
}

/** Execute INSERT/UPDATE/DELETE. Returns insert id for inserts, affected rows otherwise. */
function db_exec($sql, array $params = [])
{
    $stmt = db_run($sql, $params);
    $id = mysqli_stmt_insert_id($stmt);
    $affected = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);
    return $id ?: $affected;
}

function db_begin()
{
    mysqli_begin_transaction(db());
}

function db_commit()
{
    mysqli_commit(db());
}

function db_rollback()
{
    try {
        mysqli_rollback(db());
    } catch (Throwable $e) {
    }
}

/** Build "?,?,?" for IN() clauses. */
function db_in(array $items)
{
    return implode(',', array_fill(0, max(1, count($items)), '?'));
}

/* ------------------------------------------------------------------
 * Output / URL helpers
 * ------------------------------------------------------------------ */

function e($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url($path = '')
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function asset($path)
{
    $file = APP_ROOT . '/assets/' . ltrim($path, '/');
    $v = is_file($file) ? filemtime($file) : '1';
    return url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

function redirect($path)
{
    if (!preg_match('#^https?://#', $path)) {
        $path = url($path);
    }
    header('Location: ' . $path);
    exit;
}

function json_out(array $data, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function slugify($text)
{
    $text = strtolower(trim((string) $text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    $text = trim($text, '-');
    return $text !== '' ? substr($text, 0, 80) : 'form';
}

function keyify($text)
{
    $text = strtolower(trim((string) $text));
    $text = preg_replace('/[^a-z0-9]+/', '_', $text);
    $text = trim($text, '_');
    if ($text === '' || ctype_digit($text[0])) {
        $text = 'field_' . $text;
    }
    return substr($text, 0, 60);
}

function client_ip()
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

function is_post()
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function post($key, $default = '')
{
    return isset($_POST[$key]) ? (is_array($_POST[$key]) ? $_POST[$key] : trim((string) $_POST[$key])) : $default;
}

function get($key, $default = '')
{
    return isset($_GET[$key]) ? (is_array($_GET[$key]) ? $default : trim((string) $_GET[$key])) : $default;
}

function fmt_date($dt, $withTime = true)
{
    if (!$dt) {
        return '';
    }
    $fmt = setting('date_format', 'd M Y');
    return date($fmt . ($withTime ? ' H:i' : ''), strtotime($dt));
}

/** Format a stored value (JSON arrays become comma lists). */
function format_value($v)
{
    if ($v === null) {
        return '';
    }
    if (is_array($v)) {
        return implode(', ', $v);
    }
    $v = (string) $v;
    if ($v !== '' && $v[0] === '[') {
        $arr = json_decode($v, true);
        if (is_array($arr)) {
            return implode(', ', $arr);
        }
    }
    return $v;
}

function log_error($msg)
{
    @file_put_contents(APP_ROOT . '/logs/error.log', '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL, FILE_APPEND);
}

/** Allow-list HTML sanitizer for rich text (editor content). */
function sanitize_html($html)
{
    $html = (string) $html;
    if (trim($html) === '') {
        return '';
    }
    $allowed = ['p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'a', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'blockquote', 'span', 'div', 'hr', 'img', 'table', 'thead', 'tbody', 'tr', 'td', 'th', 'sub', 'sup', 'small', 'code', 'pre'];
    $allowedAttr = ['href', 'target', 'rel', 'src', 'alt', 'title', 'style', 'class', 'width', 'height', 'colspan', 'rowspan'];

    if (!class_exists('DOMDocument')) {
        $clean = strip_tags($html, '<' . implode('><', $allowed) . '>');
        $clean = preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean);
        return preg_replace('/(href|src)\s*=\s*(["\'])\s*(javascript|vbscript|data):[^"\']*\2/i', '$1="#"', $clean);
    }

    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><div id="__root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    $root = $doc->getElementById('__root');
    if (!$root) {
        return e(strip_tags($html));
    }
    $walk = function ($node) use (&$walk, $allowed, $allowedAttr) {
        for ($i = $node->childNodes->length - 1; $i >= 0; $i--) {
            $child = $node->childNodes->item($i);
            if ($child->nodeType === XML_ELEMENT_NODE) {
                $tag = strtolower($child->nodeName);
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'link', 'meta'], true)) {
                    $node->removeChild($child);
                    continue;
                }
                if (!in_array($tag, $allowed, true)) {
                    $walk($child);
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                    continue;
                }
                for ($a = $child->attributes->length - 1; $a >= 0; $a--) {
                    $attr = $child->attributes->item($a);
                    $name = strtolower($attr->nodeName);
                    $val = $attr->nodeValue;
                    if (!in_array($name, $allowedAttr, true)) {
                        $child->removeAttribute($attr->nodeName);
                        continue;
                    }
                    if (in_array($name, ['href', 'src'], true) && preg_match('/^\s*(javascript|vbscript|data):/i', $val)) {
                        $child->removeAttribute($attr->nodeName);
                    }
                    if ($name === 'style' && preg_match('/expression|javascript|url\s*\(/i', $val)) {
                        $child->removeAttribute($attr->nodeName);
                    }
                }
                if ($tag === 'a' && $child->getAttribute('target') === '_blank') {
                    $child->setAttribute('rel', 'noopener noreferrer');
                }
                $walk($child);
            } elseif ($child->nodeType === XML_COMMENT_NODE) {
                $node->removeChild($child);
            }
        }
    };
    $walk($root);
    $out = '';
    foreach ($root->childNodes as $c) {
        $out .= $doc->saveHTML($c);
    }
    return $out;
}

/* ------------------------------------------------------------------
 * Settings (key/value table)
 * ------------------------------------------------------------------ */

function settings_defaults()
{
    return [
        'site_name'      => 'Form Portal',
        'admin_email'    => '',
        'mail_from'      => '',
        'pretty_urls'    => '1',
        'rate_limit'     => '10',
        'ticket_pad'     => '4',
        'date_format'    => 'd M Y',
        'timezone'       => 'UTC',
        'per_page'       => '25',
        'prebuilt_seeded' => '0',
        // payment gateways
        'paypal_mode'        => 'sandbox',
        'paypal_client_id'   => '',
        'paypal_secret'      => '',
        'stripe_secret_key'  => '',
        'stripe_webhook_secret' => '',
        'moneris_mode'        => 'qa',
        'moneris_store_id'    => '',
        'moneris_api_token'   => '',
        'moneris_checkout_id' => '',
        'bank_details'       => "Bank: Your Bank Name\nAccount title: Your Organisation\nAccount number / IBAN: 0000 0000 0000\nSWIFT / Sort code: XXXX\nPlease use your Submission ID as the payment reference.",
        'cheque_details'     => "Please make your cheque payable to \"Your Organisation\" and post it to:\nYour address line 1\nCity, Postcode\nWrite your Submission ID on the back of the cheque.",
    ];
}

function setting($key, $default = null)
{
    static $cache = null;
    if ($key === '__flush') {
        $cache = null;
        return null;
    }
    if ($cache === null) {
        $cache = settings_defaults();
        try {
            foreach (db_all('SELECT setting_key, setting_value FROM settings') as $r) {
                $cache[$r['setting_key']] = $r['setting_value'];
            }
        } catch (Throwable $e) {
        }
    }
    return array_key_exists($key, $cache) ? $cache[$key] : $default;
}

function set_setting($key, $value)
{
    db_exec('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)', [$key, (string) $value]);
    setting('__flush');
}

/* ------------------------------------------------------------------
 * Sessions, auth, CSRF, flash
 * ------------------------------------------------------------------ */

function start_session()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $path = parse_url(BASE_URL, PHP_URL_PATH) ?: '/';
    session_name('FBSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => rtrim($path, '/') . '/',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

function current_admin()
{
    start_session();
    if (empty($_SESSION['admin_id'])) {
        return null;
    }
    // idle timeout: 2 hours
    if (!empty($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > 7200) {
        $_SESSION = [];
        session_destroy();
        return null;
    }
    $_SESSION['last_seen'] = time();
    static $admin = null;
    if ($admin === null) {
        $admin = db_row('SELECT id, name, username, email FROM admins WHERE id = ?', [(int) $_SESSION['admin_id']]);
    }
    return $admin;
}

function require_admin($ajax = false)
{
    $admin = current_admin();
    if (!$admin) {
        if ($ajax) {
            json_out(['ok' => false, 'message' => 'Your session has expired. Please log in again.'], 401);
        }
        redirect('admin/login.php');
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    return $admin;
}

function csrf_token()
{
    start_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check($ajax = false)
{
    start_session();
    $token = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (empty($_SESSION['csrf']) || !is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
        if ($ajax) {
            json_out(['ok' => false, 'message' => 'Security token expired. Please reload the page.'], 419);
        }
        http_response_code(419);
        exit('Security token expired. Please go back and reload the page.');
    }
}

function flash($type, $msg)
{
    start_session();
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function take_flashes()
{
    start_session();
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ------------------------------------------------------------------
 * Public form tokens (stateless, work inside cross-site iframes)
 * ------------------------------------------------------------------ */

function app_secret()
{
    global $CONFIG;
    if (!empty($CONFIG['app_secret'])) {
        return $CONFIG['app_secret'];
    }
    return hash('sha256', $CONFIG['db_name'] . '|' . $CONFIG['db_user'] . '|' . $CONFIG['db_pass'] . '|' . __FILE__);
}

function form_token_make($formId)
{
    $payload = (int) $formId . '|' . time() . '|' . bin2hex(random_bytes(12));
    $sig = hash_hmac('sha256', $payload, app_secret());
    return rtrim(strtr(base64_encode($payload), '+/', '-_'), '=') . '.' . $sig;
}

/** Returns the nonce on success, or false. */
function form_token_verify($token, $formId, $maxAge = 172800)
{
    if (!is_string($token) || strpos($token, '.') === false) {
        return false;
    }
    list($b64, $sig) = explode('.', $token, 2);
    $payload = base64_decode(strtr($b64, '-_', '+/'));
    if (!$payload || !hash_equals(hash_hmac('sha256', $payload, app_secret()), $sig)) {
        return false;
    }
    $parts = explode('|', $payload);
    if (count($parts) !== 3 || (int) $parts[0] !== (int) $formId) {
        return false;
    }
    $age = time() - (int) $parts[1];
    if ($age < 1 || $age > $maxAge) {
        return false;
    }
    return $parts[2];
}

/* ------------------------------------------------------------------
 * Rate limiting
 * ------------------------------------------------------------------ */

function rate_hits($action, $minutes, $identifier = '')
{
    return (int) db_val(
        'SELECT COUNT(*) FROM rate_limits WHERE action = ? AND ip = ? AND identifier = ? AND created_at > (NOW() - INTERVAL ? MINUTE)',
        [$action, client_ip(), (string) $identifier, (int) $minutes]
    );
}

function rate_hit($action, $identifier = '')
{
    db_exec('INSERT INTO rate_limits (action, identifier, ip, created_at) VALUES (?, ?, ?, NOW())', [$action, (string) $identifier, client_ip()]);
    if (mt_rand(1, 50) === 1) {
        db_exec('DELETE FROM rate_limits WHERE created_at < (NOW() - INTERVAL 1 DAY)');
    }
}

function rate_clear($action, $identifier = '')
{
    db_exec('DELETE FROM rate_limits WHERE action = ? AND ip = ? AND identifier = ?', [$action, client_ip(), (string) $identifier]);
}

/* ------------------------------------------------------------------
 * Activity log
 * ------------------------------------------------------------------ */

function log_submission($submissionId, $action, $details = '')
{
    $adminId = !empty($_SESSION['admin_id']) ? (int) $_SESSION['admin_id'] : null;
    db_exec(
        'INSERT INTO submission_logs (submission_id, admin_id, action, details, ip, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
        [$submissionId ? (int) $submissionId : null, $adminId, $action, $details, client_ip()]
    );
}

/* ------------------------------------------------------------------
 * Mail
 * ------------------------------------------------------------------ */

function send_mail($to, $subject, $html)
{
    if (!$to || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $from = setting('mail_from') ?: ('no-reply@' . preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? 'localhost'));
    $site = setting('site_name', 'Form Portal');
    $headers = [
        'MIME-Version: 1.0',
        'Content-type: text/html; charset=UTF-8',
        'From: ' . mb_encode_mimeheader($site) . ' <' . $from . '>',
    ];
    $subject = mb_encode_mimeheader($subject);
    return @mail($to, $subject, $html, implode("\r\n", $headers));
}

/* ------------------------------------------------------------------
 * Forms
 * ------------------------------------------------------------------ */

function form_settings_defaults()
{
    return [
        'submit_text'      => 'Submit',
        'success_message'  => '<p>Thank you! Your registration has been submitted successfully.</p>',
        'redirect_url'     => '',
        // confirmation screen after submit
        'success_footer'   => '',          // closing text under the payment-method description
        'success_icon'     => '1',         // round check mark above the message
        'show_reference'   => '1',         // "Reference: FB-000123"
        'show_home_button' => '0',         // "Return to Homepage" button
        'home_url'         => '',          // empty = your website's main address
        'home_button_text' => 'Return to Homepage',
        'pay_button_text'  => 'Proceed to Payment',
        'show_again_button' => '0',        // "Register More Tickets" / "Submit another response" (reloads the form)
        'again_button_text' => 'Submit Another Response',
        'success_icon_style' => 'solid',   // solid | outline
        'success_icon_color' => '',        // empty = button colour
        'start_at'         => '',
        'end_at'           => '',
        'max_submissions'  => '',
        'closed_message'   => 'This form is currently not accepting submissions.',
        'notify_admin'     => '1',
        'notify_email'     => '',
        'notify_submitter' => '0',
        'ticket_display'   => 'disable',   // hide | disable
        'show_title'       => '0',
        'custom_css'       => '',
        'header_html'      => '',
        'footer_html'      => '',
        'logo'             => '',
        'design'           => design_defaults(),
        'payment'          => payment_form_defaults(),
    ];
}

function payment_form_defaults()
{
    return [
        'enabled'     => '0',
        'currency'    => 'USD',
        'base_amount' => '0',
        'per_member'  => '0',
        'methods'     => ['stripe', 'paypal', 'bank', 'cheque'],
        'options'     => [],
        'amount_source' => 'calculated',   // calculated | field
        'amount_field'  => '',
        'min_amount'    => '',
        'title'       => 'Payment',
        'description' => '',
        'item_name'   => '',
    ];
}

function design_defaults()
{
    return [
        'form_width'     => '1000',
        'page_bg'        => '#ffffff',
        'form_bg'        => '#ffffff',
        'text_color'     => '#1a1a1a',
        'label_color'    => '#1a1a1a',
        'primary'        => '#011E5B',
        'primary_hover'  => '#00143f',
        'button_text'    => '#ffffff',
        'border_color'   => '#d5d5d5',
        'border_radius'  => '15',
        'field_spacing'  => '20',
        'label_position' => 'top',     // top | left | hidden
        'font_size'      => '16',
        'font_family'    => 'Helvetica, Arial, sans-serif',
        'note_color'     => '#e53935',
        'required_color' => '#e53935',
        'form_padding'   => '30',
        'form_shadow'    => '0',
        // fields
        'field_height'   => '52',
        'field_padding_x' => '22',
        'column_gap'     => '20',
        'label_font_size' => '16',
        'heading_color'  => '#011E5B',
        'heading_size'   => '24',
        'heading_weight' => '700',
        'heading_style'  => 'normal',
        'heading_transform' => 'none',   // none | uppercase
        'heading_align'  => 'left',
        'title_color'    => '#1a1a1a',
        'title_size'     => '28',
        'title_weight'   => '700',
        'title_align'    => 'left',
        'success_heading_color' => '',   // empty = heading colour
        'success_heading_size'  => '23',
        'success_heading_weight' => '700',
        // confirmation box & text
        'success_border'      => '0',      // 1 = thin border around the confirmation
        'success_padding'     => '30',
        'success_text_size'   => '16',
        'success_text_weight' => '400',
        'success_text_color'  => '#1a1a1a',
        'success_line_height' => '1.5',
        'success_para_gap'    => '10',     // space between paragraphs (px)
        'success_footer_size' => '18',     // closing text, e.g. Jazakum Allahu Khayran!
        'success_footer_weight' => '700',
        'success_footer_color' => '',      // empty = confirmation heading colour
        // submit button
        'button_height'  => '66',
        'button_width'   => '100',   // percent of the form width
        'button_font_size' => '18',
        'button_radius'  => '15',
        'button_align'   => 'center',
        'button_weight'  => '600',
        'button_uppercase' => '0',
        // add-members button
        'add_button_height' => '56',
        'add_button_width'  => '28',
        'add_button_font_size' => '13',
        'add_button_weight'    => '700',
        'add_button_letter_spacing' => '3',
        'add_button_uppercase' => '1',
        'add_button_radius'    => '12',
        'add_button_margin_top' => '16',
        'add_button_margin_bottom' => '0',
        'add_button_position'      => 'outside', // outside | inside the members box
        // submit button typography / spacing
        'button_letter_spacing' => '0',
        'button_font_family'    => '',
        'button_font_style'     => 'normal',
        'submit_margin_top'     => '40',
        // additional members (repeater) box
        'members_bg'          => '#f3f6fb',
        'members_full_width'  => '1',     // 1 = edge to edge of the form box
        'members_padding_y'   => '24',
        'members_padding_x'   => '30',
        'members_margin_top'  => '10',
        'members_margin_bottom' => '0',
        'members_radius'      => '0',
        'members_row_gap'     => '18',
        'member_card_padding' => '16',    // phones: padding inside each member card
        // field notes
        'textarea_height' => '120',
        // input field colours
        'input_bg'           => '#ffffff',
        'input_text_color'   => '#1a1a1a',
        'placeholder_color'  => '#9a9a9a',
        'focus_color'        => '',        // empty = button / accent colour
        'input_border_width' => '1',
        'members_input_bg'   => '',        // empty = same as input background
        'note_size'   => '17',
        'note_weight' => '400',
        'note_style'  => 'normal',
        'note_margin_top' => '14',
    ];
}

function form_settings(array $form)
{
    $s = json_decode($form['settings'] ?? '', true);
    if (!is_array($s)) {
        $s = [];
    }
    $defaults = form_settings_defaults();
    $out = array_merge($defaults, $s);
    $out['design'] = array_merge($defaults['design'], is_array($s['design'] ?? null) ? $s['design'] : []);
    $out['payment'] = array_merge($defaults['payment'], is_array($s['payment'] ?? null) ? $s['payment'] : []);
    if (!is_array($out['payment']['methods'])) {
        $out['payment']['methods'] = [];
    }
    return $out;
}

function form_public_url(array $form, $embed = false)
{
    if (setting('pretty_urls', '1') === '1') {
        return url(($embed ? 'embed/' : 'f/') . $form['slug']);
    }
    return url('public.php?slug=' . rawurlencode($form['slug']) . ($embed ? '&embed=1' : ''));
}

function get_form($id)
{
    return db_row('SELECT * FROM forms WHERE id = ?', [(int) $id]);
}

function unique_slug($slug, $exceptId = 0)
{
    $base = slugify($slug);
    $slug = $base;
    $i = 2;
    while (db_val('SELECT id FROM forms WHERE slug = ? AND id <> ?', [$slug, (int) $exceptId])) {
        $slug = $base . '-' . $i++;
    }
    return $slug;
}
