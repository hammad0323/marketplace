<?php
/* =========================================================
   Checks that the site is ready before showing a page.
   The site counts as installed when install.php has run (lock file)
   OR when the database was imported by hand (taxi06-database.sql).
   If something is wrong, it shows the exact problem instead of
   redirecting, so you know what to fix in config.php.
   ========================================================= */
require_once __DIR__ . '/../config.php';

function taxi06_problem_page(string $title, string $html): void {
    http_response_code(503);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Setup check</title>'
       . '<style>body{font-family:system-ui,sans-serif;background:#0b0b0b;color:#ddd;margin:0;padding:40px 20px}.b{max-width:720px;margin:auto;background:#151515;border:1px solid #d4a017;border-radius:14px;padding:30px}'
       . 'h1{color:#f3cf62;margin-top:0;font-size:1.4rem}code{background:#000;color:#f3cf62;padding:2px 6px;border-radius:4px}li{margin-bottom:8px}.e{background:#2a1111;border:1px solid #803;padding:10px;border-radius:8px;font-family:monospace;font-size:.85rem;word-break:break-word}</style></head><body><div class="b">'
       . '<h1>' . htmlspecialchars($title) . '</h1>' . $html . '</div></body></html>';
    exit;
}

(function () {
    $lock = __DIR__ . '/../uploads/.installed';
    if (file_exists($lock)) return;

    $cfg = '<p>Current values in <code>config.php</code>: host <code>' . htmlspecialchars(DB_HOST) . '</code>, database <code>' . htmlspecialchars(DB_NAME) . '</code>, user <code>' . htmlspecialchars(DB_USER) . '</code>, password <code>' . (DB_PASS === '' ? '(empty)' : '(set)') . '</code>.</p>';

    try {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    } catch (Throwable $e) {
        taxi06_problem_page('Cannot connect to the database', $cfg
            . '<p>MySQL answered:</p><div class="e">' . htmlspecialchars($e->getMessage()) . '</div>'
            . '<ul><li>On cPanel the database name and the user have a prefix, for example <code>myaccount_taxi06</code> and <code>myaccount_admin</code>. Copy them exactly from cPanel → MySQL Databases.</li>'
            . '<li>The user must be <b>added to the database</b> with <b>ALL PRIVILEGES</b> (cPanel → MySQL Databases → "Add User To Database").</li>'
            . '<li>Host is almost always <code>localhost</code>.</li>'
            . '<li>Check that the password has no typo, and no extra space inside the quotes.</li></ul>');
    }

    try {
        $pdo->query('SELECT 1 FROM settings LIMIT 1');
    } catch (Throwable $e) {
        $tables = [];
        try { $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN); } catch (Throwable $e2) {}
        if (!$tables) {
            // empty database: offer the installer
            header('Location: install.php');
            exit;
        }
        taxi06_problem_page('Connected, but the Taxi 06 tables were not found', $cfg
            . '<p>The database <code>' . htmlspecialchars(DB_NAME) . '</code> contains these tables: <code>' . htmlspecialchars(implode(', ', $tables)) . '</code>.</p>'
            . '<ul><li>Import <code>taxi06-database.sql</code> into <b>this</b> database: in phpMyAdmin, click the database name in the left column first, then Import.</li>'
            . '<li>Or set <code>DB_NAME</code> in config.php to the database where you imported the file.</li></ul>');
    }

    // database is ready: remember it so the check is skipped next time
    @file_put_contents($lock, date('c'));
})();
