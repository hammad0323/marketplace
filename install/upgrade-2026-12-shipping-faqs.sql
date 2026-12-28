-- Beglet update: country shipping rules (UAE AED 25, free over AED 150; free elsewhere) + product FAQs.
-- Run ONCE in phpMyAdmin (SQL tab) on a site that is already live.
-- NOTE: this replaces your current delivery zones with the three below. Past orders are not affected.

-- 1) Shipping rates can now be set in their own currency (e.g. AED)
ALTER TABLE shipping_rates ADD COLUMN currency CHAR(3) NULL COMMENT 'Currency of rate and free_over; NULL = base currency' AFTER free_over;

-- 2) New delivery zones
SET FOREIGN_KEY_CHECKS = 0;
DELETE FROM shipping_rates;
DELETE FROM shipping_zone_locations;
DELETE FROM shipping_zones;
SET FOREIGN_KEY_CHECKS = 1;
INSERT INTO shipping_zones (id, name, is_default, cod_available, is_active, sort_order) VALUES
  (1, 'Pakistan', 1, 1, 1, 1),
  (2, 'United Arab Emirates', 0, 0, 1, 10),
  (3, 'USA, Canada & UK', 0, 0, 1, 20);
INSERT INTO shipping_zone_locations (zone_id, city, region, country) VALUES
  (2, NULL, NULL, 'AE'), (3, NULL, NULL, 'US'), (3, NULL, NULL, 'CA'), (3, NULL, NULL, 'GB');
INSERT INTO shipping_rates (zone_id, method, name, rate, free_over, currency, min_days, max_days, is_active) VALUES
  (1, 'standard', 'Free delivery', 0, NULL, NULL, 3, 5, 1),
  (2, 'standard', 'UAE delivery', 25, 150, 'AED', 5, 10, 1),
  (3, 'standard', 'Free international delivery', 0, NULL, NULL, 7, 14, 1);
UPDATE site_settings SET setting_value = '0' WHERE setting_key IN ('free_shipping_threshold', 'express_enabled');
UPDATE site_settings SET setting_value = 'Delivery is free to Pakistan, the USA, Canada and the UK. In the UAE delivery is AED 25, and free on orders of AED 150 or more. Your delivery charge and estimated delivery time are shown at checkout before you place your order.\n\nIf something is not right, you can request a return in line with our Returns Policy. Items should be unused and in their original packaging.'
  WHERE setting_key = 'pdp_shipping_returns';

-- 3) Product FAQs
CREATE TABLE IF NOT EXISTS product_faqs (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id   INT UNSIGNED NOT NULL,
  question     VARCHAR(255) NOT NULL,
  answer       TEXT         NOT NULL,
  sort_order   INT          NOT NULL DEFAULT 0,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_faq_product (product_id, sort_order),
  CONSTRAINT fk_faq_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
