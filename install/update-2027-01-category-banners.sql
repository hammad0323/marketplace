-- Beglet update: category page banners get a mobile image, heading/description colours,
-- text position and an optional darkening. Run ONCE in phpMyAdmin (SQL tab).
ALTER TABLE categories
  ADD COLUMN banner_mobile_image VARCHAR(255) NULL AFTER banner_image,
  ADD COLUMN banner_title_color CHAR(7) NULL AFTER banner_mobile_image,
  ADD COLUMN banner_text_color CHAR(7) NULL AFTER banner_title_color,
  ADD COLUMN banner_text_align ENUM('left','center','right') NOT NULL DEFAULT 'left' AFTER banner_text_color,
  ADD COLUMN banner_overlay TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER banner_text_align;

-- New ivory banners for the four main categories (only where the original sample banner is still in use;
-- anything you uploaded yourself is kept).
UPDATE categories SET banner_image = CONCAT('assets/img/catalog/categories/', slug, '-banner-wide.jpg'),
                      banner_mobile_image = CONCAT('assets/img/catalog/categories/', slug, '-banner-mobile.jpg')
WHERE slug IN ('gift-sets', 'mens-wallets', 'handle-clutches', 'womens-long-wallets')
  AND (banner_image IS NULL OR banner_image = CONCAT('assets/img/catalog/categories/', slug, '-banner.jpg'));

-- Any other category banner keeps the light text it had before (older banners are dark).
UPDATE categories SET banner_title_color = '#FFFFFF', banner_text_color = '#E8DDCC'
WHERE banner_image IS NOT NULL AND banner_image NOT LIKE '%-banner-wide.jpg' AND banner_title_color IS NULL;
