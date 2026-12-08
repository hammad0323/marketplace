-- =============================================================================
--  Move your existing signage data from the separate display database into The Hashir database.
--
--  Before you start:
--   1. Back up BOTH databases.
--   2. Import install.sql into The Hashir database.
--   3. Replace OLD_DISPLAY_DB below with the name of the old display database (e.g. u925768674_display).
--      Search & replace all of them. The database user must be able to read that database
--      (on Hostinger/cPanel both databases usually belong to the same account; add the Hashir DB user to the
--      display database in "MySQL Databases" if needed).
--   4. Import this file into The Hashir database.
--
--  What it does: copies every signage table (accounts, screens, widgets, templates, playlists, schedules,
--  TVs, display codes, media library, settings) into the matching th_signage_* table with the same ids,
--  so TVs, display codes and links keep working. The th_signage_* tables are emptied first; nothing else
--  in The Hashir database is touched, and the old display database is only read.
--
--  Also copy the files: old signage uploads/  →  The Hashir signage/uploads/
-- =============================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
START TRANSACTION;

DELETE FROM th_signage_roles;
INSERT INTO th_signage_roles (`role_id`, `role_key`, `role_name`, `description`, `created_at`)
  SELECT `role_id`, `role_key`, `role_name`, `description`, `created_at` FROM OLD_DISPLAY_DB.`roles`;

DELETE FROM th_signage_permissions;
INSERT INTO th_signage_permissions (`permission_id`, `permission_key`, `permission_name`, `module`, `description`)
  SELECT `permission_id`, `permission_key`, `permission_name`, `module`, `description` FROM OLD_DISPLAY_DB.`permissions`;

DELETE FROM th_signage_role_permissions;
INSERT INTO th_signage_role_permissions (`id`, `role_id`, `permission_id`)
  SELECT `id`, `role_id`, `permission_id` FROM OLD_DISPLAY_DB.`role_permissions`;

DELETE FROM th_signage_plans;
INSERT INTO th_signage_plans (`plan_id`, `plan_key`, `plan_name`, `description`, `price_monthly`, `price_yearly`, `currency`, `max_screens`, `max_playlists`, `max_devices`, `max_storage_mb`, `max_upload_mb`, `features_json`, `sort_order`, `is_default`, `status`, `created_at`, `updated_at`)
  SELECT `plan_id`, `plan_key`, `plan_name`, `description`, `price_monthly`, `price_yearly`, `currency`, `max_screens`, `max_playlists`, `max_devices`, `max_storage_mb`, `max_upload_mb`, `features_json`, `sort_order`, `is_default`, `status`, `created_at`, `updated_at` FROM OLD_DISPLAY_DB.`plans`;

DELETE FROM th_signage_users;
INSERT INTO th_signage_users (`user_id`, `role_id`, `full_name`, `email`, `phone`, `password_hash`, `profile_image`, `business_name`, `timezone`, `status`, `must_change_password`, `account_expires_at`, `last_login_at`, `created_by`, `created_at`, `updated_at`, `deleted_at`)
  SELECT `user_id`, `role_id`, `full_name`, `email`, `phone`, `password_hash`, `profile_image`, `business_name`, `timezone`, `status`, `must_change_password`, `account_expires_at`, `last_login_at`, `created_by`, `created_at`, `updated_at`, `deleted_at` FROM OLD_DISPLAY_DB.`users`;

DELETE FROM th_signage_user_permissions;
INSERT INTO th_signage_user_permissions (`id`, `user_id`, `permission_id`, `allowed`, `created_at`)
  SELECT `id`, `user_id`, `permission_id`, `allowed`, `created_at` FROM OLD_DISPLAY_DB.`user_permissions`;

DELETE FROM th_signage_user_settings;
INSERT INTO th_signage_user_settings (`setting_id`, `user_id`, `setting_key`, `setting_value`, `updated_at`)
  SELECT `setting_id`, `user_id`, `setting_key`, `setting_value`, `updated_at` FROM OLD_DISPLAY_DB.`user_settings`;

DELETE FROM th_signage_user_subscriptions;
INSERT INTO th_signage_user_subscriptions (`subscription_id`, `user_id`, `plan_id`, `start_date`, `end_date`, `status`, `notes`, `created_at`, `updated_at`)
  SELECT `subscription_id`, `user_id`, `plan_id`, `start_date`, `end_date`, `status`, `notes`, `created_at`, `updated_at` FROM OLD_DISPLAY_DB.`user_subscriptions`;

DELETE FROM th_signage_user_limits;
INSERT INTO th_signage_user_limits (`limit_id`, `user_id`, `max_screens`, `max_playlists`, `max_devices`, `max_storage_mb`, `max_upload_mb`, `allowed_widgets_json`, `can_upload_video`, `can_use_premium_templates`, `updated_by`, `updated_at`)
  SELECT `limit_id`, `user_id`, `max_screens`, `max_playlists`, `max_devices`, `max_storage_mb`, `max_upload_mb`, `allowed_widgets_json`, `can_upload_video`, `can_use_premium_templates`, `updated_by`, `updated_at` FROM OLD_DISPLAY_DB.`user_limits`;

DELETE FROM th_signage_api_tokens;
INSERT INTO th_signage_api_tokens (`token_id`, `user_id`, `token_hash`, `device_label`, `ip_address`, `user_agent`, `last_used_at`, `expires_at`, `revoked_at`, `created_at`)
  SELECT `token_id`, `user_id`, `token_hash`, `device_label`, `ip_address`, `user_agent`, `last_used_at`, `expires_at`, `revoked_at`, `created_at` FROM OLD_DISPLAY_DB.`api_tokens`;

