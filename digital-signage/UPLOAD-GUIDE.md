# Upload guide: where every file goes

This update follows the same structure as the files you sent:

| What you sent me | What it is | What this update does to it |
|---|---|---|
| `signage.zip` → `lib/` + `pubspec.yaml` | The Flutter app (`hashir_app`) | Replaces some files inside `lib/mosque_admin/`, adds new ones, and updates `pubspec.yaml`. **Nothing else in `lib/` changes.** |
| `signage_API.zip` → `api/`, `config/`, `helpers/` | The app's main API, on your server at `public_html/thehashirapi/` | **No changes. Do not touch it.** |
| `u925768674_thehashir_3.sql` | Your database | Three SQL files **add** new tables. Nothing is deleted or changed. |

The update ZIP has the same layout as your hosting and your Flutter project:

```
TheHashir-Signage-Update/
├── READ-ME-FIRST.md                  ← this guide
├── 1-WEBSITE (upload into public_html)/
│   └── public_html/
│       ├── display_api/              ← Display API (the app already calls /display_api)
│       ├── signage/                  ← NEW: Display Management website
│       ├── display/                  ← NEW: TV player (/display/SCREEN-CODE)
│       └── display_admin/            ← NEW: classic widget manager (optional)
├── 2-DATABASE (run in phpMyAdmin)/
│   ├── step-1_2026_12_signage_upgrade.sql
│   ├── step-2_2027_01_signage_designer.sql
│   └── step-3_2027_01_signage_templates.sql
├── 3-FLUTTER-APP (same layout as your signage.zip)/
│   ├── lib/
│   └── pubspec.yaml
└── 4-DOCUMENTATION/
```

---

## Part 1: Website (Hostinger → File Manager → `public_html`)

After the upload, your `public_html` looks like this. Only the folders marked
NEW or REPLACE are touched:

```
public_html/
├── thehashirapi/          UNCHANGED  (your signage_API.zip: api/, config/, helpers/)
├── images/                UNCHANGED  (mosque pictures: images/venue-images/…)
├── …your website files…   UNCHANGED
├── display_api/           NEW or REPLACE   ← from 1-WEBSITE/public_html/display_api
├── signage/               NEW              ← from 1-WEBSITE/public_html/signage
├── display/               NEW              ← from 1-WEBSITE/public_html/display
└── display_admin/         NEW (optional)   ← from 1-WEBSITE/public_html/display_admin
```

### Step 1: Back up first
1. In phpMyAdmin, click **Export → Quick → Go** and keep the `.sql` file.
2. If `public_html/display_api/` already exists, download it as a ZIP. You'll need it to undo this update.

### Step 2: Upload the four folders
Upload each folder from `1-WEBSITE (upload into public_html)/public_html/` into
your server's `public_html/`, at the **same level as `thehashirapi`**:

| Upload this folder | To this location on the server | Opens at |
|---|---|---|
| `display_api` | `public_html/display_api` | `https://www.thehashir.com/display_api/` (API, no page) |
| `signage` | `public_html/signage` | `https://www.thehashir.com/signage/` **(Display Management)** |
| `display` | `public_html/display` | `https://www.thehashir.com/display/SCREEN-CODE` **(TV)** |
| `display_admin` | `public_html/display_admin` | `https://www.thehashir.com/display_admin/` (optional) |

Easiest way:
1. Upload the whole update ZIP into `public_html`.
2. Click **Extract**.
3. Move the four folders up into `public_html`.
4. Delete the leftover extracted folder.

Important:
- If `public_html/display_api/` already exists, **replace its files but keep its `uploads/` folder**. It holds pictures and videos that mosques already uploaded.
- Each folder contains an `.htaccess` file. File Manager hides files that start with a dot; they must be uploaded too. Extracting the ZIP on the server includes them automatically.

### Step 3: Enter the database password (one file)
Open `public_html/display_api/config.local.php` in File Manager (right-click → Edit) and fill in
the same four values that are in `public_html/thehashirapi/config/database.php`:

```php
define('DS_DB_HOST', 'localhost');             // same as DB_HOST there
define('DS_DB_NAME', 'your_database_name');    // same as DB_NAME there
define('DS_DB_USER', 'your_database_user');    // same as DB_USER there
define('DS_DB_PASS', 'your-database-password');// same as DB_PASS there
```

Save the file.
- When you install a later update, don't overwrite this file, or the password will need to be entered again.

### Step 4: Make the upload folder writable
1. In File Manager, right-click `public_html/display_api/uploads` → **Permissions**.
2. Set it to `755`.
3. If uploads still fail, set it to `775`.

---

## Part 2: Database (phpMyAdmin)

Select your website's database (the same one `thehashirapi` uses), then **Import** these files in this order:

