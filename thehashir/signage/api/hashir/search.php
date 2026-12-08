<?php
/** GET api/hashir/search.php?q= — find Hashir mosques/organizations (th_venue) for the Masjid widget picker. */
require __DIR__ . '/../../includes/bootstrap.php';
require_method('GET');
require_user();
$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) < 2 || !hashir_enabled()) ok(['results' => []]);
ok(['results' => hashir_search(mb_substr($q, 0, 80))]);
