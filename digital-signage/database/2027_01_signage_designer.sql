-- =============================================================================
-- The Hashir Digital Signage: template-based designer (additive only).
--
-- Run AFTER 2026_12_signage_upgrade.sql, then run 2027_01_signage_templates.sql
-- (the built-in template library; re-run it any time to update the templates).
--
-- Target: the existing The Hashir database (MariaDB 10.5+). Safe to run more
-- than once. Nothing existing is dropped, renamed or deleted, user accounts and
-- passwords are not touched, and existing screens keep playing their current
-- content until a design is assigned to them.
-- Take a database backup first.
-- =============================================================================

SET NAMES utf8mb4;

-- -----------------------------------------------------------------------------
-- 1. Template library
--    venue_id NULL  = built-in template, available to every mosque
--    venue_id = N   = a design that mosque N saved as its own template
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `th_display_design_templates` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `template_key` VARCHAR(80) NULL DEFAULT NULL COMMENT 'Stable key of a built-in template',
  `venue_id` INT(11) NULL DEFAULT NULL COMMENT 'NULL = built-in; otherwise the mosque that saved it',
  `name` VARCHAR(150) NOT NULL,
  `description` VARCHAR(255) NULL DEFAULT NULL,
  `category` VARCHAR(40) NOT NULL DEFAULT 'general',
  `tags` VARCHAR(255) NULL DEFAULT NULL,
  `orientation` ENUM('landscape','portrait') NOT NULL DEFAULT 'landscape',
  `width` SMALLINT UNSIGNED NOT NULL DEFAULT 1920,
  `height` SMALLINT UNSIGNED NOT NULL DEFAULT 1080,
  `document_json` LONGTEXT NOT NULL COMMENT 'Design document (version 2, free-positioned elements)',
  `thumbnail` VARCHAR(255) NULL DEFAULT NULL,
  `is_dynamic` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Uses live mosque data (prayer times, events...)',
  `sort_order` INT(11) NOT NULL DEFAULT 0,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_by_type` ENUM('system','admin','venue') NOT NULL DEFAULT 'system',
  `created_by_id` INT(11) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_template_key` (`template_key`),
  KEY `venue_status` (`venue_id`, `status`),
  KEY `category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 2. Designs ("My Designs"): a mosque's editable copy of a template.
--    document_json is the working copy (autosaved by the editor);
--    published_document_json is what the TVs play.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `th_display_designs` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `venue_id` INT(11) NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `orientation` ENUM('landscape','portrait') NOT NULL DEFAULT 'landscape',
  `width` SMALLINT UNSIGNED NOT NULL DEFAULT 1920,
  `height` SMALLINT UNSIGNED NOT NULL DEFAULT 1080,
  `document_json` LONGTEXT NOT NULL,
  `published_document_json` LONGTEXT NULL DEFAULT NULL,
  `version` INT(11) NOT NULL DEFAULT 1,
  `published_version` INT(11) NULL DEFAULT NULL,
  `published_at` DATETIME NULL DEFAULT NULL,
  `source_template_id` INT(11) NULL DEFAULT NULL COMMENT 'For "Reset to original template"',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `venue_deleted` (`venue_id`, `deleted_at`),
  KEY `source_template_id` (`source_template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. Screens play an assigned design. NULL keeps the screen's existing
--    (classic) layout, so nothing changes for screens made before this update.
-- -----------------------------------------------------------------------------
ALTER TABLE `th_display_screens`
  ADD COLUMN IF NOT EXISTS `design_id` INT(11) NULL DEFAULT NULL
      COMMENT 'Assigned design (th_display_designs). NULL = classic layout' AFTER `grid_id`;
ALTER TABLE `th_display_screens`
  ADD KEY IF NOT EXISTS `design_id` (`design_id`);

-- -----------------------------------------------------------------------------
-- 4. Settings
-- -----------------------------------------------------------------------------
INSERT IGNORE INTO `th_display_settings` (`setting_key`, `setting_value`) VALUES
  ('max_designs_per_venue', '100');
