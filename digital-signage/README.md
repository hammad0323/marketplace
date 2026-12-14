# The Hashir: Digital Signage upgrade


> On thehashir.com the website folders go inside `public_html/thehashirapi/` (see `UPLOAD-GUIDE.md`). If anything shows a 500 error, open `.../thehashirapi/display_api/check.php`.

> The classic widget manager (`display_admin/`) has been removed; everything is in `signage/`. TVs pair by showing a QR code that you scan from **My screens → Scan TV QR**.

> **Uploading to your server? Start with [`UPLOAD-GUIDE.md`](UPLOAD-GUIDE.md).**
> It shows where every folder goes. `public_html/` here is your hosting's `public_html/`, next to
> `thehashirapi/`, and `flutter_app/` has the same layout as your `signage.zip`.

This folder holds the upgrade of the existing Display Management system for
web and mobile. The web panel, the TV player and the mobile app all use the
same database and the same API (`display_api`).

> **New: template-based visual designer.** Display Management now opens on a
> gallery of 39 ready-made templates. You customise one in a free-position
> editor (like Canva), publish it and scan a QR code on the TV.
> **Install it with [`docs/INSTALL.md`](docs/INSTALL.md)**;
> [`docs/DESIGNER.md`](docs/DESIGNER.md) explains the editor, the design
> format and the live mosque-data fields.

| Folder | What it is | Live URL (default) |
|---|---|---|
| `database/2026_12_signage_upgrade.sql` | Additive, re-runnable DB migration | n/a |
| `database/2027_01_signage_designer.sql` | Designer tables (templates, designs, `screens.design_id`) | n/a |
| `database/2027_01_signage_templates.sql` | The 39 ready-made templates | n/a |
| `database/2027_02_signage_playlists.sql` | Playlists (several designs in turn, with durations and effects) | `th_display_playlists`, `th_display_screens.playlist_id` |
| `public_html/signage/` | **Display Management web app**: templates, editor, designs, screens | `/signage/` |
| `public_html/display_api/` | PHP API shared by web, TVs and the app | `/display_api/` |
| `public_html/display/` | Full-screen TV / browser player (offline-capable) | `/display/{SCREEN_CODE}` |
| `flutter_app/` | The existing `hashir_app`, upgraded | n/a |

For what was found in the original project and why things were built this
way, see [`docs/ANALYSIS.md`](docs/ANALYSIS.md).

---

## 1. Deploy (staging first)

**`display_api` replaces the live one.** The uploaded zip had no
`display_api` folder, so it was rebuilt to match exactly what the
installed mobile app calls. Deploy it to a staging copy first and check the
current app against it before you replace production.

1. **Back up the database.**
2. **Run the migration**: `database/2026_12_signage_upgrade.sql`, in phpMyAdmin → Import.
   - It only adds things: columns, three tables, settings and widget rows.
   - It drops, renames and deletes nothing.
   - It is safe to run twice.
   - Screens that were already published keep showing what they showed before.
3. **Upload `public_html/display_api/`** to `/display_api/`.
   1. Copy `config.local.php.example` to `config.local.php`.
   2. Put the real DB credentials in `config.local.php`. It is git-ignored; never commit it.
   3. Make `uploads/display/` writable by PHP.
   4. Requires PHP 7.4 or newer with `mysqli`.
4. **Upload `public_html/display/`** to `/display/` and `public_html/display_admin/` to `/display_admin/`.
   - Apache needs `mod_rewrite`; the `.htaccess` files are included.
   - If the folders live elsewhere, edit `display/assets/config.js`, `display_admin/assets/config.js`, and `DS_*_URL_BASE` in `config.local.php`.
5. **HTTPS is required** for the player's offline mode (service workers only run on HTTPS) and for camera QR scanning.
6. **Mobile app.** Run `flutter pub get`, then build as usual. New packages: `qr_flutter` and `flutter_cache_manager`.
   - For Android TV, add the following to `android/app/src/main/AndroidManifest.xml` (the uploaded zip had no `android/` folder):
     - the `android.intent.category.LEANBACK_LAUNCHER` intent filter;
     - `<uses-feature android:name="android.software.leanback" android:required="false"/>`;
     - `<uses-feature android:name="android.hardware.touchscreen" android:required="false"/>`.

Rollback: put the previous `display_api` back. The new columns and tables do not
affect it.

## 2. Using it

### Web Display Manager: `/display_admin/`

Sign in with the mosque's The Hashir username and password (the same as the
app). Super-admins (`th_admin_table`) use "Administrator". They pick a
mosque, and can move a screen to another mosque.

- **Screens**: create from a template, a layout or blank (landscape/portrait); edit, duplicate, rename, delete; version history and restore.
- **Editor**:
  - Drag widgets from the palette onto the canvas.
  - Move and resize them with snapping and guides; move them between zones; layers.
  - Undo and redo.
  - Per-widget settings: duration, animation, days and hours, style, position.
  - Autosaves as a draft; **Publish** sends it to the TVs.
  - **Preview** plays it exactly as a TV will.
- **Connect a TV** (on every screen):
  - a QR code;
  - the 6-digit pairing code;
  - the public link;
  - "new code", and the list of connected TVs.
