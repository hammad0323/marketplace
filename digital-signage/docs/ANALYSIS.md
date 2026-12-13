# Analysis and design notes

This document records what the existing project contained, what was missing,
and why the upgrade is built the way it is. Deployment and usage are covered in
[`../README.md`](../README.md).

## 1. What was provided

### Flutter app (`hashir_app`)

The consumer app (mosques, events, programs, services, prayer times) contains
a **Mosque Admin** module (`lib/mosque_admin/`). That module covers:

- login with the mosque's The Hashir account;
- a dashboard;
- screens (create from a template or grid, rename, duplicate, delete, activate);
- a landscape editor (palette, canvas, schema-driven properties);
- a full-screen preview.

It calls `https://www.thehashir.com/display_api/*.php`:

- Authentication uses a Bearer token.
- Every response uses the envelope `{success, message, data, errors}`.
- Data is cached in shared preferences, so the app keeps working offline.

The zip contained `lib/` and `pubspec.yaml` but no `android/` or `ios/`
folders. The app can therefore be analysed (`flutter analyze`) but not built
from this copy.

### API zip

The zip holds the **consumer** API (`api/mosques`, `events`, `programs`,
`services`, `auth`, `notifications`, …) plus `config/` and `helpers/`.

**It contains no `display_api/` folder.** That is the backend the Mosque Admin
module depends on. It was rebuilt in `public_html/display_api/`, using these
sources:

- every call, field and response shape the Flutter app uses;
- the 13 existing `th_display_*` tables in the database dump.

The installed app keeps working against it, and the rebuild adds what the
upgrade needs. Because it replaces the live endpoint, deploy it to staging
first.

### Database

The dump has 45 tables. These are the ones that matter here.

**Signage (existing):**

- `th_display_screens` and `th_display_screen_versions`: a JSON configuration per screen, versioned.
- `th_display_templates` / `_versions` and `th_display_grids` / `_versions`.
- `th_display_widgets` and `th_display_widget_designs`: the widget catalogue, a field schema per widget, and design presets.
- `th_display_media`, `th_display_settings`, `th_display_venue_settings` (screen limits, enabled flag), `th_display_auth_tokens` and `th_display_audit_logs`.

**The Hashir data the mosque widgets use:**

- `th_venue`: profile, logo, address and contact details.
- `prayer_timings`: one row per day, with azan and iqama per prayer and the Hijri date.
- `th_jummah_prayers`: azan and iqama times with date ranges.
- `th_announcement`.
- `th_details`, filtered by grand category: events, programs and services, with images, dates, day, time and location.

**Data quirk.** Many `prayer_timings` rows store afternoon and evening times
in 12-hour form with no AM/PM: "02:58" means 14:58. Other rows use 24-hour
form. The API normalises every time to 24-hour `HH:MM`, using the part of the
day each prayer falls in (`ds_to_24h` in `lib/venue_data.php`). Displays then
format the time as 12- or 24-hour, per widget.

**Passwords** are stored in mixed forms: some plaintext, some MD5, some bcrypt. Login accepts the
forms that already exist. Nothing is rehashed or changed, because changing
them would affect the consumer app and website.

## 2. What changed and why

### Database (additive only)

`2026_12_signage_upgrade.sql` makes these changes:

- **`th_display_screens`** gains these columns:
  - `screen_code` (8 characters, unique; used in the public URL);
  - `pairing_code` (6 digits, unique);
  - `published_configuration_json` and `published_version`;
  - `settings_json`;
  - `last_viewed_at`.
- Screens that were already live have their configuration copied into the published snapshot, so TVs show the same thing after the upgrade.
- **`th_display_devices`** (new): paired TVs and browsers, with a device token, last seen time, IP, cache status and claim code.
- **`th_display_admin_tokens`** (new): sessions for super-admins (`th_admin_table`), so the web panel can manage and reassign screens across mosques.
- **New widgets and designs:** rich text, date/time, next prayer, mosque announcements, programs, events and services. Rows are added with `INSERT IGNORE`, and catalogue ids are looked up rather than assumed.
- **New settings:** sync interval and days of prayer times to pre-load.

