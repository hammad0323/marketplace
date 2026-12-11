-- =============================================================================
-- The Hashir Digital Signage upgrade migration (additive only).
--
-- Target: the existing The Hashir database (MariaDB 10.5+).
-- Safe to run more than once: every statement is IF NOT EXISTS / INSERT IGNORE.
-- Nothing existing is dropped, renamed or deleted. Existing screens keep
-- working exactly as before; their screen codes are generated automatically
-- the first time the API reads them (see display_api/lib/screens.php).
--
-- Run it in phpMyAdmin (Import tab) BEFORE uploading the new display_api/.
-- Take a database backup first.
-- =============================================================================

SET NAMES utf8mb4;

-- -----------------------------------------------------------------------------
-- 1. Screens: public code, pairing code, published snapshot, per-screen settings
-- -----------------------------------------------------------------------------
ALTER TABLE `th_display_screens`
  ADD COLUMN IF NOT EXISTS `screen_code` VARCHAR(16) NULL DEFAULT NULL
      COMMENT 'Public, permanent id used in /display/{screen_code}' AFTER `name`,
  ADD COLUMN IF NOT EXISTS `pairing_code` VARCHAR(12) NULL DEFAULT NULL
      COMMENT '6-digit code a TV enters (or scans) to pair with this screen' AFTER `screen_code`,
  ADD COLUMN IF NOT EXISTS `pairing_code_created_at` DATETIME NULL DEFAULT NULL AFTER `pairing_code`,
  ADD COLUMN IF NOT EXISTS `published_configuration_json` LONGTEXT NULL DEFAULT NULL
      COMMENT 'What players show. configuration_json is the editable working copy.' AFTER `configuration_json`,
  ADD COLUMN IF NOT EXISTS `published_version` INT(11) NULL DEFAULT NULL AFTER `current_version`,
  ADD COLUMN IF NOT EXISTS `published_at` DATETIME NULL DEFAULT NULL AFTER `published_version`,
  ADD COLUMN IF NOT EXISTS `settings_json` LONGTEXT NULL DEFAULT NULL
      COMMENT 'Player settings: orientation, sync interval, offline options' AFTER `published_at`;

ALTER TABLE `th_display_screens`
  ADD UNIQUE KEY IF NOT EXISTS `uq_screen_code` (`screen_code`),
  ADD UNIQUE KEY IF NOT EXISTS `uq_pairing_code` (`pairing_code`);

-- Screens that were already live keep showing exactly what they showed before:
-- their current configuration becomes the published snapshot.
UPDATE `th_display_screens`
   SET `published_configuration_json` = `configuration_json`,
       `published_version` = `current_version`,
       `published_at` = COALESCE(`updated_at`, NOW())
 WHERE `status` = 'published'
   AND `published_configuration_json` IS NULL
   AND `deleted_at` IS NULL;

