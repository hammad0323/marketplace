# Digital signage × The Hashir

`backend/` = PHP API, web app and web TV display · `app/` = Flutter management app and Android TV player.

## How the two databases are used

**Nothing in the Hashir database was created, renamed or changed.** The signage server opens a second, direct
connection to the Hashir database and reads the existing tables. Signage keeps its own database only for what has
no home in The Hashir: screen designs, playlists, schedules, paired TVs, display codes and its media library.

| Need | Where it comes from |
|---|---|
| Mosque / organization login | `th_venue.username` + `th_venue.password` (checked there; bcrypt, legacy MD5 or plain text) |
| Admin login | `th_admin_table` (`user_name` or `admin_email` + `admin_password`, `admin_status = 1`) |
| Change password (app / web) | written to `th_venue.password` / `th_admin_table.admin_password` as a hash, so it also works on the Hashir portal |
| Forgot password | the Hashir portal's reset (`/portal/forgot`) |
| Mosque name, logo, address, contact | `th_venue` + `th_city` / `th_state` / `th_country` |
| **Prayer times widget** | **`prayer_timings`** (Adhan/Iqamah, sunrise, sunset, `islamic_date`), in the mosque's own time zone |
| Jumu'ah widget | `th_jummah_prayers` (current schedule, or the last one of the season, marked as possibly outdated) |
| Announcements / events / programs | `th_announcement`, `th_details`, `th_categories` |
| Old display-builder screens | `th_display_screens` + `th_display_media`, converted once into the new editor (originals untouched) |

**The one small link.** Every signage table points at `users.user_id` through foreign keys, so each Hashir account
that signs in gets one linking row in the signage `users` table:
- an internal e-mail (`venue-213@masjid.thehashir.com`), a random unusable password, and its name;
- a `user_settings` row `hashir_venue_id` = 213, or `hashir_admin_id` for admins.

No password, e-mail or contact detail is copied. The name and time zone are refreshed from The Hashir at every sign-in. Such a linking row can never sign in with its own password.

## What mosques get

- **7 Masjid widgets:** prayer times, next prayer with countdown, Jumu'ah, mosque name & logo, Hijri + Gregorian date, announcements, events/programs. They fill in the signed-in mosque automatically, and any other mosque can be picked by searching `th_venue`.
- **4 templates:** Masjid Prayer Board (landscape and portrait), Jumu'ah Mubarak, Masjid Notice Board.
- **One login everywhere:** Hashir username + password on the signage web login and in the Flutter app ("Email or Hashir username"). Admins use their Hashir admin login.
- **One click from the portal:** *Digital screens → Open Screen Studio* (signed, one-time, 2-minute link).
- **Old screens kept:** live screens from the earlier display builder are converted at the mosque's first sign-in. Prayer times, Jumu'ah, logo, info, clock, headings (with `{{mosque_name}}` filled in), tickers, announcements, images and carousels are all mapped; published screens are published again. Images are copied when `HASHIR_ROOT_DIR` is set. Deleted old screens are skipped.

## Set-up

1. **Back up** both databases and the signage files.
2. **Database user for The Hashir** (cPanel → MySQL Databases): either reuse the existing Hashir DB user, or create one and grant it on the Hashir database:
   - `SELECT` (required);
   - `UPDATE` on `th_venue` and `th_admin_table` (password changes and migrating plain-text passwords to hashes).
3. **Signage `config/config.local.php`** (keep your existing values, add):
   ```php
   'HASHIR_DB_HOST' => 'localhost',
   'HASHIR_DB_NAME' => 'u925768674_thehashir',
   'HASHIR_DB_USER' => '…',
   'HASHIR_DB_PASS' => '…',
   'HASHIR_URL'       => 'https://www.thehashir.com',
   'HASHIR_MEDIA_URL' => 'https://www.thehashir.com',
   'HASHIR_ROOT_DIR'  => '/home/u925768674/public_html',   // to copy images of old display screens ('' = skip)
   'HASHIR_SECRET'    => 'same value as SIGNAGE_SECRET in The Hashir',
   ```
   Keep `HASHIR_PASSWORD_MIGRATE` at `'1'` (same rule as The Hashir website) or set `'0'` if another system still compares plain-text passwords.
4. **Signage database:** run `backend/database/migrations/2026_12_hashir_masjid.sql` in phpMyAdmin. It only inserts rows (widget types, templates, the *Masjid* plan) and is safe to run twice.
5. **The Hashir `config/config.php`:** `SIGNAGE_URL` (the signage backend address) and `SIGNAGE_SECRET` (same secret). The portal then shows *Digital screens*.
6. Upload `backend/`. Keep your `config/config.local.php`, `uploads/` and `.htaccess` on the server.
7. **Check the set-up:** open `https://YOUR-SIGNAGE-DOMAIN/backend/api/hashir/status.php` in a browser. `next_step` says what is still missing.
8. **Flutter app:** build as before with `--dart-define=API_BASE_URL=https://YOUR-SIGNAGE-DOMAIN/backend`.

## Tested locally (with your SQL exports)

- [✓] Mosque login with a `th_venue` username; wrong password rejected; plain-text password replaced by a hash after login
- [✓] Admin login with `th_admin_table` username and with admin e-mail → signage super admin
- [✓] A linking row's internal e-mail can't be used to sign in, with any password
- [✓] Change password in the app API → written to `th_venue`; old password stops working
- [✓] Prayer times read directly from `prayer_timings` (8 days, Toronto time zone, Hijri date), Jumu'ah from `th_jummah_prayers`
- [✓] Old screens of venue 1 and venue 213 converted (5 live screens; 17 deleted ones skipped); carousel images copied with thumbnails; converted screens render on the TV display
- [✓] Web login, Hashir portal single sign-on, Flutter `analyze` (0 errors) and widget tests (33 pass)
- [ ] On your servers: the database user's permissions, `HASHIR_ROOT_DIR` path, a real Android TV
