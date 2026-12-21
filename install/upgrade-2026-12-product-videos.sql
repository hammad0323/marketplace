-- ---------------------------------------------------------------------------
-- Beglet upgrade: product videos.
-- Run ONCE in phpMyAdmin (select your database → SQL tab → paste → Go) after
-- uploading the new files. A fresh install does not need this.
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS product_videos (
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
