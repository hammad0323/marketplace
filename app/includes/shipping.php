<?php
/**
 * Shipping zones & rates.
 *  - Pakistan: a city is matched to a zone by exact city name, then by
 *    province, then the default zone.
 *  - Other countries: the zone listing that country's ISO code, else a zone
 *    listing "ZZ" (all other countries). No zone = no delivery there.
 * A rate's charge and "free over" amount are in the rate's own currency
 * (e.g. AED 25 for the UAE) or, when none is set, the base currency (PKR).
 * They are converted to the visitor's currency for display and charging;
 * a visitor paying in the rate's own currency gets the exact amount.
 */

/** Convert an amount stored in $code (null/'' = base currency) to the visitor's currency. */
function shipping_money(float $amount, ?string $code): float
{
    $code = strtoupper((string) $code);
    if ($amount <= 0) {
        return 0.0;
    }
    if ($code !== '' && $code !== base_currency()['code']) {
        if (current_currency()['code'] === $code) {
            return round($amount, 2);
        }
        $c = currency_by_code($code);
        if ($c) {
            $amount *= (float) $c['rate_to_base'];
        }
    }
    return convert_price($amount);
}

function shipping_normalize(string $s): string
{
    return mb_strtolower(trim(preg_replace('/\s+/', ' ', $s)));
}

function shipping_zone_for(string $city, string $region = '', string $country = 'PK'): ?array
{
    $country = strtoupper($country ?: 'PK');
    if ($country !== 'PK') {
        foreach ([$country, 'ZZ'] as $cc) {
            $z = db_one('SELECT z.* FROM shipping_zones z JOIN shipping_zone_locations l ON l.zone_id = z.id WHERE z.is_active = 1 AND l.country = ? ORDER BY z.sort_order LIMIT 1', [$cc]);
            if ($z) {
                return $z;
            }
        }
        return null;
    }
    $city = shipping_normalize($city);
    $region = shipping_normalize($region);
    $pk = "(l.country IS NULL OR l.country = '' OR l.country = 'PK')";
    if ($city !== '') {
        $z = db_one("SELECT z.* FROM shipping_zones z JOIN shipping_zone_locations l ON l.zone_id = z.id WHERE z.is_active = 1 AND $pk AND LOWER(l.city) = ? ORDER BY z.sort_order LIMIT 1", [$city]);
        if ($z) {
            return $z;
        }
    }
    if ($region !== '') {
        $z = db_one("SELECT z.* FROM shipping_zones z JOIN shipping_zone_locations l ON l.zone_id = z.id WHERE z.is_active = 1 AND $pk AND (l.city IS NULL OR l.city = '') AND LOWER(l.region) = ? ORDER BY z.sort_order LIMIT 1", [$region]);
        if ($z) {
            return $z;
        }
    }
    return db_one('SELECT * FROM shipping_zones WHERE is_active = 1 AND is_default = 1 ORDER BY sort_order LIMIT 1');
}

function shipping_rates_for_zone(int $zoneId): array
{
    $rates = db_all('SELECT * FROM shipping_rates WHERE zone_id = ? AND is_active = 1 ORDER BY FIELD(method, \'standard\', \'express\')', [$zoneId]);
    if (!setting_bool('express_enabled', true)) {
        $rates = array_values(array_filter($rates, fn($r) => $r['method'] !== 'express'));
    }
    return $rates;
}

/**
 * Compute shipping options for a destination and merchandise subtotal.
 * $subtotal and returned costs are in the visitor's currency.
 * @return array{zone:?array, options:array, error:?string}
 */
function shipping_options(string $city, string $region, float $subtotal, bool $freeShippingCoupon = false, string $country = 'PK'): array
{
    $zone = shipping_zone_for($city, $region, $country);
    if (!$zone) {
        if (strtoupper($country ?: 'PK') !== 'PK') {
            return ['zone' => null, 'options' => [], 'error' => 'Sorry, we do not deliver to ' . (country_names()[strtoupper($country)] ?? $country) . ' yet. Please contact us.'];
        }
        // No zones configured: fall back to the global default charge.
        $fee = convert_price((float) setting('shipping_default_rate', '250'));
        return ['zone' => null, 'error' => null, 'options' => [[
            'method' => 'standard',
            'name' => 'Standard delivery',
            'cost' => shipping_apply_free($fee, $subtotal, null, $freeShippingCoupon),
            'free_over' => null,
            'base_cost' => $fee,
            'estimate' => setting('shipping_default_estimate', '3–5 working days'),
        ]]];
    }
    // The store-wide free-delivery threshold is for Pakistan; abroad only a zone's own threshold applies.
    $intl = strtoupper($country ?: 'PK') !== 'PK';
    $options = [];
    foreach (shipping_rates_for_zone((int) $zone['id']) as $r) {
        $rate = shipping_money((float) $r['rate'], $r['currency'] ?? null);
        $freeOver = $r['free_over'] !== null ? shipping_money((float) $r['free_over'], $r['currency'] ?? null) : null;
        $options[] = [
            'method' => $r['method'],
            'name' => $r['name'],
            'base_cost' => $rate,
            'cost' => $r['method'] === 'standard'
                ? shipping_apply_free($rate, $subtotal, $freeOver, $freeShippingCoupon, !$intl)
                : $rate,
            'free_over' => $r['method'] === 'standard' && $rate > 0 ? $freeOver : null,
            'estimate' => $r['min_days'] === $r['max_days'] ? $r['min_days'] . ' working days' : $r['min_days'] . '–' . $r['max_days'] . ' working days',
        ];
    }
    if (!$options) {
        return ['zone' => $zone, 'options' => [], 'error' => 'Delivery is not currently available to this location.'];
    }
    return ['zone' => $zone, 'options' => $options, 'error' => null];
}

