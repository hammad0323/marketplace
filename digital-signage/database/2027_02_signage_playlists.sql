-- =============================================================================
-- The Hashir Digital Signage: playlists (step 4).
-- Run after step-1, step-2 and step-3. Only ADDS a table and a column;
-- nothing is deleted or changed. Safe to run again.
--
--  - th_display_playlists: a mosque's playlists. A playlist plays several of
--    its designs one after another, each with its own duration and effect.
--  - th_display_screens.playlist_id: a screen shows either one design
--    (design_id) or a playlist (playlist_id).
--  - Admin templates use the existing th_display_design_templates table
--    (venue_id NULL, created_by_type 'admin'): no change needed.
-- =============================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `th_display_playlists` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `venue_id` INT(11) NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `items_json` MEDIUMTEXT NOT NULL COMMENT '[{design_id, duration, transition, transition_ms}]',
  `settings_json` TEXT NULL DEFAULT NULL,
  `version` INT(11) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `venue_deleted` (`venue_id`, `deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `th_display_screens`
  ADD COLUMN IF NOT EXISTS `playlist_id` INT(11) NULL DEFAULT NULL
      COMMENT 'Assigned playlist (th_display_playlists). Wins over design_id' AFTER `design_id`;
ALTER TABLE `th_display_screens`
  ADD KEY IF NOT EXISTS `playlist_id` (`playlist_id`);
