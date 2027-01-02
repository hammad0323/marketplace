-- Beglet update: Arial font, no floating WhatsApp button. Run ONCE in phpMyAdmin (SQL tab).
-- Both can be changed back later: Admin -> Storefront -> Theme (Font pairing) and Admin -> Settings (Floating WhatsApp button).
INSERT INTO site_settings (setting_key, setting_value, setting_group) VALUES ('theme_fonts', 'arial', 'theme')
  ON DUPLICATE KEY UPDATE setting_value = 'arial';
INSERT INTO site_settings (setting_key, setting_value, setting_group) VALUES ('whatsapp_float', '0', 'general')
  ON DUPLICATE KEY UPDATE setting_value = '0';
-- Short descriptions can now hold formatting from the new text editor.
ALTER TABLE products MODIFY short_description TEXT NULL;