/** $fee, $subtotal and $zoneThreshold are in the visitor's currency; the global threshold is stored in base currency. */
function shipping_apply_free(float $fee, float $subtotal, ?float $zoneThreshold, bool $coupon, bool $useGlobal = true): float
{
    if ($coupon || $fee <= 0) {
        return 0.0;
    }
    if (!setting_bool('free_shipping_enabled', true)) {
        return $fee;
    }
    $threshold = $zoneThreshold ?? ($useGlobal ? convert_price((float) setting('free_shipping_threshold', '0')) : 0.0);
    return $threshold > 0 && $subtotal >= $threshold ? 0.0 : $fee;
}

/**
 * Standard delivery for the visitor's own country (from their IP), before they
 * enter an address — used for the "free delivery" notes in the bag and on
 * product pages. Amounts are in the visitor's currency.
 * @return array{country:string, rate:float, free_over:float}|null  null = no delivery there
 */
function visitor_standard_shipping(): ?array
{
    static $memo = false;
    if ($memo !== false) {
        return $memo;
    }
    $cc = detect_country() ?: 'PK';
    $zone = shipping_zone_for('', '', $cc);
    $memo = null;
    if (!$zone) {
        // No zones at all for Pakistan: the global default charge applies.
        if ($cc === 'PK') {
            $memo = ['country' => 'PK', 'rate' => convert_price((float) setting('shipping_default_rate', '250')), 'free_over' => convert_price((float) setting('free_shipping_threshold', '0'))];
        }
        return $memo;
    }
    foreach (shipping_rates_for_zone((int) $zone['id']) as $r) {
        if ($r['method'] !== 'standard') {
            continue;
        }
        $rate = shipping_money((float) $r['rate'], $r['currency'] ?? null);
        $free = $r['free_over'] !== null ? shipping_money((float) $r['free_over'], $r['currency'] ?? null)
            : ($cc === 'PK' ? convert_price((float) setting('free_shipping_threshold', '0')) : 0.0);
        $memo = ['country' => $cc, 'rate' => $rate, 'free_over' => setting_bool('free_shipping_enabled', true) ? $free : 0.0];
    }
    return $memo;
}

/** Free-delivery threshold for the visitor's country, in their currency (0 = none, or delivery is already free). */
function free_shipping_threshold_display(): float
{
    $v = visitor_standard_shipping();
    return $v && $v['rate'] > 0 ? (float) $v['free_over'] : 0.0;
}

/** Whether standard delivery to the visitor's country is free on every order. */
function visitor_shipping_is_free(): bool
{
    $v = visitor_standard_shipping();
    return $v !== null && $v['rate'] <= 0;
}

/** Whether COD can be offered to this destination & order value (COD is Pakistan / PKR only). */
function cod_available_for(?array $zone, float $total, string $country = 'PK'): array
{
    $gw = payment_gateway('cod');
    if (!$gw || !(int) $gw['is_enabled']) {
        return [false, 'Cash on delivery is not available.'];
    }
    if (strtoupper($country ?: 'PK') !== 'PK' || !is_base_currency()) {
        return [false, 'Cash on delivery is only available for orders delivered in Pakistan, paid in ' . base_currency()['code'] . '.'];
    }
    if ($zone && !(int) $zone['cod_available']) {
        return [false, 'Cash on delivery is not available in your area.'];
    }
    $cfg = gateway_config($gw);
    $max = (float) ($cfg['max_order_amount'] ?? 0);
    if ($max > 0 && $total > $max) {
        return [false, 'Cash on delivery is available for orders up to ' . money($max) . '.'];
    }
    return [true, null];
}

function cod_fee(): float
{
    $gw = payment_gateway('cod');
    return $gw ? (float) (gateway_config($gw)['fee'] ?? 0) : 0.0;
}

function pk_regions(): array
{
    $custom = array_filter(array_map('trim', explode("\n", (string) setting('checkout_regions', ''))));
    return $custom ?: ['Punjab', 'Sindh', 'Khyber Pakhtunkhwa', 'Balochistan', 'Islamabad Capital Territory', 'Gilgit-Baltistan', 'Azad Jammu & Kashmir'];
}
