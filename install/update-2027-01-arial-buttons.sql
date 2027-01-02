-- Beglet update: Arial font, no floating WhatsApp button. Run ONCE in phpMyAdmin (SQL tab).
-- Both can be changed back later: Admin -> Storefront -> Theme (Font pairing) and Admin -> Settings (Floating WhatsApp button).
INSERT INTO site_settings (setting_key, setting_value, setting_group) VALUES ('theme_fonts', 'arial', 'theme')
  ON DUPLICATE KEY UPDATE setting_value = 'arial';
INSERT INTO site_settings (setting_key, setting_value, setting_group) VALUES ('whatsapp_float', '0', 'general')
  ON DUPLICATE KEY UPDATE setting_value = '0';
-- Short descriptions can now hold formatting from the new text editor.
ALTER TABLE products MODIFY short_description TEXT NULL;
-- Hide the "Add gift packaging" checkbox on every product page (can be re-enabled per product: Products -> edit -> "Offer gift packaging").
UPDATE products SET gift_wrap_available = 0;
-- Logo: gold icon followed by the full brand name (Admin -> Settings -> "Text logo style" to change).
INSERT INTO site_settings (setting_key, setting_value, setting_group) VALUES ('logo_style', 'icon_name', 'general')
  ON DUPLICATE KEY UPDATE setting_value = 'icon_name';
-- Brand story section: new pictures (only if you still use the original ones; your own uploads are kept).
UPDATE homepage_sections SET settings = REPLACE(REPLACE(REPLACE(REPLACE(settings,
  'assets/img/catalog/misc/brand-story.jpg', 'assets/img/catalog/misc/brand-story-gift-box.jpg'),
  'assets/img/catalog/misc/artwork-detail.jpg', 'assets/img/catalog/misc/brushwork-detail.jpg'),
  'A Beglet gift set, sunflower clutch and violin wallet', 'A Beglet fox 4-in-1 gift set in its presentation box'),
  'Close-up of the painted toucan artwork', 'Close-up of the brush-painted sunflower artwork')
WHERE section_key = 'brand_story';
