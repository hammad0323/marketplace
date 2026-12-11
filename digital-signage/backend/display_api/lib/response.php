<?php
/** The {success, message, data, errors} envelope the Flutter app's DisplayApiClient expects. */

function ds_success($data = [], string $message = '', int $httpCode = 200): void
{
    http_response_code($httpCode);
    echo json_encode([
        'success' => true,
        'message' => $message,
        // The mobile app reads `data` as a JSON object: never send [] for it.
        'data' => $data === [] ? (object) [] : $data,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

function ds_error(string $message, array $errors = [], int $httpCode = 400): void
{
    http_response_code($httpCode);
    echo json_encode([
        'success' => false,
        'message' => $message,
        'data' => null,
        // The mobile app reads `errors` as a JSON list: field errors are sent
        // as [{"field": "...", "message": "..."}].
        'errors' => ds_error_list($errors),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function ds_error_list(array $errors): array
{
    if ($errors === [] || array_keys($errors) === range(0, count($errors) - 1)) {
        return array_values($errors);
    }
    $out = [];
    foreach ($errors as $field => $msg) {
        $out[] = ['field' => (string) $field, 'message' => is_scalar($msg) ? (string) $msg : json_encode($msg)];
    }
    return $out;
}

/** JSON request body as an array ([] when empty or invalid). */
function ds_body(): array
{
    static $body = null;
    if ($body !== null) {
        return $body;
    }
    $raw = file_get_contents('php://input');
    $decoded = ($raw === '' || $raw === false) ? null : json_decode($raw, true);
    $body = is_array($decoded) ? $decoded : $_POST;
    return $body;
}

function ds_require_method(string ...$methods): void
{
    $m = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($m, $methods, true)) {
        ds_error('This endpoint requires ' . implode(' or ', $methods) . '.', [], 405);
    }
}

function ds_int($value): ?int
{
    if ($value === null || $value === '') {
        return null;
    }
    if (is_int($value)) {
        return $value;
    }
    if (is_string($value) && preg_match('/^-?\d+$/', trim($value))) {
        return (int) $value;
    }
    if (is_float($value) && floor($value) === $value) {
        return (int) $value;
    }
    return null;
}

function ds_str($value, int $maxLen = 255): ?string
{
    if ($value === null) {
        return null;
    }
    $s = trim((string) $value);
    if ($s === '') {
        return null;
    }
    return mb_substr($s, 0, $maxLen);
}

/**
 * json_decode that keeps empty objects as objects when re-encoded. PHP decodes
 * '{}' into [] which re-encodes as '[]'; the Flutter models guard against it,
 * but returning real objects keeps every client simple.
 */
function ds_json_decode(?string $json)
{
    if ($json === null || $json === '') {
        return null;
    }
    $decoded = json_decode($json);
    return $decoded === null && json_last_error() !== JSON_ERROR_NONE ? null : $decoded;
}

/** Same as ds_json_decode but as an associative array (for server-side logic). */
function ds_json_array(?string $json): array
{
    if ($json === null || $json === '') {
        return [];
    }
    $decoded = json_decode($json, true);
    return is_array($decoded) ? $decoded : [];
}

function ds_json_encode($value): string
{
    return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
}
