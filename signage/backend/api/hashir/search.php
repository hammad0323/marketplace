<?php
/** GET api/hashir/search.php?q= — find Hashir mosques/organizations for the Masjid widget picker (signed-in users). */
require __DIR__ . '/../../includes/bootstrap.php';
require_method('GET');
require_user();
$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) < 2) ok(['results' => []]);
$res = hashir_http(HASHIR_URL . '/api/signage/search?q=' . rawurlencode(mb_substr($q, 0, 80)));
$j = json_decode($res['body'], true);
if ($res['status'] !== 200 || !is_array($j)) fail('The Hashir is not reachable right now', 503, 'HASHIR_UNAVAILABLE');
ok(['results' => $j['results'] ?? []]);