DELETE FROM th_signage_password_resets;
INSERT INTO th_signage_password_resets (`reset_id`, `user_id`, `token_hash`, `expires_at`, `used_at`, `ip_address`, `created_at`)
  SELECT `reset_id`, `user_id`, `token_hash`, `expires_at`, `used_at`, `ip_address`, `created_at` FROM OLD_DISPLAY_DB.`password_resets`;

DELETE FROM th_signage_rate_limits;
INSERT INTO th_signage_rate_limits (`id`, `bucket_key`, `window_start`, `hits`)
  SELECT `id`, `bucket_key`, `window_start`, `hits` FROM OLD_DISPLAY_DB.`rate_limits`;

DELETE FROM th_signage_template_categories;
INSERT INTO th_signage_template_categories (`category_id`, `category_key`, `category_name`, `description`, `icon`, `sort_order`, `status`)
  SELECT `category_id`, `category_key`, `category_name`, `description`, `icon`, `sort_order`, `status` FROM OLD_DISPLAY_DB.`template_categories`;

DELETE FROM th_signage_screen_templates;
INSERT INTO th_signage_screen_templates (`template_id`, `category_id`, `template_key`, `template_name`, `description`, `orientation`, `width`, `height`, `preview_image`, `template_json`, `tags`, `is_premium`, `usage_count`, `created_by`, `is_public`, `sort_order`, `status`, `created_at`, `updated_at`, `deleted_at`)
  SELECT `template_id`, `category_id`, `template_key`, `template_name`, `description`, `orientation`, `width`, `height`, `preview_image`, `template_json`, `tags`, `is_premium`, `usage_count`, `created_by`, `is_public`, `sort_order`, `status`, `created_at`, `updated_at`, `deleted_at` FROM OLD_DISPLAY_DB.`screen_templates`;

DELETE FROM th_signage_template_favorites;
INSERT INTO th_signage_template_favorites (`id`, `user_id`, `template_id`, `created_at`)
  SELECT `id`, `user_id`, `template_id`, `created_at` FROM OLD_DISPLAY_DB.`template_favorites`;

DELETE FROM th_signage_user_template_access;
INSERT INTO th_signage_user_template_access (`id`, `user_id`, `category_id`, `template_id`, `created_at`)
  SELECT `id`, `user_id`, `category_id`, `template_id`, `created_at` FROM OLD_DISPLAY_DB.`user_template_access`;

DELETE FROM th_signage_widget_types;
INSERT INTO th_signage_widget_types (`widget_type_id`, `widget_key`, `widget_name`, `description`, `category`, `icon`, `default_config_json`, `default_width`, `default_height`, `requires_network`, `is_premium`, `availability`, `sort_order`, `status`)
  SELECT `widget_type_id`, `widget_key`, `widget_name`, `description`, `category`, `icon`, `default_config_json`, `default_width`, `default_height`, `requires_network`, `is_premium`, `availability`, `sort_order`, `status` FROM OLD_DISPLAY_DB.`widget_types`;

DELETE FROM th_signage_user_recent_widgets;
INSERT INTO th_signage_user_recent_widgets (`id`, `user_id`, `widget_key`, `use_count`, `last_used_at`)
  SELECT `id`, `user_id`, `widget_key`, `use_count`, `last_used_at` FROM OLD_DISPLAY_DB.`user_recent_widgets`;

DELETE FROM th_signage_media_folders;
INSERT INTO th_signage_media_folders (`folder_id`, `user_id`, `folder_name`, `parent_folder_id`, `created_at`, `updated_at`)
  SELECT `folder_id`, `user_id`, `folder_name`, `parent_folder_id`, `created_at`, `updated_at` FROM OLD_DISPLAY_DB.`media_folders`;

DELETE FROM th_signage_media_library;
INSERT INTO th_signage_media_library (`media_id`, `user_id`, `folder_id`, `file_name`, `original_name`, `file_path`, `thumbnail_path`, `file_type`, `mime_type`, `file_size`, `width`, `height`, `duration_ms`, `checksum_sha256`, `storage_driver`, `is_global`, `created_at`, `updated_at`, `deleted_at`)
  SELECT `media_id`, `user_id`, `folder_id`, `file_name`, `original_name`, `file_path`, `thumbnail_path`, `file_type`, `mime_type`, `file_size`, `width`, `height`, `duration_ms`, `checksum_sha256`, `storage_driver`, `is_global`, `created_at`, `updated_at`, `deleted_at` FROM OLD_DISPLAY_DB.`media_library`;

DELETE FROM th_signage_screen_folders;
INSERT INTO th_signage_screen_folders (`folder_id`, `user_id`, `folder_name`, `color`, `sort_order`, `created_at`)
  SELECT `folder_id`, `user_id`, `folder_name`, `color`, `sort_order`, `created_at` FROM OLD_DISPLAY_DB.`screen_folders`;

DELETE FROM th_signage_screens;
INSERT INTO th_signage_screens (`screen_id`, `screen_uid`, `user_id`, `template_id`, `folder_id`, `screen_name`, `description`, `orientation`, `width`, `height`, `background_type`, `background_value`, `background_media_id`, `background_config_json`, `default_duration`, `thumbnail_path`, `status`, `layout_version`, `published_version`, `has_unpublished_changes`, `is_favorite`, `expires_at`, `created_at`, `updated_at`, `published_at`, `deleted_at`)
  SELECT `screen_id`, `screen_uid`, `user_id`, `template_id`, `folder_id`, `screen_name`, `description`, `orientation`, `width`, `height`, `background_type`, `background_value`, `background_media_id`, `background_config_json`, `default_duration`, `thumbnail_path`, `status`, `layout_version`, `published_version`, `has_unpublished_changes`, `is_favorite`, `expires_at`, `created_at`, `updated_at`, `published_at`, `deleted_at` FROM OLD_DISPLAY_DB.`screens`;

