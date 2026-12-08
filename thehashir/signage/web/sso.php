<?php
/** Old "Open Screen Studio" links: signage now shares the Hashir login, so just open the dashboard. */
require __DIR__ . '/_bootstrap.php';
header('Location: ' . web_url('dashboard.php'));
