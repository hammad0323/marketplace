<?php
/**
 * Multi-currency.
 *
 *  - Currencies live in `currencies`; exactly one is the base (PKR). Every price,
 *    shipping rate and coupon amount stored elsewhere is in the base currency.
 *  - A product can have its own price per currency (`product_prices`); otherwise
 *    the base price is converted with the currency's rate and rounding rule.
 *  - The visitor's currency is: their own choice (cookie) → the currency mapped to
 *    their detected country → the fallback currency. Search engine bots always
 *    see the base currency so indexed prices stay stable.
 */

const CURRENCY_COOKIE = 'beglet_currency';

function currencies(bool $activeOnly = true): array
{
    static $all = null;
    if ($all === null) {
        $all = [];
        try {
            foreach (db_all('SELECT * FROM currencies ORDER BY is_base DESC, sort_order, code') as $c) {
                $all[$c['code']] = $c;
            }
        } catch (Throwable $e) {
            $all = []; // table missing (upgrade not yet run) — fall back to settings
        }
        if (!$all) {
            $all['PKR'] = ['code' => setting('currency_code', 'PKR'), 'name' => 'Pakistani Rupee', 'symbol' => setting('currency_symbol', 'Rs.'),
                'symbol_position' => setting('currency_position', 'before'), 'decimals' => (int) setting('currency_decimals', '0'),
                'rate_to_base' => 1, 'rounding' => 'whole', 'countries' => 'PK', 'is_base' => 1, 'is_active' => 1, 'sort_order' => 0];
        }
    }
    return $activeOnly ? array_filter($all, fn($c) => (int) $c['is_active'] || (int) $c['is_base']) : $all;
}

function base_currency(): array
{
    foreach (currencies(false) as $c) {
        if ((int) $c['is_base']) {
            return $c;
        }
    }
    return reset(currencies(false));
}

function currency_by_code(?string $code): ?array
{
    $code = strtoupper((string) $code);
    return currencies(false)[$code] ?? null;
}

function is_search_bot(): bool
{
    return (bool) preg_match('/bot|crawl|spider|slurp|facebookexternalhit|embedly|preview|lighthouse/i', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
}

/**
 * Visitor's ISO country code (two letters) or '' when unknown. Sources, in order:
 * Cloudflare / proxy headers, the server's GeoIP module, an optional lookup
 * service (ipapi.co, if enabled in Admin → Currencies), then the time zone of the
 * visitor's device (sent once by the browser — see api/currency?action=detect).
 *
 * The browser *language* is deliberately not used: most browsers everywhere,
 * including Pakistan, report "en-US", which would wrongly show US dollars.
 * An unknown country means the base currency (PKR).
 */
function detect_country(): string
{
    // Sources: CDN / host header → built-in IP database → optional ipapi.co → device time zone.
    if (PHP_SAPI === 'cli') {
        return '';
    }
    if (!empty($_SESSION['geo_country2'])) {
        return (string) $_SESSION['geo_country2'];
    }
    if (!empty($_SESSION['tz_country'])) {
        return (string) $_SESSION['tz_country'];
    }
    if (isset($_SESSION['geo_country2'])) {
        return '';   // already looked up this visit, nothing found on the server side
    }
    $cc = '';
    foreach (['HTTP_CF_IPCOUNTRY', 'HTTP_X_COUNTRY_CODE', 'GEOIP_COUNTRY_CODE', 'HTTP_X_GEO_COUNTRY', 'MM_COUNTRY_CODE'] as $h) {
        $v = strtoupper(trim((string) ($_SERVER[$h] ?? '')));
        if (preg_match('/^[A-Z]{2}$/', $v) && !in_array($v, ['XX', 'T1', 'EU', 'AP'], true)) {
            $cc = $v;
            break;
        }
    }
    if ($cc === '' && function_exists('geoip_country_code_by_name')) {
        $cc = strtoupper((string) @geoip_country_code_by_name(client_ip()));
    }
    if ($cc === '') {
        $cc = ip_country(client_ip());   // built-in IP database (app/data)
    }
    if ($cc === '' && setting('geo_lookup_service', 'none') === 'ipapi' && filter_var(client_ip(), FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        $ch = curl_init('https://ipapi.co/' . rawurlencode(client_ip()) . '/country/');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 2, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_USERAGENT => 'Beglet-store']);
        $res = strtoupper(trim((string) curl_exec($ch)));
        curl_close($ch);
        if (preg_match('/^[A-Z]{2}$/', $res)) {
            $cc = $res;
        }
    }
    $_SESSION['geo_country2'] = preg_match('/^[A-Z]{2}$/', $cc) ? $cc : '';
    return $_SESSION['geo_country2'];
}

