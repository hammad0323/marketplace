-- Form Portal v1.5 - Tabbed Forms (database change only)
-- Run once in phpMyAdmin > your database > SQL.
-- Not needed if you already opened the site after uploading v1.5 (it runs automatically).

-- 1) New table for tab groups
CREATE TABLE IF NOT EXISTS tab_groups (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(190) NOT NULL,
    slug VARCHAR(100) NOT NULL,
    tabs LONGTEXT NULL,
    settings LONGTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tab_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2) Optional: create the "Donation & Pledge" tab group (only if no group exists yet)
INSERT INTO tab_groups (name, slug, tabs, settings, created_at)
SELECT 'Donation & Pledge', 'donate',
       CONCAT('[{"title":"Donation","form_id":', d.id, '},{"title":"Pledge","form_id":', p.id, '}]'),
       NULL, NOW()
FROM forms d JOIN forms p ON p.slug = 'pledge-form'
WHERE d.slug = 'donation-form'
  AND NOT EXISTS (SELECT 1 FROM tab_groups);

-- 3) Mark the database as up to date (so the automatic upgrade does not run again)
INSERT INTO settings (setting_key, setting_value) VALUES ('db_version', '4')
ON DUPLICATE KEY UPDATE setting_value = '4';
