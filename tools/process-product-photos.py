#!/usr/bin/env python3
"""
Turn studio product photos into Beglet website imagery.

  pip install "rembg[cpu]" pillow
  python3 tools/process-product-photos.py <photos_dir> [--cutouts <cache_dir>]

1. Removes backgrounds with rembg (isnet-general-use) — cut-outs are cached.
2. Composes every product photo on the site's ivory studio background with a
   soft contact shadow (1200x1500, 4:5), plus a navy "mood" view and an
   artwork close-up for products that have only one photo.
3. Builds category tiles/banners, hero slides (desktop + mobile), the featured
   gift-set banner, brand-story and mega-menu images.

Product/category definitions come from tools/catalogue.php (read via `php`).
Output goes to assets/img/catalog/.
"""
import json, os, subprocess, sys
from PIL import Image, ImageFilter, ImageDraw

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT = os.path.join(ROOT, 'assets/img/catalog')

IVORY = ((250, 248, 243), (232, 222, 204))
BEIGE = ((238, 228, 211), (214, 199, 174))
NAVY = ((27, 44, 78), (8, 15, 30))
MIDNIGHT = ((20, 33, 58), (6, 11, 22))


def catalogue():
    php = "echo json_encode(require '%s');" % os.path.join(ROOT, 'tools/catalogue.php')
    return json.loads(subprocess.check_output(['php', '-r', php]))


def background(w, h, colours, light=(0.55, 0.38)):
    top, bottom = colours
    grad = Image.linear_gradient('L').resize((w, h))
    base = Image.composite(Image.new('RGB', (w, h), bottom), Image.new('RGB', (w, h), top), grad)
    # soft light pool
    pool = Image.radial_gradient('L').resize((int(w * 1.5), int(h * 1.3)))
    pool = pool.point(lambda v: 255 - v)
    lx, ly = int(w * light[0] - pool.width / 2), int(h * light[1] - pool.height / 2)
    mask = Image.new('L', (w, h), 0)
    mask.paste(pool, (lx, ly))
    dark = sum(top) < 300
    glow = Image.new('RGB', (w, h), (70, 100, 160) if dark else (255, 253, 248))
    base = Image.composite(glow, base, mask.point(lambda v: int(v * (0.22 if dark else 0.55))))
    return base.convert('RGBA')


