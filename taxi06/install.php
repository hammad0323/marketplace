<?php
/* =========================================================
   TAXI 06 - One-time installer
   1. Create an empty MySQL database
   2. Put its details in config.php
   3. Open this page, choose the admin login, click Install
   ========================================================= */
require_once __DIR__ . '/config.php';
$lock = __DIR__ . '/uploads/.installed';
$msg = ''; $ok = false;

if (file_exists($lock)) {
    $msg = 'Already installed. Delete <code>uploads/.installed</code> to run the installer again.';
} elseif (($pdoCheck = (function () { try { $p = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); $p->query('SELECT 1 FROM settings LIMIT 1'); return true; } catch (Throwable $e) { return false; } })())) {
    // database already imported by hand (taxi06-database.sql)
    @file_put_contents($lock, date('c'));
    $ok = true;
    $msg = 'The database is already imported. Log in to the admin panel with your login (the default login is written at the top of taxi06-database.sql; change it in Admin > Account).';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = trim($_POST['username'] ?? '');
    $pass = $_POST['password'] ?? '';
    if (!preg_match('/^[A-Za-z0-9_.-]{3,60}$/', $user) || strlen($pass) < 8) {
        $msg = 'Username: 3-60 letters/numbers. Password: at least 8 characters.';
    } else {
        try {
            $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $sql = file_get_contents(__DIR__ . '/install.sql');
            $sql = preg_replace('/^--.*$/m', '', $sql);
            foreach (preg_split('/;\s*\n/', $sql) as $stmt) {
                if (trim($stmt) !== '') $pdo->exec($stmt);
            }
            $st = $pdo->prepare('INSERT INTO admins (username, password_hash) VALUES (?, ?) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)');
            $st->execute([$user, password_hash($pass, PASSWORD_DEFAULT)]);
            if (!is_dir(__DIR__ . '/uploads')) mkdir(__DIR__ . '/uploads', 0755, true);
            file_put_contents($lock, date('c'));
            // first sitemap + robots
            require_once __DIR__ . '/admin/inc/seo-tools.php';
            write_sitemap(); write_robots();
            $ok = true;
            $msg = 'Installation complete!';
        } catch (Throwable $e) {
            $msg = 'Error: ' . htmlspecialchars($e->getMessage());
        }
    }
}
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Install Taxi 06</title>
<style>body{font-family:system-ui,sans-serif;background:#0b0b0b;color:#eee;display:grid;place-items:center;min-height:100vh;margin:0}
.box{background:#151515;border:1px solid #d4a017;border-radius:16px;padding:36px;width:min(440px,92vw)}
h1{margin:0 0 6px;color:#f3cf62}label{display:block;margin:16px 0 6px;font-size:.9rem}
input{width:100%;padding:12px;border-radius:8px;border:1px solid #333;background:#0b0b0b;color:#fff;box-sizing:border-box}
button,.b{margin-top:22px;width:100%;padding:13px;border:0;border-radius:40px;background:linear-gradient(135deg,#f8dc7d,#d4a017);font-weight:700;cursor:pointer;display:block;text-align:center;color:#111;text-decoration:none;box-sizing:border-box}
.msg{background:#222;padding:12px;border-radius:8px;margin-top:14px;font-size:.9rem}code{color:#f3cf62}img{width:90px;display:block;margin:0 auto 10px}</style></head>
<body><div class="box"><img src="assets/img/logo.png" alt=""><h1>Taxi 06 installer</h1>
<p style="opacity:.7;font-size:.9rem">Database: <code><?= htmlspecialchars(DB_NAME) ?></code> on <code><?= htmlspecialchars(DB_HOST) ?></code> (edit in config.php)</p>
<?php if ($msg): ?><div class="msg"><?= $msg ?></div><?php endif; ?>
<?php if ($ok): ?>
  <a class="b" href="admin/">Open admin panel</a><a class="b" style="background:#333;color:#fff" href="./">View website</a>
  <p style="font-size:.85rem;opacity:.7;margin-top:16px">For security, you can now delete install.php from the server.</p>
<?php elseif (!file_exists($lock)): ?>
<form method="post">
  <label>Admin username</label><input name="username" required value="admin">
  <label>Admin password (min 8)</label><input name="password" type="password" required minlength="8">
  <button>Install</button>
</form>
<?php endif; ?>
</div></body></html>
