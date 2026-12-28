# Adding products and photos

There are three ways to add products, from quickest to most hands-on.

## 1. Bulk upload (recommended for new photos)
**Admin → Catalogue → Bulk upload**

1. Upload photos, or a **ZIP** containing many photos.
2. Choose what they become:
   - **New products.** Each product folder in the ZIP becomes one product, named after the folder.
   - **More photos for an existing product.** The photos are added to that product's gallery.
3. Pick how photos are grouped:
   - **One folder per product.** This is the recommended option.
   - **Same file name.** For example, `rose-clutch-1.jpg` and `rose-clutch-2.jpg` become one product.
   - **One product per photo.**
4. Choose a default category, price and stock for the batch. Products without a price are always saved as **drafts**, so they never appear in the shop unpriced.
5. Choose the background treatment:
   - **Studio clean-up (built-in, free).** It removes a plain white or light backdrop and places the product on the Beglet ivory studio background with a soft shadow, matching the rest of the site. It works best on photos shot on a plain white backdrop. If a photo's background isn't plain, the original is kept and you're told why.
   - **remove.bg (AI).** Works on any background. Paste a remove.bg API key on the same page first; each photo uses one remove.bg credit.
   - **Keep as is.**
6. Click **Upload & create** and keep the page open while the progress bar runs. Each photo takes a few seconds, and they are processed one at a time so hosting time limits are never hit.
7. Open each new product with **Edit** to check the name, price and description, then publish it.

### Preparing a ZIP
```
my-upload.zip
├── Sunflower Handle Clutch/
│   ├── 1-front.jpg        ← first file (A→Z) becomes the main image
│   └── 2-open.jpg
├── Voyager Ship Gift Set/
│   └── box.jpg
└── products.csv           ← optional
```

### products.csv (optional)
Download the template from the Bulk upload page. Columns:

| Column | Meaning |
|---|---|
| `folder` | Folder name (or file name, without the extension) this row applies to |
| `name` | Product name. If blank, the folder name is used |
| `category` | Category slug or name (e.g. `gift-sets`). If blank, the batch's category is used |
| `price`, `sale_price` | Regular price and an optional lower sale price |
| `stock` | Quantity on hand |
| `short_description`, `description` | Text shown on the product page (basic HTML is allowed in `description`) |
| `status` | `draft` or `published` |

**Limits:** up to 150 photos per batch and 15 MB per photo; a ZIP can be up to 400 MB when extracted. The included `.user.ini` raises PHP's upload limits. If your host ignores that file, set the same values in cPanel → **MultiPHP INI Editor**.

## 2. One product at a time
**Admin → Catalogue → Products → Add product.** This screen has every field: variants (colours), per-variant stock and prices, gallery images with alt text, related products, SEO and more.

## Product videos

**One product:** Admin → Products → edit → **Images** tab → *Videos* → **Upload videos** → **Save product**.

- MP4 is best (every phone and browser plays it); WebM and MOV also work.
- Up to 100 MB each, or less if your host's PHP upload limit is lower (the page shows the real limit).
  Short clips of 10–40 seconds at 1080px load fastest. A large phone video can be made smaller with
  HandBrake (free) or your phone's "share as smaller video" option.
- A still frame is taken automatically as the poster image. To use your own, upload a *Poster image*
  under the video after saving.
- Each video can have a title and an order number, and has a *Delete* box.
- On the shop page, videos appear after the photos in the gallery, with a play icon on the thumbnail and a
  **Watch video** button on the main photo. Google also gets the video details (VideoObject), so the video
  can show in search results.

**Bulk upload:** put `video.mp4` (any name) inside the product's folder in the ZIP, next to its photos.

If the site was installed before 21 December 2026, run `install/upgrade-2026-12-product-videos.sql` once
in phpMyAdmin first.

## 3. Re-creating the whole catalogue from studio photos (developer route)
The current catalogue was produced from the studio photo batch with:
```bash
pip install "rembg[cpu]" pillow
python3 tools/process-product-photos.py "/path/to/photos"   # AI cut-outs + compositions + banners
php tools/build-sample-data.php                              # regenerates install/*.sql
```
Product names, categories, prices and which photos belong to which product are defined in `tools/catalogue.php`. This route uses a stronger AI model than the built-in clean-up, but it needs Python on your own computer, not on the hosting.

## Banners and homepage images
- **Hero slides:** go to *Storefront → Hero slides*. Upload a desktop image (2400×1200) and a mobile image (900×1400). Keep products on the right-hand side of the desktop image and in the top 40% of the mobile image, so the text stays readable.
- **Homepage sections** (gift-set highlight, brand story, newsletter): go to *Storefront → Homepage builder → Edit*. Save as a draft, **Preview** it, then **Publish**.

## Product FAQs

Admin → Products → open a product → **FAQs** tab.

- Type a question and its answer. Click **Add question** for more — there is no limit.
- **Position** sets the order (lower numbers first).
- Tick **Delete this question** and save to remove one.
- Click **Save product**. The questions appear on the product page under "Frequently asked questions" and are sent to Google as FAQ data.
- **Duplicate** copies a product's FAQs to the new product.
