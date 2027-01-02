-- Form Portal v1.7 - Volunteer ticket verification & attendance tracking
-- Only the database changes for this update (not the full database).
-- Run in phpMyAdmin > your database > SQL. Safe to run more than once.
-- Not needed if you already opened the site after uploading the v1.7 files:
-- the portal applies this change automatically.

-- 1) Attendance on the existing registrations (registrant + each member).
--    No registration data is copied; attendance is stored on the same records.
SET @fb_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'form_submissions' AND COLUMN_NAME = 'attended_at') = 0,
    'ALTER TABLE form_submissions ADD COLUMN attended_at DATETIME NULL, ADD COLUMN attended_by VARCHAR(120) NOT NULL DEFAULT \'\', ADD KEY idx_form_submissions_attended (attended_at)',
    'SELECT 1');
PREPARE fb_st FROM @fb_sql; EXECUTE fb_st; DEALLOCATE PREPARE fb_st;

SET @fb_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'child_submissions' AND COLUMN_NAME = 'attended_at') = 0,
    'ALTER TABLE child_submissions ADD COLUMN attended_at DATETIME NULL, ADD COLUMN attended_by VARCHAR(120) NOT NULL DEFAULT \'\', ADD KEY idx_child_submissions_attended (attended_at)',
    'SELECT 1');
PREPARE fb_st FROM @fb_sql; EXECUTE fb_st; DEALLOCATE PREPARE fb_st;

-- 2) Volunteer check-in pages (name, link, on/off, access code).
CREATE TABLE IF NOT EXISTS checkin_pages (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(190) NOT NULL,
    slug VARCHAR(100) NOT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    code_hash VARCHAR(255) NOT NULL DEFAULT '',
    form_ids VARCHAR(255) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_checkin_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3) Mark the database as up to date.
INSERT INTO settings (setting_key, setting_value) VALUES ('db_version', '6')
ON DUPLICATE KEY UPDATE setting_value = '6';
