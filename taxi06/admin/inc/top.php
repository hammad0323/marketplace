<?php /** @var string $pageTitle */ $cur = basename($_SERVER['SCRIPT_NAME']);
$nav = [
  ['index.php','bi-speedometer2','Dashboard'],
  ['carousel.php','bi-images','Carousel Builder'],
  ['home.php','bi-layout-text-window','Home Page Editor'],
  ['pages.php','bi-files','Pages'],
  ['messages.php','bi-envelope','Messages'],
  ['services.php','bi-taxi-front','Services'],
  ['testimonials.php','bi-chat-quote','Testimonials'],
  ['menu.php','bi-list','Menu & Links'],
  ['settings.php','bi-gear','Site Settings'],
  ['seo.php','bi-search','SEO'],
  ['sitemap.php','bi-diagram-3','Sitemap'],
  ['media.php','bi-folder2-open','Media Library'],
  ['account.php','bi-person-lock','Account'],
];
$editMap = ['section.php' => (strpos($_GET['back'] ?? '', 'page.php') === 0 ? 'pages.php' : 'home.php'), 'slide.php' => 'carousel.php', 'page.php' => 'pages.php'];
try { $unreadMsgs = (int)db()->query('SELECT COUNT(*) FROM messages WHERE is_read = 0')->fetchColumn(); } catch (Throwable $e) { $unreadMsgs = 0; }
$navActive = $editMap[$cur] ?? $cur;
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= e($pageTitle ?? 'Admin') ?> · Taxi 06 Admin</title>
<link rel="icon" href="../<?= e(setting('favicon')) ?>">
<link href="../assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
<link href="../assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/admin.css?v=1" rel="stylesheet">
</head><body>
<div class="adm">
  <aside class="adm-side" id="side">
    <a href="index.php" class="adm-brand"><img src="../assets/img/logo-transparent.png" alt=""><span>TAXI <b>06</b><small>Admin panel</small></span></a>
    <nav>
      <?php foreach ($nav as [$href, $icon, $label]): ?>
        <a href="<?= $href ?>" class="<?= $navActive === $href ? 'active' : '' ?>"><i class="bi <?= $icon ?>"></i> <?= $label ?><?php if ($href === 'messages.php' && $unreadMsgs): ?> <span class="badge rounded-pill text-bg-warning ms-auto"><?= $unreadMsgs ?></span><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="adm-side-foot">
      <a href="../" target="_blank"><i class="bi bi-box-arrow-up-right"></i> View website</a>
      <a href="logout.php"><i class="bi bi-power"></i> Log out</a>
    </div>
  </aside>
  <div class="adm-main">
    <header class="adm-top">
      <button class="btn btn-sm btn-outline-dark d-lg-none" onclick="document.getElementById('side').classList.toggle('open')"><i class="bi bi-list"></i></button>
      <h1><?= e($pageTitle ?? '') ?></h1>
      <div class="ms-auto d-flex gap-2">
        <span class="badge text-bg-dark align-self-center d-none d-sm-inline"><i class="bi bi-person"></i> <?= e($_SESSION['admin_user'] ?? '') ?></span>
      </div>
    </header>
    <div class="adm-content">
    <?php foreach ($_SESSION['flash'] ?? [] as [$t, $m]): ?>
      <div class="alert alert-<?= $t === 'error' ? 'danger' : $t ?> alert-dismissible fade show"><?= e($m) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endforeach; unset($_SESSION['flash']); ?>
