# Upload guide: where every file goes

**Version 2026.12.14.** After uploading, the version shows at the bottom of the
website's left menu and at the top of `display_api/check.php`. If you still see
an older version, the old files are still on the server or in your browser
(see "I don't see my changes" at the end).

## What's new in this version

- **Playlists** (left menu → Playlists): put 2 or more designs in a playlist, set
  how many seconds each one shows, the effect when it appears (fade, slide, zoom,
  flip, blur…) and its speed. Then **Show on a screen**. The TV plays them in turn
  and repeats, also offline.
- **Templates made by the administrator for every mosque**: sign in as the
  administrator → Templates → **Design a template for all mosques**; or open any
  design → ⋮ → **Save as template (all mosques)**. Admins can also open any template
  and choose **Edit this template (admin)** or **Delete for all mosques (admin)**.
- **Next prayer widget** with separate **Adhan in** and **Iqamah in** countdowns
  (each can be hidden), and a size slider for Iqamah times on the prayer cards/table.
- **Pairing without typing on the TV**: the TV shows one QR code; tap **Scan TV QR**
  on a screen (website or app) and point the phone at the TV.
- **Classic widget manager removed.**
- **Updates now show straight away**: every file is versioned, and TVs reload by
  themselves when new files are uploaded.


This update follows the same structure as the files you sent:

| What you sent me | What it is | What this update does to it |
|---|---|---|
| `signage.zip` → `lib/` + `pubspec.yaml` | The Flutter app (`hashir_app`) | Replaces some files inside `lib/mosque_admin/`, adds new ones, and updates `pubspec.yaml`. **Nothing else in `lib/` changes.** |
| `signage_API.zip` → `api/`, `config/`, `helpers/` | The app's main API, on your server at `public_html/thehashirapi/` | **No changes. Do not touch it.** |
| `u925768674_thehashir_3.sql` | Your database | Three SQL files **add** new tables. Nothing is deleted or changed. |

Your server already has `public_html/thehashirapi/` (your `signage_API.zip`).
**All the new website folders go inside that same `thehashirapi` folder**, next to
`api/`, `config/` and `helpers/`.

The update ZIP:

```
TheHashir-Signage-Update/
├── READ-ME-FIRST.md                          ← this guide
├── 1-WEBSITE (upload into public_html-thehashirapi)/
│   ├── display_api/                          ← Display API
│   ├── signage/                              ← Display Management website
│   └── display/                              ← TV player
├── 2-DATABASE (run in phpMyAdmin)/
│   ├── step-1_2026_12_signage_upgrade.sql
│   ├── step-2_2027_01_signage_designer.sql
│   ├── step-3_2027_01_signage_templates.sql
│   └── step-4_2027_02_signage_playlists.sql
├── 3-FLUTTER-APP (same layout as your signage.zip)/
│   ├── lib/
│   └── pubspec.yaml
└── 4-DOCUMENTATION/
```

---

## Part 1: Website (Hostinger → File Manager → `public_html/thehashirapi`)

After the upload, the folder looks like this:

```
public_html/
└── thehashirapi/
    ├── api/              UNCHANGED  (your existing app API)
    ├── config/           UNCHANGED
    ├── helpers/          UNCHANGED
    ├── display_api/      NEW   ← from 1-WEBSITE/display_api
    ├── signage/          NEW   ← from 1-WEBSITE/signage
    └── display/          NEW   ← from 1-WEBSITE/display
```

The files find each other automatically, so nothing has to be edited for
this location. (They would also work directly in `public_html/`, as long as
the three folders stay together.)

### The classic widget manager is removed
If `public_html/thehashirapi/display_admin/` (or `public_html/display_admin/`) exists, delete it. Screens made with it keep playing; choose a design for them in **My screens → Change design**.

### Step 1: Back up first
In phpMyAdmin, click **Export → Quick → Go** and keep the `.sql` file.

### Step 2: Upload the three folders

| Upload this folder | To this location on the server | Opens at |
|---|---|---|
| `display_api` | `public_html/thehashirapi/display_api` | `https://www.thehashir.com/thehashirapi/display_api/check.php` **(setup check)** |
| `signage` | `public_html/thehashirapi/signage` | `https://www.thehashir.com/thehashirapi/signage/` **(Display Management)** |
| `display` | `public_html/thehashirapi/display` | `https://www.thehashir.com/thehashirapi/display/SCREEN-CODE` **(TV)** |

Easiest way:
1. Upload `TheHashir-Signage-Update.zip` into `public_html/thehashirapi`.
2. Right-click it → **Extract**.
3. Open the extracted `1-WEBSITE…` folder, select the three folders, and **Move** them to `public_html/thehashirapi`.
4. Delete the leftover extracted folder and the ZIP.

Each folder contains a hidden `.htaccess` file (File Manager hides files that
start with a dot). Extracting the ZIP on the server includes them automatically.

### Step 3: Enter the database password (one file)
Open `public_html/thehashirapi/display_api/config.local.php` (right-click → Edit) and fill in
the same four values that are in `public_html/thehashirapi/config/database.php`:

```php
define('DS_DB_HOST', 'localhost');             // same as the host there
define('DS_DB_NAME', 'your_database_name');    // same database name
define('DS_DB_USER', 'your_database_user');    // same user
define('DS_DB_PASS', 'your-database-password');// same password
```

Save the file. When you install a later update, don't overwrite this file.