def place(canvas, cut, cx, cy, max_w, max_h, angle=0, shadow=0.38):
    im = cut
    if angle:
        im = im.rotate(angle, resample=Image.BICUBIC, expand=True)
    scale = min(max_w / im.width, max_h / im.height)
    im = im.resize((max(1, int(im.width * scale)), max(1, int(im.height * scale))), Image.LANCZOS)
    x, y = int(cx - im.width / 2), int(cy - im.height / 2)
    # contact shadow from the alpha channel
    a = im.getchannel('A')
    small = a.resize((max(1, im.width // 6), max(1, im.height // 6)))
    pad = 30
    sh = Image.new('L', (small.width + pad * 2, small.height + pad * 2), 0)
    sh.paste(small, (pad, pad))
    sh = sh.filter(ImageFilter.GaussianBlur(9)).resize((sh.width * 6, sh.height * 6), Image.BILINEAR)
    sh = sh.point(lambda v: int(v * shadow))
    shadow_img = Image.new('RGBA', sh.size, (6, 10, 20, 0))
    shadow_img.putalpha(sh)
    off = int(max(im.width, im.height) * 0.03)
    canvas.alpha_composite(shadow_img, (x - pad * 6 + off // 2, y - pad * 6 + off))
    canvas.alpha_composite(im, (x, y))
    return canvas


def save(img, rel, size=None, quality=82):
    path = os.path.join(OUT, rel)
    os.makedirs(os.path.dirname(path), exist_ok=True)
    img = img.convert('RGB')
    if size and img.size != size:
        img = img.resize(size, Image.LANCZOS)
    img.save(path, 'JPEG', quality=quality, optimize=True, progressive=True)
    print('  ✓', rel)


def detail_crop(original, cut):
    """Close-up of the artwork: centre of the product's bounding box, from the original photo."""
    bbox = cut.getbbox()
    w, h = cut.size
    cw, ch = int(w * 0.55), int(w * 0.55 * 1.25)
    ch = min(ch, h)
    cx, cy = w // 2, int(h * 0.45)
    box = (max(0, cx - cw // 2), max(0, cy - ch // 2), min(w, cx + cw // 2), min(h, cy + ch // 2))
    region = cut.crop(box)
    bg = background(region.width, region.height, BEIGE)
    bg.alpha_composite(region)
    return bg.resize((1200, 1500), Image.LANCZOS)


def main():
    if len(sys.argv) < 2:
        sys.exit(__doc__)
    photos = sys.argv[1]
    cache = sys.argv[sys.argv.index('--cutouts') + 1] if '--cutouts' in sys.argv else os.path.join(photos, '_cutouts')
    os.makedirs(cache, exist_ok=True)
    data = catalogue()

    # --- 1. cut-outs
    files = {f.split('_')[2] + '_' + f.split('_')[3]: f for f in os.listdir(photos) if f.lower().endswith(('.jpg', '.jpeg', '.png')) and f.count('_') >= 3}
    cuts = {}
    session = None
    for pid, f in sorted(files.items()):
        cpath = os.path.join(cache, pid + '.png')
        if not os.path.exists(cpath):
            from rembg import new_session, remove
            session = session or new_session('isnet-general-use')
            o = remove(Image.open(os.path.join(photos, f)), session=session)
            o = o.crop(o.getchannel('A').point(lambda v: 255 if v > 12 else 0).getbbox())
            o.save(cpath)
            print('  cut', pid)
        cuts[pid] = Image.open(cpath).convert('RGBA')

    def cut(pid):
        return cuts[pid]

    W, H = 1200, 1500
    # --- 2. product images
    print('Products')
    for p in data['products']:
        n = 1
        for pid in p['photos']:
            bg = background(W, H, IVORY)
            wide = cut(pid).width > cut(pid).height
            place(bg, cut(pid), W / 2, H * 0.5, W * (0.86 if wide else 0.72), H * (0.62 if wide else 0.72))
            save(bg, 'products/%s-%d.jpg' % (p['slug'], n), size=(1000, 1250)); n += 1
        if len(p['photos']) == 1:
            pid = p['photos'][0]
            bg = background(W, H, MIDNIGHT)
            place(bg, cut(pid), W * 0.52, H * 0.52, W * 0.9, H * 0.72, angle=-6, shadow=0.6)
            save(bg, 'products/%s-%d.jpg' % (p['slug'], n), size=(1000, 1250)); n += 1
        save(detail_crop(None, cut(p['photos'][0])), 'products/%s-%d.jpg' % (p['slug'], n), size=(1000, 1250))

    by_slug = {p['slug']: p for p in data['products']}
    first = lambda slug: cut(by_slug[slug]['photos'][0])

    # --- 3. categories
    print('Categories')
    for i, c in enumerate(data['categories']):
        tile = background(900, 1100, BEIGE if i % 2 == 0 else NAVY)
        hc = cut(c['hero'])
        place(tile, hc, 450, 470, 760, 640, shadow=0.5)
        save(tile, 'categories/%s.jpg' % c['slug'])
        prods = [p for p in data['products'] if p['cat'] == c['slug']][:3]
        ban = background(2000, 700, NAVY, light=(0.7, 0.45))
        xs = [0.84, 0.66, 0.5][:len(prods)]
        for k, p in reversed(list(enumerate(prods))):
            place(ban, first(p['slug']), 2000 * xs[k], 360 + (k % 2) * 20, 520, 500, angle=[-4, 5, -8][k], shadow=0.7)
        save(ban, 'categories/%s-banner.jpg' % c['slug'])

    # --- 4. hero slides
    print('Hero')
    def hero(name, colours, items, mobile_items):
        d = background(2400, 1200, colours, light=(0.68, 0.4))
        for slug_or_pid, x, y, w, h, a in items:
            img = first(slug_or_pid) if slug_or_pid in by_slug else cut(slug_or_pid)
            place(d, img, 2400 * x, 1200 * y, 2400 * w, 1200 * h, angle=a, shadow=0.7)
        save(d, 'hero/%s-desktop.jpg' % name, quality=84)
        m = background(900, 1400, colours, light=(0.5, 0.3))
        for slug_or_pid, x, y, w, h, a in mobile_items:
            img = first(slug_or_pid) if slug_or_pid in by_slug else cut(slug_or_pid)
            place(m, img, 900 * x, 1400 * y, 900 * w, 1400 * h, angle=a, shadow=0.7)
        save(m, 'hero/%s-mobile.jpg' % name, quality=84)

    hero('gift-sets', NAVY,
         [('vintage-locomotive-4-in-1-gift-set', 0.59, 0.69, 0.18, 0.23, -3), ('classic-car-4-in-1-gift-set', 0.8, 0.69, 0.18, 0.23, 3),
          ('voyager-ship-4-in-1-gift-set', 0.695, 0.36, 0.26, 0.35, 0)],
         [('vintage-locomotive-4-in-1-gift-set', 0.29, 0.37, 0.44, 0.12, -4), ('classic-car-4-in-1-gift-set', 0.72, 0.37, 0.44, 0.12, 4),
          ('voyager-ship-4-in-1-gift-set', 0.5, 0.18, 0.7, 0.2, 0)])
    hero('womens', BEIGE,
         [('butterfly-blossom-long-wallet', 0.6, 0.64, 0.17, 0.22, -8), ('golden-stag-long-wallet', 0.8, 0.64, 0.17, 0.22, 7),
          ('timeless-clock-long-wallet', 0.6, 0.37, 0.18, 0.24, 5), ('toucan-paradise-long-wallet', 0.8, 0.38, 0.19, 0.25, -6)],
         [('timeless-clock-long-wallet', 0.3, 0.13, 0.46, 0.12, 6), ('toucan-paradise-long-wallet', 0.68, 0.24, 0.5, 0.13, -6),
          ('golden-stag-long-wallet', 0.34, 0.36, 0.46, 0.11, 5)])
    hero('mens', MIDNIGHT,
         [('road-rider-bifold-wallet', 0.59, 0.38, 0.18, 0.3, -8), ('melody-bifold-wallet', 0.8, 0.37, 0.18, 0.3, 7),
          ('moonlit-muse-mobile-wallet', 0.7, 0.64, 0.11, 0.31, -4)],
         [('road-rider-bifold-wallet', 0.3, 0.14, 0.4, 0.15, -8), ('melody-bifold-wallet', 0.7, 0.17, 0.4, 0.15, 8),
          ('moonlit-muse-mobile-wallet', 0.5, 0.33, 0.26, 0.18, -3)])

    # --- 5. featured gift-set banner, story, menu
    print('Editorial')
    fb = background(2400, 1200, MIDNIGHT, light=(0.7, 0.5))
    for slug, x, y, a in [('red-fox-4-in-1-gift-set', 0.6, 0.35, 3), ('hot-air-balloon-4-in-1-gift-set', 0.81, 0.34, -3),
                          ('heritage-dome-4-in-1-gift-set', 0.6, 0.66, -4), ('kingfisher-4-in-1-gift-set', 0.81, 0.66, 4)]:
        place(fb, first(slug), 2400 * x, 1200 * y, 560, 380, angle=a, shadow=0.75)
    save(fb, 'misc/gift-sets-banner.jpg', quality=84)

    st = background(1200, 1500, BEIGE)
    place(st, first('heritage-dome-4-in-1-gift-set'), 600, 560, 1060, 720, shadow=0.5)
    place(st, first('sunflower-fields-handle-clutch'), 390, 1170, 600, 420, angle=-6, shadow=0.5)
    place(st, first('melody-bifold-wallet'), 860, 1180, 440, 420, angle=7, shadow=0.5)
    save(st, 'misc/brand-story.jpg')
    save(detail_crop(None, first('toucan-paradise-long-wallet')), 'misc/artwork-detail.jpg', size=(700, 875))

    mm = background(1200, 800, BEIGE)
    place(mm, first('voyager-ship-4-in-1-gift-set'), 600, 400, 1000, 640, shadow=0.5)
    save(mm, 'misc/mega-menu.jpg', size=(600, 400))

    og = background(1200, 630, NAVY, light=(0.7, 0.4))
    place(og, first('classic-car-4-in-1-gift-set'), 820, 330, 640, 480, shadow=0.7)
    save(og, 'misc/og-gift-sets.jpg')


if __name__ == '__main__':
    main()
