<?php
require_once __DIR__ . '/../config.php';

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            echo '<div style="font-family:sans-serif;max-width:640px;margin:60px auto;padding:30px;border:2px solid #d4a017;border-radius:12px;line-height:1.6">';
            echo '<h2 style="margin-top:0">Database connection failed</h2>';
            echo '<p>MySQL answered: <code style="background:#f4f4f4;padding:2px 6px">' . htmlspecialchars($e->getMessage()) . '</code></p>';
            echo '<p>Open <b>config.php</b> and check DB_HOST, DB_NAME, DB_USER and DB_PASS. On cPanel the database name and user have a prefix (e.g. <code>myaccount_taxi06</code>) and the user must be added to the database with ALL PRIVILEGES.</p>';
            echo '<p>Then import <b>taxi06-database.sql</b> into that database with phpMyAdmin.</p>';
            echo '</div>';
            exit;
        }
    }
    return $pdo;
}
