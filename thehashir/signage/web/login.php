<?php
/**
 * Digital screens have no login of their own: mosques sign in to The Hashir portal, Hashir admins to Super Admin.
 * (The mobile app and TVs still sign in through the API with the same Hashir username and password.)
 */
require __DIR__ . '/_bootstrap.php';
if ($u = web_user()) { header('Location: ' . web_url($u['role_key'] === ROLE_SUPER_ADMIN ? 'admin/index.php' : 'dashboard.php')); exit; }
if (!empty($_GET['admin'])) {
    $_SESSION['after_login'] = web_url('admin/index.php');
    header('Location: ' . hashir_site_url(ADMIN_PATH . '/login'));
} else {
    $_SESSION['after_login_portal'] = web_url('dashboard.php');
    header('Location: ' . hashir_site_url(PORTAL_PATH . '/login'));
}