-- -----------------------------------------------------------------------------
-- 2. Paired display devices (TVs, browsers, Android boxes, the mobile app)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `th_display_devices` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `venue_id` INT(11) NULL DEFAULT NULL,
  `screen_id` INT(11) NULL DEFAULT NULL,
  `device_uid` CHAR(32) NOT NULL COMMENT 'Random id generated and stored on the device',
  `device_token` CHAR(64) NOT NULL COMMENT 'Secret the device sends with every sync',
  `claim_code` VARCHAR(8) NULL DEFAULT NULL COMMENT 'Code shown on an unpaired TV, typed into the dashboard',
  `claim_expires_at` DATETIME NULL DEFAULT NULL,
  `name` VARCHAR(150) NULL DEFAULT NULL,
  `platform` VARCHAR(100) NULL DEFAULT NULL,
  `user_agent` VARCHAR(500) NULL DEFAULT NULL,
  `app_version` VARCHAR(30) NULL DEFAULT NULL,
  `screen_width` INT(11) NULL DEFAULT NULL,
  `screen_height` INT(11) NULL DEFAULT NULL,
  `status` ENUM('pending','paired','revoked') NOT NULL DEFAULT 'pending',
  `last_seen_at` DATETIME NULL DEFAULT NULL,
  `last_ip` VARCHAR(45) NULL DEFAULT NULL,
  `last_content_hash` CHAR(40) NULL DEFAULT NULL,
  `cache_status_json` TEXT NULL DEFAULT NULL,
  `paired_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_device_uid` (`device_uid`),
  UNIQUE KEY `uq_device_token` (`device_token`),
  UNIQUE KEY `uq_claim_code` (`claim_code`),
  KEY `venue_id` (`venue_id`),
  KEY `screen_id` (`screen_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. Super-admin sessions (th_admin_table), used to manage and assign screens
--    across mosques from the web panel. Venue sessions stay in
--    th_display_auth_tokens, unchanged.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `th_display_admin_tokens` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `admin_id` INT(11) NOT NULL,
  `token` CHAR(64) NOT NULL,
  `device_label` VARCHAR(150) NULL DEFAULT NULL,
  `last_used_at` TIMESTAMP NULL DEFAULT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token` (`token`),
  KEY `admin_id` (`admin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Audit log: allow device-originated entries (pairing) alongside admin/venue.
ALTER TABLE `th_display_audit_logs`
  MODIFY `actor_type` ENUM('admin','venue','device') NOT NULL;

-- -----------------------------------------------------------------------------
-- 4. New settings
-- -----------------------------------------------------------------------------
INSERT IGNORE INTO `th_display_settings` (`setting_key`, `setting_value`) VALUES
  ('player_sync_interval_seconds', '60'),
  ('device_online_threshold_seconds', '180'),
  ('claim_code_ttl_minutes', '30'),
  ('player_prayer_days_ahead', '7');

-- -----------------------------------------------------------------------------
-- 5. Friendlier names for two existing widgets (labels only; keys unchanged)
-- -----------------------------------------------------------------------------
UPDATE `th_display_widgets` SET `name` = 'Image Carousel' WHERE `widget_key` = 'carousel' AND `name` = 'Carousel';
UPDATE `th_display_widgets` SET `name` = 'Custom Announcement' WHERE `widget_key` = 'announcement' AND `name` = 'Announcement';
UPDATE `th_display_widgets` SET `name` = 'Scrolling Ticker' WHERE `widget_key` = 'ticker' AND `name` = 'Ticker';

-- -----------------------------------------------------------------------------
-- 6. New widgets. Dynamic ones read live data from the existing Hashir tables
--    (prayer_timings, th_jummah_prayers, th_venue, th_announcement, th_details).
-- -----------------------------------------------------------------------------
INSERT IGNORE INTO `th_display_widgets`
  (`widget_key`, `name`, `description`, `icon`, `is_dynamic`, `status`, `sort_order`, `configuration_schema_json`) VALUES
('rich_text', 'Text Editor', 'Formatted text: bold, italic, colours, lists and paragraphs.', 'notes', 0, 'active', 14,
 '{"common":["padding","margin","background_color","border_radius","opacity","align","z_index","visible","font_family","font_size","font_color","font_weight"],"fields":[{"key":"html","label":"Content","type":"rich_text","default":"<p><b>Welcome</b> to our masjid</p>"},{"key":"vertical_align","label":"Vertical alignment","type":"select","options":["top","middle","bottom"],"default":"middle"},{"key":"line_height","label":"Line height","type":"slider","min":1,"max":2.5,"default":1.4}]}'),
('date_time', 'Date and Time', 'Gregorian and Hijri date with optional time, from the mosque''s prayer calendar.', 'event', 1, 'active', 15,
 '{"common":["padding","margin","background_color","border_radius","opacity","align","z_index","visible","font_family","font_size","font_color","font_weight"],"fields":[{"key":"show_time","label":"Show time","type":"boolean","default":true},{"key":"format","label":"Time format","type":"select","options":["12","24"],"default":"12"},{"key":"show_day","label":"Show weekday","type":"boolean","default":true},{"key":"show_gregorian","label":"Show Gregorian date","type":"boolean","default":true},{"key":"show_hijri","label":"Show Hijri date","type":"boolean","default":true},{"key":"date_style","label":"Date style","type":"select","options":["long","short","numeric"],"default":"long"}]}'),
('next_prayer', 'Next Prayer Countdown', 'Live countdown to the next azan (and iqama), from the mosque''s prayer times.', 'timer', 1, 'active', 16,
 '{"common":["padding","margin","background_color","border_radius","opacity","align","z_index","visible","font_family","font_size","font_color","font_weight"],"fields":[{"key":"count_to","label":"Count down to","type":"select","options":["azan","iqama"],"default":"azan"},{"key":"show_prayer_time","label":"Show prayer time","type":"boolean","default":true},{"key":"label","label":"Label","type":"text","default":"Next prayer"},{"key":"prayers_to_show","label":"Prayers included","type":"multiselect","options":["fajr","sunrise","dhuhr","asr","maghrib","isha"],"default":["fajr","dhuhr","asr","maghrib","isha"]}]}'),
('mosque_announcements', 'Mosque Announcements', 'Announcements published by the mosque on The Hashir.', 'campaign', 1, 'active', 17,
 '{"common":["padding","margin","background_color","border_radius","opacity","align","z_index","visible","font_family","font_size","font_color","font_weight"],"fields":[{"key":"max_items","label":"Number of announcements","type":"number","default":5},{"key":"layout","label":"Layout","type":"select","options":["rotate","list"],"default":"rotate"},{"key":"interval_ms","label":"Rotate every (ms)","type":"slider","min":3000,"max":60000,"default":8000},{"key":"show_images","label":"Show images","type":"boolean","default":true},{"key":"show_date","label":"Show date","type":"boolean","default":false}]}'),
('programs', 'Upcoming Programs', 'The mosque''s programs from The Hashir directory.', 'school', 1, 'active', 18,
 '{"common":["padding","margin","background_color","border_radius","opacity","align","z_index","visible","font_family","font_size","font_color","font_weight"],"fields":[{"key":"title","label":"Heading","type":"text","default":"Upcoming Programs"},{"key":"max_items","label":"Number of items","type":"number","default":4},{"key":"layout","label":"Layout","type":"select","options":["list","cards","rotate"],"default":"list"},{"key":"interval_ms","label":"Rotate every (ms)","type":"slider","min":3000,"max":60000,"default":8000},{"key":"show_images","label":"Show images","type":"boolean","default":true},{"key":"show_date","label":"Show date / time","type":"boolean","default":true}]}'),
('events', 'Events', 'The mosque''s upcoming events from The Hashir directory.', 'event_available', 1, 'active', 19,
 '{"common":["padding","margin","background_color","border_radius","opacity","align","z_index","visible","font_family","font_size","font_color","font_weight"],"fields":[{"key":"title","label":"Heading","type":"text","default":"Upcoming Events"},{"key":"max_items","label":"Number of items","type":"number","default":4},{"key":"layout","label":"Layout","type":"select","options":["list","cards","rotate"],"default":"list"},{"key":"interval_ms","label":"Rotate every (ms)","type":"slider","min":3000,"max":60000,"default":8000},{"key":"show_images","label":"Show images","type":"boolean","default":true},{"key":"show_date","label":"Show date / time","type":"boolean","default":true}]}'),
('services', 'Services', 'Services offered by the mosque, from The Hashir directory.', 'volunteer_activism', 1, 'active', 20,
 '{"common":["padding","margin","background_color","border_radius","opacity","align","z_index","visible","font_family","font_size","font_color","font_weight"],"fields":[{"key":"title","label":"Heading","type":"text","default":"Our Services"},{"key":"max_items","label":"Number of items","type":"number","default":6},{"key":"layout","label":"Layout","type":"select","options":["list","cards","rotate"],"default":"list"},{"key":"interval_ms","label":"Rotate every (ms)","type":"slider","min":3000,"max":60000,"default":8000},{"key":"show_images","label":"Show images","type":"boolean","default":false},{"key":"show_date","label":"Show date / time","type":"boolean","default":false}]}');

-- Designs for the new widgets (INSERT ... SELECT so ids are looked up, not assumed).
INSERT IGNORE INTO `th_display_widget_designs` (`widget_id`, `name`, `design_key`, `configuration_json`, `status`, `sort_order`)
SELECT w.id, d.name, d.design_key, d.cfg, 'active', d.sort_order
FROM `th_display_widgets` w
JOIN (
  SELECT 'rich_text' wk, 'Default' name, 'default' design_key, '{"font_family":"Inter","font_size":32,"font_color":"#FFFFFF"}' cfg, 1 sort_order
  UNION ALL SELECT 'date_time', 'Stacked', 'default', '{"font_family":"Inter","font_size":36,"font_color":"#FFFFFF","align":"center"}', 1
  UNION ALL SELECT 'date_time', 'Single line', 'inline', '{"font_family":"Inter","font_size":28,"font_color":"#FFFFFF","align":"left"}', 2
  UNION ALL SELECT 'next_prayer', 'Hero', 'default', '{"font_family":"Inter","font_size":40,"font_color":"#FFFFFF","font_weight":"700","align":"center"}', 1
  UNION ALL SELECT 'next_prayer', 'Pill', 'pill', '{"font_family":"Inter","font_size":28,"font_color":"#FFFFFF","background_color":"#1B4332","border_radius":999,"padding":12,"align":"center"}', 2
  UNION ALL SELECT 'mosque_announcements', 'Card', 'default', '{"font_family":"Inter","font_size":26,"font_color":"#FFFFFF","background_color":"#102A43","border_radius":16,"padding":20}', 1
  UNION ALL SELECT 'mosque_announcements', 'Banner', 'banner', '{"font_family":"Plus Jakarta Sans","font_size":28,"font_color":"#FFFFFF","background_color":"#B7791F","border_radius":12,"padding":16}', 2
  UNION ALL SELECT 'programs', 'Default', 'default', '{"font_family":"Inter","font_size":24,"font_color":"#FFFFFF","padding":12}', 1
  UNION ALL SELECT 'events', 'Default', 'default', '{"font_family":"Inter","font_size":24,"font_color":"#FFFFFF","padding":12}', 1
  UNION ALL SELECT 'services', 'Default', 'default', '{"font_family":"Inter","font_size":24,"font_color":"#FFFFFF","padding":12}', 1
) d ON d.wk = w.widget_key;