DELETE FROM th_signage_screen_widgets;
INSERT INTO th_signage_screen_widgets (`widget_id`, `widget_uid`, `screen_id`, `widget_type`, `widget_name`, `position_x`, `position_y`, `width`, `height`, `rotation`, `z_index`, `configuration_json`, `is_locked`, `is_visible`, `status`, `created_at`, `updated_at`)
  SELECT `widget_id`, `widget_uid`, `screen_id`, `widget_type`, `widget_name`, `position_x`, `position_y`, `width`, `height`, `rotation`, `z_index`, `configuration_json`, `is_locked`, `is_visible`, `status`, `created_at`, `updated_at` FROM OLD_DISPLAY_DB.`screen_widgets`;

DELETE FROM th_signage_widget_assets;
INSERT INTO th_signage_widget_assets (`id`, `widget_id`, `media_id`, `asset_order`, `duration`, `settings_json`)
  SELECT `id`, `widget_id`, `media_id`, `asset_order`, `duration`, `settings_json` FROM OLD_DISPLAY_DB.`widget_assets`;

DELETE FROM th_signage_screen_publications;
INSERT INTO th_signage_screen_publications (`publication_id`, `screen_id`, `version`, `published_json`, `content_hash`, `published_by`, `published_at`, `status`)
  SELECT `publication_id`, `screen_id`, `version`, `published_json`, `content_hash`, `published_by`, `published_at`, `status` FROM OLD_DISPLAY_DB.`screen_publications`;

DELETE FROM th_signage_playlists;
INSERT INTO th_signage_playlists (`playlist_id`, `playlist_uid`, `user_id`, `playlist_name`, `description`, `loop_enabled`, `autoplay`, `shuffle`, `transition_type`, `transition_duration`, `default_duration`, `priority`, `status`, `published_version`, `has_unpublished_changes`, `created_at`, `updated_at`, `published_at`, `deleted_at`)
  SELECT `playlist_id`, `playlist_uid`, `user_id`, `playlist_name`, `description`, `loop_enabled`, `autoplay`, `shuffle`, `transition_type`, `transition_duration`, `default_duration`, `priority`, `status`, `published_version`, `has_unpublished_changes`, `created_at`, `updated_at`, `published_at`, `deleted_at` FROM OLD_DISPLAY_DB.`playlists`;

DELETE FROM th_signage_playlist_items;
INSERT INTO th_signage_playlist_items (`item_id`, `playlist_id`, `screen_id`, `user_id`, `sort_order`, `duration`, `transition_type`, `is_enabled`, `valid_from`, `valid_until`, `created_at`)
  SELECT `item_id`, `playlist_id`, `screen_id`, `user_id`, `sort_order`, `duration`, `transition_type`, `is_enabled`, `valid_from`, `valid_until`, `created_at` FROM OLD_DISPLAY_DB.`playlist_items`;

DELETE FROM th_signage_playlist_schedules;
INSERT INTO th_signage_playlist_schedules (`schedule_id`, `playlist_id`, `schedule_name`, `schedule_type`, `start_date`, `end_date`, `start_time`, `end_time`, `days_of_week_json`, `timezone`, `priority`, `status`, `created_at`, `updated_at`)
  SELECT `schedule_id`, `playlist_id`, `schedule_name`, `schedule_type`, `start_date`, `end_date`, `start_time`, `end_time`, `days_of_week_json`, `timezone`, `priority`, `status`, `created_at`, `updated_at` FROM OLD_DISPLAY_DB.`playlist_schedules`;

DELETE FROM th_signage_playlist_publications;
INSERT INTO th_signage_playlist_publications (`publication_id`, `playlist_id`, `version`, `published_json`, `content_hash`, `published_by`, `published_at`, `status`)
  SELECT `publication_id`, `playlist_id`, `version`, `published_json`, `content_hash`, `published_by`, `published_at`, `status` FROM OLD_DISPLAY_DB.`playlist_publications`;

DELETE FROM th_signage_locations;
INSERT INTO th_signage_locations (`location_id`, `user_id`, `location_name`, `address`, `city`, `country`, `latitude`, `longitude`, `timezone`, `created_at`, `updated_at`)
  SELECT `location_id`, `user_id`, `location_name`, `address`, `city`, `country`, `latitude`, `longitude`, `timezone`, `created_at`, `updated_at` FROM OLD_DISPLAY_DB.`locations`;

DELETE FROM th_signage_devices;
INSERT INTO th_signage_devices (`device_id`, `device_uid`, `user_id`, `location_id`, `device_name`, `device_code`, `device_token_hash`, `device_type`, `platform`, `os_version`, `manufacturer`, `model`, `resolution`, `orientation`, `app_version`, `timezone`, `ip_address`, `storage_total_mb`, `storage_free_mb`, `capabilities_json`, `current_playlist_id`, `current_screen_id`, `current_content_version`, `playback_state`, `last_heartbeat`, `last_sync_at`, `paired_at`, `status`, `created_at`, `updated_at`, `deleted_at`)
  SELECT `device_id`, `device_uid`, `user_id`, `location_id`, `device_name`, `device_code`, `device_token_hash`, `device_type`, `platform`, `os_version`, `manufacturer`, `model`, `resolution`, `orientation`, `app_version`, `timezone`, `ip_address`, `storage_total_mb`, `storage_free_mb`, `capabilities_json`, `current_playlist_id`, `current_screen_id`, `current_content_version`, `playback_state`, `last_heartbeat`, `last_sync_at`, `paired_at`, `status`, `created_at`, `updated_at`, `deleted_at` FROM OLD_DISPLAY_DB.`devices`;

