# Taxi 06 — Website (PHP + MySQL)

Website for **Taxi 06 · Madjid Haddadi**, a taxi service in Val-d'Or and the Abitibi-Témiscamingue region. It has 4 home page designs, a full admin panel, SEO features and a sitemap generator.

## The 4 designs (each with its own header + footer)

| Link | Design | Colours |
|---|---|---|
| `index1.php` | Design 1 – Black & Gold | black / gold (like the business card) |
| `index2.php` | Design 2 – White, Yellow & Black | white / yellow / black |
| `index3.php` | Design 3 – White & Black | white / black (monochrome) |
| `index4.php` | Design 4 – Night Yellow | black / bright yellow |
| `index5.php` | Design 5 – Prestige Gold | black / gold, split banner with photo thumbnails |
| `index6.php` | Design 6 – Sunshine Pro | white / yellow / black, yellow banner panel |
| `index7.php` | Design 7 – Editorial Mono | white / black, magazine-style banner |
| `index8.php` | Design 8 – Midnight Cab | black / yellow, full-screen banner with tabs |

`index.php` (your main address) shows the design you pick in **Admin → Designs**.
The preview links index1-8 have `noindex` (unless that design is the active one), and the canonical URL always points to the main address, so Google won't see duplicate pages.

Home page sections, in this order (you can reorder them, hide them or edit them in the admin):
1. Hero carousel (Carousel Builder)
2. About / welcome
3. Services
4. Why choose us
5. Counters (24/7, 7/7…)
6. How to book (3 steps)
7. Service area (cities + map)
8. Testimonials
9. Call to action (call / text)

**Only the home page is online for now.** Menu and footer links are shown but disabled: clicking one shows "Page bientôt disponible". The call (`tel:`) and text (`sms:`) buttons always work. When you add pages, switch this off in **Admin → Menu & Links**.

## Installation (shared hosting / cPanel)

### Option A – import the ready database (fastest)
1. Upload the contents of the zip to `public_html`.
2. In cPanel, create a MySQL database + user (with all privileges).
3. In **phpMyAdmin**, select the database → **Import** → choose **`taxi06-database.sql`** → **Go**.
4. Edit **`config.php`** (DB_HOST, DB_NAME, DB_USER, DB_PASS).
5. Open your website: it works right away. Log in at `/admin/` with the default login written at the top of `taxi06-database.sql`, then **change the password** in Admin → Account.
6. Delete `install.php` and `taxi06-database.sql` from the server.

The `.sql` file contains everything: 7 tables, the 3 carousel banners, the 8 home sections, 6 services, 3 sample testimonials, all settings (phone, email, Facebook…), SEO tags and the admin user.

### Option B – automatic installer

1. Upload the contents of the zip to `public_html` (or a sub-folder).
2. In cPanel → **MySQL Databases**, create a database and a user, and give the user all privileges on the database.
3. Edit **`config.php`** and set `DB_HOST`, `DB_NAME`, `DB_USER` and `DB_PASS`.
4. Open `https://your-domain/install.php`, choose the admin username and password, and click **Install**.
5. Log in at `https://your-domain/admin/`.
6. (Recommended) Delete `install.php` from the server.

Requirements: PHP 7.4+ (8.x recommended) with PDO MySQL, and MySQL 5.7+ or MariaDB 10.3+. The `uploads/` folder must be writable (755).

## Admin panel (`/admin/`)

- **Dashboard** – overview, links to the 4 designs, SEO status.
- **Designs** – preview each design and choose which one `index.php` shows.
- **Carousel Builder** – add, edit, reorder and hide banners. Each banner has a heading, sub-heading, small tagline, background image (upload or pick from the library), 2 buttons, text position (left/centre/right) and overlay darkness, with a live preview.
- **Home Page Editor** – edit every section: titles, text, image, button, and lists of items (icon + title + text) that you can add, remove and reorder. You can also show/hide sections and change their order.
- **Services** – service cards (title, icon, text, SEO fields).
- **Testimonials** – customer reviews with stars. ⚠ The reviews installed with the site are **examples**: replace them with real reviews from Google or Facebook.
- **Menu & Links** – menu items, plus the switch that disables links.
- **Site Settings** – name, phone, SMS number, email, hours, area, Facebook, Google Maps, logo, favicon, footer text.
- **SEO** – meta title and description (with character counter and Google preview), keywords, social share image, Search Console verification, Google Analytics 4 and a robots.txt editor.
- **Sitemap** – generates `sitemap.xml` (including the carousel images) and lets you add extra URLs. The sitemap is also regenerated automatically when banners change.
- **Media Library** – upload and delete images.
- **Account** – change your username and password.

## SEO already included

Clean meta tags, canonical URL, Open Graph + Twitter cards, `TaxiService`/`LocalBusiness` JSON-LD (phone, area, 24/7 hours, Facebook), geo tags, `fr-CA` language, sitemap.xml with images, robots.txt, lazy-loaded images, compressed CSS/JS caching (`.htaccess`), and a mobile-first responsive layout.

## Images

- `assets/img/logo*.png`, `business-card.jpg` – supplied by the client.
- Photos – real photos from Flickr (Google Open Images dataset) under the Creative Commons **CC BY 2.0** licence. Credits are in `credits.html` (linked in the footer) and `IMAGE-CREDITS.txt`. If you replace all the photos with your own, you can remove the credits link.

Bootstrap 5 and Bootstrap Icons are bundled in `assets/vendor/` (MIT licence). Google Fonts load from Google.

## Security

Passwords are hashed with bcrypt. Every admin form has CSRF protection, uploads are checked to be real images (JPG/PNG/WEBP/GIF), PHP can't run in `uploads/`, `includes/` and `config.php` are blocked from the web, and login attempts are rate-limited.

## Troubleshooting: "it opens install.php" or shows "Setup check"

The home page checks the database before it shows anything:
- **"Cannot connect to the database"**: the details in `config.php` are wrong. On cPanel, the database name and user have a prefix (`myaccount_taxi06`), and the user must be added to the database with ALL PRIVILEGES.
- **"Tables were not found"**: the SQL was imported into another database. In phpMyAdmin, click your database first, then Import `taxi06-database.sql`.
- **It goes to install.php**: the database in `config.php` is empty. Import the SQL file, or use the installer.
- **Quick bypass**: create an empty file named `.installed` inside `uploads/`.

## Designs 5-8 extra sections

Designs 5-8 also show 3 extra home sections: an info bar, a booking form (sends the request by text message) and an FAQ. Designs 1-4 stay exactly as before. Edit them in Admin > Home Page Editor.
