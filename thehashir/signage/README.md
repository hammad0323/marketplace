# Digital screens in The Hashir

Digital signage is part of The Hashir. There is no separate signage server or database any more:
- **Code:** this folder, `/signage` inside the Hashir website. It holds the apps' API, Screen Studio, the web TV display and the cron jobs.
- **Database:** The Hashir database. The signage tables are new and all start with `th_signage_`.
- **Login:** The Hashir login (`th_venue` for mosques, `th_admin_table` for admins). It's the same session as the portal and Super Admin.
- **Settings:** The Hashir `config/config.php`. Signage has no database settings of its own.
- **Design:** The Hashir portal's colours, logo and menu.

## How mosques use it
- **Portal (web):** sign in at `/portal/login`. Then:
  - the **Digital screens** card on the dashboard shows screens, live screens, playlists, TVs and display codes;
  - **Digital screens** in the menu opens the screens.
  - The portal menu stays on the left, so the mosque moves between its profile, prayer times and screens freely. Logging out of either logs out of both.
- **The Hashir app:** Profile → Mosque Login, then the masjid's username and password.
- **TV:** open the screen's display code in any browser (`/signage/web/display.php`) or the TV player app; or pair the TV as a managed display.
- **Admins:** Super Admin → **Digital screens** opens the signage admin (plans, templates, accounts, TVs). On a mosque's page in Super Admin, "Digital screens" opens that mosque's account.

## What comes from where
| Need | Table |
|---|---|
| Mosque / organization login | `th_venue` (username, password: bcrypt, legacy MD5 or plain text) |
| Admin login | `th_admin_table` |
| Prayer times widget | `prayer_timings` (Adhan, Iqamah, sunrise, sunset, Hijri date), in the mosque's time zone |
| Jumu'ah widget | `th_jummah_prayers` |
| Mosque name, logo, address | `th_venue`, `th_city`, `th_state`, `th_country` |
| Announcements, events, programs | `th_announcement`, `th_details`, `th_categories` |
| Old display-builder screens | `th_display_screens`, `th_display_media`: converted once at the mosque's first visit (originals untouched) |
| Screens, playlists, schedules, TVs, display codes, media library | the new `th_signage_*` tables |

Each Hashir account that opens Digital screens gets one row in `th_signage_users`, plus a `th_signage_user_settings` row (`hashir_venue_id` or `hashir_admin_id`). That row holds the account's screens, TVs and limits. It has a random password that can never be used to sign in. No password, e-mail or contact detail is copied.

## Install (once)
1. **Back up** The Hashir database and files.
2. Upload the website files including this `signage/` folder. Keep the `.htaccess` in `signage/`; it protects `config`, `includes`, `database`, `logs` and uploads.
3. phpMyAdmin → The Hashir database → **Import** `signage/database/install.sql`.
   - It only creates the `th_signage_*` tables and their starting data (roles, plans, templates, Masjid widgets).
   - It never changes or removes an existing table, and it's safe to import twice.
4. Moving your existing screens from the old separate display database (creatifty `seperate_display`)?
   - Open `signage/database/migrate_from_display.sql`.
   - Replace `OLD_DISPLAY_DB` with that database's name (for example `u925768674_display`).
   - Import it into The Hashir database. The Hashir database user must be allowed to read the old database.
   - Copy the old server's `uploads/` folder into `signage/uploads/`.
   - Ids stay the same, so paired TVs and display codes keep working once the TVs point to the new address.
5. In The Hashir `config/config.php`, set `SIGNAGE_SECRET` to 64 random characters. It signs login tokens and media links.
6. Make `signage/uploads/` and `signage/logs/` writable (755 or 775).
7. Open `https://www.thehashir.com/beta/signage/api/hashir/status.php`. `next_step` says what is still missing, or "All set".
8. **Cron** (cPanel → Cron Jobs), optional but recommended:
   - `php /home/…/public_html/beta/signage/cron/mark_offline_devices.php` every 5 minutes;
   - `cleanup.php` daily;
   - `optimize_videos.php` every 10 minutes (needs ffmpeg).
9. **Apps:** the Hashir app and the signage/TV app now connect to `https://www.thehashir.com/beta/signage`.
   - When the new website moves from `/beta` to the web root, the address becomes `/signage`.
   - Build both apps again with `--dart-define=API_BASE_URL=https://www.thehashir.com/signage`.
   - Existing TVs must then be pointed to the new address.

## The old creatifty signage server
Once the steps above work, the creatifty `seperate_display` server and its database are no longer used.
Keep them until you have checked your screens and TVs on The Hashir, then switch them off.

## Tested locally (with your SQL exports)
- [✓] `install.sql` imported twice into The Hashir database: only `th_signage_*` tables added (41 tables, 2 views)
- [✓] `migrate_from_display.sql`: every table copied with the same row counts (accounts, screens, widgets, playlists, TVs, display codes, media, templates)
- [✓] Signage API test suite on The Hashir database: 299 / 299 pass
- [✓] MariaDB query log over the API tests, web pages, cron jobs and portal: 4,457 queries, none to an old table name, nothing touches your existing `screens` table
- [✓] Signed out → Digital screens → portal login → back to Digital screens; portal menu and dashboard card; editor with live prayer times; TV display by code; mobile layout; logout signs out of both; Super Admin → Digital screens admin; app login with a `th_venue` username
- [ ] On your server: Apache `.htaccess` rules (Apache isn't installed here), the database user's permission to read the old display database, file permissions, a real Android TV
