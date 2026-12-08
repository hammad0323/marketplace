<?php
/** /manage/signage — digital screens administration (plans, templates, accounts). Same login as Super Admin. */
require_admin('settings');
header('Location: ' . (signage_enabled() ? signage_url('admin/index.php') : url(ADMIN_PATH . '/dashboard')), true, 302);
exit;