DELETE FROM th_signage_device_playlists;
INSERT INTO th_signage_device_playlists (`id`, `device_id`, `playlist_id`, `user_id`, `is_default`, `assigned_by`, `assigned_at`)
  SELECT `id`, `device_id`, `playlist_id`, `user_id`, `is_default`, `assigned_by`, `assigned_at` FROM OLD_DISPLAY_DB.`device_playlists`;

DELETE FROM th_signage_device_logs;
INSERT INTO th_signage_device_logs (`log_id`, `device_id`, `log_type`, `message`, `context_json`, `logged_at`, `created_at`)
  SELECT `log_id`, `device_id`, `log_type`, `message`, `context_json`, `logged_at`, `created_at` FROM OLD_DISPLAY_DB.`device_logs`;

DELETE FROM th_signage_device_pairing_codes;
INSERT INTO th_signage_device_pairing_codes (`id`, `pairing_code_hash`, `device_id`, `attempts`, `expires_at`, `used_at`, `used_by`, `created_at`)
  SELECT `id`, `pairing_code_hash`, `device_id`, `attempts`, `expires_at`, `used_at`, `used_by`, `created_at` FROM OLD_DISPLAY_DB.`device_pairing_codes`;

DELETE FROM th_signage_device_commands;
INSERT INTO th_signage_device_commands (`command_id`, `device_id`, `command`, `payload_json`, `status`, `result_message`, `issued_by`, `created_at`, `delivered_at`, `completed_at`, `expires_at`)
  SELECT `command_id`, `device_id`, `command`, `payload_json`, `status`, `result_message`, `issued_by`, `created_at`, `delivered_at`, `completed_at`, `expires_at` FROM OLD_DISPLAY_DB.`device_commands`;

DELETE FROM th_signage_playback_logs;
INSERT INTO th_signage_playback_logs (`id`, `device_id`, `playlist_id`, `screen_id`, `playlist_version`, `screen_version`, `started_at`, `duration_ms`, `completed`, `created_at`)
  SELECT `id`, `device_id`, `playlist_id`, `screen_id`, `playlist_version`, `screen_version`, `started_at`, `duration_ms`, `completed`, `created_at` FROM OLD_DISPLAY_DB.`playback_logs`;

DELETE FROM th_signage_emergency_messages;
INSERT INTO th_signage_emergency_messages (`message_id`, `user_id`, `title`, `body`, `style_json`, `target_all_devices`, `target_device_ids_json`, `starts_at`, `ends_at`, `status`, `created_at`, `updated_at`)
  SELECT `message_id`, `user_id`, `title`, `body`, `style_json`, `target_all_devices`, `target_device_ids_json`, `starts_at`, `ends_at`, `status`, `created_at`, `updated_at` FROM OLD_DISPLAY_DB.`emergency_messages`;

DELETE FROM th_signage_display_codes;
INSERT INTO th_signage_display_codes (`code_id`, `code`, `user_id`, `screen_id`, `playlist_id`, `view_count`, `last_used_at`, `created_at`, `updated_at`)
  SELECT `code_id`, `code`, `user_id`, `screen_id`, `playlist_id`, `view_count`, `last_used_at`, `created_at`, `updated_at` FROM OLD_DISPLAY_DB.`display_codes`;

DELETE FROM th_signage_notifications;
INSERT INTO th_signage_notifications (`notification_id`, `user_id`, `title`, `message`, `type`, `link`, `is_read`, `created_at`)
  SELECT `notification_id`, `user_id`, `title`, `message`, `type`, `link`, `is_read`, `created_at` FROM OLD_DISPLAY_DB.`notifications`;

DELETE FROM th_signage_activity_logs;
INSERT INTO th_signage_activity_logs (`activity_id`, `user_id`, `action`, `entity_type`, `entity_id`, `description`, `meta_json`, `ip_address`, `created_at`)
  SELECT `activity_id`, `user_id`, `action`, `entity_type`, `entity_id`, `description`, `meta_json`, `ip_address`, `created_at` FROM OLD_DISPLAY_DB.`activity_logs`;

DELETE FROM th_signage_app_settings;
INSERT INTO th_signage_app_settings (`setting_id`, `setting_key`, `setting_value`, `value_type`, `is_public`, `description`, `updated_at`)
  SELECT `setting_id`, `setting_key`, `setting_value`, `value_type`, `is_public`, `description`, `updated_at` FROM OLD_DISPLAY_DB.`app_settings`;

UPDATE th_signage_app_settings SET setting_value = 'The Hashir Screens' WHERE setting_key = 'app_name' AND setting_value = 'Signal Signage';
COMMIT;
SET FOREIGN_KEY_CHECKS = 1;

-- Masjid widgets and templates (in case the old database did not have them yet)

-- =============================================================================
--  The Hashir integration — Masjid widgets, Masjid plan and mosque templates
--  Safe to run more than once (upserts by unique keys). Take a backup first.
-- =============================================================================
SET NAMES utf8mb4;
START TRANSACTION;