Nothing is dropped, renamed or deleted, and the script is safe to run more than once.

### Draft and published

**Before:** editing a published screen changed what the TVs showed
immediately, including half-finished edits.

**Now** a screen keeps two copies:

- a **working copy** (`configuration_json`, versioned) that the editors save to;
- a **published snapshot** that players read.

**How each client saves:**

- **Web editor:** autosaves to the working copy and publishes only on **Publish**.
- **Mobile app:**
  - "Apply" and autosave keep their old behaviour: a published screen updates live.
  - "Save Draft" no longer takes a live screen off air; it saves without publishing.
  - A bare "Deactivate" still deactivates.

Autosaves made within two minutes of each other fold into one version, so
the history stays readable.

### Screen identity, URL and pairing

Every screen gets three identifiers:

- a unique numeric id;
- a `screen_code`, used in the URL `/display/{screen_code}`;
- a 6-digit `pairing_code`.

The QR code encodes `/display/{screen_code}?pair={pairing_code}`. Pairing
succeeds only when the pairing code **and** the screen code belong to the
same screen. A mismatched or out-of-date QR shows the pairing screen with an
error; it never falls through to playing the screen named in the URL. Codes
can be reissued, and paired devices keep their own random 256-bit tokens, so
reissuing a code does not disconnect them. Wrong codes are rate-limited.

### Players

Professional signage platforms (Yodeck, ScreenCloud, OptiSigns, Xibo) were
used as a functional reference. No branding or code was copied.

| Practice | Implementation here |
|---|---|
| A single manifest per screen, with content hashing and cheap "unchanged" polls | `player/manifest.php?since=` |
| Content pre-loaded before it is shown; the old frame kept until the new one is ready | The web player builds the new stage off-screen and cross-fades it in. The app's `PlaybackCanvas` animates each widget in. |
| Media fetched once and stored locally; playback from the local copy | Cache Storage plus a service worker with Range support (web). `flutter_cache_manager` and local video files (app). |
| Zones as playlists: per-item duration, transitions and day/time schedules | `duration_seconds`, `animation`, `schedule_days`, `schedule_start` and `schedule_end`, with the same rules on web and app |
| Remote device management | Displays page: online state, cache status, rename, move to another screen, disconnect. Players follow these changes on their next sync. |
| Daily self-refresh for long-running browsers | `dailyReloadHour` in `display/assets/config.js` |

The web player, the editor canvas and the preview all use the same renderer
(`display/assets/signage-renderer.js`), so what the editor shows is what the
TV plays. The Flutter renderer (`widget_renderer.dart`) mirrors it.

### Compatibility with the installed app

The rebuilt API keeps the response shapes the installed app expects:

- `data` is always an object, never `[]`.
- `errors` is a list of `{field, message}`.

The upgraded app also accepts either shape, and treats timeouts as "offline"
so it falls back to its cache.

## 3. Known limitations and follow-ups

- **Smart TV browsers.** See README §4: they need HTTPS, older Tizen/webOS versions are limited, storage quotas are small, video autoplay must be muted, and a web page has no kiosk control.
- **Mobile app scanning.** The app's player pairs by typed code; it does not scan QR codes with its camera. Scanning works in the browser player and from any phone camera.
- **Android TV launcher.** This needs the manifest entries listed in README §1. The `android/` folder was not included in the zip.
- **No push.** Players poll; the default interval is 60 seconds and can be set per screen. Push was not added because Firebase is currently disabled in the app.
- **Testing.** Everything was tested against a local copy of the database: the API with curl, the web panel and player with headless Chromium, and the Flutter widgets with widget tests. It has not been tested on physical TVs.