| Order | File | What it does |
|---|---|---|
| 1 | `step-1_2026_12_signage_upgrade.sql` | Adds the screen/TV pairing tables (from the earlier upgrade). Skip it if you already ran it; running it again is harmless. |
| 2 | `step-2_2027_01_signage_designer.sql` | Adds the template and design tables. |
| 3 | `step-3_2027_01_signage_templates.sql` | Loads the 39 ready-made templates. |

- Nothing is deleted or renamed.
- Users, mosques, prayer times, Jumu'ah, events, programs and services are only **read**.
- Passwords are not changed. Everyone signs in with their current username and password.

---

## Part 3: Flutter app

`3-FLUTTER-APP` has the **same layout as the `signage.zip` you sent** (`lib/` + `pubspec.yaml`).

1. Open your Flutter project folder, the one that also has `android/` and `ios/`.
2. Replace your `lib/` folder with `3-FLUTTER-APP/lib/`.
   - It contains all your files, with only `lib/mosque_admin/` changed, so this is safe.
3. Replace `pubspec.yaml` with `3-FLUTTER-APP/pubspec.yaml`.
4. Run:

   ```bash
   flutter pub get
   ```

5. Build the app as you normally do.

If you'd rather copy files one by one, these are the only differences from your `signage.zip`:

**New files (add them):**
```
lib/mosque_admin/models/design_models.dart
lib/mosque_admin/models/venue_bundle.dart
lib/mosque_admin/services/designs_service.dart
lib/mosque_admin/ui/designs/design_web_screen.dart
lib/mosque_admin/ui/designs/my_designs_screen.dart
lib/mosque_admin/ui/designs/template_gallery_screen.dart
lib/mosque_admin/ui/display/playback_canvas.dart
lib/mosque_admin/ui/editor/canvas/signage_widgets.dart
lib/mosque_admin/ui/player/media_cache.dart
lib/mosque_admin/ui/player/player_screen.dart
lib/mosque_admin/ui/player/player_store.dart
lib/mosque_admin/ui/screens/connect_tv_sheet.dart
```

**Changed files (replace them):**
```
pubspec.yaml
lib/mosque_admin/core/api_client.dart
lib/mosque_admin/core/app_services.dart
lib/mosque_admin/core/constants.dart
lib/mosque_admin/core/theme/app_theme.dart
lib/mosque_admin/models/screen_models.dart
lib/mosque_admin/services/prayer_service.dart
lib/mosque_admin/services/screens_service.dart
lib/mosque_admin/state/editor_provider.dart
lib/mosque_admin/state/screens_provider.dart
lib/mosque_admin/ui/auth/login_screen.dart
lib/mosque_admin/ui/dashboard/dashboard_screen.dart
lib/mosque_admin/ui/display/display_mode_screen.dart
lib/mosque_admin/ui/editor/canvas/canvas_view.dart
lib/mosque_admin/ui/editor/canvas/render_context.dart
lib/mosque_admin/ui/editor/canvas/video_widget.dart
lib/mosque_admin/ui/editor/canvas/widget_renderer.dart
lib/mosque_admin/ui/editor/properties_panel.dart
lib/mosque_admin/ui/editor/screen_editor_screen.dart
lib/mosque_admin/ui/screens/screen_card.dart
lib/mosque_admin/ui/screens/screens_list_screen.dart
lib/mosque_admin/ui/shell/app_shell.dart
```

The app's addresses are in `lib/mosque_admin/core/constants.dart` and already point to your site:

| Setting | Value |
|---|---|
| `apiBaseUrl` | `https://www.thehashir.com/display_api` (unchanged) |
| `signageWebUrl` | `https://www.thehashir.com/signage/` |
| `playerBaseUrl` | `https://www.thehashir.com/display/` |

The main app's API (`lib/core/constants.dart` → `https://www.thehashir.com/thehashirapi/api`) is not changed.

---

## Part 4: Check that it works

1. Open `https://www.thehashir.com/signage/` and sign in with a mosque's normal username and password.
2. Open **Templates**, pick one and click **Use this template**. It shows your own prayer times.
3. Change some text, then click **Publish**.
4. Go to **My screens → Create screen** and choose the design. A QR code and a pairing code appear.
5. On the TV's browser, open `https://www.thehashir.com/display/`, then scan the QR code or type the code. The design starts playing.

**If something goes wrong:**

| Problem | Fix |
|---|---|
| "Could not reach the server" or a database error | Check the four values in `display_api/config.local.php`. |
| `/display/ABC123` shows "404 Not Found" | The `.htaccess` inside `public_html/display/` is missing; upload it again. |
| Uploading a picture fails | Set the permissions of `display_api/uploads` to `755` or `775`. |
| The TV doesn't keep playing offline | The site must open with `https://`. |

To undo:
1. Put back the `display_api` backup you downloaded in step 1.
2. Delete `signage`, `display` and `display_admin`.
3. The new database tables can stay; nothing else uses them.

---

More detail: `4-DOCUMENTATION/docs/INSTALL.md` covers the optional one-click sign-in from your mosque dashboard, and `docs/DESIGNER.md` explains how the editor and templates work.