/**
 * Country for an IP address from the IP → country files in app/data
 * (public-domain data, refreshed with tools/build-ip-country.py).
 * Binary search over fixed-size records; no database or network needed.
 */
function ip_country(string $ip): string
{
    $packed = @inet_pton($ip);
    if ($packed === false || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return '';
    }
    if (strlen($packed) === 16 && substr($packed, 0, 12) === "\0\0\0\0\0\0\0\0\0\0\xff\xff") {
        $packed = substr($packed, 12);           // IPv4-mapped IPv6 (::ffff:1.2.3.4)
    }
    [$file, $keyLen] = strlen($packed) === 4 ? ['ip-country-v4.bin', 4] : ['ip-country-v6.bin', 8];
    $path = APP_PATH . '/data/' . $file;
    $fh = is_readable($path) ? @fopen($path, 'rb') : false;
    if (!$fh) {
        return '';
    }
    $key = substr($packed, 0, $keyLen);
    $rec = $keyLen + 2;
    $lo = 0;
    $hi = (int) (filesize($path) / $rec) - 1;
    $found = '';
    while ($lo <= $hi) {                          // last record whose start <= key
        $mid = ($lo + $hi) >> 1;
        fseek($fh, $mid * $rec);
        $row = fread($fh, $rec);
        if (strcmp(substr($row, 0, $keyLen), $key) <= 0) {
            $found = substr($row, $keyLen, 2);
            $lo = $mid + 1;
        } else {
            $hi = $mid - 1;
        }
    }
    fclose($fh);
    return preg_match('/^[A-Z]{2}$/', $found) && $found !== 'ZZ' ? $found : '';
}

/** True when the server could not tell the visitor's country and the browser may help (time zone). */
function country_needs_browser_hint(): bool
{
    return PHP_SAPI !== 'cli' && !defined('ADMIN_AREA') && setting_bool('currency_auto_detect', true) && !is_search_bot()
        && empty($_COOKIE[CURRENCY_COOKIE]) && empty($_SESSION['currency']) && empty($_SESSION['tz_checked']) && detect_country() === '';
}

/** Country for an IANA time zone such as "Asia/Karachi" (from PHP's own time zone database). */
function country_from_timezone(string $tz): string
{
    if (!in_array($tz, timezone_identifiers_list(), true)) {
        return '';
    }
    try {
        $cc = strtoupper((string) ((new DateTimeZone($tz))->getLocation()['country_code'] ?? ''));
    } catch (Throwable $e) {
        return '';
    }
    return preg_match('/^[A-Z]{2}$/', $cc) && $cc !== '??' ? $cc : '';
}

function currency_for_country(string $cc): array
{
    if ($cc !== '') {
        foreach (currencies() as $c) {
            $list = array_filter(array_map('trim', explode(',', strtoupper((string) $c['countries']))));
            if (in_array($cc, $list, true)) {
                return $c;
            }
        }
    }
    $fallback = currency_by_code(setting('currency_fallback', ''));
    return ($cc !== '' && $fallback && ((int) $fallback['is_active'] || (int) $fallback['is_base'])) ? $fallback : base_currency();
}

/** The currency prices are shown and charged in for this visitor. */
function current_currency(): array
{
    static $cur = null;
    if ($cur !== null) {
        return $cur;
    }
    if (defined('ADMIN_AREA') || PHP_SAPI === 'cli') {
        return $cur = base_currency();
    }
    $chosen = currency_by_code($_COOKIE[CURRENCY_COOKIE] ?? ($_SESSION['currency'] ?? ''));
    if ($chosen && ((int) $chosen['is_active'] || (int) $chosen['is_base'])) {
        return $cur = $chosen;
    }
    if (is_search_bot() || !setting_bool('currency_auto_detect', true)) {
        return $cur = base_currency();
    }
    return $cur = currency_for_country(detect_country());
}

