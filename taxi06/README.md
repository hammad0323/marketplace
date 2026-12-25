# Taxi 06 — Website (PHP + MySQL)

Website for **Taxi 06 · Madjid Haddadi**, a taxi service in Val-d'Or and the Abitibi-Témiscamingue region. It has a home page, À propos, Services (with one page per service), Zone desservie and Contact pages, a full admin panel, SEO features and a sitemap generator.

## Pages

The website uses one design (black & gold, like the business card).

| Page | File | What's on it |
|---|---|---|
| Accueil | `index.php` | carousel + 8 home sections |
| À propos | `a-propos.php` | our story, our values, counters, reviews, call to action |
| Services | `services.php` | all 6 services with their text, how to book, why choose us, FAQ |
| One service | `service.php?s=courses-locales` | full text of one service, how to book, "book this service" box, other services |
| Zone desservie | `zone-desservie.php` | cities served + map, intercity trips, how to book |
| Contact | `contact.php` | phone / text / e-mail / Facebook cards, contact form, quick booking by text, FAQ |

The old link `index1.php` now redirects to the home page.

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

All menu and footer links work. You can still switch them off in **Admin → Menu & Links** (clicking a link then shows "Page bientôt disponible").

## Contact form

Messages sent from the Contact page are saved in **Admin → Messages** (with a "new" badge in the menu) and e-mailed to the address in **Admin → Site Settings** (the "contact form" e-mail, or the main e-mail if it is empty). The e-mail only arrives if your hosting allows PHP `mail()`; the message is always saved in the admin. The form has spam protection (hidden field, form token, max 5 messages per hour per visitor).

## Installation (shared hosting / cPanel)

### Option A – import the ready database (fastest)
1. Upload the contents of the zip to `public_html`.
2. In cPanel, create a MySQL database + user (with all privileges).
3. In **phpMyAdmin**, select the database → **Import** → choose **`taxi06-database.sql`** → **Go**.
4. Edit **`config.php`** (DB_HOST, DB_NAME, DB_USER, DB_PASS).
5. Open your website: it works right away. Log in at `/admin/` with the default login written at the top of `taxi06-database.sql`, then **change the password** in Admin → Account.
6. Delete `install.php` and `taxi06-database.sql` from the server.

The `.sql` file contains everything: 8 tables, the 3 carousel banners, the home and page blocks, 5 pages, 6 services, 3 sample testimonials, all settings (phone, email, Facebook…), SEO tags and the admin user.

### Option B – automatic installer

1. Upload the contents of the zip to `public_html` (or a sub-folder).
2. In cPanel → **MySQL Databases**, create a database and a user, and give the user all privileges on the database.
3. Edit **`config.php`** and set `DB_HOST`, `DB_NAME`, `DB_USER` and `DB_PASS`.
4. Open `https://your-domain/install.php`, choose the admin username and password, and click **Install**.
5. Log in at `https://your-domain/admin/`.
6. (Recommended) Delete `install.php` from the server.

Requirements: PHP 7.4+ (8.x recommended) with PDO MySQL, and MySQL 5.7+ or MariaDB 10.3+. The `uploads/` folder must be writable (755).

## Admin panel (`/admin/`)

- **Dashboard** – overview, latest messages, links to every page, SEO status.
- **Pages** – for À propos, Services, Zone desservie and Contact: the banner (title, text, background image), the Google title and description, sitemap options, and the blocks shown on the page.
- **Messages** – messages from the contact form: read, call / text / reply by e-mail, delete.
- **Carousel Builder** – add, edit, reorder and hide banners. Each banner has a heading, sub-heading, small tagline, background image (upload or pick from the library), 2 buttons, text position (left/centre/right) and overlay darkness, with a live preview.
- **Home Page Editor** – edit every section: titles, text, image, button, and lists of items (icon + title + text) that you can add, remove and reorder. You can also show/hide sections and change their order.
- **Services** – the services (title, icon, short text, full text, SEO fields). Each service has its own page.
- **Testimonials** – customer reviews with stars. ⚠ The reviews installed with the site are **examples**: replace them with real reviews from Google or Facebook.
- **Menu & Links** – menu items, plus the switch that disables links.
- **Site Settings** – name, phone, SMS number, email, hours, area, Facebook, Google Maps, logo, favicon, footer text.
- **SEO** – meta title and description (with character counter and Google preview), keywords, social share image, Search Console verification, Google Analytics 4 and a robots.txt editor.
- **Sitemap** – generates `sitemap.xml` (home page with the carousel images, every page and every service page) and lets you add extra URLs. The sitemap is also regenerated automatically when banners change.
- **Media Library** – upload and delete images.
- **Account** – change your username and password.

## SEO already included

Clean meta tags and canonical URL on every page, breadcrumbs (also as BreadcrumbList data), `Service` data on each service page, FAQ data, Open Graph + Twitter cards, `TaxiService`/`LocalBusiness` JSON-LD (phone, area, 24/7 hours, Facebook), geo tags, `fr-CA` language, sitemap.xml with images, robots.txt, lazy-loaded images, compressed CSS/JS caching (`.htaccess`), and a mobile-first responsive layout.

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
