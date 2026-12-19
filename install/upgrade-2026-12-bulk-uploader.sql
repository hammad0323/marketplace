-- Run once on stores installed before December 2026 (phpMyAdmin → SQL tab).
-- Adds the queue table used by Admin → Catalogue → Bulk upload.
CREATE TABLE IF NOT EXISTS media_jobs (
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
