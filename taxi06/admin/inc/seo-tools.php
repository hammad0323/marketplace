<?php
require_once __DIR__ . '/../../includes/functions.php';

/** Builds and writes /sitemap.xml. Returns the number of URLs. */
function write_sitemap(): int {
    $urls = [];
    $home = page_seo('home');
    $images = [];
    foreach (db()->query('SELECT heading, bg_image FROM slides WHERE is_active = 1 ORDER BY sort_order') as $s) {
        if ($s['bg_image']) $images[] = ['loc' => preg_match('~^https?://~', $s['bg_image']) ? $s['bg_image'] : site_url($s['bg_image']), 'title' => $s['heading']];
    }
    $urls[] = ['loc' => site_url(''), 'changefreq' => $home['changefreq'] ?? 'weekly', 'priority' => $home['priority'] ?? '1.0', 'images' => $images];
    // other pages that are switched on in Admin > Pages
    foreach (db()->query("SELECT * FROM pages_seo WHERE page <> 'home' AND in_sitemap = 1") as $p) {
        $urls[] = ['loc' => site_url($p['page'] . '.php'), 'changefreq' => $p['changefreq'], 'priority' => $p['priority'], 'images' => []];
    }
    // one page per service
    foreach (db()->query('SELECT slug, title, image FROM services WHERE is_active = 1 ORDER BY sort_order, id') as $sv) {
        $img = $sv['image'] ? [['loc' => preg_match('~^https?://~', $sv['image']) ? $sv['image'] : site_url($sv['image']), 'title' => $sv['title']]] : [];
        $urls[] = ['loc' => site_url('service.php?s=' . rawurlencode($sv['slug'])), 'changefreq' => 'monthly', 'priority' => '0.7', 'images' => $img];
    }
    // extra URLs typed in Sitemap page (one per line)
    foreach (preg_split('/\R/', setting('sitemap_extra', '')) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        $urls[] = ['loc' => preg_match('~^https?://~', $line) ? $line : site_url($line), 'changefreq' => 'monthly', 'priority' => '0.6', 'images' => []];
    }
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $x .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
    $now = date('Y-m-d');
    foreach ($urls as $u) {
        $x .= "  <url>\n    <loc>" . htmlspecialchars($u['loc'], ENT_XML1) . "</loc>\n    <lastmod>$now</lastmod>\n";
        $x .= "    <changefreq>" . htmlspecialchars($u['changefreq'], ENT_XML1) . "</changefreq>\n    <priority>" . htmlspecialchars($u['priority'], ENT_XML1) . "</priority>\n";
        foreach ($u['images'] as $img) {
            $x .= "    <image:image><image:loc>" . htmlspecialchars($img['loc'], ENT_XML1) . "</image:loc><image:title>" . htmlspecialchars($img['title'], ENT_XML1) . "</image:title></image:image>\n";
        }
        $x .= "  </url>\n";
    }
    $x .= "</urlset>\n";
    file_put_contents(__DIR__ . '/../../sitemap.xml', $x);
    save_setting('sitemap_generated', date('Y-m-d H:i'));
    return count($urls);
}

function default_robots(): string {
    return "User-agent: *\nAllow: /\nDisallow: /admin/\nDisallow: /includes/\nDisallow: /install.php\n\nSitemap: " . site_url('sitemap.xml') . "\n";
}
function write_robots(): void {
    $txt = setting('robots_txt', '') ?: default_robots();
    file_put_contents(__DIR__ . '/../../robots.txt', $txt);
}
