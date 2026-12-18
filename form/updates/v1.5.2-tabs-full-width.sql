-- Form Portal v1.5.2 - tabbed forms: no border, full width (database change only)
-- Updates tab groups you already have. New groups get these defaults automatically.
-- Run once in phpMyAdmin > your database > SQL.
UPDATE tab_groups
SET settings = JSON_SET(COALESCE(NULLIF(settings, ''), '{}'), '$.card', '0', '$.max_width', '0');
