-- Beglet homepage fix (20 Dec 2026). Run once in phpMyAdmin → your database → SQL tab.
-- 1. Hide the 4-in-1 gift set banner that sat directly under the carousel
--    (you can switch it back on in Admin → Storefront → Homepage builder).
UPDATE homepage_sections SET is_enabled = 0, draft_enabled = NULL WHERE section_key = 'featured_collection';
-- 2. Keep the products on the right of each carousel slide visible on smaller screens.
UPDATE banner_slides SET bg_position = 'right center' WHERE image_desktop LIKE 'assets/img/catalog/hero/%';
-- 3. New Beglet logo mark as the site icon (only if you haven't uploaded your own).
UPDATE site_settings SET setting_value = 'assets/img/brand/favicon-64.png' WHERE setting_key = 'favicon_path' AND setting_value = 'assets/img/brand/favicon.svg';
