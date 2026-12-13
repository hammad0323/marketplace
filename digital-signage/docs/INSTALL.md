# Installation and configuration: template-based designer

This guide installs the **template-based visual designer**: the template
gallery, the visual editor, designs, screens with QR pairing and offline
playback. It goes on top of the earlier signage upgrade and uses the same
database, API and user accounts.

## What goes where

> **On thehashir.com these folders live inside `public_html/thehashirapi/`**
> (so the website is `https://www.thehashir.com/thehashirapi/signage/` and the TV
> player `https://www.thehashir.com/thehashirapi/display/{SCREEN_CODE}`).
> The folders find each other automatically wherever they are, as long as the
> four stay side by side. Step-by-step: see `UPLOAD-GUIDE.md`. To diagnose a
> problem, open `display_api/check.php` in a browser.

| From this repository | Upload to | Public URL |
|---|---|---|
| `public_html/display_api/` | `/display_api/` | API used by the web app, the TVs and the mobile app |
| `public_html/signage/` | `/signage/` | **Display Management web app**: `https://thehashir.com/signage/` |
| `public_html/display/` | `/display/` | **TV player**: `https://thehashir.com/display/{SCREEN_CODE}` |
| `public_html/display_admin/` | `/display_admin/` | The earlier widget-based manager (still works) |
| `database/*.sql` | phpMyAdmin → Import | n/a |
| `flutter_app/` | Your Flutter project | n/a |

## 1. Back up

Export the whole database first (phpMyAdmin → Export → Quick → SQL), and
keep a copy of the current `display_api`, `display` and `display_admin` folders.

## 2. Run the migrations, in this order

1. `database/2026_12_signage_upgrade.sql`. Skip it if you already installed the earlier upgrade; running it again is harmless.
2. `database/2027_01_signage_designer.sql`. It adds:
   - `th_display_design_templates`: the template library;
   - `th_display_designs`: each mosque's saved designs;
   - `th_display_screens.design_id`: which design a screen plays;
   - the `max_designs_per_venue` setting (default 100).
3. `database/2027_01_signage_templates.sql`. It loads the 39 ready-made templates.
   - It is keyed on `template_key`, so running it again updates the templates instead of duplicating them.
   - Mosques' own designs and saved templates are never touched.

None of these drops, renames or deletes existing tables, columns or rows.
Users, mosques, prayer times, Jumu'ah times, events, programs and services
are only **read**: designs show them live and never copy them, so no
duplicate mosque or prayer-time records are created.

## 3. Upload the API

1. Upload `public_html/display_api/` to `/display_api/`.
2. If `config.local.php` does not exist yet:
   1. Copy `config.local.php.example` to `config.local.php`.
   2. Fill in the database name, user and password.
   - Never commit or share this file.
3. Make `display_api/uploads/display/` writable by PHP. Uploaded images and videos go there.
4. Requirements: PHP 7.4+ with `mysqli`, and Apache with `mod_rewrite` (the `.htaccess` files are included).

**Passwords are unchanged.** Mosque and admin logins check passwords exactly
as they are stored today (plain text). Nothing is hashed, migrated or reset,
and existing users sign in with their current username and password.

## 4. Upload the web app and the player

1. Upload `public_html/signage/` to `/signage/`.
2. Upload `public_html/display/` to `/display/`.
   - The template thumbnails live in `signage/assets/templates/`.
   - The fonts, icons and the shared renderer live in `display/assets/`.
   - Both folders must be on the same site.
3. If you use other folder names, edit:
   - `signage/assets/config.js` (`apiBase`, `playerBase`);
   - `display/assets/config.js`;
   - `DS_SITE_BASE_URL` / `DS_DISPLAY_URL_BASE` in `config.local.php`.
4. **Use HTTPS.** The player's offline mode (service worker) and camera QR scanning only work on HTTPS.

Open `https://thehashir.com/signage/` and sign in with a mosque's username and password.

## 5. Mobile app

1. Copy `flutter_app/lib/` and `flutter_app/pubspec.yaml` into your Flutter project, the one that has the `android/` and `ios/` folders.
2. Run `flutter pub get`. The only new package is `webview_flutter`.
3. Check the URLs in `lib/mosque_admin/core/constants.dart`: `apiBaseUrl`, `signageWebUrl` and `playerBaseUrl`.
4. Requirements:
   - Android: `minSdkVersion` 21 or higher (webview_flutter's requirement).
   - iOS: 12 or higher.
5. For Android TV boxes, add the `LEANBACK_LAUNCHER` lines from the main README.

## 6. Open Display Management from the mosque dashboard (optional single sign-on)

Mosque administrators can always sign in at `/signage/` with their usual
username and password. To add a **Display Management** button to the existing
mosque dashboard that opens it already signed in:

1. Generate a secret:

   ```bash
   php -r "echo bin2hex(random_bytes(32));"
   ```

2. Add it to `display_api/config.local.php`:

   ```php
   define('DS_SSO_SECRET', 'the-64-character-secret');
   ```

3. In the mosque dashboard, where the logged-in venue's id is known (`$venue_id`), add:

   ```php
   <?php
   // Same secret as DS_SSO_SECRET in display_api/config.local.php.
   $secret  = 'the-64-character-secret';
   $payload = json_encode(['venue_id' => (int) $venue_id, 'exp' => time() + 300]);
   $b64     = fn($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
   $sso     = $b64($payload) . '.' . $b64(hash_hmac('sha256', $payload, $secret, true));
   ?>
   <a href="/signage/#/sso/<?= $sso ?>" target="_blank">Display Management</a>
   ```

Each link works for 5 minutes and only for that mosque. Single sign-on stays
off until `DS_SSO_SECRET` is set.

## 7. Check it works

1. Sign in at `/signage/`. The dashboard should show your screens and 39+ templates.
2. Templates:
   1. Open a template.
   2. The preview should show **your** mosque's prayer times.
   3. Press **Use this template**.
3. In the editor:
   1. Change a text.
   2. Drag something.
   3. Wait for "All changes saved".
   4. Press **Publish**.
4. Screens:
   1. **Create screen**, then choose the design.
   2. Open the address it shows on a TV or another browser, or open `/display/` and scan the QR code.
   3. The design starts playing.
5. Offline:
   1. With the TV playing, unplug the network for a minute.
   2. It keeps playing.
   3. Plug the network back in, change something and publish.
   4. The TV updates within about a minute.

## Rollback

1. Put the previous `display_api`, `display` and `display_admin` folders back.
2. Remove `/signage/`.

The new tables and the `design_id` column are ignored by the old code, so
the database can stay as it is.
