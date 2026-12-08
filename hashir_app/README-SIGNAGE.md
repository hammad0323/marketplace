# The Hashir app + digital signage

This is your Hashir app (`lib/`) with the signage app added as one module (`lib/signage/`).
**Nothing else in The Hashir changed.** Home, prayer times, mosques, events, search, user login and your data all work as before.

## What changed (only these files)
| File | Change |
|---|---|
| `lib/signage/` | **new**: the signage app (dashboard, screens, editor, templates, playlists, media, TVs, display codes, schedules, the Masjid widgets) |
| `lib/ui/profile/profile_screen.dart` | Profile → **Mosque Login** now opens the signage module (it opened the old display builder before) |
| `lib/main.dart` | a device left in display mode (a masjid TV) reopens its screen after a restart; otherwise the app starts normally |
| `pubspec.yaml` | Dart SDK `^3.13.7` and the signage packages (riverpod, dio, go_router, …) |
| `test/` | signage module and Masjid widget tests |

`lib/mosque_admin/` (the old display builder) is still in the project, unchanged, but it is no longer opened. You can delete it later.
Its old screens are not lost: the signage server converts them the first time a masjid signs in.

## How it works
- **Login:** the masjid's own `th_venue` username and password. The signage server checks them directly in the Hashir database, so it's the same login as the Hashir portal.
- **Masjid widgets** read live from the Hashir database: prayer times (`prayer_timings`), next prayer with countdown, Jumu'ah (`th_jummah_prayers`), mosque name and logo (`th_venue`), Hijri and Gregorian date, announcements, events and programs. They fill in the signed-in masjid automatically.
- **Leaving:** the back arrow on the login page, *Profile → Back to The Hashir* inside signage, or the phone's Back button on the first signage page.

## Build
Digital screens run on The Hashir website itself (`/signage` folder, The Hashir database). The app connects to
`https://www.thehashir.com/beta/signage` (`lib/signage/core/constants/app_config.dart`). When the new website moves
from /beta to the web root:
```
flutter build apk --dart-define=API_BASE_URL=https://www.thehashir.com/signage
```
Server set-up: `thehashir/signage/README.md`.

Copy `lib/`, `test/` and `pubspec.yaml` into your full project, which has the `android/` and `ios/` folders, then run `flutter pub get`.
The signage packages need the same platform settings as your signage app:
- Android `minSdkVersion` 23 or higher;
- the INTERNET permission;
- on iOS, the photo-library usage text for media upload.

TV player only (optional): `flutter build apk -t lib/signage/main_player.dart`.