-- 1. Widget types (category 'time'; the editors show them in their own 'Masjid' group)
INSERT INTO th_signage_widget_types (widget_key, widget_name, description, category, icon, default_config_json, default_width, default_height, requires_network, is_premium, availability, sort_order, status) VALUES ('masjid_prayer_times', 'Prayer Times', 'Daily Adhan and Iqamah times from The Hashir, next prayer highlighted.', 'time', 'mosque', '{"venue_id":null,"title":"Prayer Times","display_style":"vertical","format":"12h","show_iqamah":true,"show_sunrise":true,"show_date":true,"show_hijri":true,"show_arabic":true,"highlight_next":true,"friday_jummah":true,"adhan_label":"Adhan","iqamah_label":"Iqamah","font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","next_color":"#F5A524","background_color":"#00000059","border_radius":28}', 0.4, 0.6, 1, 0, 'stable', 101, 'active')
  ON DUPLICATE KEY UPDATE widget_name = VALUES(widget_name), description = VALUES(description), icon = VALUES(icon), default_config_json = VALUES(default_config_json), default_width = VALUES(default_width), default_height = VALUES(default_height), requires_network = 1, availability = 'stable', sort_order = VALUES(sort_order), status = 'active';
INSERT INTO th_signage_widget_types (widget_key, widget_name, description, category, icon, default_config_json, default_width, default_height, requires_network, is_premium, availability, sort_order, status) VALUES ('masjid_next_prayer', 'Next Prayer Countdown', 'Next Adhan / Iqamah with a live countdown.', 'time', 'hourglass_top', '{"venue_id":null,"label":"Next prayer","next_target":"auto","show_countdown":true,"show_seconds":true,"show_time":true,"format":"12h","font_family":"Poppins","color":"#FFFFFF","accent_color":"#F5A524","background_color":null,"border_radius":28}', 0.45, 0.3, 1, 0, 'stable', 102, 'active')
  ON DUPLICATE KEY UPDATE widget_name = VALUES(widget_name), description = VALUES(description), icon = VALUES(icon), default_config_json = VALUES(default_config_json), default_width = VALUES(default_width), default_height = VALUES(default_height), requires_network = 1, availability = 'stable', sort_order = VALUES(sort_order), status = 'active';
INSERT INTO th_signage_widget_types (widget_key, widget_name, description, category, icon, default_config_json, default_width, default_height, requires_network, is_premium, availability, sort_order, status) VALUES ('masjid_jummah', 'Jumu''ah Times', 'Friday prayer sessions: khutbah, salah and khateeb.', 'time', 'groups', '{"venue_id":null,"title":"Jumu''ah","format":"12h","show_khutbah":true,"show_imam":true,"show_place":true,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#F5A524","background_color":"#0B4746E6","border_radius":28}', 0.35, 0.35, 1, 0, 'stable', 103, 'active')
  ON DUPLICATE KEY UPDATE widget_name = VALUES(widget_name), description = VALUES(description), icon = VALUES(icon), default_config_json = VALUES(default_config_json), default_width = VALUES(default_width), default_height = VALUES(default_height), requires_network = 1, availability = 'stable', sort_order = VALUES(sort_order), status = 'active';
INSERT INTO th_signage_widget_types (widget_key, widget_name, description, category, icon, default_config_json, default_width, default_height, requires_network, is_premium, availability, sort_order, status) VALUES ('masjid_profile', 'Masjid Name & Logo', 'Mosque logo, name, address and contact details from The Hashir.', 'time', 'account_balance', '{"venue_id":null,"show_logo":true,"show_name":true,"show_address":true,"show_contact":false,"show_website":false,"name_size":64,"align":"left","font_family":"Poppins","color":"#FFFFFF","accent_color":"#9FE3DC","background_color":null,"border_radius":0}', 0.5, 0.15, 1, 0, 'stable', 104, 'active')
  ON DUPLICATE KEY UPDATE widget_name = VALUES(widget_name), description = VALUES(description), icon = VALUES(icon), default_config_json = VALUES(default_config_json), default_width = VALUES(default_width), default_height = VALUES(default_height), requires_network = 1, availability = 'stable', sort_order = VALUES(sort_order), status = 'active';
INSERT INTO th_signage_widget_types (widget_key, widget_name, description, category, icon, default_config_json, default_width, default_height, requires_network, is_premium, availability, sort_order, status) VALUES ('masjid_date', 'Hijri & Gregorian Date', 'Current time with Hijri and Gregorian dates.', 'time', 'calendar_today', '{"venue_id":null,"show_time":true,"show_seconds":false,"show_gregorian":true,"show_hijri":true,"format":"12h","align":"right","font_family":"Poppins","color":"#FFFFFF","accent_color":"#9FE3DC"}', 0.35, 0.15, 1, 0, 'stable', 105, 'active')
  ON DUPLICATE KEY UPDATE widget_name = VALUES(widget_name), description = VALUES(description), icon = VALUES(icon), default_config_json = VALUES(default_config_json), default_width = VALUES(default_width), default_height = VALUES(default_height), requires_network = 1, availability = 'stable', sort_order = VALUES(sort_order), status = 'active';
INSERT INTO th_signage_widget_types (widget_key, widget_name, description, category, icon, default_config_json, default_width, default_height, requires_network, is_premium, availability, sort_order, status) VALUES ('masjid_announcements', 'Masjid Announcements', 'Rotating announcements published on The Hashir.', 'time', 'campaign', '{"venue_id":null,"title":"Announcements","max_items":6,"rotate_seconds":10,"show_image":true,"show_date":true,"empty_text":"","font_family":"Poppins","title_color":"#FFFFFF","color":"#E5F5F3","accent_color":"#F5A524","background_color":"#00000059","border_radius":28}', 0.45, 0.45, 1, 0, 'stable', 106, 'active')
  ON DUPLICATE KEY UPDATE widget_name = VALUES(widget_name), description = VALUES(description), icon = VALUES(icon), default_config_json = VALUES(default_config_json), default_width = VALUES(default_width), default_height = VALUES(default_height), requires_network = 1, availability = 'stable', sort_order = VALUES(sort_order), status = 'active';
