<?php
/** Admin layout header. Expects $pageTitle and optional $activeNav, $extraHead. */
$admin = require_admin();
$activeNav = $activeNav ?? '';
$nav = [
    ['Dashboard', 'index.php', 'bi-grid-1x2', 'dashboard'],
    ['__FORMS'],
    ['Form Builder', 'form-new.php', 'bi-plus-square', 'builder'],
    ['All Forms', 'forms.php', 'bi-ui-checks-grid', 'forms'],
    ['Tabbed Forms', 'tabs.php', 'bi-segmented-nav', 'tabs'],
    ['__DATA'],
    ['Form Submissions', 'submissions.php', 'bi-inbox', 'submissions'],
    ['Parent Entries', 'entries.php?view=parents', 'bi-diagram-3', 'parents'],
    ['Child Entries', 'entries.php?view=children', 'bi-people', 'children'],
    ['Combined Data', 'entries.php?view=combined', 'bi-table', 'combined'],
    ['__TICKETS'],
    ['Ticket Management', 'tickets.php', 'bi-ticket-perforated', 'tickets'],
    ['QR Codes & Embed', 'qr-codes.php', 'bi-qr-code', 'qr'],
    ['__ANNOUNCEMENTS'],
    ['Volunteer Check-in', 'checkin.php', 'bi-person-check', 'checkin'],
    ['__SYSTEM'],
    ['Settings', 'settings.php', 'bi-gear', 'settings'],
    ['Profile', 'profile.php', 'bi-person-circle', 'profile'],
];
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($pageTitle ?? 'Dashboard') ?> - <?= e(setting('site_name')) ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/select2/4.1.0-rc.0/css/select2.min.css">
<link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
<?= $extraHead ?? '' ?>
</head>
<body class="admin-body">
<aside class="sidebar" id="sidebar">
  <a class="sidebar-brand" href="<?= e(url('admin/index.php')) ?>">
    <span class="brand-badge">FP</span><span class="brand-name"><?= e(setting('site_name')) ?></span>
  </a>
  <nav class="sidebar-nav">
    <?php foreach ($nav as $n): ?>
      <?php if (strpos($n[0], '__') === 0): ?>
        <div class="nav-section"><?= e(ucfirst(strtolower(substr($n[0], 2)))) ?></div>
      <?php else: ?>
        <a class="nav-link<?= $activeNav === $n[3] ? ' active' : '' ?>" href="<?= e(url('admin/' . $n[1])) ?>"><i class="bi <?= e($n[2]) ?>"></i><span><?= e($n[0]) ?></span></a>
      <?php endif; ?>
    <?php endforeach; ?>
  </nav>
</aside>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<div class="main">
  <header class="topbar">
    <button class="btn btn-icon d-lg-none" id="sidebarToggle" aria-label="Menu"><i class="bi bi-list"></i></button>
    <div class="topbar-title"><?= e($pageTitle ?? '') ?></div>
    <div class="ms-auto d-flex align-items-center gap-2">
      <a href="<?= e(url('admin/form-new.php')) ?>" class="btn btn-primary btn-sm d-none d-md-inline-flex"><i class="bi bi-plus-lg me-1"></i>New Form</a>
      <div class="dropdown">
        <button class="btn btn-light btn-sm dropdown-toggle d-flex align-items-center gap-2" data-bs-toggle="dropdown">
          <span class="avatar"><?= e(strtoupper(substr($admin['name'] ?: $admin['username'], 0, 1))) ?></span>
          <span class="d-none d-sm-inline"><?= e($admin['name'] ?: $admin['username']) ?></span>
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
          <li><a class="dropdown-item" href="<?= e(url('admin/profile.php')) ?>"><i class="bi bi-person me-2"></i>Profile</a></li>
          <li><a class="dropdown-item" href="<?= e(url('admin/settings.php')) ?>"><i class="bi bi-gear me-2"></i>Settings</a></li>
          <li><hr class="dropdown-divider"></li>
          <li><a class="dropdown-item text-danger" href="<?= e(url('admin/logout.php')) ?>"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
        </ul>
      </div>
    </div>
  </header>
  <main class="content">
