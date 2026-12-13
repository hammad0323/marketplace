<?php
/** mysqli prepared-statement helpers (same pattern as the existing Hashir API). */

function ds_db(): mysqli
{
    return $GLOBALS['conn'];
}

function db_prepare_ds(string $sql): mysqli_stmt
{
    $stmt = ds_db()->prepare($sql);
    if ($stmt === false) {
        error_log('[display_api] prepare failed: ' . ds_db()->error . ' | SQL: ' . $sql);
        ds_error('A database error occurred. Please try again.', [], 500);
    }
    return $stmt;
}

function db_all(string $sql, string $types = '', array $params = []): array
{
    $stmt = db_prepare_ds($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    if (!$stmt->execute()) {
        error_log('[display_api] execute failed: ' . $stmt->error . ' | SQL: ' . $sql);
        ds_error('A database error occurred. Please try again.', [], 500);
    }
    $result = $stmt->get_result();
    $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
    return $rows;
}

function db_one(string $sql, string $types = '', array $params = []): ?array
{
    $rows = db_all($sql, $types, $params);
    return $rows[0] ?? null;
}

/** INSERT/UPDATE/DELETE -> [affected_rows, insert_id]. Returns [-1, 0] on a duplicate-key error. */
function db_exec(string $sql, string $types = '', array $params = []): array
{
    $stmt = db_prepare_ds($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $error = $stmt->error;
        $stmt->close();
        if ($errno === 1062) {
            return [-1, 0];
        }
        error_log('[display_api] execute failed: ' . $error . ' | SQL: ' . $sql);
        ds_error('A database error occurred. Please try again.', [], 500);
    }
    $out = [$stmt->affected_rows, $stmt->insert_id];
    $stmt->close();
    return $out;
}

function db_now(): string
{
    return date('Y-m-d H:i:s');
}

/** Absolute URL for a path relative to the site root ("display_api/uploads/..."). */
function ds_site_url(?string $path): ?string
{
    if ($path === null || $path === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    return rtrim(DS_SITE_BASE_URL, '/') . '/' . ltrim($path, '/');
}

/** A bare filename joined onto a typed image folder; values that already contain a path go onto the site root. */
function ds_typed_image_url(?string $path, string $base): ?string
{
    if ($path === null || trim($path) === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $clean = ltrim($path, '/');
    if (strpos($clean, '/') !== false) {
        return ds_site_url($clean);
    }
    return rtrim($base, '/') . '/' . rawurlencode($clean);
}

function ds_client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}