INSERT INTO th_signage_widget_types (widget_key, widget_name, description, category, icon, default_config_json, default_width, default_height, requires_network, is_premium, availability, sort_order, status) VALUES ('masjid_events', 'Masjid Events & Programs', 'Upcoming events and weekly programs from The Hashir.', 'time', 'event', '{"venue_id":null,"title":"Upcoming events","kinds":"both","max_items":8,"rotate_seconds":10,"show_image":true,"empty_text":"","font_family":"Poppins","title_color":"#FFFFFF","color":"#E5F5F3","accent_color":"#F5A524","background_color":"#00000059","border_radius":28}', 0.45, 0.45, 1, 0, 'stable', 107, 'active')
  ON DUPLICATE KEY UPDATE widget_name = VALUES(widget_name), description = VALUES(description), icon = VALUES(icon), default_config_json = VALUES(default_config_json), default_width = VALUES(default_width), default_height = VALUES(default_height), requires_network = 1, availability = 'stable', sort_order = VALUES(sort_order), status = 'active';

-- 2. Plan for accounts created from The Hashir (change limits here or in Admin → Plans)
INSERT INTO th_signage_plans (plan_key, plan_name, description, price_monthly, price_yearly, currency, max_screens, max_playlists, max_devices, max_storage_mb, max_upload_mb, features_json, sort_order, is_default, status) VALUES ('masjid', 'Masjid', 'Mosques connected from The Hashir', 0, 0, 'USD', 5, 3, 3, 1024, 50, '{"video_upload":true,"premium_templates":false,"allowed_widgets":["image","image_carousel","heading","text","ticker","clock","qr_code","shape","logo","background_image","announcement","countdown","quote","daily_message","video","emergency","masjid_prayer_times","masjid_next_prayer","masjid_jummah","masjid_profile","masjid_date","masjid_announcements","masjid_events"],"remote_commands":true,"analytics":false,"emergency":true}', 6, 0, 'active')
  ON DUPLICATE KEY UPDATE features_json = VALUES(features_json);

-- 3. Plans with an explicit widget list also get the Masjid widgets ('*' plans already include them)
UPDATE th_signage_plans SET features_json = JSON_ARRAY_APPEND(features_json, '$.allowed_widgets', 'masjid_prayer_times')
  WHERE JSON_TYPE(JSON_EXTRACT(features_json, '$.allowed_widgets')) = 'ARRAY' AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', '*') IS NULL AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', 'masjid_prayer_times') IS NULL;
UPDATE th_signage_plans SET features_json = JSON_ARRAY_APPEND(features_json, '$.allowed_widgets', 'masjid_next_prayer')
  WHERE JSON_TYPE(JSON_EXTRACT(features_json, '$.allowed_widgets')) = 'ARRAY' AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', '*') IS NULL AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', 'masjid_next_prayer') IS NULL;
UPDATE th_signage_plans SET features_json = JSON_ARRAY_APPEND(features_json, '$.allowed_widgets', 'masjid_jummah')
  WHERE JSON_TYPE(JSON_EXTRACT(features_json, '$.allowed_widgets')) = 'ARRAY' AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', '*') IS NULL AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', 'masjid_jummah') IS NULL;
UPDATE th_signage_plans SET features_json = JSON_ARRAY_APPEND(features_json, '$.allowed_widgets', 'masjid_profile')
  WHERE JSON_TYPE(JSON_EXTRACT(features_json, '$.allowed_widgets')) = 'ARRAY' AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', '*') IS NULL AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', 'masjid_profile') IS NULL;
UPDATE th_signage_plans SET features_json = JSON_ARRAY_APPEND(features_json, '$.allowed_widgets', 'masjid_date')
  WHERE JSON_TYPE(JSON_EXTRACT(features_json, '$.allowed_widgets')) = 'ARRAY' AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', '*') IS NULL AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', 'masjid_date') IS NULL;
UPDATE th_signage_plans SET features_json = JSON_ARRAY_APPEND(features_json, '$.allowed_widgets', 'masjid_announcements')
  WHERE JSON_TYPE(JSON_EXTRACT(features_json, '$.allowed_widgets')) = 'ARRAY' AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', '*') IS NULL AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', 'masjid_announcements') IS NULL;
UPDATE th_signage_plans SET features_json = JSON_ARRAY_APPEND(features_json, '$.allowed_widgets', 'masjid_events')
  WHERE JSON_TYPE(JSON_EXTRACT(features_json, '$.allowed_widgets')) = 'ARRAY' AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', '*') IS NULL AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', 'masjid_events') IS NULL;