- **Displays**: every paired TV, with online/offline state, last seen and offline-cache status. Rename, move to another screen, or disconnect.
- **Media**: upload images and videos once and reuse them everywhere.

### Widgets

| General | Mosque (filled from the database, never typed in) |
|---|---|
| Image | Daily prayer times |
| Image carousel | Next prayer countdown |
| Video | Jummah times |
| Text editor (rich text) | Mosque information |
| Heading | Mosque logo and details |
| Scrolling ticker | Mosque announcements |
| Digital clock | Upcoming programs |
| Date and time (with Hijri) | Events |
| Custom announcement / text slides | Services |

The mosque widgets read `prayer_timings`, `th_jummah_prayers`, `th_venue`,
`th_announcement` and `th_details` through `venue_data.php` and the player
manifest. They update when the mosque's data changes.

### Pairing a TV

There are three ways, and each identifies exactly one screen:

1. **Scan the QR** from "Connect a TV" with the TV's or a phone's camera. The QR holds `/display/{SCREEN_CODE}?pair={PAIRING_CODE}`. The server pairs the device only if **both** belong to the same screen. A mismatched QR shows an error and never plays another screen.
2. **Type the code.** Open `/display/` on the TV (or the app's "Use this device as a display") and type the 6-digit code.
3. **Claim from the dashboard.** The TV shows its own claim code and QR, and an admin claims it at `/display_admin/#/devices/claim/{code}`. This suits TVs where typing is awkward.

After pairing, the TV remembers its screen and starts straight into playback
on every power-up. "New code" stops old codes and QRs from working. TVs that are
already paired keep playing.

### Mobile app

- **Designer** (Mosque Login → tabs Dashboard · Templates · Designs · Screens · Profile):
  - template gallery with categories, search and landscape/portrait filters;
  - My designs: edit, preview, publish, show on a screen, rename, duplicate, save as template, reset, delete;
  - create a screen with a design and connect a TV by QR code.
  - The editor is the web editor running inside the app, already signed in. On phones it uses a bottom tab bar and bottom sheets.
  - "Use this device as a display" plays design screens through the same web player, so they look the same as on a Smart TV.
- **Screens list:**
  - each screen shows its code and how many TVs are online;
  - the menu adds **Connect a TV** (QR, code, link) and **Publish changes**.
- **Editor**: the new widgets, plus a Playback section (duration, animation, days, hours) and time format/auto-fit.
- **Save Draft** keeps a live screen on air.
- **Use this device as a display** (on the Mosque Login and Dashboard screens): turns a phone, tablet or Android TV into a player, with offline media, using the same pairing code.

## 3. How offline playback works

- **The manifest.** `player/manifest.php` returns everything a screen needs in one response:
  - the published design;
  - widget defaults;
  - 7 days of prayer times;
  - Jummah;
  - mosque details;
  - announcements, events, programs and services;
  - the media list.

  Players poll it with `since=<content_hash>`. When nothing changed, the reply is a few bytes.
- **Browser/TV player** (`/display/`):
  - The manifest is kept in `localStorage`; images and videos in Cache Storage (`ds-media-v1`).
  - A service worker serves the page, the scripts and the media offline, including the byte-range requests that video needs.
  - Files are fetched once per URL, and uploads always get new names.
  - Changes are pre-loaded off-screen and cross-faded in, so there is no black frame.
  - Videos loop on the element (`loop`), without reloading.
- **Mobile app:**
  - The manifest is stored in shared preferences.
  - Images go through the `cached_network_image` cache. Videos go to a dedicated 1-year cache and play from the local file.
- **Without internet:**
  - Both players keep playing the last published content, and the prayer times roll over to the next stored day.
  - A small cloud icon shows the player is offline.
  - They resync automatically when the connection returns.

## 4. Smart TV and browser limitations

- **HTTPS is required** for the service worker. Without it, the player still runs and keeps the manifest, but media is not available offline after a reboot.
- **Old TV browsers.** Samsung Tizen 4 (2018) and LG webOS 4 use Chromium 56–68. The player and renderer avoid newer JavaScript and CSS for this reason.
  - On anything older, playback may work but offline mode may not.
  - Some built-in TV browsers do not support service workers at all.
- **Storage quotas.** TV browsers often allow only 50–300 MB and may evict the cache under pressure. Keep videos short and compressed (H.264 MP4, 1080p, about 5 Mbps). The Displays page shows each TV's cache status.
- **Autoplay.** Browsers only autoplay **muted** video, so video widgets start muted on browser players.
- **No kiosk mode from a web page.** A web page cannot stop the TV from sleeping, switch input or turn on at boot. Use the TV's own settings (auto power-on, "start in browser"), or better:
- **Recommended hardware**: an Android TV box or stick running the app's display mode (full screen, keeps the screen on, files on disk), or a Chromium-based kiosk device. These are the most reliable options for 24/7 screens.

## 5. Security notes

- Never commit `display_api/config.local.php`, a database dump, or any real password or token.
- Device tokens are random 256-bit values. Pairing codes are rate-limited per IP (20 wrong codes per 15 minutes).
- Existing account passwords are checked as they are stored today. This upgrade does not rehash or migrate them.
