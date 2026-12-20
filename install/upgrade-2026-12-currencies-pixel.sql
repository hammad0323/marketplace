-- ---------------------------------------------------------------------------
-- Beglet upgrade: multiple currencies, country prices, international delivery,
-- bank transfer option and Meta Pixel setting.
--
-- Run ONCE in phpMyAdmin (select your database → SQL tab → paste → Go) AFTER
-- uploading the new files. A fresh install does not need this (database.sql
-- already contains everything).
--
-- Exchange rates below are PLACEHOLDERS. Set today's rates afterwards in
-- Admin → Settings → Currencies & country prices.
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS currencies (
  code             CHAR(3)      NOT NULL PRIMARY KEY,
  name             VARCHAR(60)  NOT NULL,
  symbol           VARCHAR(8)   NOT NULL,
  symbol_position  ENUM('before','after') NOT NULL DEFAULT 'before',
  decimals         TINYINT UNSIGNED NOT NULL DEFAULT 2,
  rate_to_base     DECIMAL(14,6) NOT NULL DEFAULT 1.000000 COMMENT 'how many base-currency units 1 unit is worth',
  rounding         ENUM('none','whole','ninety_nine') NOT NULL DEFAULT 'whole',
  countries        VARCHAR(500) NULL COMMENT 'ISO country codes that see this currency',
  is_base          TINYINT(1)   NOT NULL DEFAULT 0,
  is_active        TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order       INT          NOT NULL DEFAULT 0,
  updated_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_prices (
  product_id     INT UNSIGNED NOT NULL,
  currency       CHAR(3)      NOT NULL,
  regular_price  DECIMAL(12,2) NOT NULL,
  sale_price     DECIMAL(12,2) NULL,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (product_id, currency),
  CONSTRAINT fk_pp_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_pp_currency FOREIGN KEY (currency) REFERENCES currencies(code) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO currencies (code, name, symbol, symbol_position, decimals, rate_to_base, rounding, countries, is_base, is_active, sort_order) VALUES
('PKR', 'Pakistani Rupee', 'Rs.', 'before', 0, 1, 'whole', 'PK', 1, 1, 1),
('USD', 'US Dollar', 'US$', 'before', 2, 280, 'whole', 'US', 0, 1, 2),
('CAD', 'Canadian Dollar', 'CA$', 'before', 2, 205, 'whole', 'CA', 0, 1, 3),
('AED', 'UAE Dirham', 'AED', 'before', 2, 76, 'whole', 'AE', 0, 1, 4),
('GBP', 'British Pound', '£', 'before', 2, 355, 'whole', 'GB', 0, 1, 5);

ALTER TABLE orders
  ADD COLUMN exchange_rate DECIMAL(14,6) NOT NULL DEFAULT 1.000000 COMMENT 'base-currency units per 1 unit of currency, at order time' AFTER currency,
  MODIFY payment_method ENUM('cod','easypaisa','jazzcash','card','bank') NOT NULL;

ALTER TABLE payments
  MODIFY method ENUM('cod','easypaisa','jazzcash','card','bank') NOT NULL;

ALTER TABLE shipping_zone_locations
  ADD COLUMN country CHAR(2) NULL COMMENT 'ISO code for international zones; ZZ = all other countries' AFTER region,
  ADD KEY idx_szl_country (country);

INSERT IGNORE INTO payment_gateways (code, display_name, description, is_enabled, mode, config, sort_order) VALUES
('bank', 'Bank transfer / payment link', 'We email you bank details or a secure payment link after you order.', 1, 'live',
 '{"currencies":"USD,CAD,AED,GBP","instructions":"After you place your order we will email you bank transfer details or a secure payment link. Your order ships once payment is received."}', 5);

-- International delivery zone (rate in PKR, converted for the visitor). Edit in Admin → Shipping.
INSERT INTO shipping_zones (name, is_default, cod_available, is_active, sort_order) VALUES ('International (USA, Canada, UAE, UK)', 0, 0, 1, 20);
SET @intl = LAST_INSERT_ID();
INSERT INTO shipping_zone_locations (zone_id, city, region, country) VALUES (@intl, NULL, NULL, 'US'), (@intl, NULL, NULL, 'CA'), (@intl, NULL, NULL, 'AE'), (@intl, NULL, NULL, 'GB');
INSERT INTO shipping_rates (zone_id, method, name, rate, free_over, min_days, max_days, is_active) VALUES (@intl, 'standard', 'International delivery', 7000, NULL, 7, 14, 1);

INSERT IGNORE INTO site_settings (setting_key, setting_value, setting_group) VALUES
('currency_fallback', 'USD', 'currency'),
('currency_auto_detect', '1', 'currency'),
('currency_switcher', '1', 'currency'),
('geo_lookup_service', 'none', 'currency'),
('meta_pixel_id', '', 'seo');
