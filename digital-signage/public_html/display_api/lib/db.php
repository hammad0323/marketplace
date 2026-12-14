<?php
/** mysqli prepared-statement helpers (same pattern as the existing Hashir API). */

function ds_db(): mysqli
{
    return $GLOBALS['conn'];
}

/**
 * Stops the request after a failed query. A missing table or column almost
 * always means the SQL migrations in /database were not imported, so say that
 * plainly instead of a generic "database error".
 */
function ds_db_fail(int $errno, string $error, string $sql): void
{
    error_log('[display_api] query failed (' . $errno . '): ' . $error . ' | SQL: ' . $sql);
    if ($errno === 1146 || $errno === 1054) {
        ds_error(
            'The database is missing the Display Management update (' . $error . '). '
            . 'Import the SQL files step-1, step-2, step-3 and step-4 in phpMyAdmin, then reload. '
            . 'Open display_api/check.php to see what is missing.',
            [],
            500
        );
    }
    ds_error('A database error occurred (' . $errno . '). Open display_api/check.php for details.', [], 500);
}

function db_prepare_ds(string $sql): mysqli_stmt
{
    $stmt = ds_db()->prepare($sql);
    if ($stmt === false) {
        ds_db_fail(ds_db()->errno, ds_db()->error, $sql);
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
        ds_db_fail($stmt->errno, $stmt->error, $sql);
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
        ds_db_fail($errno, $error, $sql);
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
