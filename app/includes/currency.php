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
 * service (ipapi.co, if enabled in Admin → Currencies), the browser language.
 */
function detect_country(): string
{
    if (PHP_SAPI === 'cli') {
        return '';
    }
    if (isset($_SESSION['geo_country'])) {
        return (string) $_SESSION['geo_country'];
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
    if ($cc === '' && setting('geo_lookup_service', 'none') === 'ipapi' && filter_var(client_ip(), FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        $ch = curl_init('https://ipapi.co/' . rawurlencode(client_ip()) . '/country/');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 2, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_USERAGENT => 'Beglet-store']);
        $res = strtoupper(trim((string) curl_exec($ch)));
        curl_close($ch);
        if (preg_match('/^[A-Z]{2}$/', $res)) {
            $cc = $res;
        }
    }
    if ($cc === '' && preg_match('/^[a-z]{2,3}-([A-Z]{2})/i', (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), $m)) {
        $cc = strtoupper($m[1]);
    }
    $_SESSION['geo_country'] = preg_match('/^[A-Z]{2}$/', $cc) ? $cc : '';
    return $_SESSION['geo_country'];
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