-- 4. Templates in 'Religious & Community'
INSERT INTO th_signage_screen_templates (category_id, template_key, template_name, description, orientation, width, height, preview_image, template_json, tags, is_premium, usage_count, created_by, is_public, sort_order, status)
  SELECT category_id, 'masjid_board_l', 'Masjid Prayer Board', 'Mosque name, date, next-prayer countdown, prayer times and announcements.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":160,"colors":["#00403E","#0B1F1E"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"masjid_profile","widget_name":"Masjid","position_x":0.03,"position_y":0.04,"width":0.55,"height":0.14,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"show_logo":true,"show_name":true,"show_address":true,"show_contact":false,"show_website":false,"name_size":64,"align":"left","font_family":"Poppins","color":"#FFFFFF","accent_color":"#9FE3DC","background_color":null,"border_radius":0}},{"widget_type":"masjid_date","widget_name":"Date","position_x":0.62,"position_y":0.04,"width":0.35,"height":0.14,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"show_time":true,"show_seconds":false,"show_gregorian":true,"show_hijri":true,"format":"12h","align":"right","font_family":"Poppins","color":"#FFFFFF","accent_color":"#9FE3DC"}},{"widget_type":"masjid_next_prayer","widget_name":"Next prayer","position_x":0.03,"position_y":0.22,"width":0.44,"height":0.38,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"label":"Next prayer","next_target":"auto","show_countdown":true,"show_seconds":true,"show_time":true,"format":"12h","font_family":"Poppins","color":"#FFFFFF","accent_color":"#F5A524","background_color":null,"border_radius":28}},{"widget_type":"masjid_announcements","widget_name":"Announcements","position_x":0.5,"position_y":0.22,"width":0.47,"height":0.38,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"title":"Announcements","max_items":6,"rotate_seconds":10,"show_image":true,"show_date":true,"empty_text":"","font_family":"Poppins","title_color":"#FFFFFF","color":"#E5F5F3","accent_color":"#F5A524","background_color":"#00000059","border_radius":28}},{"widget_type":"masjid_prayer_times","widget_name":"Prayer times","position_x":0.03,"position_y":0.63,"width":0.94,"height":0.26,"rotation":0,"z_index":5,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"title":"","display_style":"horizontal","format":"12h","show_iqamah":true,"show_sunrise":true,"show_date":false,"show_hijri":false,"show_arabic":true,"highlight_next":true,"friday_jummah":true,"adhan_label":"Adhan","iqamah_label":"Iqamah","font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","next_color":"#F5A524","background_color":"#00000059","border_radius":28}},{"widget_type":"ticker","widget_name":"Notices","position_x":0,"position_y":0.92,"width":1,"height":0.08,"rotation":0,"z_index":6,"is_locked":false,"is_visible":true,"configuration":{"messages":["Please switch off your mobile phone in the prayer hall","Straighten the rows and fill the gaps","Support your masjid — donate today"],"direction":"left","speed":110,"font_family":"Poppins","font_size":40,"font_weight":600,"color":"#FFFFFF","background_color":"#00403E","separator":"✦","gap":90,"loop":true}}]}', 'prayer,masjid,mosque,salah,hashir', 0, 0, NULL, 1, 1, 'active' FROM th_signage_template_categories WHERE category_key = 'community'
  ON DUPLICATE KEY UPDATE template_name = VALUES(template_name), description = VALUES(description), template_json = VALUES(template_json), tags = VALUES(tags), status = 'active';
INSERT INTO th_signage_screen_templates (category_id, template_key, template_name, description, orientation, width, height, preview_image, template_json, tags, is_premium, usage_count, created_by, is_public, sort_order, status)
  SELECT category_id, 'masjid_board_p', 'Masjid Prayer Board (portrait)', 'Tall prayer board for entrances and corridors.', 'portrait', 1080, 1920, NULL, '{"schema_version":1,"canvas":{"orientation":"portrait","width":1080,"height":1920},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":180,"colors":["#00403E","#0B1F1E"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"masjid_profile","widget_name":"Masjid","position_x":0.05,"position_y":0.025,"width":0.9,"height":0.08,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"show_logo":true,"show_name":true,"show_address":true,"show_contact":false,"show_website":false,"name_size":56,"align":"center","font_family":"Poppins","color":"#FFFFFF","accent_color":"#9FE3DC","background_color":null,"border_radius":0}},{"widget_type":"masjid_date","widget_name":"Date","position_x":0.05,"position_y":0.115,"width":0.9,"height":0.08,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"show_time":true,"show_seconds":false,"show_gregorian":true,"show_hijri":true,"format":"12h","align":"center","font_family":"Poppins","color":"#FFFFFF","accent_color":"#9FE3DC"}},{"widget_type":"masjid_next_prayer","widget_name":"Next prayer","position_x":0.05,"position_y":0.21,"width":0.9,"height":0.16,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"label":"Next prayer","next_target":"auto","show_countdown":true,"show_seconds":true,"show_time":true,"format":"12h","font_family":"Poppins","color":"#FFFFFF","accent_color":"#F5A524","background_color":null,"border_radius":28}},{"widget_type":"masjid_prayer_times","widget_name":"Prayer times","position_x":0.05,"position_y":0.385,"width":0.9,"height":0.37,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"title":"","display_style":"vertical","format":"12h","show_iqamah":true,"show_sunrise":true,"show_date":false,"show_hijri":false,"show_arabic":true,"highlight_next":true,"friday_jummah":true,"adhan_label":"Adhan","iqamah_label":"Iqamah","font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","next_color":"#F5A524","background_color":"#00000059","border_radius":28}},{"widget_type":"masjid_jummah","widget_name":"Jumuah","position_x":0.05,"position_y":0.77,"width":0.9,"height":0.15,"rotation":0,"z_index":5,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"title":"Jumu''ah","format":"12h","show_khutbah":true,"show_imam":true,"show_place":true,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#F5A524","background_color":"#0B4746E6","border_radius":28}},{"widget_type":"ticker","widget_name":"Notices","position_x":0,"position_y":0.94,"width":1,"height":0.06,"rotation":0,"z_index":6,"is_locked":false,"is_visible":true,"configuration":{"messages":["Please switch off your mobile phone in the prayer hall","Straighten the rows and fill the gaps","Support your masjid — donate today"],"direction":"left","speed":110,"font_family":"Poppins","font_size":40,"font_weight":600,"color":"#FFFFFF","background_color":"#00403E","separator":"✦","gap":90,"loop":true}}]}', 'prayer,masjid,portrait,hashir', 0, 0, NULL, 1, 2, 'active' FROM th_signage_template_categories WHERE category_key = 'community'
  ON DUPLICATE KEY UPDATE template_name = VALUES(template_name), description = VALUES(description), template_json = VALUES(template_json), tags = VALUES(tags), status = 'active';
