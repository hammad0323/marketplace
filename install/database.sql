-- =====================================================================
-- Beglet — complete install (schema + core seed + demo catalogue)
-- Import this single file in phpMyAdmin. For a store without demo
-- products, import schema.sql + seed.sql instead.
-- =====================================================================

-- =====================================================================
--  Beglet — Premium Crafted Leather
--  MySQL 5.7+ / MariaDB 10.3+ schema  (InnoDB, utf8mb4)
-- =====================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
--  Administration & security
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS admin_roles;
CREATE TABLE admin_roles (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(80)  NOT NULL,
  slug          VARCHAR(80)  NOT NULL UNIQUE,
  description   VARCHAR(255) NULL,
  is_system     TINYINT(1)   NOT NULL DEFAULT 0,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS admin_permissions;
CREATE TABLE admin_permissions (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  perm_key      VARCHAR(80)  NOT NULL UNIQUE,
  label         VARCHAR(150) NOT NULL,
  group_name    VARCHAR(60)  NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS admin_role_permissions;
CREATE TABLE admin_role_permissions (
  role_id       INT UNSIGNED NOT NULL,
  permission_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  CONSTRAINT fk_arp_role FOREIGN KEY (role_id) REFERENCES admin_roles(id) ON DELETE CASCADE,
  CONSTRAINT fk_arp_perm FOREIGN KEY (permission_id) REFERENCES admin_permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS admins;
CREATE TABLE admins (
  id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role_id              INT UNSIGNED NOT NULL,
  name                 VARCHAR(120) NOT NULL,
  email                VARCHAR(190) NOT NULL UNIQUE,
  password_hash        VARCHAR(255) NOT NULL,
  status               ENUM('active','disabled') NOT NULL DEFAULT 'active',
  must_change_password TINYINT(1)   NOT NULL DEFAULT 0,
  last_login_at        DATETIME     NULL,
  last_login_ip        VARCHAR(45)  NULL,
  created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_admin_role FOREIGN KEY (role_id) REFERENCES admin_roles(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS admin_audit_logs;
CREATE TABLE admin_audit_logs (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id     INT UNSIGNED NULL,
  action       VARCHAR(80)  NOT NULL,
  entity_type  VARCHAR(60)  NULL,
  entity_id    BIGINT UNSIGNED NULL,
  details      JSON         NULL,
  ip_address   VARCHAR(45)  NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_admin (admin_id),
  KEY idx_audit_entity (entity_type, entity_id),
  KEY idx_audit_created (created_at),
  CONSTRAINT fk_audit_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS password_resets;
CREATE TABLE password_resets (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_type   ENUM('customer','admin') NOT NULL,
  user_id     INT UNSIGNED NOT NULL,
  token_hash  CHAR(64)     NOT NULL UNIQUE,
  expires_at  DATETIME     NOT NULL,
  used_at     DATETIME     NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pr_user (user_type, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS rate_limits;
CREATE TABLE rate_limits (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  action      VARCHAR(40)  NOT NULL,
  ident_hash  CHAR(64)     NOT NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_rl_lookup (action, ident_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  Customers
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS customers;
CREATE TABLE customers (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  first_name     VARCHAR(80)  NOT NULL,
  last_name      VARCHAR(80)  NOT NULL DEFAULT '',
  email          VARCHAR(190) NOT NULL UNIQUE,
  phone          VARCHAR(30)  NULL,
  password_hash  VARCHAR(255) NOT NULL,
  status         ENUM('active','disabled') NOT NULL DEFAULT 'active',
  admin_notes    TEXT         NULL,
  last_login_at  DATETIME     NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_customer_name (last_name, first_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS customer_addresses;
CREATE TABLE customer_addresses (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id    INT UNSIGNED NOT NULL,
  label          VARCHAR(40)  NOT NULL DEFAULT 'Home',
  full_name      VARCHAR(150) NOT NULL,
  phone          VARCHAR(30)  NOT NULL,
  address_line1  VARCHAR(255) NOT NULL,
  address_line2  VARCHAR(255) NULL,
  city           VARCHAR(100) NOT NULL,
  region         VARCHAR(100) NOT NULL,
  postal_code    VARCHAR(20)  NULL,
  country        VARCHAR(80)  NOT NULL DEFAULT 'Pakistan',
  is_default     TINYINT(1)   NOT NULL DEFAULT 0,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_addr_customer (customer_id),
  CONSTRAINT fk_addr_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  Catalogue
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS categories;
CREATE TABLE categories (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  parent_id        INT UNSIGNED NULL,
  name             VARCHAR(120) NOT NULL,
  slug             VARCHAR(140) NOT NULL UNIQUE,
  short_description VARCHAR(255) NULL,
  description      TEXT         NULL,
  image            VARCHAR(255) NULL,
  banner_image     VARCHAR(255) NULL,
  banner_mobile_image VARCHAR(255) NULL,
  banner_title_color CHAR(7)     NULL,
  banner_text_color CHAR(7)      NULL,
  banner_text_align ENUM('left','center','right') NOT NULL DEFAULT 'left',
  banner_overlay   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  image_alt        VARCHAR(190) NULL,
  seo_title        VARCHAR(190) NULL,
  meta_description VARCHAR(320) NULL,
  sort_order       INT          NOT NULL DEFAULT 0,
  is_active        TINYINT(1)   NOT NULL DEFAULT 1,
  show_on_home     TINYINT(1)   NOT NULL DEFAULT 0,
  created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_cat_parent (parent_id, sort_order),
  KEY idx_cat_active (is_active),
  CONSTRAINT fk_cat_parent FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS products;
CREATE TABLE products (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id         INT UNSIGNED NOT NULL,
  subcategory_id      INT UNSIGNED NULL,
  name                VARCHAR(190) NOT NULL,
  slug                VARCHAR(200) NOT NULL UNIQUE,
  sku                 VARCHAR(64)  NOT NULL UNIQUE,
  short_description   TEXT NULL,
  description         MEDIUMTEXT   NULL,
  regular_price       DECIMAL(12,2) NOT NULL,
  sale_price          DECIMAL(12,2) NULL,
  cost_price          DECIMAL(12,2) NULL,
  track_stock         TINYINT(1)   NOT NULL DEFAULT 1,
  stock_status        ENUM('in_stock','out_of_stock','preorder') NOT NULL DEFAULT 'in_stock',
  low_stock_threshold INT UNSIGNED NOT NULL DEFAULT 5,
  is_featured         TINYINT(1)   NOT NULL DEFAULT 0,
  is_new_arrival      TINYINT(1)   NOT NULL DEFAULT 0,
  is_best_seller      TINYINT(1)   NOT NULL DEFAULT 0,
  wallet_type         VARCHAR(60)  NULL,
  material            VARCHAR(120) NULL,
  finish              VARCHAR(120) NULL,
  care_instructions   TEXT         NULL,
  weight_grams        INT UNSIGNED NULL,
  length_mm           DECIMAL(7,1) NULL,
  width_mm            DECIMAL(7,1) NULL,
  height_mm           DECIMAL(7,1) NULL,
  gift_wrap_available TINYINT(1)   NOT NULL DEFAULT 0,
  gift_wrap_price     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  status              ENUM('draft','published','inactive') NOT NULL DEFAULT 'draft',
  seo_title           VARCHAR(190) NULL,
  meta_description    VARCHAR(320) NULL,
  canonical_url       VARCHAR(255) NULL,
  og_title            VARCHAR(190) NULL,
  og_description      VARCHAR(320) NULL,
  og_image            VARCHAR(255) NULL,
  view_count          INT UNSIGNED NOT NULL DEFAULT 0,
  published_at        DATETIME     NULL,
  created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_prod_cat (category_id, status),
  KEY idx_prod_subcat (subcategory_id, status),
  KEY idx_prod_status (status, created_at),
  KEY idx_prod_flags (is_new_arrival, is_best_seller, is_featured),
  FULLTEXT KEY ft_prod_search (name, short_description, sku),
  CONSTRAINT fk_prod_cat FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT,
  CONSTRAINT fk_prod_subcat FOREIGN KEY (subcategory_id) REFERENCES categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS product_images;
CREATE TABLE product_images (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id  INT UNSIGNED NOT NULL,
  file_path   VARCHAR(255) NOT NULL,
  alt_text    VARCHAR(190) NULL,
  caption     VARCHAR(255) NULL,
  is_main     TINYINT(1)   NOT NULL DEFAULT 0,
  sort_order  INT          NOT NULL DEFAULT 0,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_img_product (product_id, sort_order),
  CONSTRAINT fk_img_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS product_videos;
CREATE TABLE product_videos (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id   INT UNSIGNED NOT NULL,
  file_path    VARCHAR(255) NOT NULL COMMENT 'uploads/... .mp4 / .webm / .mov',
  mime_type    VARCHAR(40)  NOT NULL DEFAULT 'video/mp4',
  poster_path  VARCHAR(255) NULL COMMENT 'still image shown before playing',
  title        VARCHAR(190) NULL,
  file_size    INT UNSIGNED NOT NULL DEFAULT 0,
  sort_order   INT          NOT NULL DEFAULT 0,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_vid_product (product_id, sort_order),
  CONSTRAINT fk_vid_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS product_faqs;
CREATE TABLE product_faqs (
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

DROP TABLE IF EXISTS product_variants;
CREATE TABLE product_variants (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id     INT UNSIGNED NOT NULL,
  sku            VARCHAR(64)  NOT NULL UNIQUE,
  label          VARCHAR(120) NOT NULL,
  color_name     VARCHAR(60)  NULL,
  color_hex      CHAR(7)      NULL,
  price_override DECIMAL(12,2) NULL,
  sale_override  DECIMAL(12,2) NULL,
  image_id       INT UNSIGNED NULL,
  sort_order     INT          NOT NULL DEFAULT 0,
  is_active      TINYINT(1)   NOT NULL DEFAULT 1,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_var_product (product_id, sort_order),
  KEY idx_var_color (color_name),
  CONSTRAINT fk_var_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_var_image FOREIGN KEY (image_id) REFERENCES product_images(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS product_variant_values;
CREATE TABLE product_variant_values (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  variant_id      INT UNSIGNED NOT NULL,
  attribute_name  VARCHAR(60)  NOT NULL,
  attribute_value VARCHAR(120) NOT NULL,
  UNIQUE KEY uq_var_attr (variant_id, attribute_name),
  KEY idx_attr_lookup (attribute_name, attribute_value),
  CONSTRAINT fk_pvv_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per sellable unit: variant_id NULL = the product itself (no variants).
DROP TABLE IF EXISTS product_inventory;
CREATE TABLE product_inventory (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id          INT UNSIGNED NOT NULL,
  variant_id          INT UNSIGNED NULL,
  variant_key         INT UNSIGNED AS (IFNULL(variant_id, 0)) STORED,
  quantity            INT          NOT NULL DEFAULT 0,
  updated_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_inv_unit (product_id, variant_key),
  CONSTRAINT fk_inv_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_inv_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS inventory_movements;
CREATE TABLE inventory_movements (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id  INT UNSIGNED NOT NULL,
  variant_id  INT UNSIGNED NULL,
  change_qty  INT          NOT NULL,
  balance     INT          NOT NULL,
  reason      ENUM('order','order_cancel','manual','initial','refund','correction') NOT NULL,
  order_id    INT UNSIGNED NULL,
  admin_id    INT UNSIGNED NULL,
  note        VARCHAR(255) NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_mov_product (product_id, created_at),
  CONSTRAINT fk_mov_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS product_relations;
CREATE TABLE product_relations (
  product_id    INT UNSIGNED NOT NULL,
  related_id    INT UNSIGNED NOT NULL,
  relation_type ENUM('related','cross_sell','upsell') NOT NULL,
  sort_order    INT NOT NULL DEFAULT 0,
  PRIMARY KEY (product_id, related_id, relation_type),
  CONSTRAINT fk_rel_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_rel_related FOREIGN KEY (related_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS collections;
CREATE TABLE collections (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name             VARCHAR(150) NOT NULL,
  slug             VARCHAR(160) NOT NULL UNIQUE,
  description      TEXT         NULL,
  image            VARCHAR(255) NULL,
  image_alt        VARCHAR(190) NULL,
  seo_title        VARCHAR(190) NULL,
  meta_description VARCHAR(320) NULL,
  sort_order       INT          NOT NULL DEFAULT 0,
  is_active        TINYINT(1)   NOT NULL DEFAULT 1,
  created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS collection_products;
CREATE TABLE collection_products (
  collection_id INT UNSIGNED NOT NULL,
  product_id    INT UNSIGNED NOT NULL,
  sort_order    INT NOT NULL DEFAULT 0,
  PRIMARY KEY (collection_id, product_id),
  CONSTRAINT fk_cp_collection FOREIGN KEY (collection_id) REFERENCES collections(id) ON DELETE CASCADE,
  CONSTRAINT fk_cp_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS reviews;
CREATE TABLE reviews (
  id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id            INT UNSIGNED NOT NULL,
  customer_id           INT UNSIGNED NULL,
  author_name           VARCHAR(120) NOT NULL,
  author_email          VARCHAR(190) NOT NULL,
  rating                TINYINT UNSIGNED NOT NULL,
  title                 VARCHAR(150) NULL,
  body                  TEXT         NOT NULL,
  status                ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  is_verified_purchase  TINYINT(1)   NOT NULL DEFAULT 0,
  admin_reply           TEXT         NULL,
  ip_address            VARCHAR(45)  NULL,
  created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_rev_product (product_id, status),
  CONSTRAINT chk_rev_rating CHECK (rating BETWEEN 1 AND 5),
  CONSTRAINT fk_rev_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_rev_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  Cart & wishlist
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS carts;
CREATE TABLE carts (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id    INT UNSIGNED NULL UNIQUE,
  session_token  CHAR(64)     NULL UNIQUE,
  coupon_code    VARCHAR(40)  NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_cart_updated (updated_at),
  CONSTRAINT fk_cart_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS cart_items;
CREATE TABLE cart_items (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cart_id      INT UNSIGNED NOT NULL,
  product_id   INT UNSIGNED NOT NULL,
  variant_id   INT UNSIGNED NULL,
  variant_key  INT UNSIGNED AS (IFNULL(variant_id, 0)) STORED,
  quantity     INT UNSIGNED NOT NULL DEFAULT 1,
  gift_wrap    TINYINT(1)   NOT NULL DEFAULT 0,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cart_line (cart_id, product_id, variant_key),
  CONSTRAINT fk_ci_cart FOREIGN KEY (cart_id) REFERENCES carts(id) ON DELETE CASCADE,
  CONSTRAINT fk_ci_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_ci_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS wishlists;
CREATE TABLE wishlists (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id    INT UNSIGNED NULL UNIQUE,
  session_token  CHAR(64)     NULL UNIQUE,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_wl_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS wishlist_items;
CREATE TABLE wishlist_items (
  wishlist_id  INT UNSIGNED NOT NULL,
  product_id   INT UNSIGNED NOT NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (wishlist_id, product_id),
  CONSTRAINT fk_wli_wl FOREIGN KEY (wishlist_id) REFERENCES wishlists(id) ON DELETE CASCADE,
  CONSTRAINT fk_wli_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  Shipping
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS shipping_zones;
CREATE TABLE shipping_zones (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name           VARCHAR(120) NOT NULL,
  is_default     TINYINT(1)   NOT NULL DEFAULT 0,
  cod_available  TINYINT(1)   NOT NULL DEFAULT 1,
  is_active      TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order     INT          NOT NULL DEFAULT 0,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS shipping_zone_locations;
CREATE TABLE shipping_zone_locations (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  zone_id   INT UNSIGNED NOT NULL,
  city      VARCHAR(100) NULL,
  region    VARCHAR(100) NULL,
  country   CHAR(2)      NULL COMMENT 'ISO code for international zones; ZZ = all other countries',
  KEY idx_szl_city (city),
  KEY idx_szl_country (country),
  KEY idx_szl_region (region),
  CONSTRAINT fk_szl_zone FOREIGN KEY (zone_id) REFERENCES shipping_zones(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS shipping_rates;
CREATE TABLE shipping_rates (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  zone_id          INT UNSIGNED NOT NULL,
  method           ENUM('standard','express') NOT NULL DEFAULT 'standard',
  name             VARCHAR(120) NOT NULL,
  rate             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  free_over        DECIMAL(12,2) NULL,
  currency         CHAR(3)      NULL COMMENT 'Currency of rate and free_over; NULL = base currency',
  min_days         TINYINT UNSIGNED NOT NULL DEFAULT 2,
  max_days         TINYINT UNSIGNED NOT NULL DEFAULT 5,
  is_active        TINYINT(1)   NOT NULL DEFAULT 1,
  UNIQUE KEY uq_zone_method (zone_id, method),
  CONSTRAINT fk_sr_zone FOREIGN KEY (zone_id) REFERENCES shipping_zones(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  Coupons
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS coupons;
CREATE TABLE coupons (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code               VARCHAR(40)  NOT NULL UNIQUE,
  description        VARCHAR(255) NULL,
  discount_type      ENUM('percent','fixed','free_shipping') NOT NULL DEFAULT 'percent',
  discount_value     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  min_order_amount   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  max_discount       DECIMAL(12,2) NULL,
  usage_limit        INT UNSIGNED NULL,
  per_customer_limit INT UNSIGNED NULL,
  times_used         INT UNSIGNED NOT NULL DEFAULT 0,
  starts_at          DATETIME     NULL,
  ends_at            DATETIME     NULL,
  is_active          TINYINT(1)   NOT NULL DEFAULT 1,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  Orders & payments
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS orders;
CREATE TABLE orders (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_number       VARCHAR(24)  NOT NULL UNIQUE,
  customer_id        INT UNSIGNED NULL,
  customer_name      VARCHAR(150) NOT NULL,
  email              VARCHAR(190) NOT NULL,
  phone              VARCHAR(30)  NOT NULL,
  status             ENUM('pending','confirmed','processing','shipped','delivered','cancelled','refunded','on_hold') NOT NULL DEFAULT 'pending',
  payment_method     ENUM('cod','easypaisa','jazzcash','card','bank') NOT NULL,
  payment_status     ENUM('unpaid','pending','paid','failed','cancelled','refunded','partially_refunded') NOT NULL DEFAULT 'unpaid',
  currency           CHAR(3)      NOT NULL DEFAULT 'PKR',
  exchange_rate      DECIMAL(14,6) NOT NULL DEFAULT 1.000000 COMMENT 'base-currency units per 1 unit of currency, at order time',
  subtotal           DECIMAL(12,2) NOT NULL,
  discount_total     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  shipping_total     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  cod_fee            DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  gift_wrap_total    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  grand_total        DECIMAL(12,2) NOT NULL,
  refunded_total     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  coupon_code        VARCHAR(40)  NULL,
  shipping_zone_id   INT UNSIGNED NULL,
  shipping_method    ENUM('standard','express') NOT NULL DEFAULT 'standard',
  shipping_label     VARCHAR(120) NULL,
  delivery_estimate  VARCHAR(80)  NULL,
  customer_note      TEXT         NULL,
  courier_name       VARCHAR(100) NULL,
  tracking_number    VARCHAR(100) NULL,
  tracking_url       VARCHAR(255) NULL,
  cod_collected_at   DATETIME     NULL,
  cod_collected_by   INT UNSIGNED NULL,
  idempotency_key    CHAR(64)     NOT NULL UNIQUE,
  access_token_hash  CHAR(64)     NOT NULL,
  ip_address         VARCHAR(45)  NULL,
  user_agent         VARCHAR(255) NULL,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_ord_customer (customer_id, created_at),
  KEY idx_ord_status (status, created_at),
  KEY idx_ord_payment (payment_method, payment_status),
  KEY idx_ord_email (email),
  KEY idx_ord_created (created_at),
  CONSTRAINT fk_ord_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
  CONSTRAINT fk_ord_zone FOREIGN KEY (shipping_zone_id) REFERENCES shipping_zones(id) ON DELETE SET NULL,
  CONSTRAINT fk_ord_cod_admin FOREIGN KEY (cod_collected_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS order_items;
CREATE TABLE order_items (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id        INT UNSIGNED NOT NULL,
  product_id      INT UNSIGNED NULL,
  variant_id      INT UNSIGNED NULL,
  product_name    VARCHAR(190) NOT NULL,
  sku             VARCHAR(64)  NOT NULL,
  variant_label   VARCHAR(120) NULL,
  image_path      VARCHAR(255) NULL,
  unit_price      DECIMAL(12,2) NOT NULL,
  regular_price   DECIMAL(12,2) NOT NULL,
  quantity        INT UNSIGNED NOT NULL,
  gift_wrap       TINYINT(1)   NOT NULL DEFAULT 0,
  gift_wrap_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  line_total      DECIMAL(12,2) NOT NULL,
  KEY idx_oi_order (order_id),
  KEY idx_oi_product (product_id),
  CONSTRAINT fk_oi_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_oi_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL,
  CONSTRAINT fk_oi_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS order_addresses;
CREATE TABLE order_addresses (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id       INT UNSIGNED NOT NULL,
  address_type   ENUM('shipping','billing') NOT NULL DEFAULT 'shipping',
  full_name      VARCHAR(150) NOT NULL,
  phone          VARCHAR(30)  NOT NULL,
  address_line1  VARCHAR(255) NOT NULL,
  address_line2  VARCHAR(255) NULL,
  city           VARCHAR(100) NOT NULL,
  region         VARCHAR(100) NOT NULL,
  postal_code    VARCHAR(20)  NULL,
  country        VARCHAR(80)  NOT NULL DEFAULT 'Pakistan',
  UNIQUE KEY uq_order_addr (order_id, address_type),
  CONSTRAINT fk_oa_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS order_status_history;
CREATE TABLE order_status_history (
  id                   BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id             INT UNSIGNED NOT NULL,
  status               VARCHAR(30)  NOT NULL,
  payment_status       VARCHAR(30)  NULL,
  note                 VARCHAR(500) NULL,
  is_customer_visible  TINYINT(1)   NOT NULL DEFAULT 1,
  admin_id             INT UNSIGNED NULL,
  created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_osh_order (order_id, created_at),
  CONSTRAINT fk_osh_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_osh_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS order_notes;
CREATE TABLE order_notes (
  id                   BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id             INT UNSIGNED NOT NULL,
  admin_id             INT UNSIGNED NULL,
  note                 TEXT         NOT NULL,
  is_customer_visible  TINYINT(1)   NOT NULL DEFAULT 0,
  created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_on_order (order_id),
  CONSTRAINT fk_on_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_on_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS coupon_usage;
CREATE TABLE coupon_usage (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  coupon_id        INT UNSIGNED NOT NULL,
  order_id         INT UNSIGNED NOT NULL UNIQUE,
  customer_id      INT UNSIGNED NULL,
  email            VARCHAR(190) NOT NULL,
  discount_amount  DECIMAL(12,2) NOT NULL,
  used_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_cu_coupon_email (coupon_id, email),
  CONSTRAINT fk_cu_coupon FOREIGN KEY (coupon_id) REFERENCES coupons(id) ON DELETE CASCADE,
  CONSTRAINT fk_cu_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_cu_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS payment_gateways;
CREATE TABLE payment_gateways (
  code          VARCHAR(30)  NOT NULL PRIMARY KEY,
  display_name  VARCHAR(80)  NOT NULL,
  description   VARCHAR(255) NULL,
  is_enabled    TINYINT(1)   NOT NULL DEFAULT 0,
  mode          ENUM('sandbox','live') NOT NULL DEFAULT 'sandbox',
  config        JSON         NULL,
  sort_order    INT          NOT NULL DEFAULT 0,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS payments;
CREATE TABLE payments (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id            INT UNSIGNED NOT NULL,
  method              ENUM('cod','easypaisa','jazzcash','card','bank') NOT NULL,
  provider            VARCHAR(30)  NOT NULL,
  reference           VARCHAR(40)  NOT NULL UNIQUE,
  provider_reference  VARCHAR(100) NULL,
  amount              DECIMAL(12,2) NOT NULL,
  refunded_amount     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  currency            CHAR(3)      NOT NULL DEFAULT 'PKR',
  status              ENUM('pending','processing','paid','failed','cancelled','refunded','partially_refunded') NOT NULL DEFAULT 'pending',
  paid_at             DATETIME     NULL,
  created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_pay_order (order_id),
  KEY idx_pay_status (status, created_at),
  CONSTRAINT fk_pay_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS payment_transactions;
CREATE TABLE payment_transactions (
  id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  payment_id          INT UNSIGNED NOT NULL,
  order_id            INT UNSIGNED NOT NULL,
  txn_type            ENUM('initiate','callback','return','inquiry','refund','cod_collection','manual') NOT NULL,
  status              VARCHAR(30)  NOT NULL,
  amount              DECIMAL(12,2) NULL,
  provider_txn_id     VARCHAR(100) NULL,
  provider_code       VARCHAR(40)  NULL,
  provider_message    VARCHAR(255) NULL,
  signature_valid     TINYINT(1)   NULL,
  payload             JSON         NULL,
  admin_id            INT UNSIGNED NULL,
  ip_address          VARCHAR(45)  NULL,
  created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pt_payment (payment_id, created_at),
  KEY idx_pt_provider_txn (provider_txn_id),
  CONSTRAINT fk_pt_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE CASCADE,
  CONSTRAINT fk_pt_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  Content, storefront & SEO
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS homepage_sections;
CREATE TABLE homepage_sections (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  section_key     VARCHAR(40)  NOT NULL UNIQUE,
  section_type    VARCHAR(40)  NOT NULL,
  label           VARCHAR(80)  NOT NULL,
  is_enabled      TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order      INT          NOT NULL DEFAULT 0,
  settings        JSON         NOT NULL,
  draft_settings  JSON         NULL,
  draft_enabled   TINYINT(1)   NULL,
  draft_sort      INT          NULL,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS banner_slides;
CREATE TABLE banner_slides (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title              VARCHAR(190) NOT NULL,
  subtitle           VARCHAR(190) NULL,
  description        VARCHAR(500) NULL,
  image_desktop      VARCHAR(255) NOT NULL,
  image_mobile       VARCHAR(255) NULL,
  image_alt          VARCHAR(190) NULL,
  primary_btn_text   VARCHAR(60)  NULL,
  primary_btn_url    VARCHAR(255) NULL,
  secondary_btn_text VARCHAR(60)  NULL,
  secondary_btn_url  VARCHAR(255) NULL,
  text_align         ENUM('left','center','right') NOT NULL DEFAULT 'left',
  content_position   ENUM('top','middle','bottom') NOT NULL DEFAULT 'middle',
  text_color         CHAR(7)      NOT NULL DEFAULT '#FFFFFF',
  accent_color       CHAR(7)      NOT NULL DEFAULT '#B99A5B',
  btn_bg_color       CHAR(7)      NOT NULL DEFAULT '#214E9B',
  btn_text_color     CHAR(7)      NOT NULL DEFAULT '#FFFFFF',
  overlay_color      CHAR(7)      NOT NULL DEFAULT '#0A1426',
  overlay_opacity    TINYINT UNSIGNED NOT NULL DEFAULT 40,
  height_desktop     SMALLINT UNSIGNED NOT NULL DEFAULT 680,
  height_mobile      SMALLINT UNSIGNED NOT NULL DEFAULT 560,
  bg_position        VARCHAR(30)  NOT NULL DEFAULT 'center center',
  bg_size            ENUM('cover','contain','auto') NOT NULL DEFAULT 'cover',
  sort_order         INT          NOT NULL DEFAULT 0,
  is_active          TINYINT(1)   NOT NULL DEFAULT 1,
  starts_at          DATETIME     NULL,
  ends_at            DATETIME     NULL,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_slide_order (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS testimonials;
CREATE TABLE testimonials (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  author_name   VARCHAR(120) NOT NULL,
  author_meta   VARCHAR(120) NULL,
  quote         TEXT         NOT NULL,
  rating        TINYINT UNSIGNED NULL,
  order_id      INT UNSIGNED NULL,
  source_note   VARCHAR(255) NULL,
  is_sample     TINYINT(1)   NOT NULL DEFAULT 0,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order    INT          NOT NULL DEFAULT 0,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_testimonial_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS pages;
CREATE TABLE pages (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title             VARCHAR(190) NOT NULL,
  slug              VARCHAR(160) NOT NULL UNIQUE,
  content           MEDIUMTEXT   NULL,
  seo_title         VARCHAR(190) NULL,
  meta_description  VARCHAR(320) NULL,
  footer_group      ENUM('none','company','service','policy') NOT NULL DEFAULT 'none',
  sort_order        INT          NOT NULL DEFAULT 0,
  is_published      TINYINT(1)   NOT NULL DEFAULT 1,
  noindex           TINYINT(1)   NOT NULL DEFAULT 0,
  created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS site_settings;
CREATE TABLE site_settings (
  setting_key    VARCHAR(80)  NOT NULL PRIMARY KEY,
  setting_value  MEDIUMTEXT   NULL,
  setting_group  VARCHAR(40)  NOT NULL DEFAULT 'general',
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS newsletter_subscribers;
CREATE TABLE newsletter_subscribers (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email              VARCHAR(190) NOT NULL UNIQUE,
  status             ENUM('subscribed','unsubscribed') NOT NULL DEFAULT 'subscribed',
  consent_text       VARCHAR(255) NOT NULL,
  consent_ip         VARCHAR(45)  NULL,
  source             VARCHAR(40)  NOT NULL DEFAULT 'footer',
  unsubscribe_token  CHAR(64)     NOT NULL UNIQUE,
  subscribed_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  unsubscribed_at    DATETIME     NULL,
  KEY idx_ns_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS redirects;
CREATE TABLE redirects (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  source_path  VARCHAR(255) NOT NULL UNIQUE,
  target_path  VARCHAR(255) NOT NULL,
  status_code  SMALLINT UNSIGNED NOT NULL DEFAULT 301,
  hits         INT UNSIGNED NOT NULL DEFAULT 0,
  is_active    TINYINT(1)   NOT NULL DEFAULT 1,
  is_auto      TINYINT(1)   NOT NULL DEFAULT 0,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS contact_messages;
CREATE TABLE contact_messages (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(120) NOT NULL,
  email       VARCHAR(190) NOT NULL,
  phone       VARCHAR(30)  NULL,
  subject     VARCHAR(190) NOT NULL,
  message     TEXT         NOT NULL,
  status      ENUM('new','read','replied','archived') NOT NULL DEFAULT 'new',
  ip_address  VARCHAR(45)  NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_cm_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS email_log;
CREATE TABLE email_log (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  recipient   VARCHAR(190) NOT NULL,
  subject     VARCHAR(255) NOT NULL,
  template    VARCHAR(60)  NULL,
  status      ENUM('sent','failed','skipped') NOT NULL,
  error       VARCHAR(500) NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_el_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
--  Bulk uploader: background-processing queue (added 2026-12)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS media_jobs;
CREATE TABLE media_jobs (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  batch        CHAR(16)     NOT NULL,
  product_id   INT UNSIGNED NOT NULL,
  image_id     INT UNSIGNED NOT NULL,
  source_path  VARCHAR(255) NOT NULL,
  mode         ENUM('studio','removebg') NOT NULL,
  status       ENUM('queued','done','failed') NOT NULL DEFAULT 'queued',
  message      VARCHAR(255) NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_mj_batch (batch, status),
  CONSTRAINT fk_mj_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_mj_image FOREIGN KEY (image_id) REFERENCES product_images(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  Multi-currency (added 2026-12)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS product_prices;
DROP TABLE IF EXISTS currencies;
CREATE TABLE currencies (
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

CREATE TABLE product_prices (
  product_id     INT UNSIGNED NOT NULL,
  currency       CHAR(3)      NOT NULL,
  regular_price  DECIMAL(12,2) NOT NULL,
  sale_price     DECIMAL(12,2) NULL,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (product_id, currency),
  CONSTRAINT fk_pp_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_pp_currency FOREIGN KEY (currency) REFERENCES currencies(code) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Beglet core seed data (generated by tools/build-sample-data.php)
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

INSERT INTO `admin_permissions` (`id`,`perm_key`,`label`,`group_name`) VALUES
(1,'dashboard.view','View dashboard','Dashboard'),
(2,'products.view','View products','Catalogue'),
(3,'products.edit','Create & edit products','Catalogue'),
(4,'products.delete','Delete products','Catalogue'),
(5,'products.cost_price','View & edit cost prices','Catalogue'),
(6,'categories.manage','Manage categories','Catalogue'),
(7,'collections.manage','Manage collections','Catalogue'),
(8,'inventory.manage','Manage inventory','Catalogue'),
(9,'reviews.manage','Moderate reviews','Catalogue'),
(10,'orders.view','View orders','Sales'),
(11,'orders.edit','Update orders & fulfilment','Sales'),
(12,'orders.refund','Record refunds & COD collection','Sales'),
(13,'orders.export','Export orders','Sales'),
(14,'coupons.manage','Manage coupons','Sales'),
(15,'customers.view','View customers','Customers'),
(16,'customers.edit','Edit customers','Customers'),
(17,'newsletter.manage','Manage newsletter','Customers'),
(18,'messages.view','Read contact messages','Customers'),
(19,'content.homepage','Homepage builder','Content'),
(20,'content.slides','Hero slides','Content'),
(21,'content.pages','Pages','Content'),
(22,'content.testimonials','Testimonials','Content'),
(23,'shipping.manage','Shipping & delivery','Settings'),
(24,'payments.manage','Payment gateways & transactions','Settings'),
(25,'settings.general','General settings','Settings'),
(26,'settings.theme','Theme settings','Settings'),
(27,'seo.manage','SEO tools','Settings'),
(28,'admins.manage','Manage administrators & roles','System'),
(29,'audit.view','View audit log','System');

INSERT INTO `admin_roles` (`id`,`name`,`slug`,`description`,`is_system`) VALUES
(1,'Super Admin','super_admin','Full control over the website, including administrators, payments and system settings.',1),
(2,'Store Manager','store_manager','Products, categories, inventory, orders and customers.',1),
(3,'Order Manager','order_manager','Order processing and fulfilment.',1),
(4,'Content Manager','content_manager','Banners, homepage sections and informational pages.',1);

INSERT INTO `admin_role_permissions` (`role_id`,`permission_id`) VALUES
(1,1),
(1,2),
(1,3),
(1,4),
(1,5),
(1,6),
(1,7),
(1,8),
(1,9),
(1,10),
(1,11),
(1,12),
(1,13),
(1,14),
(1,15),
(1,16),
(1,17),
(1,18),
(1,19),
(1,20),
(1,21),
(1,22),
(1,23),
(1,24),
(1,25),
(1,26),
(1,27),
(1,28),
(1,29),
(2,1),
(2,2),
(2,3),
(2,4),
(2,5),
(2,6),
(2,7),
(2,8),
(2,9),
(2,10),
(2,11),
(2,12),
(2,13),
(2,14),
(2,15),
(2,16),
(2,18),
(3,1),
(3,10),
(3,11),
(3,12),
(3,13),
(3,15),
(3,18),
(3,2),
(4,1),
(4,19),
(4,20),
(4,21),
(4,22),
(4,7),
(4,9),
(4,2);

-- Default administrator. Password: ChangeMe@2026 (you will be forced to change it on first login)
INSERT INTO `admins` (`id`,`role_id`,`name`,`email`,`password_hash`,`status`,`must_change_password`) VALUES
(1,1,'Store Owner','admin@example.com','$2y$10$NzHm5aDzAs6eoiITiu8ZBu6OeOrzTUziOE7HMxpSctd8v3QQQIUW.','active',1);

INSERT INTO `site_settings` (`setting_key`,`setting_value`,`setting_group`) VALUES
('site_name','Beglet','general'),
('brand_name','BEGLET','general'),
('logo_style','icon_name','general'),
('site_tagline','Painted Leather','general'),
('browser_title','Beglet — Painted Leather Wallets & 4-in-1 Gift Sets','general'),
('seo_default_description','Beglet painted leather wallets, mobile wallets, handle clutches and 4-in-1 gift sets — each design carries its own artwork.','seo'),
('contact_phone','+92 300 0000000','general'),
('whatsapp_number','923000000000','general'),
('support_email','care@example.com','general'),
('notification_email','orders@example.com','general'),
('business_address','Studio address\nCity, Pakistan','general'),
('business_hours','Mon–Sat, 10:00–19:00','general'),
('social_instagram','https://www.instagram.com/','general'),
('social_facebook','https://www.facebook.com/','general'),
('social_tiktok','','general'),
('social_youtube','','general'),
('social_pinterest','','general'),
('social_x','','general'),
('currency_code','PKR','general'),
('currency_symbol','Rs.','general'),
('currency_position','before','general'),
('currency_decimals','0','general'),
('timezone','Asia/Karachi','general'),
('date_format','d M Y','general'),
('time_format','h:i A','general'),
('default_language','en','general'),
('maintenance_mode','0','general'),
('maintenance_message','We are refining a few details. Please check back shortly.','general'),
('logo_path','','general'),
('favicon_path','assets/img/brand/favicon-64.png','general'),
('footer_about','Painted leather wallets, clutches and 4-in-1 gift sets — art you can carry every day.','general'),
('copyright_text','Beglet. All rights reserved.','general'),
('store_country','Pakistan','general'),
('order_prefix','BG','general'),
('products_per_page','12','general'),
('wishlist_enabled','1','general'),
('reviews_enabled','1','general'),
('recently_viewed_enabled','1','general'),
('email_enabled','1','general'),
('email_status_updates','1','general'),
('newsletter_welcome_email','1','general'),
('low_stock_email','1','general'),
('checkout_require_terms','1','general'),
('unpaid_order_timeout_hours','2','general'),
('show_sample_content','1','general'),
('popular_searches','gift set, long wallet, mobile wallet, sunflower','general'),
('mega_menu_image','assets/img/catalog/misc/mega-menu.jpg','general'),
('mega_menu_link','/category/gift-sets','general'),
('mega_menu_caption','The 4-in-1 Gift Set','general'),
('main_menu','[{"label":"Shop","url":"/shop","mega":true},{"label":"4-in-1 Gift Sets","url":"/category/gift-sets"},{"label":"Women","url":"/category/womens-long-wallets"},{"label":"Men","url":"/category/mens-wallets"},{"label":"Our Story","url":"/our-story"},{"label":"Contact","url":"/contact"}]','general'),
('announcement_enabled','1','general'),
('announcement_messages','[{"text":"New: 4-in-1 Gift Sets — the perfect present","url":"/category/gift-sets"},{"text":"Free delivery to Pakistan, USA, Canada & UK · UAE free over AED 150","url":"/shipping-policy"},{"text":"Cash on delivery available nationwide","url":""}]','general'),
('announcement_bg','#0A1426','general'),
('announcement_color','#E8DDCC','general'),
('announcement_interval','5000','general'),
('pdp_delivery_text','Dispatched within 1–2 working days','general'),
('pdp_returns_text','Easy returns — see our returns policy','general'),
('pdp_shipping_returns','Delivery is free to Pakistan, the USA, Canada and the UK. In the UAE delivery is AED 25, and free on orders of AED 150 or more. Your delivery charge and estimated delivery time are shown at checkout before you place your order.\n\nIf something is not right, you can request a return in line with our Returns Policy. Items should be unused and in their original packaging.','general'),
('whatsapp_float','0','general'),
('whatsapp_message','Hello Beglet, I have a question.','general'),
('contact_intro','Questions about a product or an order? We usually reply within one working day.','general'),
('shop_heading','Shop All','general'),
('shop_intro','Painted long wallets, mobile wallets, men\'s wallets, handle clutches and our signature 4-in-1 gift sets.','general'),
('shop_seo_title','Shop Painted Leather Wallets & Gift Sets','seo'),
('shop_meta_description','Browse the full Beglet collection of leather wallets, card holders, travel wallets and accessories.','seo'),
('home_seo_title','','seo'),
('home_meta_description','Beglet painted leather wallets, mobile wallets, handle clutches and 4-in-1 gift sets — each design carries its own artwork.','seo'),
('shipping_default_rate','250','shipping'),
('shipping_default_estimate','3–5 working days','shipping'),
('free_shipping_enabled','1','shipping'),
('free_shipping_threshold','0','shipping'),
('minimum_order_amount','0','shipping'),
('express_enabled','0','shipping'),
('checkout_regions','','shipping'),
('seo_title_template','{title} | {site}','seo'),
('seo_indexing_enabled','1','seo'),
('robots_txt','','seo'),
('ads_txt','','seo'),
('google_site_verification','','seo'),
('bing_site_verification','','seo'),
('ga4_measurement_id','','seo'),
('head_scripts','','seo'),
('body_scripts','','seo'),
('og_default_image','assets/img/catalog/misc/og-gift-sets.jpg','seo'),
('twitter_handle','','seo'),
('meta_pixel_id','','seo'),
('currency_fallback','USD','currency'),
('currency_auto_detect','1','currency'),
('currency_switcher','1','currency'),
('geo_lookup_service','none','currency'),
('theme_primary','#214E9B','theme'),
('theme_secondary','#101D35','theme'),
('theme_dark','#0A1426','theme'),
('theme_ivory','#F7F5F0','theme'),
('theme_beige','#E8DDCC','theme'),
('theme_accent','#B99A5B','theme'),
('theme_header_bg','#101D35','theme'),
('theme_header_text','#F7F5F0','theme'),
('theme_footer_bg','#0A1426','theme'),
('theme_footer_text','#E8DDCC','theme'),
('theme_button_bg','#214E9B','theme'),
('theme_button_text','#FFFFFF','theme'),
('theme_body_bg','#F7F5F0','theme'),
('theme_text','#1B2333','theme'),
('theme_fonts','arial','theme'),
('theme_base_font_size','16','theme'),
('theme_container','1320','theme'),
('theme_section_spacing','96','theme'),
('theme_radius','4','theme'),
('theme_card_style','classic','theme'),
('theme_header_layout','logo_left','theme'),
('theme_footer_layout','columns','theme'),
('theme_mobile_columns','2','theme'),
('theme_mobile_sticky_cart','1','theme'),
('theme_animations','1','theme');

INSERT INTO `payment_gateways` (`code`,`display_name`,`description`,`is_enabled`,`mode`,`config`,`sort_order`) VALUES
('cod','Cash on Delivery','Pay in cash when your order arrives.',1,'live','{"fee":"0","max_order_amount":"0","instructions":"Please keep the exact amount ready for the courier."}',1),
('easypaisa','Easypaisa','Pay with your Easypaisa mobile account.',0,'sandbox','{}',2),
('jazzcash','JazzCash','Pay with your JazzCash mobile account.',0,'sandbox','{}',3),
('card','Debit / Credit Card','Visa & Mastercard via a secure hosted payment page.',0,'sandbox','{"provider":"jazzcash"}',4),
('bank','Bank transfer / payment link','We email you bank details or a secure payment link after you order.',1,'live','{"currencies":"USD,CAD,AED,GBP","instructions":"After you place your order we will email you bank transfer details or a secure payment link. Your order ships once payment is received."}',5);

-- Exchange rates below are PLACEHOLDERS — set today's rates in Admin → Settings → Currencies.
INSERT INTO `currencies` (`code`,`name`,`symbol`,`symbol_position`,`decimals`,`rate_to_base`,`rounding`,`countries`,`is_base`,`is_active`,`sort_order`) VALUES
('PKR','Pakistani Rupee','Rs.','before',0,1,'whole','PK',1,1,1),
('USD','US Dollar','US$','before',2,280,'whole','US',0,1,2),
('CAD','Canadian Dollar','CA$','before',2,205,'whole','CA',0,1,3),
('AED','UAE Dirham','AED','before',2,76,'whole','AE',0,1,4),
('GBP','British Pound','£','before',2,355,'whole','GB',0,1,5);

INSERT INTO `shipping_zones` (`id`,`name`,`is_default`,`cod_available`,`is_active`,`sort_order`) VALUES
(1,'Pakistan',1,1,1,1),
(2,'United Arab Emirates',0,0,1,10),
(3,'USA, Canada & UK',0,0,1,20);

INSERT INTO `shipping_zone_locations` (`zone_id`,`city`,`region`,`country`) VALUES
(2,NULL,NULL,'AE'),
(3,NULL,NULL,'US'),
(3,NULL,NULL,'CA'),
(3,NULL,NULL,'GB');

INSERT INTO `shipping_rates` (`zone_id`,`method`,`name`,`rate`,`free_over`,`currency`,`min_days`,`max_days`,`is_active`) VALUES
(1,'standard','Free delivery',0,NULL,NULL,3,5,1),
(2,'standard','UAE delivery',25,150,'AED',5,10,1),
(3,'standard','Free international delivery',0,NULL,NULL,7,14,1);

INSERT INTO `pages` (`title`,`slug`,`footer_group`,`content`,`sort_order`,`is_published`,`seo_title`,`meta_description`,`noindex`) VALUES
('About BEGLET','about-us','company','<h2>Wearable Art in Pure Leather, Handcrafted in Karachi</h2><p>Every BEGLET piece begins as a blank canvas of pure animal leather. Since 2016, our Karachi-based brand has been turning that canvas into handcrafted leather goods where artistry meets everyday use.</p><h2>The Art of Hand-Painted Leather</h2><p>Our speciality is hand brush painting, a rare craft that sets BEGLET apart. Stroke by stroke, colours and themes come alive on the leather. Delicate handwork and flowing tassels complete the composition, giving each creation a soul of its own. These are not just accessories but artistic expressions, shaped by patient hands and a passion for detail.</p><h2>Artistic Leather Bags and Accessories for Men and Women</h2><p>Explore hand-crafted wallets, card holders, keychains, laptop bags and men\'s bags, along with graceful ladies\' handbags and short handbags. Our designs speak to every age group, from the young trendsetter to the lover of timeless elegance.</p><blockquote>BEGLET: Carry your art with you.</blockquote><p><a href="/our-story">Read our story</a> · <a href="/shop">Shop the collection</a></p>',0,1,'BEGLET | Hand-Painted Leather Bags & Wallets in Pakistan','Discover BEGLET\'s artistic leather bags, wallets and accessories, hand-painted and crafted in Karachi from pure leather for men and women.',0),
('Our Story','our-story','company','<h2>How BEGLET Was Born in Karachi</h2><p>Hello, I\'m S M Waris Ali. Let me tell you how BEGLET began.</p><p>I\'m a professional fashion designer, and I have been working in design since my graduation. My friend Imran Ali has been in the leather business since his childhood. At that time, he was working with simple cuts and patterns.</p><p>Imran often invited me to work on leather with him, but I kept avoiding it because I was busy with other things. Still, a thought stayed with me: <em>what if we could create something different from what\'s in the market?</em> What if our handwork and art could take Pakistani leather to the USA and Europe?</p><h2>The Push That Started It All</h2><p>One day, Imran said to me, &ldquo;Waris, you are a creator. You can design in so many ways.&rdquo; That was the push I needed. I jumped in, and in 2016 BEGLET was born.</p><h2>Our First Hand-Crafted Leather Collection</h2><p>When I designed my first collection, Imran was surprised, and he truly appreciated it. That moment built my confidence. Since then, we have been bringing hand brush painting, tassels and detailed handwork to pure leather bags, wallets and accessories.</p><h2>Our Dream: Pakistani Leather Art for the World</h2><p>Today, my passion is to take BEGLET to the highest level. I want to win a strong place in the leather industry for my country, and to show the USA, Europe and the world that Pakistani design and artistry can stand beside the very best.</p><blockquote>Thank you for being here. When you carry BEGLET, you carry a part of our story.</blockquote><p><a href="/shop">Shop the collection</a></p>',1,1,'Our Story | BEGLET Handcrafted Leather Goods from Pakistan','Meet S M Waris Ali and Imran Ali, and discover how friendship, fashion design and hand-painted leather art gave birth to BEGLET in Karachi.',0),
('Shipping Policy','shipping-policy','service','<h2>Delivery charges</h2><ul><li><strong>Pakistan:</strong> free delivery on every order.</li><li><strong>USA, Canada and United Kingdom:</strong> free delivery on every order.</li><li><strong>United Arab Emirates:</strong> AED 25, or free on orders of AED 150 or more.</li></ul><p>Orders are usually dispatched within 1–2 working days. Your delivery charge and estimated delivery time are shown at checkout before you place your order.</p><p>You will receive tracking details by email once your order ships. You can also check your order status anytime on our <a href="/track-order">order tracking page</a>.</p>',2,1,NULL,NULL,0),
('Returns & Exchanges','returns-policy','service','<h2>Returns</h2><p>If you are not satisfied with your purchase, please contact us within 7 days of delivery to arrange a return or exchange.</p><ul><li>Items must be unused, in original condition and packaging.</li><li>Personalised items and gift cards cannot be returned unless faulty.</li><li>Refunds are issued to the original payment method once the return is received and inspected. Cash on delivery orders are refunded by bank transfer or mobile wallet.</li></ul><p><em>Store owner: adjust the return window and conditions to match your actual policy.</em></p>',3,1,NULL,NULL,0),
('FAQ','faq','service','<h3>Do you offer cash on delivery?</h3><p>Yes — cash on delivery is available across most of Pakistan. Availability and any applicable fee are shown at checkout.</p><h3>Do I need an account to order?</h3><p>No. You can check out as a guest and track your order using your order number and email address.</p><h3>How do I care for my wallet?</h3><p>Wipe with a soft dry cloth and keep away from prolonged moisture and heat. Specific care guidance is listed on each product page.</p>',4,1,NULL,NULL,0),
('Privacy Policy','privacy-policy','policy','<h2>Your privacy</h2><p>We collect the information needed to process your orders and provide customer service: your name, contact details, delivery address and order history.</p><h3>How we use your data</h3><ul><li>To fulfil and deliver orders and to contact you about them.</li><li>To send marketing emails only if you have opted in — you can unsubscribe at any time via the link in every email.</li><li>To keep our website secure and prevent fraud.</li></ul><h3>Payments</h3><p>Online payments are processed on our payment providers\' secure pages. We never receive or store your card number, CVV or wallet PIN.</p><h3>Your rights</h3><p>You may request access to, correction of or deletion of your personal data by contacting us.</p><p><em>Store owner: have this policy reviewed to make sure it reflects your actual practices and applicable law.</em></p>',5,1,NULL,NULL,0),
('Terms & Conditions','terms-and-conditions','policy','<h2>Terms of sale</h2><p>By placing an order you agree to these terms. Prices are shown in Pakistani Rupees and include applicable taxes unless stated otherwise.</p><ul><li>Orders are subject to availability and confirmation.</li><li>We reserve the right to cancel orders in case of pricing errors or suspected fraud; any payment taken will be refunded in full.</li><li>Product colours may vary slightly from images due to screen settings.</li></ul><p><em>Store owner: review these terms with a legal adviser before launch.</em></p>',6,1,NULL,NULL,0);

INSERT INTO `homepage_sections` (`section_key`,`section_type`,`label`,`is_enabled`,`sort_order`,`settings`,`draft_settings`) VALUES
('hero','hero','Hero carousel',1,10,'{"autoplay":"1","interval":"6500","transition":"fade","transition_speed":"1400","show_arrows":"1","show_dots":"1","ken_burns":"1"}',NULL),
('featured_collection','featured_collection','4-in-1 gift set highlight',0,20,'{"eyebrow":"Our signature gift","title":"The 4-in-1 Gift Set","description":"A long wallet, two card wallets and a key chain — all carrying the same painted artwork, presented in a gift box. Seven designs to choose from.","source_type":"category","category_id":"1","collection_id":"","image":"assets/img/catalog/misc/gift-sets-banner.jpg","image_alt":"Four Beglet 4-in-1 gift boxes","layout":"banner","product_count":"4","button_label":"Shop 4-in-1 gift sets","button_url":"/category/gift-sets"}',NULL),
('categories','categories','Shop by category',1,30,'{"eyebrow":"The collection","title":"Shop by Category","subtitle":"Gift sets, long wallets, mobile wallets, men\'s wallets and handle clutches — each with its own artwork.","source":"flagged","limit":"6","layout":"mosaic"}',NULL),
('new_arrivals','new_arrivals','New arrivals',1,40,'{"eyebrow":"Just in","title":"New Arrivals","subtitle":"The latest designs from the Beglet studio.","source":"flagged","count":"8","cta_label":"Shop new arrivals","cta_url":"/shop?sort=newest"}',NULL),
('brand_story','brand_story','Brand story',1,50,'{"eyebrow":"Art you can carry","title":"Every piece tells its own story.","body":"Ships under full sail, sunflowers in bloom, a stag in gold shimmer — every Beglet design starts as a picture and becomes something you carry every day.\\n\\nBecause each artwork is different, no two pieces look quite alike. Choose the one that feels like you, or the one that says the most about someone you love.","image":"assets/img/catalog/misc/brand-story-gift-box.jpg","image_alt":"A Beglet fox 4-in-1 gift set in its presentation box","secondary_image":"assets/img/catalog/misc/brushwork-detail.jpg","secondary_alt":"Close-up of the brush-painted sunflower artwork","image_position":"left","parallax":"1","button_label":"Discover our story","button_url":"/about-us","bg_color":""}',NULL),
('best_sellers','best_sellers','Best sellers',1,60,'{"eyebrow":"Most loved","title":"Best Sellers","subtitle":"The designs our customers return to again and again.","source":"auto","count":"8","cta_label":"Shop best sellers","cta_url":"/shop?sort=popular","bg_color":"#101D35","text_theme":"light"}',NULL),
('benefits','benefits','Brand benefits',1,70,'{"eyebrow":"The Beglet promise","title":"Considered in every detail","subtitle":"","bg_color":"","items":[{"icon":"palette","title":"Painted artwork","text":"Every design carries its own artwork, so pieces are distinct."},{"icon":"gift","title":"Gift-ready sets","text":"4-in-1 sets arrive in a presentation box, ready to give."},{"icon":"grid-3x3-gap","title":"Everyday function","text":"Card slots, note sections and secure closures."},{"icon":"cash-coin","title":"Cash on delivery","text":"Pay when your order arrives, across Pakistan."},{"icon":"headset","title":"Caring support","text":"Real people on WhatsApp, phone and email."}]}',NULL),
('testimonials','testimonials','Testimonials',1,80,'{"eyebrow":"Kind words","title":"From our customers","show_rating":"1","limit":"6"}',NULL),
('newsletter','newsletter','Newsletter',1,90,'{"title":"Join the Beglet circle","text":"Be first to see new designs and gift sets — never more than twice a month.","consent_text":"I agree to receive marketing emails from Beglet. I can unsubscribe at any time.","button_label":"Subscribe","image":""}',NULL);

SET FOREIGN_KEY_CHECKS = 1;

-- Beglet catalogue (generated by tools/build-sample-data.php from tools/catalogue.php)
-- Product photos processed by tools/process-product-photos.py. Prices are placeholders.
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

INSERT INTO `categories` (`id`,`parent_id`,`name`,`slug`,`short_description`,`description`,`image`,`banner_image`,`banner_title_color`,`banner_text_color`,`banner_mobile_image`,`image_alt`,`seo_title`,`meta_description`,`sort_order`,`is_active`,`show_on_home`) VALUES
(1,NULL,'4-in-1 Gift Sets','gift-sets','A long wallet, two card wallets and a key chain, matched in one presentation box.','<p>A long wallet, two card wallets and a key chain, matched in one presentation box. Every Beglet piece carries its own painted artwork, so each design is distinct.</p>','assets/img/catalog/categories/gift-sets.jpg','assets/img/catalog/categories/gift-sets-banner-wide.jpg',NULL,NULL,'assets/img/catalog/categories/gift-sets-banner-mobile.jpg','4-in-1 Gift Sets by Beglet','4-in-1 Gift Sets — Painted Leather','A long wallet, two card wallets and a key chain, matched in one presentation box.',1,1,1),
(2,NULL,'Women\'s Long Wallets','womens-long-wallets','Long wallets with snap closures, painted artwork and beaded charms.','<p>Long wallets with snap closures, painted artwork and beaded charms. Every Beglet piece carries its own painted artwork, so each design is distinct.</p>','assets/img/catalog/categories/womens-long-wallets.jpg','assets/img/catalog/categories/womens-long-wallets-banner-wide.jpg',NULL,NULL,'assets/img/catalog/categories/womens-long-wallets-banner-mobile.jpg','Women\'s Long Wallets by Beglet','Women\'s Long Wallets — Painted Leather','Long wallets with snap closures, painted artwork and beaded charms.',2,1,1),
(3,NULL,'Mobile Wallets','mobile-wallets','Tall wallets with room for your phone, cards and notes.','<p>Tall wallets with room for your phone, cards and notes. Every Beglet piece carries its own painted artwork, so each design is distinct.</p>','assets/img/catalog/categories/mobile-wallets.jpg','assets/img/catalog/categories/mobile-wallets-banner.jpg','#FFFFFF','#E8DDCC',NULL,'Mobile Wallets by Beglet','Mobile Wallets — Painted Leather','Tall wallets with room for your phone, cards and notes.',3,1,1),
(4,NULL,'Men\'s Wallets','mens-wallets','Bifold and card wallets with bold painted designs.','<p>Bifold and card wallets with bold painted designs. Every Beglet piece carries its own painted artwork, so each design is distinct.</p>','assets/img/catalog/categories/mens-wallets.jpg','assets/img/catalog/categories/mens-wallets-banner-wide.jpg',NULL,NULL,'assets/img/catalog/categories/mens-wallets-banner-mobile.jpg','Men\'s Wallets by Beglet','Men\'s Wallets — Painted Leather','Bifold and card wallets with bold painted designs.',4,1,1),
(5,NULL,'Handle Clutches','handle-clutches','Clutch wallets with a carry handle — a wallet and a small bag in one.','<p>Clutch wallets with a carry handle — a wallet and a small bag in one. Every Beglet piece carries its own painted artwork, so each design is distinct.</p>','assets/img/catalog/categories/handle-clutches.jpg','assets/img/catalog/categories/handle-clutches-banner-wide.jpg',NULL,NULL,'assets/img/catalog/categories/handle-clutches-banner-mobile.jpg','Handle Clutches by Beglet','Handle Clutches — Painted Leather','Clutch wallets with a carry handle — a wallet and a small bag in one.',5,1,1);

INSERT INTO `products` (`id`,`category_id`,`subcategory_id`,`name`,`slug`,`sku`,`short_description`,`description`,`regular_price`,`sale_price`,`cost_price`,`track_stock`,`stock_status`,`low_stock_threshold`,`is_featured`,`is_new_arrival`,`is_best_seller`,`wallet_type`,`material`,`finish`,`care_instructions`,`weight_grams`,`length_mm`,`width_mm`,`height_mm`,`gift_wrap_available`,`gift_wrap_price`,`status`,`seo_title`,`meta_description`,`published_at`,`created_at`) VALUES
(1,1,NULL,'Voyager Ship 4-in-1 Gift Set','voyager-ship-4-in-1-gift-set','BG-GS-001','A tall ship under full sail on the long wallet, with an anchor and compass on the matching card wallets and a key chain — presented in a gift box.','<p>A tall ship under full sail on the long wallet, with an anchor and compass on the matching card wallets and a key chain — presented in a gift box.</p><p>Each 4-in-1 set includes a long wallet, two card wallets and a key chain, all carrying the same artwork and arranged in a presentation box — ready to give.</p><ul><li>Long wallet</li><li>2 card wallets</li><li>Key chain</li><li>Presentation gift box</li></ul>',8500,NULL,NULL,1,'in_stock',2,1,1,1,'Gift set','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 00:00:00','2026-12-01 00:00:00'),
(2,1,NULL,'Heritage Dome 4-in-1 Gift Set','heritage-dome-4-in-1-gift-set','BG-GS-002','Domed architecture and gardens painted across a long wallet, two card wallets and a key chain, in a presentation box.','<p>Domed architecture and gardens painted across a long wallet, two card wallets and a key chain, in a presentation box.</p><p>Each 4-in-1 set includes a long wallet, two card wallets and a key chain, all carrying the same artwork and arranged in a presentation box — ready to give.</p><ul><li>Long wallet</li><li>2 card wallets</li><li>Key chain</li><li>Presentation gift box</li></ul>',8500,NULL,NULL,1,'in_stock',2,1,0,1,'Gift set','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 01:00:00','2026-12-01 01:00:00'),
(3,1,NULL,'Red Fox 4-in-1 Gift Set','red-fox-4-in-1-gift-set','BG-GS-003','A watchful fox on warm tan — long wallet, two card wallets and a key chain in a gift box.','<p>A watchful fox on warm tan — long wallet, two card wallets and a key chain in a gift box.</p><p>Each 4-in-1 set includes a long wallet, two card wallets and a key chain, all carrying the same artwork and arranged in a presentation box — ready to give.</p><ul><li>Long wallet</li><li>2 card wallets</li><li>Key chain</li><li>Presentation gift box</li></ul>',8500,NULL,NULL,1,'in_stock',2,1,0,0,'Gift set','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 02:00:00','2026-12-01 02:00:00'),
(4,1,NULL,'Vintage Locomotive 4-in-1 Gift Set','vintage-locomotive-4-in-1-gift-set','BG-GS-004','A colourful steam locomotive on the long wallet, paired with railway-themed card wallets and a key chain.','<p>A colourful steam locomotive on the long wallet, paired with railway-themed card wallets and a key chain.</p><p>Each 4-in-1 set includes a long wallet, two card wallets and a key chain, all carrying the same artwork and arranged in a presentation box — ready to give.</p><ul><li>Long wallet</li><li>2 card wallets</li><li>Key chain</li><li>Presentation gift box</li></ul>',8500,NULL,NULL,1,'in_stock',2,1,1,0,'Gift set','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 03:00:00','2026-12-01 03:00:00'),
(5,1,NULL,'Kingfisher 4-in-1 Gift Set','kingfisher-4-in-1-gift-set','BG-GS-005','Kingfishers and blossoms on black — a long wallet, two card wallets and a key chain in one box.','<p>Kingfishers and blossoms on black — a long wallet, two card wallets and a key chain in one box.</p><p>Each 4-in-1 set includes a long wallet, two card wallets and a key chain, all carrying the same artwork and arranged in a presentation box — ready to give.</p><ul><li>Long wallet</li><li>2 card wallets</li><li>Key chain</li><li>Presentation gift box</li></ul>',8500,NULL,NULL,1,'in_stock',2,0,1,0,'Gift set','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 04:00:00','2026-12-01 04:00:00'),
(6,1,NULL,'Hot Air Balloon 4-in-1 Gift Set','hot-air-balloon-4-in-1-gift-set','BG-GS-006','Bright hot-air balloons drifting across a long wallet and matching card wallets, with a key chain.','<p>Bright hot-air balloons drifting across a long wallet and matching card wallets, with a key chain.</p><p>Each 4-in-1 set includes a long wallet, two card wallets and a key chain, all carrying the same artwork and arranged in a presentation box — ready to give.</p><ul><li>Long wallet</li><li>2 card wallets</li><li>Key chain</li><li>Presentation gift box</li></ul>',8500,NULL,NULL,1,'in_stock',2,0,1,0,'Gift set','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 05:00:00','2026-12-01 05:00:00'),
(7,1,NULL,'Classic Car 4-in-1 Gift Set','classic-car-4-in-1-gift-set','BG-GS-007','A vintage motor car on the long wallet, with motoring motifs on the card wallets and key chain.','<p>A vintage motor car on the long wallet, with motoring motifs on the card wallets and key chain.</p><p>Each 4-in-1 set includes a long wallet, two card wallets and a key chain, all carrying the same artwork and arranged in a presentation box — ready to give.</p><ul><li>Long wallet</li><li>2 card wallets</li><li>Key chain</li><li>Presentation gift box</li></ul>',8500,NULL,NULL,1,'in_stock',2,1,0,1,'Gift set','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 06:00:00','2026-12-01 06:00:00'),
(8,2,NULL,'Timeless Clock Long Wallet','timeless-clock-long-wallet','BG-WL-001','A surreal melting clock painted on deep red, finished with a snap tab and a beaded fringe.','<p>A surreal melting clock painted on deep red, finished with a snap tab and a beaded fringe.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',4500,NULL,NULL,1,'in_stock',2,0,0,1,'Long wallet','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 07:00:00','2026-12-01 07:00:00'),
(9,2,NULL,'Toucan Paradise Long Wallet','toucan-paradise-long-wallet','BG-WL-002','A vivid toucan among tropical leaves on red, with a snap closure and beaded fringe.','<p>A vivid toucan among tropical leaves on red, with a snap closure and beaded fringe.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',4500,NULL,NULL,1,'in_stock',2,1,0,1,'Long wallet','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 08:00:00','2026-12-01 08:00:00'),
(10,2,NULL,'Mountain Bridge Long Wallet','mountain-bridge-long-wallet','BG-WL-003','Snow-capped peaks and a stone bridge painted on red, with a beaded fringe.','<p>Snow-capped peaks and a stone bridge painted on red, with a beaded fringe.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',4500,NULL,NULL,1,'in_stock',2,0,0,0,'Long wallet','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 09:00:00','2026-12-01 09:00:00'),
(11,2,NULL,'Seaside Teacup Long Wallet','seaside-teacup-long-wallet','BG-WL-004','A teacup spilling into a sea with a sailing boat — painted on tan, with a beaded tassel.','<p>A teacup spilling into a sea with a sailing boat — painted on tan, with a beaded tassel.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',4500,NULL,NULL,1,'in_stock',2,0,1,0,'Long wallet','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 10:00:00','2026-12-01 10:00:00'),
(12,2,NULL,'Butterfly Blossom Long Wallet','butterfly-blossom-long-wallet','BG-WL-005','A butterfly unfolding into blossoms on tan, finished with a beaded tassel.','<p>A butterfly unfolding into blossoms on tan, finished with a beaded tassel.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',4500,NULL,NULL,1,'in_stock',2,0,1,0,'Long wallet','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 11:00:00','2026-12-01 11:00:00'),
(13,2,NULL,'Golden Branch Long Wallet','golden-branch-long-wallet','BG-WL-006','Bird silhouettes on a branch against a shimmering gold sky, with a bell-charm fringe.','<p>Bird silhouettes on a branch against a shimmering gold sky, with a bell-charm fringe.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',4750,NULL,NULL,1,'in_stock',2,0,0,0,'Long wallet','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 12:00:00','2026-12-01 12:00:00'),
(14,2,NULL,'Golden Stag Long Wallet','golden-stag-long-wallet','BG-WL-007','A stag in gold shimmer on black, with a fringe of bell charms.','<p>A stag in gold shimmer on black, with a fringe of bell charms.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',4750,NULL,NULL,1,'in_stock',2,1,0,0,'Long wallet','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 13:00:00','2026-12-01 13:00:00'),
(15,2,NULL,'Mosaic Butterfly Long Wallet','mosaic-butterfly-long-wallet','BG-WL-008','A mosaic-style butterfly on a richly textured brown wallet, with a beaded tassel.','<p>A mosaic-style butterfly on a richly textured brown wallet, with a beaded tassel.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',4750,NULL,NULL,1,'in_stock',2,0,0,0,'Long wallet','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 14:00:00','2026-12-01 14:00:00'),
(16,3,NULL,'Crimson Filigree Mobile Wallet','crimson-filigree-mobile-wallet','BG-MW-001','A tall red wallet with a painted filigree corner and beaded edge, sized for your phone.','<p>A tall red wallet with a painted filigree corner and beaded edge, sized for your phone.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',4950,NULL,NULL,1,'in_stock',2,1,0,0,'Mobile wallet','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 15:00:00','2026-12-01 15:00:00'),
(17,3,NULL,'Sunflower Mobile Wallet','sunflower-suede-mobile-wallet','BG-MW-002','A bright sunflower on a soft brown tall wallet, finished with a beaded tassel.','<p>A bright sunflower on a soft brown tall wallet, finished with a beaded tassel.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',4950,NULL,NULL,1,'in_stock',2,0,1,0,'Mobile wallet','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 16:00:00','2026-12-01 16:00:00'),
(18,3,NULL,'Seahorse Mobile Wallet','seahorse-mobile-wallet','BG-MW-003','Golden seahorses and seaweed on dark brown, with a snap tab and detachable wrist strap.','<p>Golden seahorses and seaweed on dark brown, with a snap tab and detachable wrist strap.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',5250,NULL,NULL,1,'in_stock',2,0,0,1,'Mobile wallet','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 17:00:00','2026-12-01 17:00:00'),
(19,3,NULL,'Moonlit Muse Mobile Wallet','moonlit-muse-mobile-wallet','BG-MW-004','A figure beneath a blue moon painted on black, with a wrist strap.','<p>A figure beneath a blue moon painted on black, with a wrist strap.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',5250,NULL,NULL,1,'in_stock',2,1,1,0,'Mobile wallet','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 18:00:00','2026-12-01 18:00:00'),
(20,4,NULL,'Floral Key Wallet','floral-key-wallet','BG-MN-001','A painted vintage key wrapped in flowers on a black wallet.','<p>A painted vintage key wrapped in flowers on a black wallet.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',3500,NULL,NULL,1,'in_stock',2,0,0,0,'Bifold wallet','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 19:00:00','2026-12-01 19:00:00'),
(21,4,NULL,'Golden Rooster Wallet','golden-rooster-wallet','BG-MN-002','A proud rooster and climbing vines painted on rich tan.','<p>A proud rooster and climbing vines painted on rich tan.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',3500,NULL,NULL,1,'in_stock',2,0,1,0,'Bifold wallet','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 20:00:00','2026-12-01 20:00:00'),
(22,4,NULL,'Road Rider Bifold Wallet','road-rider-bifold-wallet','BG-MN-003','A classic motorcycle with a textured chain border on a black bifold.','<p>A classic motorcycle with a textured chain border on a black bifold.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',3750,NULL,NULL,1,'in_stock',2,1,0,1,'Bifold wallet','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 21:00:00','2026-12-01 21:00:00'),
(23,4,NULL,'Melody Bifold Wallet','melody-bifold-wallet','BG-MN-004','A violin and sheet music in a burst of colour — for the music lover.','<p>A violin and sheet music in a burst of colour — for the music lover.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',3750,NULL,NULL,1,'in_stock',2,1,0,0,'Bifold wallet','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 22:00:00','2026-12-01 22:00:00'),
(24,4,NULL,'Abstract Gaze Wallet','abstract-gaze-wallet','BG-MN-005','A modern abstract face in blue, gold and cream, with a snap flap.','<p>A modern abstract face in blue, gold and cream, with a snap flap.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',3500,NULL,NULL,1,'in_stock',2,0,0,0,'Bifold wallet','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-01 23:00:00','2026-12-01 23:00:00'),
(25,4,NULL,'Mushroom Garden Wallet','mushroom-garden-wallet','BG-MN-006','Raised mushroom and shell details on a deep maroon wallet.','<p>Raised mushroom and shell details on a deep maroon wallet.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',3500,NULL,NULL,1,'in_stock',2,0,0,0,'Bifold wallet','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-02 00:00:00','2026-12-02 00:00:00'),
(26,5,NULL,'Sunflower Fields Handle Clutch','sunflower-fields-handle-clutch','BG-HC-001','Sunflowers in full bloom across a dark brown clutch wallet with a carry handle.','<p>Sunflowers in full bloom across a dark brown clutch wallet with a carry handle.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',5500,NULL,NULL,1,'in_stock',2,1,0,1,'Clutch','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-02 01:00:00','2026-12-02 01:00:00'),
(27,5,NULL,'Midnight Roses Handle Clutch','midnight-roses-handle-clutch','BG-HC-002','Raised roses and gold vines on a black clutch wallet with a carry handle.','<p>Raised roses and gold vines on a black clutch wallet with a carry handle.</p><p>The artwork is unique to this design, so no two Beglet pieces look quite alike.</p>',5500,NULL,NULL,1,'in_stock',2,0,1,0,'Clutch','Leather','Painted artwork','<p>Wipe clean with a soft, dry cloth. Keep away from prolonged moisture, direct sunlight and heat. Condition occasionally with a leather care product suited to the finish, testing on a hidden area first.</p>',NULL,NULL,NULL,NULL,0,0,'published',NULL,NULL,'2026-12-02 02:00:00','2026-12-02 02:00:00');

INSERT INTO `product_images` (`id`,`product_id`,`file_path`,`alt_text`,`caption`,`is_main`,`sort_order`) VALUES
(1,1,'assets/img/catalog/products/voyager-ship-4-in-1-gift-set-1.jpg','Voyager Ship 4-in-1 Gift Set — front view',NULL,1,1),
(2,1,'assets/img/catalog/products/voyager-ship-4-in-1-gift-set-2.jpg','Voyager Ship 4-in-1 Gift Set — second view',NULL,0,2),
(3,1,'assets/img/catalog/products/voyager-ship-4-in-1-gift-set-3.jpg','Voyager Ship 4-in-1 Gift Set — artwork close-up',NULL,0,3),
(4,2,'assets/img/catalog/products/heritage-dome-4-in-1-gift-set-1.jpg','Heritage Dome 4-in-1 Gift Set — front view',NULL,1,1),
(5,2,'assets/img/catalog/products/heritage-dome-4-in-1-gift-set-2.jpg','Heritage Dome 4-in-1 Gift Set — second view',NULL,0,2),
(6,2,'assets/img/catalog/products/heritage-dome-4-in-1-gift-set-3.jpg','Heritage Dome 4-in-1 Gift Set — second view',NULL,0,3),
(7,2,'assets/img/catalog/products/heritage-dome-4-in-1-gift-set-4.jpg','Heritage Dome 4-in-1 Gift Set — artwork close-up',NULL,0,4),
(8,3,'assets/img/catalog/products/red-fox-4-in-1-gift-set-1.jpg','Red Fox 4-in-1 Gift Set — front view',NULL,1,1),
(9,3,'assets/img/catalog/products/red-fox-4-in-1-gift-set-2.jpg','Red Fox 4-in-1 Gift Set — second view',NULL,0,2),
(10,3,'assets/img/catalog/products/red-fox-4-in-1-gift-set-3.jpg','Red Fox 4-in-1 Gift Set — artwork close-up',NULL,0,3),
(11,4,'assets/img/catalog/products/vintage-locomotive-4-in-1-gift-set-1.jpg','Vintage Locomotive 4-in-1 Gift Set — front view',NULL,1,1),
(12,4,'assets/img/catalog/products/vintage-locomotive-4-in-1-gift-set-2.jpg','Vintage Locomotive 4-in-1 Gift Set — second view',NULL,0,2),
(13,4,'assets/img/catalog/products/vintage-locomotive-4-in-1-gift-set-3.jpg','Vintage Locomotive 4-in-1 Gift Set — artwork close-up',NULL,0,3),
(14,5,'assets/img/catalog/products/kingfisher-4-in-1-gift-set-1.jpg','Kingfisher 4-in-1 Gift Set — front view',NULL,1,1),
(15,5,'assets/img/catalog/products/kingfisher-4-in-1-gift-set-2.jpg','Kingfisher 4-in-1 Gift Set — second view',NULL,0,2),
(16,5,'assets/img/catalog/products/kingfisher-4-in-1-gift-set-3.jpg','Kingfisher 4-in-1 Gift Set — artwork close-up',NULL,0,3),
(17,6,'assets/img/catalog/products/hot-air-balloon-4-in-1-gift-set-1.jpg','Hot Air Balloon 4-in-1 Gift Set — front view',NULL,1,1),
(18,6,'assets/img/catalog/products/hot-air-balloon-4-in-1-gift-set-2.jpg','Hot Air Balloon 4-in-1 Gift Set — second view',NULL,0,2),
(19,6,'assets/img/catalog/products/hot-air-balloon-4-in-1-gift-set-3.jpg','Hot Air Balloon 4-in-1 Gift Set — artwork close-up',NULL,0,3),
(20,7,'assets/img/catalog/products/classic-car-4-in-1-gift-set-1.jpg','Classic Car 4-in-1 Gift Set — front view',NULL,1,1),
(21,7,'assets/img/catalog/products/classic-car-4-in-1-gift-set-2.jpg','Classic Car 4-in-1 Gift Set — second view',NULL,0,2),
(22,7,'assets/img/catalog/products/classic-car-4-in-1-gift-set-3.jpg','Classic Car 4-in-1 Gift Set — artwork close-up',NULL,0,3),
(23,8,'assets/img/catalog/products/timeless-clock-long-wallet-1.jpg','Timeless Clock Long Wallet — front view',NULL,1,1),
(24,8,'assets/img/catalog/products/timeless-clock-long-wallet-2.jpg','Timeless Clock Long Wallet — second view',NULL,0,2),
(25,8,'assets/img/catalog/products/timeless-clock-long-wallet-3.jpg','Timeless Clock Long Wallet — artwork close-up',NULL,0,3),
(26,9,'assets/img/catalog/products/toucan-paradise-long-wallet-1.jpg','Toucan Paradise Long Wallet — front view',NULL,1,1),
(27,9,'assets/img/catalog/products/toucan-paradise-long-wallet-2.jpg','Toucan Paradise Long Wallet — second view',NULL,0,2),
(28,9,'assets/img/catalog/products/toucan-paradise-long-wallet-3.jpg','Toucan Paradise Long Wallet — artwork close-up',NULL,0,3),
(29,10,'assets/img/catalog/products/mountain-bridge-long-wallet-1.jpg','Mountain Bridge Long Wallet — front view',NULL,1,1),
(30,10,'assets/img/catalog/products/mountain-bridge-long-wallet-2.jpg','Mountain Bridge Long Wallet — second view',NULL,0,2),
(31,10,'assets/img/catalog/products/mountain-bridge-long-wallet-3.jpg','Mountain Bridge Long Wallet — artwork close-up',NULL,0,3),
(32,11,'assets/img/catalog/products/seaside-teacup-long-wallet-1.jpg','Seaside Teacup Long Wallet — front view',NULL,1,1),
(33,11,'assets/img/catalog/products/seaside-teacup-long-wallet-2.jpg','Seaside Teacup Long Wallet — second view',NULL,0,2),
(34,11,'assets/img/catalog/products/seaside-teacup-long-wallet-3.jpg','Seaside Teacup Long Wallet — artwork close-up',NULL,0,3),
(35,12,'assets/img/catalog/products/butterfly-blossom-long-wallet-1.jpg','Butterfly Blossom Long Wallet — front view',NULL,1,1),
(36,12,'assets/img/catalog/products/butterfly-blossom-long-wallet-2.jpg','Butterfly Blossom Long Wallet — second view',NULL,0,2),
(37,12,'assets/img/catalog/products/butterfly-blossom-long-wallet-3.jpg','Butterfly Blossom Long Wallet — artwork close-up',NULL,0,3),
(38,13,'assets/img/catalog/products/golden-branch-long-wallet-1.jpg','Golden Branch Long Wallet — front view',NULL,1,1),
(39,13,'assets/img/catalog/products/golden-branch-long-wallet-2.jpg','Golden Branch Long Wallet — second view',NULL,0,2),
(40,13,'assets/img/catalog/products/golden-branch-long-wallet-3.jpg','Golden Branch Long Wallet — artwork close-up',NULL,0,3),
(41,14,'assets/img/catalog/products/golden-stag-long-wallet-1.jpg','Golden Stag Long Wallet — front view',NULL,1,1),
(42,14,'assets/img/catalog/products/golden-stag-long-wallet-2.jpg','Golden Stag Long Wallet — second view',NULL,0,2),
(43,14,'assets/img/catalog/products/golden-stag-long-wallet-3.jpg','Golden Stag Long Wallet — artwork close-up',NULL,0,3),
(44,15,'assets/img/catalog/products/mosaic-butterfly-long-wallet-1.jpg','Mosaic Butterfly Long Wallet — front view',NULL,1,1),
(45,15,'assets/img/catalog/products/mosaic-butterfly-long-wallet-2.jpg','Mosaic Butterfly Long Wallet — second view',NULL,0,2),
(46,15,'assets/img/catalog/products/mosaic-butterfly-long-wallet-3.jpg','Mosaic Butterfly Long Wallet — artwork close-up',NULL,0,3),
(47,16,'assets/img/catalog/products/crimson-filigree-mobile-wallet-1.jpg','Crimson Filigree Mobile Wallet — front view',NULL,1,1),
(48,16,'assets/img/catalog/products/crimson-filigree-mobile-wallet-2.jpg','Crimson Filigree Mobile Wallet — second view',NULL,0,2),
(49,16,'assets/img/catalog/products/crimson-filigree-mobile-wallet-3.jpg','Crimson Filigree Mobile Wallet — artwork close-up',NULL,0,3),
(50,17,'assets/img/catalog/products/sunflower-suede-mobile-wallet-1.jpg','Sunflower Mobile Wallet — front view',NULL,1,1),
(51,17,'assets/img/catalog/products/sunflower-suede-mobile-wallet-2.jpg','Sunflower Mobile Wallet — second view',NULL,0,2),
(52,17,'assets/img/catalog/products/sunflower-suede-mobile-wallet-3.jpg','Sunflower Mobile Wallet — artwork close-up',NULL,0,3),
(53,18,'assets/img/catalog/products/seahorse-mobile-wallet-1.jpg','Seahorse Mobile Wallet — front view',NULL,1,1),
(54,18,'assets/img/catalog/products/seahorse-mobile-wallet-2.jpg','Seahorse Mobile Wallet — second view',NULL,0,2),
(55,18,'assets/img/catalog/products/seahorse-mobile-wallet-3.jpg','Seahorse Mobile Wallet — artwork close-up',NULL,0,3),
(56,19,'assets/img/catalog/products/moonlit-muse-mobile-wallet-1.jpg','Moonlit Muse Mobile Wallet — front view',NULL,1,1),
(57,19,'assets/img/catalog/products/moonlit-muse-mobile-wallet-2.jpg','Moonlit Muse Mobile Wallet — second view',NULL,0,2),
(58,19,'assets/img/catalog/products/moonlit-muse-mobile-wallet-3.jpg','Moonlit Muse Mobile Wallet — artwork close-up',NULL,0,3),
(59,20,'assets/img/catalog/products/floral-key-wallet-1.jpg','Floral Key Wallet — front view',NULL,1,1),
(60,20,'assets/img/catalog/products/floral-key-wallet-2.jpg','Floral Key Wallet — second view',NULL,0,2),
(61,20,'assets/img/catalog/products/floral-key-wallet-3.jpg','Floral Key Wallet — artwork close-up',NULL,0,3),
(62,21,'assets/img/catalog/products/golden-rooster-wallet-1.jpg','Golden Rooster Wallet — front view',NULL,1,1),
(63,21,'assets/img/catalog/products/golden-rooster-wallet-2.jpg','Golden Rooster Wallet — second view',NULL,0,2),
(64,21,'assets/img/catalog/products/golden-rooster-wallet-3.jpg','Golden Rooster Wallet — artwork close-up',NULL,0,3),
(65,22,'assets/img/catalog/products/road-rider-bifold-wallet-1.jpg','Road Rider Bifold Wallet — front view',NULL,1,1),
(66,22,'assets/img/catalog/products/road-rider-bifold-wallet-2.jpg','Road Rider Bifold Wallet — second view',NULL,0,2),
(67,22,'assets/img/catalog/products/road-rider-bifold-wallet-3.jpg','Road Rider Bifold Wallet — artwork close-up',NULL,0,3),
(68,23,'assets/img/catalog/products/melody-bifold-wallet-1.jpg','Melody Bifold Wallet — front view',NULL,1,1),
(69,23,'assets/img/catalog/products/melody-bifold-wallet-2.jpg','Melody Bifold Wallet — second view',NULL,0,2),
(70,23,'assets/img/catalog/products/melody-bifold-wallet-3.jpg','Melody Bifold Wallet — artwork close-up',NULL,0,3),
(71,24,'assets/img/catalog/products/abstract-gaze-wallet-1.jpg','Abstract Gaze Wallet — front view',NULL,1,1),
(72,24,'assets/img/catalog/products/abstract-gaze-wallet-2.jpg','Abstract Gaze Wallet — second view',NULL,0,2),
(73,24,'assets/img/catalog/products/abstract-gaze-wallet-3.jpg','Abstract Gaze Wallet — artwork close-up',NULL,0,3),
(74,25,'assets/img/catalog/products/mushroom-garden-wallet-1.jpg','Mushroom Garden Wallet — front view',NULL,1,1),
(75,25,'assets/img/catalog/products/mushroom-garden-wallet-2.jpg','Mushroom Garden Wallet — second view',NULL,0,2),
(76,25,'assets/img/catalog/products/mushroom-garden-wallet-3.jpg','Mushroom Garden Wallet — artwork close-up',NULL,0,3),
(77,26,'assets/img/catalog/products/sunflower-fields-handle-clutch-1.jpg','Sunflower Fields Handle Clutch — front view',NULL,1,1),
(78,26,'assets/img/catalog/products/sunflower-fields-handle-clutch-2.jpg','Sunflower Fields Handle Clutch — second view',NULL,0,2),
(79,26,'assets/img/catalog/products/sunflower-fields-handle-clutch-3.jpg','Sunflower Fields Handle Clutch — artwork close-up',NULL,0,3),
(80,27,'assets/img/catalog/products/midnight-roses-handle-clutch-1.jpg','Midnight Roses Handle Clutch — front view',NULL,1,1),
(81,27,'assets/img/catalog/products/midnight-roses-handle-clutch-2.jpg','Midnight Roses Handle Clutch — second view',NULL,0,2),
(82,27,'assets/img/catalog/products/midnight-roses-handle-clutch-3.jpg','Midnight Roses Handle Clutch — artwork close-up',NULL,0,3);

INSERT INTO `product_inventory` (`product_id`,`variant_id`,`quantity`) VALUES
(1,NULL,6),
(2,NULL,6),
(3,NULL,6),
(4,NULL,6),
(5,NULL,6),
(6,NULL,6),
(7,NULL,6),
(8,NULL,4),
(9,NULL,4),
(10,NULL,4),
(11,NULL,4),
(12,NULL,4),
(13,NULL,4),
(14,NULL,4),
(15,NULL,4),
(16,NULL,4),
(17,NULL,4),
(18,NULL,4),
(19,NULL,4),
(20,NULL,4),
(21,NULL,4),
(22,NULL,4),
(23,NULL,4),
(24,NULL,4),
(25,NULL,4),
(26,NULL,4),
(27,NULL,4);

INSERT INTO `inventory_movements` (`product_id`,`variant_id`,`change_qty`,`balance`,`reason`,`note`) VALUES
(1,NULL,6,6,'initial','Opening stock (placeholder)'),
(2,NULL,6,6,'initial','Opening stock (placeholder)'),
(3,NULL,6,6,'initial','Opening stock (placeholder)'),
(4,NULL,6,6,'initial','Opening stock (placeholder)'),
(5,NULL,6,6,'initial','Opening stock (placeholder)'),
(6,NULL,6,6,'initial','Opening stock (placeholder)'),
(7,NULL,6,6,'initial','Opening stock (placeholder)'),
(8,NULL,4,4,'initial','Opening stock (placeholder)'),
(9,NULL,4,4,'initial','Opening stock (placeholder)'),
(10,NULL,4,4,'initial','Opening stock (placeholder)'),
(11,NULL,4,4,'initial','Opening stock (placeholder)'),
(12,NULL,4,4,'initial','Opening stock (placeholder)'),
(13,NULL,4,4,'initial','Opening stock (placeholder)'),
(14,NULL,4,4,'initial','Opening stock (placeholder)'),
(15,NULL,4,4,'initial','Opening stock (placeholder)'),
(16,NULL,4,4,'initial','Opening stock (placeholder)'),
(17,NULL,4,4,'initial','Opening stock (placeholder)'),
(18,NULL,4,4,'initial','Opening stock (placeholder)'),
(19,NULL,4,4,'initial','Opening stock (placeholder)'),
(20,NULL,4,4,'initial','Opening stock (placeholder)'),
(21,NULL,4,4,'initial','Opening stock (placeholder)'),
(22,NULL,4,4,'initial','Opening stock (placeholder)'),
(23,NULL,4,4,'initial','Opening stock (placeholder)'),
(24,NULL,4,4,'initial','Opening stock (placeholder)'),
(25,NULL,4,4,'initial','Opening stock (placeholder)'),
(26,NULL,4,4,'initial','Opening stock (placeholder)'),
(27,NULL,4,4,'initial','Opening stock (placeholder)');

INSERT INTO `product_relations` (`product_id`,`related_id`,`relation_type`,`sort_order`) VALUES
(1,2,'related',0),
(1,3,'related',1),
(1,4,'related',2),
(1,5,'related',3),
(1,20,'cross_sell',0),
(1,21,'cross_sell',1),
(2,1,'related',0),
(2,3,'related',1),
(2,4,'related',2),
(2,5,'related',3),
(2,20,'cross_sell',0),
(2,21,'cross_sell',1),
(3,1,'related',0),
(3,2,'related',1),
(3,4,'related',2),
(3,5,'related',3),
(3,20,'cross_sell',0),
(3,21,'cross_sell',1),
(4,1,'related',0),
(4,2,'related',1),
(4,3,'related',2),
(4,5,'related',3),
(4,20,'cross_sell',0),
(4,21,'cross_sell',1),
(5,1,'related',0),
(5,2,'related',1),
(5,3,'related',2),
(5,4,'related',3),
(5,20,'cross_sell',0),
(5,21,'cross_sell',1),
(6,1,'related',0),
(6,2,'related',1),
(6,3,'related',2),
(6,4,'related',3),
(6,20,'cross_sell',0),
(6,21,'cross_sell',1),
(7,1,'related',0),
(7,2,'related',1),
(7,3,'related',2),
(7,4,'related',3),
(7,20,'cross_sell',0),
(7,21,'cross_sell',1),
(8,9,'related',0),
(8,10,'related',1),
(8,11,'related',2),
(8,12,'related',3),
(8,1,'cross_sell',0),
(8,2,'cross_sell',1),
(9,8,'related',0),
(9,10,'related',1),
(9,11,'related',2),
(9,12,'related',3),
(9,1,'cross_sell',0),
(9,2,'cross_sell',1),
(10,8,'related',0),
(10,9,'related',1),
(10,11,'related',2),
(10,12,'related',3),
(10,1,'cross_sell',0),
(10,2,'cross_sell',1),
(11,8,'related',0),
(11,9,'related',1),
(11,10,'related',2),
(11,12,'related',3),
(11,1,'cross_sell',0),
(11,2,'cross_sell',1),
(12,8,'related',0),
(12,9,'related',1),
(12,10,'related',2),
(12,11,'related',3),
(12,1,'cross_sell',0),
(12,2,'cross_sell',1),
(13,8,'related',0),
(13,9,'related',1),
(13,10,'related',2),
(13,11,'related',3),
(13,1,'cross_sell',0),
(13,2,'cross_sell',1),
(14,8,'related',0),
(14,9,'related',1),
(14,10,'related',2),
(14,11,'related',3),
(14,1,'cross_sell',0),
(14,2,'cross_sell',1),
(15,8,'related',0),
(15,9,'related',1),
(15,10,'related',2),
(15,11,'related',3),
(15,1,'cross_sell',0),
(15,2,'cross_sell',1),
(16,17,'related',0),
(16,18,'related',1),
(16,19,'related',2),
(16,1,'cross_sell',0),
(16,2,'cross_sell',1),
(17,16,'related',0),
(17,18,'related',1),
(17,19,'related',2),
(17,1,'cross_sell',0),
(17,2,'cross_sell',1),
(18,16,'related',0),
(18,17,'related',1),
(18,19,'related',2),
(18,1,'cross_sell',0),
(18,2,'cross_sell',1),
(19,16,'related',0),
(19,17,'related',1),
(19,18,'related',2),
(19,1,'cross_sell',0),
(19,2,'cross_sell',1),
(20,21,'related',0),
(20,22,'related',1),
(20,23,'related',2),
(20,24,'related',3),
(20,1,'cross_sell',0),
(20,2,'cross_sell',1),
(21,20,'related',0),
(21,22,'related',1),
(21,23,'related',2),
(21,24,'related',3),
(21,1,'cross_sell',0),
(21,2,'cross_sell',1),
(22,20,'related',0),
(22,21,'related',1),
(22,23,'related',2),
(22,24,'related',3),
(22,1,'cross_sell',0),
(22,2,'cross_sell',1),
(23,20,'related',0),
(23,21,'related',1),
(23,22,'related',2),
(23,24,'related',3),
(23,1,'cross_sell',0),
(23,2,'cross_sell',1),
(24,20,'related',0),
(24,21,'related',1),
(24,22,'related',2),
(24,23,'related',3),
(24,1,'cross_sell',0),
(24,2,'cross_sell',1),
(25,20,'related',0),
(25,21,'related',1),
(25,22,'related',2),
(25,23,'related',3),
(25,1,'cross_sell',0),
(25,2,'cross_sell',1),
(26,27,'related',0),
(26,1,'cross_sell',0),
(26,2,'cross_sell',1),
(27,26,'related',0),
(27,1,'cross_sell',0),
(27,2,'cross_sell',1);

INSERT INTO `collections` (`id`,`name`,`slug`,`description`,`image`,`image_alt`,`seo_title`,`meta_description`,`sort_order`,`is_active`) VALUES
(1,'The 4-in-1 Gift Edit','the-gift-edit','Our signature 4-in-1 gift sets — a long wallet, two card wallets and a key chain in a presentation box, all carrying the same painted artwork.','assets/img/catalog/misc/gift-sets-banner.jpg','Four Beglet 4-in-1 gift boxes on navy','4-in-1 Leather Wallet Gift Sets','Painted leather 4-in-1 gift sets: long wallet, two card wallets and a key chain in a gift box.',1,1);

INSERT INTO `collection_products` (`collection_id`,`product_id`,`sort_order`) VALUES
(1,1,0),
(1,2,1),
(1,3,2),
(1,4,3),
(1,5,4),
(1,6,5),
(1,7,6);

INSERT INTO `banner_slides` (`title`,`subtitle`,`description`,`image_desktop`,`image_mobile`,`image_alt`,`primary_btn_text`,`primary_btn_url`,`secondary_btn_text`,`secondary_btn_url`,`text_color`,`btn_bg_color`,`btn_text_color`,`overlay_opacity`,`sort_order`,`text_align`,`content_position`,`accent_color`,`overlay_color`,`height_desktop`,`height_mobile`,`bg_position`,`bg_size`,`is_active`) VALUES
('The 4-in-1 Gift Set','Our signature gift','A long wallet, two card wallets and a key chain — one painted design, one presentation box.','assets/img/catalog/hero/gift-sets-desktop.jpg','assets/img/catalog/hero/gift-sets-mobile.jpg','Beglet 4-in-1 gift boxes with ship, locomotive and classic car designs','Shop gift sets','/category/gift-sets','See all designs','/shop','#F7F5F0','#B99A5B','#0A1426',20,1,'left','middle','#B99A5B','#0A1426',760,680,'right center','cover',1),
('Art you can carry','Women\'s long wallets','Painted designs, snap closures and beaded charms — every wallet tells its own story.','assets/img/catalog/hero/womens-desktop.jpg','assets/img/catalog/hero/womens-mobile.jpg','Painted long wallets with clock, toucan, butterfly and stag designs','Shop long wallets','/category/womens-long-wallets','Mobile wallets','/category/mobile-wallets','#101D35','#101D35','#FFFFFF',0,2,'left','middle','#8A6A2E','#F7F5F0',760,680,'right center','cover',1),
('Bold designs for him','Men\'s wallets','Motorcycles, music and more — wallets with personality.','assets/img/catalog/hero/mens-desktop.jpg','assets/img/catalog/hero/mens-mobile.jpg','Painted men\'s wallets with motorcycle and violin designs','Shop men\'s wallets','/category/mens-wallets',NULL,NULL,'#F7F5F0','#214E9B','#FFFFFF',20,3,'left','middle','#B99A5B','#0A1426',760,680,'right center','cover',1);

-- SAMPLE testimonials: flagged is_sample = 1 and only shown while 'Show sample content' is on.
-- Replace with genuine customer feedback before launch.
INSERT INTO `testimonials` (`author_name`,`author_meta`,`quote`,`rating`,`is_sample`,`is_active`,`sort_order`,`source_note`) VALUES
('Sample Customer','Sample testimonial — replace','Replace this with genuine feedback from a real customer. Sample text shown for layout purposes only.',5,1,1,1,'Demo content');

INSERT INTO `coupons` (`code`,`description`,`discount_type`,`discount_value`,`min_order_amount`,`max_discount`,`usage_limit`,`per_customer_limit`,`is_active`) VALUES
('WELCOME10','Sample: 10% off first order (max Rs. 1,000)','percent',10,3000,1000,NULL,1,1);

SET FOREIGN_KEY_CHECKS = 1;