function set_display_currency(string $code): bool
{
    $c = currency_by_code($code);
    if (!$c || !((int) $c['is_active'] || (int) $c['is_base'])) {
        return false;
    }
    $_SESSION['currency'] = $c['code'];
    if (!headers_sent()) {
        setcookie(CURRENCY_COOKIE, $c['code'], ['expires' => time() + 86400 * 180, 'path' => (base_path() ?: '') . '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    }
    return true;
}

function is_base_currency(?array $c = null): bool
{
    return (int) ($c ?? current_currency())['is_base'] === 1;
}

function round_currency(float $v, array $c): float
{
    switch ($c['rounding']) {
        case 'whole':
            return (float) round($v);
        case 'ninety_nine':
            return $v < 1 ? round($v, 2) : (float) (ceil($v) - 0.01);
        default:
            return round($v, (int) $c['decimals']);
    }
}

/** Convert a base-currency amount into the given (or current) currency. */
function convert_price($baseAmount, ?array $c = null, bool $round = true): float
{
    $c = $c ?? current_currency();
    $base = (float) $baseAmount;
    if ((int) $c['is_base'] || $base == 0.0) {
        return round($base, 2);
    }
    $v = $base / max(0.000001, (float) $c['rate_to_base']);
    return $round ? round_currency($v, $c) : round($v, 2);
}

/** Convert an amount in the given (or current) currency back to base — used for price filters. */
function to_base_price($amount, ?array $c = null): float
{
    $c = $c ?? current_currency();
    return round((float) $amount * (float) $c['rate_to_base'], 2);
}

/** Manual per-currency price for a product, or null to auto-convert. */
function product_currency_price(int $productId, string $code): ?array
{
    static $cache = [];
    if (!isset($cache[$code])) {
        $cache[$code] = [];
        try {
            foreach (db_all('SELECT product_id, regular_price, sale_price FROM product_prices WHERE currency = ?', [$code]) as $r) {
                $cache[$code][(int) $r['product_id']] = $r;
            }
        } catch (Throwable $e) {
            // upgrade not yet run
        }
    }
    return $cache[$code][$productId] ?? null;
}

/** Country names for the checkout country list. */
function country_names(): array
{
    return [
        'PK' => 'Pakistan', 'AE' => 'United Arab Emirates', 'SA' => 'Saudi Arabia', 'QA' => 'Qatar', 'KW' => 'Kuwait', 'OM' => 'Oman', 'BH' => 'Bahrain',
        'GB' => 'United Kingdom', 'IE' => 'Ireland', 'US' => 'United States', 'CA' => 'Canada', 'AU' => 'Australia', 'NZ' => 'New Zealand',
        'DE' => 'Germany', 'FR' => 'France', 'IT' => 'Italy', 'ES' => 'Spain', 'NL' => 'Netherlands', 'BE' => 'Belgium', 'SE' => 'Sweden',
        'NO' => 'Norway', 'DK' => 'Denmark', 'FI' => 'Finland', 'CH' => 'Switzerland', 'AT' => 'Austria', 'PT' => 'Portugal', 'GR' => 'Greece',
        'TR' => 'Türkiye', 'MY' => 'Malaysia', 'SG' => 'Singapore', 'HK' => 'Hong Kong', 'JP' => 'Japan', 'KR' => 'South Korea', 'CN' => 'China',
        'IN' => 'India', 'BD' => 'Bangladesh', 'LK' => 'Sri Lanka', 'ZA' => 'South Africa', 'EG' => 'Egypt',
    ];
}

/** Countries the store ships to (Pakistan + every country listed in a delivery zone). */
function shipping_countries(): array
{
    $names = country_names();
    $out = ['PK' => $names['PK']];
    try {
        $codes = db_col("SELECT DISTINCT l.country FROM shipping_zone_locations l JOIN shipping_zones z ON z.id = l.zone_id WHERE z.is_active = 1 AND l.country IS NOT NULL AND l.country <> ''");
    } catch (Throwable $e) {
        $codes = [];
    }
    if (in_array('ZZ', $codes, true)) {
        return $names;   // "all other countries" zone exists
    }
    foreach ($codes as $cc) {
        if (isset($names[$cc])) {
            $out[$cc] = $names[$cc];
        }
    }
    return $out;
}