INSERT INTO th_signage_screen_templates (category_id, template_key, template_name, description, orientation, width, height, preview_image, template_json, tags, is_premium, usage_count, created_by, is_public, sort_order, status)
  SELECT category_id, 'masjid_jummah_l', 'Jumu''ah Mubarak', 'Friday screen with Jumu''ah sessions, prayer times and events.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":135,"colors":["#0B4746","#2B1B0E"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"heading","widget_name":"Title","position_x":0.04,"position_y":0.05,"width":0.6,"height":0.14,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"text":"Jumu''ah Mubarak","font_family":"Playfair Display","font_size":110,"font_weight":700,"italic":false,"color":"#F5D38A","align":"left","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"shadow","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":900}},{"widget_type":"masjid_date","widget_name":"Date","position_x":0.64,"position_y":0.05,"width":0.32,"height":0.14,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"show_time":true,"show_seconds":false,"show_gregorian":true,"show_hijri":true,"format":"12h","align":"right","font_family":"Poppins","color":"#FFFFFF","accent_color":"#9FE3DC"}},{"widget_type":"masjid_jummah","widget_name":"Jumuah","position_x":0.04,"position_y":0.24,"width":0.44,"height":0.5,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"title":"Friday prayer","format":"12h","show_khutbah":true,"show_imam":true,"show_place":true,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#F5A524","background_color":"#0B4746E6","border_radius":28}},{"widget_type":"masjid_events","widget_name":"Events","position_x":0.52,"position_y":0.24,"width":0.44,"height":0.5,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"title":"Upcoming events","kinds":"both","max_items":8,"rotate_seconds":10,"show_image":true,"empty_text":"","font_family":"Poppins","title_color":"#FFFFFF","color":"#E5F5F3","accent_color":"#F5A524","background_color":"#00000059","border_radius":28}},{"widget_type":"masjid_prayer_times","widget_name":"Prayer times","position_x":0.04,"position_y":0.78,"width":0.92,"height":0.18,"rotation":0,"z_index":5,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"title":"","display_style":"horizontal","format":"12h","show_iqamah":false,"show_sunrise":true,"show_date":false,"show_hijri":false,"show_arabic":true,"highlight_next":true,"friday_jummah":true,"adhan_label":"Adhan","iqamah_label":"Iqamah","font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","next_color":"#F5A524","background_color":"#00000059","border_radius":28}}]}', 'jummah,friday,masjid,hashir', 0, 0, NULL, 1, 3, 'active' FROM th_signage_template_categories WHERE category_key = 'community'
  ON DUPLICATE KEY UPDATE template_name = VALUES(template_name), description = VALUES(description), template_json = VALUES(template_json), tags = VALUES(tags), status = 'active';
INSERT INTO th_signage_screen_templates (category_id, template_key, template_name, description, orientation, width, height, preview_image, template_json, tags, is_premium, usage_count, created_by, is_public, sort_order, status)
  SELECT category_id, 'masjid_notice_l', 'Masjid Notice Board', 'Announcements and events with the next prayer.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":135,"colors":["#123B39","#0B1F1E"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"masjid_profile","widget_name":"Masjid","position_x":0.03,"position_y":0.04,"width":0.6,"height":0.13,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"show_logo":true,"show_name":true,"show_address":true,"show_contact":false,"show_website":false,"name_size":64,"align":"left","font_family":"Poppins","color":"#FFFFFF","accent_color":"#9FE3DC","background_color":null,"border_radius":0}},{"widget_type":"masjid_next_prayer","widget_name":"Next prayer","position_x":0.66,"position_y":0.03,"width":0.31,"height":0.16,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"label":"Next prayer","next_target":"auto","show_countdown":true,"show_seconds":false,"show_time":true,"format":"12h","font_family":"Poppins","color":"#FFFFFF","accent_color":"#F5A524","background_color":null,"border_radius":28}},{"widget_type":"masjid_announcements","widget_name":"Announcements","position_x":0.03,"position_y":0.22,"width":0.46,"height":0.7,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"title":"Announcements","max_items":6,"rotate_seconds":10,"show_image":true,"show_date":true,"empty_text":"","font_family":"Poppins","title_color":"#FFFFFF","color":"#E5F5F3","accent_color":"#F5A524","background_color":"#00000059","border_radius":28}},{"widget_type":"masjid_events","widget_name":"Events","position_x":0.51,"position_y":0.22,"width":0.46,"height":0.7,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"title":"Upcoming events","kinds":"both","max_items":8,"rotate_seconds":10,"show_image":true,"empty_text":"","font_family":"Poppins","title_color":"#FFFFFF","color":"#E5F5F3","accent_color":"#F5A524","background_color":"#00000059","border_radius":28}}]}', 'announcements,events,masjid,hashir', 0, 0, NULL, 1, 4, 'active' FROM th_signage_template_categories WHERE category_key = 'community'
  ON DUPLICATE KEY UPDATE template_name = VALUES(template_name), description = VALUES(description), template_json = VALUES(template_json), tags = VALUES(tags), status = 'active';

-- 5. Public flag: login screens mention Hashir usernames
INSERT INTO th_signage_app_settings (setting_key, setting_value, value_type, is_public, description) VALUES ('hashir_enabled', 'true', 'bool', 1, 'Show Sign in with The Hashir')
  ON DUPLICATE KEY UPDATE setting_value = 'true', is_public = 1;

COMMIT;
