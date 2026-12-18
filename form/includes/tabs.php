<?php
/**
 * Tabbed forms: a group of tabs, each tab shows one form in its own iframe.
 */

function tab_group_settings_defaults()
{
    return [
        'bar_bg'        => '#011E5B',   // toggle bar background
        'active_bg'     => '#ffffff',   // selected tab background
        'active_text'   => '#1a1a1a',   // selected tab text
        'text'          => '#ffffff',   // other tabs text
        'font_size'     => '18',
        'font_weight'   => '700',
        'bar_radius'    => '22',
        'bar_padding'   => '8',
        'tab_height'    => '56',
        'gap_below'     => '24',
        'max_width'     => '0',         // 0 = full width
        'card'          => '0',         // 1 = white card with a border around tabs + form
        'card_bg'       => '#ffffff',
        'card_border'   => '#e3e3e3',
        'card_radius'   => '24',
        'card_padding'  => '20',
        'page_bg'       => '#ffffff',
        'default_tab'   => '1',
        'iframe_height' => '1200',
        'font_family'   => 'Helvetica, Arial, sans-serif',
    ];
}

function tab_group_settings(array $g)
{
    $s = json_decode($g['settings'] ?? '', true);
    return array_merge(tab_group_settings_defaults(), is_array($s) ? $s : []);
}

/** Tabs of a group: [['title' => .., 'form_id' => ..], ...] */
function tab_group_tabs(array $g)
{
    $t = json_decode($g['tabs'] ?? '', true);
    $out = [];
    foreach (is_array($t) ? $t : [] as $tab) {
        if (is_array($tab) && trim((string) ($tab['title'] ?? '')) !== '') {
            $out[] = ['title' => (string) $tab['title'], 'form_id' => (int) ($tab['form_id'] ?? 0)];
        }
    }
    return $out;
}

/**
 * Link to a tab group. Always the direct file URL (tabs.php?slug=...), so it works on every
 * server even without the .htaccess rewrite rules. (/t/{slug} still works where they exist.)
 */
function tab_group_url(array $g, $embed = false)
{
    return url('tabs.php?slug=' . rawurlencode($g['slug']) . ($embed ? '&embed=1' : ''));
}

function tab_unique_slug($slug, $exceptId = 0)
{
    $base = slugify($slug);
    $slug = $base;
    $i = 2;
    while (db_val('SELECT id FROM tab_groups WHERE slug = ? AND id <> ?', [$slug, (int) $exceptId])) {
        $slug = $base . '-' . $i++;
    }
    return $slug;
}

/** iframe code for one form (used for each tab and shown in the admin). */
/** Direct (rewrite-free) embed URL of a form, used inside tabs. */
function form_embed_direct_url(array $form)
{
    return url('public.php?slug=' . rawurlencode($form['slug']) . '&embed=1');
}

function form_iframe_code(array $form, $height = 1200)
{
    return '<iframe src="' . form_embed_direct_url($form) . '" title="' . e($form['title']) . '" width="100%" height="' . (int) $height . '" frameborder="0" scrolling="no" style="border:0;width:100%;max-width:100%;display:block;"></iframe>';
}

/** Create "Donation & Pledge" tabs (like the reference) if those forms exist and no group exists yet. */
function seed_tab_groups()
{
    if ((int) db_val('SELECT COUNT(*) FROM tab_groups') > 0) {
        return;
    }
    $d = db_val("SELECT id FROM forms WHERE slug = 'donation-form'");
    $p = db_val("SELECT id FROM forms WHERE slug = 'pledge-form'");
    if ($d && $p) {
        db_exec('INSERT INTO tab_groups (name, slug, tabs, settings, created_at) VALUES (?, ?, ?, ?, NOW())', [
            'Donation & Pledge', 'donate',
            json_encode([['title' => 'Donation', 'form_id' => (int) $d], ['title' => 'Pledge', 'form_id' => (int) $p]]),
            json_encode(tab_group_settings_defaults()),
        ]);
    }
}
