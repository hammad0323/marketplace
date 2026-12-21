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
            $installed = file_exists(__DIR__ . '/../uploads/.installed');
            echo '<div style="font-family:sans-serif;max-width:600px;margin:60px auto;padding:30px;border:2px solid #d4a017;border-radius:12px">';
            echo '<h2>Database connection failed</h2><p>Check the MySQL details in <b>config.php</b>.</p>';
            if (!$installed) echo '<p>Then run <a href="install.php">install.php</a>.</p>';
            echo '</div>';
            exit;
        }
    }
    return $pdo;
}
