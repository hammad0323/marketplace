# Digital signage × The Hashir

This folder holds your signage system (`backend/` = PHP API + web app + web TV display, `app/` = Flutter management app + Android TV player), now connected to The Hashir.

**No database structure was changed, in either database.** The integration only adds rows (widget types, templates, a plan) to the signage database and reads The Hashir database through its normal code.

## What it does

| Feature | How it works |
|---|---|
| **7 Masjid widgets** | `masjid_prayer_times` (Adhan + Iqamah, next prayer highlighted, Arabic names, Hijri date, Jumu'ah on Fridays, vertical or horizontal), `masjid_next_prayer` (live countdown), `masjid_jummah` (all sessions: khutbah, salah, khateeb), `masjid_profile` (logo, name, address), `masjid_date` (time + Gregorian + Hijri), `masjid_announcements`, `masjid_events` (events and/or programs). They read live data from The Hashir, so a time changed in the Hashir portal shows on every TV within a few minutes. |
| **4 mosque templates** | Masjid Prayer Board (landscape), Masjid Prayer Board (portrait), Jumu'ah Mubarak, Masjid Notice Board, in the "Religious & Community" category. |
| **Open Screen Studio from The Hashir** | Portal → *Digital screens* → **Open Screen Studio**: a signed, one-time, 2-minute link signs the mosque into the signage web app. Its signage account is created on first use, linked to its Hashir profile, and gets the *Masjid* plan. Super admins can do the same from a mosque's page (*Screen Studio* button). |
| **Sign in with The Hashir** | Web login page and the Flutter app: mosques sign in with their Hashir **portal username + password**. The signage server asks The Hashir to verify them (HMAC-signed request); passwords are never stored on the signage side. |
| **Automatic mosque** | New Masjid widgets, and screens made from Masjid templates, are filled with the signed-in mosque. Any mosque can be chosen in the widget settings (search The Hashir). |
| **Offline TVs** | The signage server caches each mosque's data (`HASHIR_FEED_TTL`, default 2 min) and keeps serving the last copy if The Hashir is unreachable. The web display and the TV app also keep the last copy on the device. |

### How the pieces talk

```
TV app / web display / editor ──GET──▶ signage  api/hashir/feed.php?venue_id=ID   (cached, public)
                                              └──GET──▶ The Hashir  /api/signage/feed?venue=ID
Editor mosque picker ──GET──▶ signage api/hashir/search.php ──▶ The Hashir /api/signage/search?q=
"Sign in with The Hashir" ──POST──▶ signage api/auth/hashir-login.php ──POST (X-Signature)──▶ The Hashir /api/signage/verify
Hashir portal "Open Screen Studio" ──redirect──▶ signage web/sso.php?token=…   (HMAC token, 2 min, one-time)
Account link: signage user_settings row  setting_key = 'hashir_venue_id'
```

## Set-up (about 15 minutes)

1. **Back up** both databases and the signage files.
2. **Choose a shared secret**: 40+ random letters and digits, e.g. from a password manager. It must be the same on both sides and never shared.
3. **Signage server**: upload `backend/` over your current signage backend (keep your `config/config.local.php`, `uploads/` and `.htaccess`). In `config/config.local.php` add:
   ```php
   'HASHIR_URL'    => 'https://www.thehashir.com',
   'HASHIR_SECRET' => 'YOUR-SHARED-SECRET',
   ```
   (`HASHIR_PLAN_KEY`, `HASHIR_EMAIL_DOMAIN` and `HASHIR_FEED_TTL` have sensible defaults; see `config/config.php`.)
   Your `.htaccess` was not in the zip, so keep the one already on the server. `router.php` shows the rules it needs.
4. **Signage database**: in phpMyAdmin run `backend/database/migrations/2026_12_hashir_masjid.sql`. It is safe to run more than once.
5. **The Hashir**: in `thehashir/config/config.php` set
   ```php
   define('SIGNAGE_URL', 'https://YOUR-SIGNAGE-DOMAIN/backend');   // folder that contains /api and /web
   define('SIGNAGE_SECRET', 'YOUR-SHARED-SECRET');
   ```
   (or the environment variables `TH_SIGNAGE_URL` / `TH_SIGNAGE_SECRET`). The portal menu then shows **Digital screens**.
6. **Flutter app**: build as before (`--dart-define=API_BASE_URL=https://YOUR-SIGNAGE-DOMAIN/backend`). The login screen has **Sign in with The Hashir**; the editor's *Add widget* sheet starts with the *Masjid* group.
7. **Test**: sign in to the Hashir portal as a mosque → *Digital screens* → *Open Screen Studio* → create a screen from *Masjid Prayer Board* → Publish → *Display code* → open `/web/display.php` on a TV/PC and enter the code.

## Plans

Accounts created from The Hashir get the **Masjid** plan: 5 screens, 3 playlists, 3 TVs, 1 GB, the Masjid widgets plus the basic widgets. Change it in the signage *Admin → Plans*, or point `HASHIR_PLAN_KEY` at another plan. The Masjid widgets were also added to the *Free* and *Starter* plans; plans with "all widgets" already include them.

## Tested (locally, with your SQL exports)

- [✓] The Hashir feed returns profile, 8 days of prayer times in the mosque's time zone, Hijri date, Jumu'ah, announcements, events and programs
- [✓] Wrong Hashir password rejected; correct one creates and links the signage account on the Masjid plan; a second sign-in reuses it
- [✓] Portal *Open Screen Studio* signs in through `web/sso.php` (a token can't be reused)
- [✓] All 4 templates create screens with every Masjid widget filled with the mosque automatically; publish + display code work
- [✓] Web TV display renders all templates (landscape and portrait) with no JavaScript errors: next prayer + countdown, Jumu'ah replacing Dhuhr on Fridays, Arabic names
- [✓] Migration runs twice without duplicates
- [✓] Flutter: `flutter analyze` 0 errors; `flutter test test/masjid_widgets_test.dart` renders all 7 widgets at 4 sizes with no layout overflow (33 tests pass)
- [ ] On your servers: Flutter app on a real Android TV, and the live domains talking to each other (HTTPS, firewall)

## Notes

- The default DB password was removed from `backend/config/config.php` before committing. Keep it in `config.local.php` (git-ignored) or environment variables.
- Customer uploads (`uploads/images/2026`, videos) were not copied into the repository; template and sample images were.
- `app/lib/core/core` and `app/lib/core/features` were unused duplicate copies of other files and were left out.