### Step 4: Make the upload folder writable
Right-click `public_html/thehashirapi/display_api/uploads` → **Permissions** → `755`
(or `775` if uploads still fail).

### Step 5: Run the setup check
Open **`https://www.thehashir.com/thehashirapi/display_api/check.php`**.
It lists every requirement with ✅ or ❌ and says exactly how to fix each ❌
(wrong database password, SQL files not imported, missing `.htaccess`, PHP version…).
It never shows your password.

---

## Part 2: Database (phpMyAdmin)

Select your website's database (the same one `thehashirapi` uses), then **Import** these files in this order:

| Order | File | What it does |
|---|---|---|
| 1 | `step-1_2026_12_signage_upgrade.sql` | Adds the screen/TV pairing tables (from the earlier upgrade). Skip it if you already ran it; running it again is harmless. |
| 2 | `step-2_2027_01_signage_designer.sql` | Adds the template and design tables. |
| 3 | `step-3_2027_01_signage_templates.sql` | Loads the 39 ready-made templates. **Import it again** in this update: it refreshes the templates (new Next prayer widget). Your own designs and admin templates are not touched. |
| 4 | `step-4_2027_02_signage_playlists.sql` | **New:** adds the playlists table and one column on screens. |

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

5. **iPhone/iPad only:** Apple rejects the upload (error ITMS-90683) unless `ios/Runner/Info.plist` explains why the app uses the camera and photos. Add these lines inside `<dict>`, skipping any key that is already there:

   ```xml
   <key>NSCameraUsageDescription</key>
   <string>The Hashir uses the camera to scan the QR code shown on a TV, so the TV can show your mosque's screen.</string>
   <key>NSPhotoLibraryUsageDescription</key>
   <string>The Hashir lets you choose photos from your library to add to your mosque's display screens.</string>
   <key>NSPhotoLibraryAddUsageDescription</key>
   <string>The Hashir can save images to your photo library when you ask it to.</string>
   <key>NSMicrophoneUsageDescription</key>
   <string>The Hashir only uses the microphone if you record a video to add to a display screen.</string>
   ```

   Android needs nothing extra.
6. Build the app as you normally do.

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

The app's addresses are in `lib/mosque_admin/core/constants.dart` and already point to the `thehashirapi` folder:

| Setting | Value |
|---|---|
| `apiBaseUrl` | `https://www.thehashir.com/thehashirapi/display_api` |
| `signageWebUrl` | `https://www.thehashir.com/thehashirapi/signage/` |
| `playerBaseUrl` | `https://www.thehashir.com/thehashirapi/display/` |

If you ever move the folders, change only the `_folderUrl` line at the top of that file.
The main app's API (`lib/core/constants.dart` → `https://www.thehashir.com/thehashirapi/api`) is not changed.

---

## Part 4: Check that it works

1. Open `https://www.thehashir.com/thehashirapi/display_api/check.php`. Everything should be ✅.
2. Open `https://www.thehashir.com/thehashirapi/signage/` and sign in with a mosque's normal username and password.
3. Open **Templates**, pick one and click **Use this template**. It shows your own prayer times.
4. Change some text, then click **Publish**.
5. Go to **My screens → Create screen** and choose the design.
6. On the TV's browser, open `https://www.thehashir.com/thehashirapi/display/`. It shows a big QR code. On your phone, open **My screens**, tap **Scan TV QR** on the screen you want and point the phone at the TV. The TV starts by itself.

**If something goes wrong:**

| What you see | Cause and fix |
|---|---|
| **500 error** / "database is missing the Display Management update" | The SQL files were not imported. Import step-1, step-2, step-3 and step-4 in phpMyAdmin. |
| **500 error** / "config.local.php still has the example values" | Fill in `display_api/config.local.php` (Step 3). |
| **500 error** / "Could not connect to the database" | One of the 4 values in `config.local.php` is wrong. Copy them from `thehashirapi/config/database.php`. |
| **500 error on every file of a folder** (even `.js` files) | The host rejected a line in that folder's `.htaccess`. Delete that folder's `.htaccess` as a test and tell me which folder it was. |
| `/display/ABC123` shows "404 Not Found" | `thehashirapi/display/.htaccess` is missing; extract the ZIP again on the server. |
| Uploading a picture fails | Set `display_api/uploads` to `755` or `775`. |
| The TV doesn't keep playing offline | The site must open with `https://`. |

| **I don't see my changes** (looks the same as before) | 1) Open `check.php`: every "Up to date" line must be ✅ and show version 2026.12.14; a ❌ names the folder that still has old files, upload it again. 2) In the browser press **Ctrl + F5** (Mac: Cmd + Shift + R). 3) If your hosting uses LiteSpeed Cache / Cloudflare, click **Purge all**. TVs reload by themselves within a minute or two. |
| **The Next prayer box still shows one countdown** | Designs you made **before** this update keep their old elements. Make a new design from the template, or in the editor delete the old next-prayer texts and add **Mosque data → Next prayer**. |

For any other problem, open `check.php` and send me a screenshot of it, plus the
exact address that showed the error.

To undo: delete the three new folders from `thehashirapi`. The new database tables can stay; nothing else uses them.

---

More detail: `4-DOCUMENTATION/docs/INSTALL.md` covers the optional one-click sign-in from your mosque dashboard, and `docs/DESIGNER.md` explains how the editor and templates work.
