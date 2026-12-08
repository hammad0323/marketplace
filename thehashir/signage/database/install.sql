-- =============================================================================
--  The Hashir — digital signage tables (th_signage_*)
--  Import into THE HASHIR database (e.g. u925768674_thehashir) with phpMyAdmin → Import.
--
--  * Only CREATES new tables whose names start with th_signage_. No existing Hashir table
--    (th_venue, prayer_timings, th_display_*, screens …) is created, changed or removed.
--  * Safe to import more than once: tables are created only if missing, rows are never deleted.
--  * Contains the reference data only (roles, permissions, plans, settings, templates, widget types,
--    Masjid widgets). No demo accounts or demo screens.
--  * Moving your existing screens from the separate display database? Import this file first,
--    then migrate_from_display.sql.
-- =============================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Tables
CREATE TABLE IF NOT EXISTS th_signage_roles (
    role_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    role_key     VARCHAR(50)  NOT NULL,              -- 'super_admin', 'user'  (stable code identifier)
    role_name    VARCHAR(100) NOT NULL,
    description  VARCHAR(255) NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (role_id),
    UNIQUE KEY uq_roles_key (role_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_permissions (
    permission_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    permission_key  VARCHAR(100) NOT NULL,           -- e.g. 'screens.create', 'media.upload_video'
    permission_name VARCHAR(150) NOT NULL,
    module          VARCHAR(50)  NOT NULL DEFAULT 'general',
    description     VARCHAR(255) NULL,
    PRIMARY KEY (permission_id),
    UNIQUE KEY uq_permissions_key (permission_key),
    KEY idx_permissions_module (module)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_role_permissions (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    role_id       INT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_role_permission (role_id, permission_id),
    KEY idx_rp_permission (permission_id),
    CONSTRAINT th_signage_fk_rp_role       FOREIGN KEY (role_id)       REFERENCES th_signage_roles (role_id)             ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_rp_permission FOREIGN KEY (permission_id) REFERENCES th_signage_permissions (permission_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_plans (
    plan_id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    plan_key         VARCHAR(50)  NOT NULL,          -- 'free', 'starter', ...
    plan_name        VARCHAR(100) NOT NULL,
    description      VARCHAR(255) NULL,
    price_monthly    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    price_yearly     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    currency         CHAR(3)      NOT NULL DEFAULT 'USD',
    max_screens      INT          NOT NULL DEFAULT 1,     -- -1 = unlimited
    max_playlists    INT          NOT NULL DEFAULT 1,     -- -1 = unlimited
    max_devices      INT          NOT NULL DEFAULT 1,     -- -1 = unlimited
    max_storage_mb   INT          NOT NULL DEFAULT 100,   -- -1 = unlimited
    max_upload_mb    INT          NOT NULL DEFAULT 20,    -- largest single file
    features_json    JSON         NULL,  -- {"video_upload":bool,"premium_templates":bool,"allowed_widgets":["*"]|[keys], ...}
    sort_order       INT          NOT NULL DEFAULT 0,
    is_default       TINYINT(1)   NOT NULL DEFAULT 0,     -- plan given to newly created users
    status           ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (plan_id),
    UNIQUE KEY uq_plans_key (plan_key),
    KEY idx_plans_status (status),
    CONSTRAINT th_signage_chk_plans_limits CHECK (max_screens >= -1 AND max_playlists >= -1 AND max_devices >= -1 AND max_storage_mb >= -1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_users (
    user_id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    role_id            INT UNSIGNED    NOT NULL,
    full_name          VARCHAR(150)    NOT NULL,
    email              VARCHAR(190)    NOT NULL,
    phone              VARCHAR(30)     NULL,
    password_hash      VARCHAR(255)    NOT NULL,          -- password_hash(PASSWORD_DEFAULT)
    profile_image      VARCHAR(255)    NULL,              -- relative path under uploads/
    business_name      VARCHAR(150)    NULL,
    timezone           VARCHAR(64)     NOT NULL DEFAULT 'UTC',
    status             ENUM('active','inactive','suspended') NOT NULL DEFAULT 'active',
    must_change_password TINYINT(1)    NOT NULL DEFAULT 0, -- set when admin generates credentials
    account_expires_at DATETIME        NULL,              -- NULL = never expires
    last_login_at      DATETIME        NULL,
    created_by         BIGINT UNSIGNED NULL,              -- admin who created the account
    created_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at         DATETIME        NULL,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role_id),
    KEY idx_users_status (status, deleted_at),
    KEY idx_users_created_by (created_by),
    CONSTRAINT th_signage_fk_users_role       FOREIGN KEY (role_id)    REFERENCES th_signage_roles (role_id) ON DELETE RESTRICT,
    CONSTRAINT th_signage_fk_users_created_by FOREIGN KEY (created_by) REFERENCES th_signage_users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_user_permissions (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id       BIGINT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED    NOT NULL,
    allowed       TINYINT(1)      NOT NULL DEFAULT 1,
    created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_permission (user_id, permission_id),
    KEY idx_up_permission (permission_id),
    CONSTRAINT th_signage_fk_up_user       FOREIGN KEY (user_id)       REFERENCES th_signage_users (user_id)             ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_up_permission FOREIGN KEY (permission_id) REFERENCES th_signage_permissions (permission_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_user_settings (
    setting_id    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id       BIGINT UNSIGNED NOT NULL,
    setting_key   VARCHAR(100)    NOT NULL,              -- 'theme', 'language', 'brand_logo_media_id', ...
    setting_value TEXT            NULL,
    updated_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_id),
    UNIQUE KEY uq_user_setting (user_id, setting_key),
    CONSTRAINT th_signage_fk_us_user FOREIGN KEY (user_id) REFERENCES th_signage_users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_user_subscriptions (
    subscription_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         BIGINT UNSIGNED NOT NULL,
    plan_id         INT UNSIGNED    NOT NULL,
    start_date      DATE            NOT NULL,
    end_date        DATE            NULL,                 -- NULL = open-ended
    status          ENUM('active','expired','cancelled','pending') NOT NULL DEFAULT 'active',
    notes           VARCHAR(255)    NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (subscription_id),
    KEY idx_sub_user_status (user_id, status),
    KEY idx_sub_plan (plan_id),
    CONSTRAINT th_signage_fk_sub_user FOREIGN KEY (user_id) REFERENCES th_signage_users (user_id) ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_sub_plan FOREIGN KEY (plan_id) REFERENCES th_signage_plans (plan_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_user_limits (
    limit_id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id              BIGINT UNSIGNED NOT NULL,
    max_screens          INT  NULL,
    max_playlists        INT  NULL,
    max_devices          INT  NULL,
    max_storage_mb       INT  NULL,
    max_upload_mb        INT  NULL,
    allowed_widgets_json JSON NULL,     -- NULL = inherit plan; ["*"] = all; ["image","text",...]
    can_upload_video     TINYINT(1) NULL,  -- NULL = inherit plan feature 'video_upload'
    can_use_premium_templates TINYINT(1) NULL,
    updated_by           BIGINT UNSIGNED NULL,
    updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (limit_id),
    UNIQUE KEY uq_user_limits_user (user_id),
    KEY idx_ul_updated_by (updated_by),
    CONSTRAINT th_signage_fk_ul_user       FOREIGN KEY (user_id)    REFERENCES th_signage_users (user_id) ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_ul_updated_by FOREIGN KEY (updated_by) REFERENCES th_signage_users (user_id) ON DELETE SET NULL,
    CONSTRAINT th_signage_chk_ul_limits CHECK (
        (max_screens    IS NULL OR max_screens    >= -1) AND
        (max_playlists  IS NULL OR max_playlists  >= -1) AND
        (max_devices    IS NULL OR max_devices    >= -1) AND
        (max_storage_mb IS NULL OR max_storage_mb >= -1) AND
        (max_upload_mb  IS NULL OR max_upload_mb  >= -1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_api_tokens (
    token_id     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id      BIGINT UNSIGNED NOT NULL,
    token_hash   CHAR(64)        NOT NULL,           -- SHA-256 hex of the random bearer token
    device_label VARCHAR(150)    NULL,               -- "Pixel 8 / Android 15"
    ip_address   VARCHAR(45)     NULL,
    user_agent   VARCHAR(255)    NULL,
    last_used_at DATETIME        NULL,
    expires_at   DATETIME        NOT NULL,
    revoked_at   DATETIME        NULL,
    created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (token_id),
    UNIQUE KEY uq_api_tokens_hash (token_hash),
    KEY idx_api_tokens_user (user_id, revoked_at),
    KEY idx_api_tokens_expiry (expires_at),
    CONSTRAINT th_signage_fk_at_user FOREIGN KEY (user_id) REFERENCES th_signage_users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_password_resets (
    reset_id    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     BIGINT UNSIGNED NOT NULL,
    token_hash  CHAR(64)        NOT NULL,            -- SHA-256 of emailed token / OTP
    expires_at  DATETIME        NOT NULL,
    used_at     DATETIME        NULL,
    ip_address  VARCHAR(45)     NULL,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (reset_id),
    UNIQUE KEY uq_pr_token (token_hash),
    KEY idx_pr_user (user_id),
    CONSTRAINT th_signage_fk_pr_user FOREIGN KEY (user_id) REFERENCES th_signage_users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_rate_limits (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    bucket_key   VARCHAR(190)    NOT NULL,           -- 'login:ip:1.2.3.4', 'pair:user:12'
    window_start DATETIME        NOT NULL,
    hits         INT UNSIGNED    NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rate_bucket_window (bucket_key, window_start),
    KEY idx_rate_window (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_template_categories (
    category_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_key  VARCHAR(60)  NOT NULL,
    category_name VARCHAR(100) NOT NULL,
    description   VARCHAR(255) NULL,
    icon          VARCHAR(60)  NULL,                 -- Material icon name used by Flutter
    sort_order    INT          NOT NULL DEFAULT 0,
    status        ENUM('active','inactive') NOT NULL DEFAULT 'active',
    PRIMARY KEY (category_id),
    UNIQUE KEY uq_tc_key (category_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_screen_templates (
    template_id   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id   INT UNSIGNED    NOT NULL,
    template_key  VARCHAR(80)     NOT NULL,
    template_name VARCHAR(150)    NOT NULL,
    description   VARCHAR(255)    NULL,
    orientation   ENUM('landscape','portrait','square','custom') NOT NULL DEFAULT 'landscape',
    width         INT UNSIGNED    NOT NULL DEFAULT 1920,
    height        INT UNSIGNED    NOT NULL DEFAULT 1080,
    preview_image VARCHAR(255)    NULL,              -- NULL → client renders live preview from template_json
    template_json JSON            NOT NULL,          -- layout document (see ARCHITECTURE.md §6)
    tags          VARCHAR(255)    NULL,
    is_premium    TINYINT(1)      NOT NULL DEFAULT 0,
    usage_count   INT UNSIGNED    NOT NULL DEFAULT 0,
    created_by    BIGINT UNSIGNED NULL,              -- NULL = system; user id = "saved as template"
    is_public     TINYINT(1)      NOT NULL DEFAULT 1,  -- 0 = private user template
    sort_order    INT             NOT NULL DEFAULT 0,
    status        ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at    DATETIME        NULL,
    PRIMARY KEY (template_id),
    UNIQUE KEY uq_template_key (template_key),
    KEY idx_tpl_category (category_id, status),
    KEY idx_tpl_orientation (orientation),
    KEY idx_tpl_created_by (created_by),
    CONSTRAINT th_signage_fk_tpl_category   FOREIGN KEY (category_id) REFERENCES th_signage_template_categories (category_id) ON DELETE RESTRICT,
    CONSTRAINT th_signage_fk_tpl_created_by FOREIGN KEY (created_by)  REFERENCES th_signage_users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_template_favorites (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     BIGINT UNSIGNED NOT NULL,
    template_id BIGINT UNSIGNED NOT NULL,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tf_user_template (user_id, template_id),
    KEY idx_tf_template (template_id),
    CONSTRAINT th_signage_fk_tf_user     FOREIGN KEY (user_id)     REFERENCES th_signage_users (user_id)                ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_tf_template FOREIGN KEY (template_id) REFERENCES th_signage_screen_templates (template_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_user_template_access (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     BIGINT UNSIGNED NOT NULL,
    category_id INT UNSIGNED    NULL,
    template_id BIGINT UNSIGNED NULL,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_uta_user (user_id),
    KEY idx_uta_category (category_id),
    KEY idx_uta_template (template_id),
    CONSTRAINT th_signage_fk_uta_user     FOREIGN KEY (user_id)     REFERENCES th_signage_users (user_id)                ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_uta_category FOREIGN KEY (category_id) REFERENCES th_signage_template_categories (category_id) ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_uta_template FOREIGN KEY (template_id) REFERENCES th_signage_screen_templates (template_id)   ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_widget_types (
    widget_type_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    widget_key          VARCHAR(60)  NOT NULL,        -- stable identifier stored in th_signage_screen_widgets.widget_type
    widget_name         VARCHAR(100) NOT NULL,
    description         VARCHAR(255) NULL,
    category            ENUM('media','text','time','data','business','embed','layout','system') NOT NULL DEFAULT 'media',
    icon                VARCHAR(60)  NULL,
    default_config_json JSON         NOT NULL,
    default_width       DECIMAL(7,6) NOT NULL DEFAULT 0.400000,
    default_height      DECIMAL(7,6) NOT NULL DEFAULT 0.300000,
    requires_network    TINYINT(1)   NOT NULL DEFAULT 0,
    is_premium          TINYINT(1)   NOT NULL DEFAULT 0,
    availability        ENUM('stable','beta','planned') NOT NULL DEFAULT 'stable', -- 'planned' hidden from editor
    sort_order          INT          NOT NULL DEFAULT 0,
    status              ENUM('active','inactive') NOT NULL DEFAULT 'active',
    PRIMARY KEY (widget_type_id),
    UNIQUE KEY uq_widget_key (widget_key),
    KEY idx_wt_status (status, availability)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_user_recent_widgets (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     BIGINT UNSIGNED NOT NULL,
    widget_key  VARCHAR(60)     NOT NULL,
    use_count   INT UNSIGNED    NOT NULL DEFAULT 1,
    last_used_at DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_urw (user_id, widget_key),
    KEY idx_urw_widget (widget_key),
    CONSTRAINT th_signage_fk_urw_user   FOREIGN KEY (user_id)    REFERENCES th_signage_users (user_id)         ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_urw_widget FOREIGN KEY (widget_key) REFERENCES th_signage_widget_types (widget_key) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_media_folders (
    folder_id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id          BIGINT UNSIGNED NOT NULL,
    folder_name      VARCHAR(150)    NOT NULL,
    parent_folder_id BIGINT UNSIGNED NULL,
    created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (folder_id),
    UNIQUE KEY uq_mf_name (user_id, parent_folder_id, folder_name),
    KEY idx_mf_parent (parent_folder_id),
    CONSTRAINT th_signage_fk_mf_user   FOREIGN KEY (user_id)          REFERENCES th_signage_users (user_id)           ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_mf_parent FOREIGN KEY (parent_folder_id) REFERENCES th_signage_media_folders (folder_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_media_library (
    media_id       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id        BIGINT UNSIGNED NULL,              -- NULL only for global (admin) assets
    folder_id      BIGINT UNSIGNED NULL,
    file_name      VARCHAR(190)    NOT NULL,          -- random unique stored name, e.g. 9f2c...e1.jpg
    original_name  VARCHAR(255)    NOT NULL,          -- user-visible name (renamable)
    file_path      VARCHAR(255)    NOT NULL,          -- relative to storage root: images/2026/11/9f2c...e1.jpg
    thumbnail_path VARCHAR(255)    NULL,
    file_type      ENUM('image','video','document','logo','audio') NOT NULL,
    mime_type      VARCHAR(100)    NOT NULL,
    file_size      BIGINT UNSIGNED NOT NULL DEFAULT 0, -- bytes
    width          INT UNSIGNED    NULL,
    height         INT UNSIGNED    NULL,
    duration_ms    INT UNSIGNED    NULL,              -- videos / audio
    checksum_sha256 CHAR(64)       NULL,              -- player verifies downloads against this
    tv_path        VARCHAR(255)    NULL,              -- TV-safe MP4 made from an uploaded video (video_optimize.php)
    tv_file_size   BIGINT UNSIGNED NULL,
    tv_checksum    CHAR(64)        NULL,
    optimize_status ENUM('none','pending','processing','done','failed') NOT NULL DEFAULT 'none',
    optimize_note  VARCHAR(255)    NULL,
    optimized_at   DATETIME        NULL,
    storage_driver VARCHAR(20)     NOT NULL DEFAULT 'local',  -- 'local' | 's3' (future)
    is_global      TINYINT(1)      NOT NULL DEFAULT 0, -- 1 = visible to every user (pre-built backgrounds)
    created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at     DATETIME        NULL,
    PRIMARY KEY (media_id),
    UNIQUE KEY uq_media_file_path (file_path),
    KEY idx_media_user (user_id, deleted_at, file_type),
    KEY idx_media_folder (folder_id),
    KEY idx_media_global (is_global),
    CONSTRAINT th_signage_fk_media_user   FOREIGN KEY (user_id)   REFERENCES th_signage_users (user_id)           ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_media_folder FOREIGN KEY (folder_id) REFERENCES th_signage_media_folders (folder_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_screen_folders (
    folder_id   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     BIGINT UNSIGNED NOT NULL,
    folder_name VARCHAR(150)    NOT NULL,
    color       VARCHAR(9)      NULL,
    sort_order  INT             NOT NULL DEFAULT 0,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (folder_id),
    UNIQUE KEY uq_sf_name (user_id, folder_name),
    CONSTRAINT th_signage_fk_sf_user FOREIGN KEY (user_id) REFERENCES th_signage_users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_screens (
    screen_id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    screen_uid             CHAR(36)        NOT NULL,   -- public UUID (safe to expose / share)
    user_id                BIGINT UNSIGNED NOT NULL,
    template_id            BIGINT UNSIGNED NULL,
    folder_id              BIGINT UNSIGNED NULL,
    screen_name            VARCHAR(150)    NOT NULL,
    description            VARCHAR(255)    NULL,
    orientation            ENUM('landscape','portrait','square','custom') NOT NULL DEFAULT 'landscape',
    width                  INT UNSIGNED    NOT NULL DEFAULT 1920,  -- design resolution (aspect ratio source)
    height                 INT UNSIGNED    NOT NULL DEFAULT 1080,
    background_type        ENUM('color','gradient','image','video','preset') NOT NULL DEFAULT 'color',
    background_value       VARCHAR(255)    NULL,       -- '#17191C' | preset key | media_id as string
    background_media_id    BIGINT UNSIGNED NULL,       -- set when type = image|video (keeps FK integrity)
    background_config_json JSON            NULL,       -- {gradient:{...}, fit, position, opacity, blur, overlay_color, overlay_opacity}
    default_duration       INT UNSIGNED    NOT NULL DEFAULT 10,   -- seconds when used in a playlist
    thumbnail_path         VARCHAR(255)    NULL,
    status                 ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
    layout_version         INT UNSIGNED    NOT NULL DEFAULT 1,    -- bumps on every save (optimistic locking / autosave)
    published_version      INT UNSIGNED    NULL,       -- latest th_signage_screen_publications.version
    has_unpublished_changes TINYINT(1)     NOT NULL DEFAULT 1,
    is_favorite            TINYINT(1)      NOT NULL DEFAULT 0,
    expires_at             DATETIME        NULL,       -- content expiry: player skips after this time
    created_at             DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at             DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    published_at           DATETIME        NULL,
    deleted_at             DATETIME        NULL,
    PRIMARY KEY (screen_id),
    UNIQUE KEY uq_screens_uid (screen_uid),
    UNIQUE KEY uq_screens_id_user (screen_id, user_id),   -- target of composite FKs (ownership integrity)
    KEY idx_screens_user (user_id, deleted_at, status),
    KEY idx_screens_template (template_id),
    KEY idx_screens_folder (folder_id),
    KEY idx_screens_bg_media (background_media_id),
    KEY idx_screens_updated (user_id, updated_at),
    CONSTRAINT th_signage_fk_screens_user     FOREIGN KEY (user_id)             REFERENCES th_signage_users (user_id)                ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_screens_template FOREIGN KEY (template_id)         REFERENCES th_signage_screen_templates (template_id) ON DELETE SET NULL,
    CONSTRAINT th_signage_fk_screens_folder   FOREIGN KEY (folder_id)           REFERENCES th_signage_screen_folders (folder_id)     ON DELETE SET NULL,
    CONSTRAINT th_signage_fk_screens_bg_media FOREIGN KEY (background_media_id) REFERENCES th_signage_media_library (media_id)       ON DELETE SET NULL,
    CONSTRAINT th_signage_chk_screens_dims CHECK (width BETWEEN 16 AND 16384 AND height BETWEEN 16 AND 16384)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_screen_widgets (
    widget_id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    widget_uid         CHAR(36)        NOT NULL,   -- client-generated id (stable across undo/redo + autosave)
    screen_id          BIGINT UNSIGNED NOT NULL,
    widget_type        VARCHAR(60)     NOT NULL,   -- FK → th_signage_widget_types.widget_key
    widget_name        VARCHAR(150)    NULL,
    position_x         DECIMAL(8,6)    NOT NULL DEFAULT 0,  -- normalised 0..1 (left edge / canvas width)
    position_y         DECIMAL(8,6)    NOT NULL DEFAULT 0,  -- normalised 0..1 (top edge / canvas height)
    width              DECIMAL(8,6)    NOT NULL DEFAULT 0.4,
    height             DECIMAL(8,6)    NOT NULL DEFAULT 0.3,
    rotation           DECIMAL(6,2)    NOT NULL DEFAULT 0,  -- degrees
    z_index            INT             NOT NULL DEFAULT 0,
    configuration_json JSON            NOT NULL,
    is_locked          TINYINT(1)      NOT NULL DEFAULT 0,
    is_visible         TINYINT(1)      NOT NULL DEFAULT 1,
    status             ENUM('active','disabled') NOT NULL DEFAULT 'active',
    created_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (widget_id),
    UNIQUE KEY uq_sw_uid (screen_id, widget_uid),
    KEY idx_sw_screen_z (screen_id, z_index),
    KEY idx_sw_type (widget_type),
    CONSTRAINT th_signage_fk_sw_screen FOREIGN KEY (screen_id)   REFERENCES th_signage_screens (screen_id)       ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_sw_type   FOREIGN KEY (widget_type) REFERENCES th_signage_widget_types (widget_key) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT th_signage_chk_sw_geometry CHECK (
        position_x BETWEEN -1 AND 2 AND position_y BETWEEN -1 AND 2 AND
        width > 0 AND width <= 2 AND height > 0 AND height <= 2)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_widget_assets (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    widget_id   BIGINT UNSIGNED NOT NULL,
    media_id    BIGINT UNSIGNED NOT NULL,
    asset_order INT             NOT NULL DEFAULT 0,
    duration    INT UNSIGNED    NULL,              -- seconds (carousel slide); NULL = widget default
    settings_json JSON          NULL,              -- per-asset overrides: {fit, caption, transition}
    PRIMARY KEY (id),
    UNIQUE KEY uq_wa_order (widget_id, asset_order),
    KEY idx_wa_media (media_id),
    CONSTRAINT th_signage_fk_wa_widget FOREIGN KEY (widget_id) REFERENCES th_signage_screen_widgets (widget_id) ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_wa_media  FOREIGN KEY (media_id)  REFERENCES th_signage_media_library (media_id)  ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_screen_publications (
    publication_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    screen_id      BIGINT UNSIGNED NOT NULL,
    version        INT UNSIGNED    NOT NULL,
    published_json JSON            NOT NULL,     -- full layout document + media manifest
    content_hash   CHAR(64)        NOT NULL,     -- SHA-256 of published_json
    published_by   BIGINT UNSIGNED NULL,
    published_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status         ENUM('current','superseded','revoked') NOT NULL DEFAULT 'current',
    PRIMARY KEY (publication_id),
    UNIQUE KEY uq_sp_version (screen_id, version),
    KEY idx_sp_status (screen_id, status),
    KEY idx_sp_published_by (published_by),
    CONSTRAINT th_signage_fk_sp_screen FOREIGN KEY (screen_id)    REFERENCES th_signage_screens (screen_id) ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_sp_user   FOREIGN KEY (published_by) REFERENCES th_signage_users (user_id)     ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_playlists (
    playlist_id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    playlist_uid        CHAR(36)        NOT NULL,
    user_id             BIGINT UNSIGNED NOT NULL,
    playlist_name       VARCHAR(150)    NOT NULL,
    description         VARCHAR(255)    NULL,
    loop_enabled        TINYINT(1)      NOT NULL DEFAULT 1,
    autoplay            TINYINT(1)      NOT NULL DEFAULT 1,
    shuffle             TINYINT(1)      NOT NULL DEFAULT 0,
    transition_type     ENUM('none','fade','slide_left','slide_right','slide_up','slide_down','zoom','flip') NOT NULL DEFAULT 'fade',
    transition_duration INT UNSIGNED    NOT NULL DEFAULT 800,   -- milliseconds
    default_duration    INT UNSIGNED    NOT NULL DEFAULT 10,    -- seconds per item if item.duration NULL
    priority            INT             NOT NULL DEFAULT 0,     -- tie-breaker when no schedule priority applies
    status              ENUM('draft','published','paused','archived') NOT NULL DEFAULT 'draft',
    published_version   INT UNSIGNED    NULL,
    has_unpublished_changes TINYINT(1)  NOT NULL DEFAULT 1,
    created_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    published_at        DATETIME        NULL,
    deleted_at          DATETIME        NULL,
    PRIMARY KEY (playlist_id),
    UNIQUE KEY uq_playlists_uid (playlist_uid),
    UNIQUE KEY uq_playlists_id_user (playlist_id, user_id),
    KEY idx_playlists_user (user_id, deleted_at, status),
    CONSTRAINT th_signage_fk_playlists_user FOREIGN KEY (user_id) REFERENCES th_signage_users (user_id) ON DELETE CASCADE,
    CONSTRAINT th_signage_chk_playlists_transition CHECK (transition_duration <= 10000)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_playlist_items (
    item_id     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    playlist_id BIGINT UNSIGNED NOT NULL,
    screen_id   BIGINT UNSIGNED NOT NULL,
    user_id     BIGINT UNSIGNED NOT NULL,
    sort_order  INT             NOT NULL DEFAULT 0,
    duration    INT UNSIGNED    NULL,              -- seconds; NULL = screen.default_duration
    transition_type ENUM('inherit','none','fade','slide_left','slide_right','slide_up','slide_down','zoom','flip') NOT NULL DEFAULT 'inherit',
    is_enabled  TINYINT(1)      NOT NULL DEFAULT 1,
    valid_from  DATETIME        NULL,              -- per-item content window (priority content / expiry)
    valid_until DATETIME        NULL,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (item_id),
    KEY idx_pi_playlist_order (playlist_id, sort_order),
    KEY idx_pi_screen (screen_id),
    KEY idx_pi_playlist_user (playlist_id, user_id),
    KEY idx_pi_screen_user (screen_id, user_id),
    CONSTRAINT th_signage_fk_pi_playlist FOREIGN KEY (playlist_id, user_id) REFERENCES th_signage_playlists (playlist_id, user_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT th_signage_fk_pi_screen   FOREIGN KEY (screen_id, user_id)   REFERENCES th_signage_screens (screen_id, user_id)     ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT th_signage_chk_pi_duration CHECK (duration IS NULL OR duration BETWEEN 1 AND 86400)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_playlist_schedules (
    schedule_id       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    playlist_id       BIGINT UNSIGNED NOT NULL,
    schedule_name     VARCHAR(150)    NULL,          -- "Morning promotion"
    schedule_type     ENUM('recurring','one_time','special_event') NOT NULL DEFAULT 'recurring',
    start_date        DATE            NULL,          -- NULL = no lower bound
    end_date          DATE            NULL,          -- NULL = no upper bound
    start_time        TIME            NULL,          -- NULL = 00:00:00
    end_time          TIME            NULL,          -- NULL = 23:59:59; end < start ⇒ crosses midnight
    days_of_week_json JSON            NULL,          -- [1..7] ISO (1=Mon); NULL = every day
    timezone          VARCHAR(64)     NULL,          -- NULL = device timezone
    priority          INT             NOT NULL DEFAULT 10,  -- higher wins; special_event adds +1000 at runtime
    status            ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (schedule_id),
    KEY idx_ps_playlist (playlist_id, status),
    KEY idx_ps_dates (start_date, end_date),
    CONSTRAINT th_signage_fk_ps_playlist FOREIGN KEY (playlist_id) REFERENCES th_signage_playlists (playlist_id) ON DELETE CASCADE,
    CONSTRAINT th_signage_chk_ps_dates CHECK (start_date IS NULL OR end_date IS NULL OR end_date >= start_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_playlist_publications (
    publication_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    playlist_id    BIGINT UNSIGNED NOT NULL,
    version        INT UNSIGNED    NOT NULL,
    published_json JSON            NOT NULL,   -- playlist + items + embedded screen publications + media manifest
    content_hash   CHAR(64)        NOT NULL,
    published_by   BIGINT UNSIGNED NULL,
    published_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status         ENUM('current','superseded','revoked') NOT NULL DEFAULT 'current',
    PRIMARY KEY (publication_id),
    UNIQUE KEY uq_pp_version (playlist_id, version),
    KEY idx_pp_status (playlist_id, status),
    KEY idx_pp_published_by (published_by),
    CONSTRAINT th_signage_fk_pp_playlist FOREIGN KEY (playlist_id)  REFERENCES th_signage_playlists (playlist_id) ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_pp_user     FOREIGN KEY (published_by) REFERENCES th_signage_users (user_id)         ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_locations (
    location_id   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id       BIGINT UNSIGNED NOT NULL,
    location_name VARCHAR(150)    NOT NULL,
    address       VARCHAR(255)    NULL,
    city          VARCHAR(100)    NULL,
    country       VARCHAR(100)    NULL,
    latitude      DECIMAL(10,7)   NULL,
    longitude     DECIMAL(10,7)   NULL,
    timezone      VARCHAR(64)     NULL,
    created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (location_id),
    UNIQUE KEY uq_loc_name (user_id, location_name),
    CONSTRAINT th_signage_fk_loc_user FOREIGN KEY (user_id) REFERENCES th_signage_users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_devices (
    device_id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_uid          CHAR(36)        NOT NULL,   -- generated by player on first launch, persisted locally
    user_id             BIGINT UNSIGNED NULL,       -- NULL until paired
    location_id         BIGINT UNSIGNED NULL,
    device_name         VARCHAR(150)    NOT NULL DEFAULT 'New display',
    device_code         VARCHAR(20)     NOT NULL,   -- short human-readable id shown on TV (e.g. "DSP-7K4Q")
    device_token_hash   CHAR(64)        NULL,       -- SHA-256 of the player's bearer token
    device_type         ENUM('android_tv','android_box','tablet','phone','other') NOT NULL DEFAULT 'android_tv',
    platform            VARCHAR(50)     NULL,       -- 'android'
    os_version          VARCHAR(50)     NULL,
    manufacturer        VARCHAR(100)    NULL,
    model               VARCHAR(100)    NULL,
    resolution          VARCHAR(20)     NULL,       -- '1920x1080'
    orientation         ENUM('landscape','portrait','auto') NOT NULL DEFAULT 'auto',
    app_version         VARCHAR(30)     NULL,
    timezone            VARCHAR(64)     NULL,
    ip_address          VARCHAR(45)     NULL,
    storage_total_mb    INT UNSIGNED    NULL,
    storage_free_mb     INT UNSIGNED    NULL,
    capabilities_json   JSON            NULL,       -- {"commands":["restart","pause","resume","sync","screenshot"],"video":true}
    current_playlist_id BIGINT UNSIGNED NULL,
    current_screen_id   BIGINT UNSIGNED NULL,
    current_content_version VARCHAR(60) NULL,       -- "pl:12@v4"
    playback_state      ENUM('playing','paused','idle','error','downloading') NOT NULL DEFAULT 'idle',
    last_heartbeat      DATETIME        NULL,
    last_sync_at        DATETIME        NULL,
    paired_at           DATETIME        NULL,
    status              ENUM('unpaired','active','disabled') NOT NULL DEFAULT 'unpaired',
    created_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at          DATETIME        NULL,
    PRIMARY KEY (device_id),
    UNIQUE KEY uq_devices_uid (device_uid),
    UNIQUE KEY uq_devices_code (device_code),
    UNIQUE KEY uq_devices_token (device_token_hash),
    UNIQUE KEY uq_devices_id_user (device_id, user_id),
    KEY idx_devices_user (user_id, deleted_at, status),
    KEY idx_devices_heartbeat (last_heartbeat),
    KEY idx_devices_location (location_id),
    KEY idx_devices_cur_playlist (current_playlist_id),
    KEY idx_devices_cur_screen (current_screen_id),
    CONSTRAINT th_signage_fk_devices_user     FOREIGN KEY (user_id)             REFERENCES th_signage_users (user_id)         ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_devices_location FOREIGN KEY (location_id)         REFERENCES th_signage_locations (location_id) ON DELETE SET NULL,
    CONSTRAINT th_signage_fk_devices_playlist FOREIGN KEY (current_playlist_id) REFERENCES th_signage_playlists (playlist_id) ON DELETE SET NULL,
    CONSTRAINT th_signage_fk_devices_screen   FOREIGN KEY (current_screen_id)   REFERENCES th_signage_screens (screen_id)     ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_device_playlists (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id   BIGINT UNSIGNED NOT NULL,
    playlist_id BIGINT UNSIGNED NOT NULL,
    user_id     BIGINT UNSIGNED NOT NULL,
    is_default  TINYINT(1)      NOT NULL DEFAULT 0,
    assigned_by BIGINT UNSIGNED NULL,
    assigned_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dp_device_playlist (device_id, playlist_id),
    KEY idx_dp_playlist (playlist_id),
    KEY idx_dp_device_user (device_id, user_id),
    KEY idx_dp_playlist_user (playlist_id, user_id),
    KEY idx_dp_assigned_by (assigned_by),
    CONSTRAINT th_signage_fk_dp_device   FOREIGN KEY (device_id, user_id)   REFERENCES th_signage_devices (device_id, user_id)     ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_dp_playlist FOREIGN KEY (playlist_id, user_id) REFERENCES th_signage_playlists (playlist_id, user_id) ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_dp_assigned FOREIGN KEY (assigned_by)          REFERENCES th_signage_users (user_id)                  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_device_logs (
    log_id     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id  BIGINT UNSIGNED NOT NULL,
    log_type   ENUM('info','warning','error','playback_error','sync','command','heartbeat','crash') NOT NULL DEFAULT 'info',
    message    VARCHAR(1000)   NOT NULL,
    context_json JSON          NULL,             -- {"screen_id":5,"widget_uid":"...","media_id":9}
    logged_at  DATETIME        NULL,             -- device-side timestamp (offline-queued logs)
    created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (log_id),
    KEY idx_dl_device_time (device_id, created_at),
    KEY idx_dl_type (log_type),
    CONSTRAINT th_signage_fk_dl_device FOREIGN KEY (device_id) REFERENCES th_signage_devices (device_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_device_pairing_codes (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pairing_code_hash CHAR(64)        NOT NULL,   -- SHA-256(pepper + normalised 6-char code)
    device_id         BIGINT UNSIGNED NOT NULL,
    attempts          INT UNSIGNED    NOT NULL DEFAULT 0,
    expires_at        DATETIME        NOT NULL,   -- typically now + 15 min
    used_at           DATETIME        NULL,
    used_by           BIGINT UNSIGNED NULL,
    created_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dpc_hash (pairing_code_hash),
    KEY idx_dpc_device (device_id),
    KEY idx_dpc_expires (expires_at),
    KEY idx_dpc_used_by (used_by),
    CONSTRAINT th_signage_fk_dpc_device FOREIGN KEY (device_id) REFERENCES th_signage_devices (device_id) ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_dpc_user   FOREIGN KEY (used_by)   REFERENCES th_signage_users (user_id)     ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_device_commands (
    command_id   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id    BIGINT UNSIGNED NOT NULL,
    command      ENUM('restart','pause','resume','sync','clear_cache','screenshot','identify') NOT NULL,
    payload_json JSON            NULL,
    status       ENUM('pending','delivered','completed','failed','expired') NOT NULL DEFAULT 'pending',
    result_message VARCHAR(500)  NULL,
    issued_by    BIGINT UNSIGNED NULL,
    created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    delivered_at DATETIME        NULL,
    completed_at DATETIME        NULL,
    expires_at   DATETIME        NOT NULL,
    PRIMARY KEY (command_id),
    KEY idx_dc_device_status (device_id, status),
    KEY idx_dc_issued_by (issued_by),
    CONSTRAINT th_signage_fk_dc_device FOREIGN KEY (device_id) REFERENCES th_signage_devices (device_id) ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_dc_user   FOREIGN KEY (issued_by) REFERENCES th_signage_users (user_id)     ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_playback_logs (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id     BIGINT UNSIGNED NOT NULL,
    playlist_id   BIGINT UNSIGNED NULL,
    screen_id     BIGINT UNSIGNED NULL,
    playlist_version INT UNSIGNED NULL,
    screen_version   INT UNSIGNED NULL,
    started_at    DATETIME        NOT NULL,
    duration_ms   INT UNSIGNED    NOT NULL DEFAULT 0,
    completed     TINYINT(1)      NOT NULL DEFAULT 1,
    created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pb_device_time (device_id, started_at),
    KEY idx_pb_playlist (playlist_id, started_at),
    KEY idx_pb_screen (screen_id, started_at),
    CONSTRAINT th_signage_fk_pb_device   FOREIGN KEY (device_id)   REFERENCES th_signage_devices (device_id)     ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_pb_playlist FOREIGN KEY (playlist_id) REFERENCES th_signage_playlists (playlist_id) ON DELETE SET NULL,
    CONSTRAINT th_signage_fk_pb_screen   FOREIGN KEY (screen_id)   REFERENCES th_signage_screens (screen_id)     ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_emergency_messages (
    message_id     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id        BIGINT UNSIGNED NOT NULL,
    title          VARCHAR(150)    NOT NULL,
    body           TEXT            NULL,
    style_json     JSON            NULL,           -- {"background":"#B00020","color":"#FFFFFF","flash":true}
    target_all_devices TINYINT(1)  NOT NULL DEFAULT 1,
    target_device_ids_json JSON    NULL,           -- [3,4] when target_all_devices = 0
    starts_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ends_at        DATETIME        NULL,           -- NULL = until cancelled
    status         ENUM('active','cancelled','expired') NOT NULL DEFAULT 'active',
    created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (message_id),
    KEY idx_em_user_status (user_id, status),
    CONSTRAINT th_signage_fk_em_user FOREIGN KEY (user_id) REFERENCES th_signage_users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_display_codes (
    code_id      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code         VARCHAR(20)     NOT NULL,
    user_id      BIGINT UNSIGNED NOT NULL,
    screen_id    BIGINT UNSIGNED NULL,
    playlist_id  BIGINT UNSIGNED NULL,
    view_count   INT UNSIGNED    NOT NULL DEFAULT 0,
    last_used_at DATETIME        NULL,
    created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (code_id),
    UNIQUE KEY uq_dc_code (code),
    UNIQUE KEY uq_dc_screen (screen_id),
    UNIQUE KEY uq_dc_playlist (playlist_id),
    KEY idx_dc_user (user_id),
    CONSTRAINT th_signage_fk_dcode_user  FOREIGN KEY (user_id)     REFERENCES th_signage_users (user_id)         ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_dcode_screen   FOREIGN KEY (screen_id)   REFERENCES th_signage_screens (screen_id)     ON DELETE CASCADE,
    CONSTRAINT th_signage_fk_dcode_playlist FOREIGN KEY (playlist_id) REFERENCES th_signage_playlists (playlist_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_notifications (
    notification_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         BIGINT UNSIGNED NOT NULL,
    title           VARCHAR(150)    NOT NULL,
    message         VARCHAR(1000)   NOT NULL,
    type            ENUM('info','success','warning','error','device_offline','limit_reached','system') NOT NULL DEFAULT 'info',
    link            VARCHAR(255)    NULL,           -- in-app route, e.g. '/devices/3'
    is_read         TINYINT(1)      NOT NULL DEFAULT 0,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (notification_id),
    KEY idx_notif_user (user_id, is_read, created_at),
    CONSTRAINT th_signage_fk_notif_user FOREIGN KEY (user_id) REFERENCES th_signage_users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_activity_logs (
    activity_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     BIGINT UNSIGNED NULL,               -- NULL = system / device
    action      VARCHAR(80)     NOT NULL,           -- 'screen.create', 'auth.login', 'admin.user.suspend'
    entity_type VARCHAR(40)     NULL,               -- 'screen', 'playlist', 'device', 'user'
    entity_id   BIGINT UNSIGNED NULL,
    description VARCHAR(500)    NULL,
    meta_json   JSON            NULL,
    ip_address  VARCHAR(45)     NULL,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (activity_id),
    KEY idx_al_user_time (user_id, created_at),
    KEY idx_al_entity (entity_type, entity_id),
    KEY idx_al_action (action),
    CONSTRAINT th_signage_fk_al_user FOREIGN KEY (user_id) REFERENCES th_signage_users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS th_signage_app_settings (
    setting_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    setting_key   VARCHAR(100) NOT NULL,
    setting_value TEXT         NULL,
    value_type    ENUM('string','int','bool','json') NOT NULL DEFAULT 'string',
    is_public     TINYINT(1)   NOT NULL DEFAULT 0,  -- 1 = returned to unauthenticated clients (app name, branding)
    description   VARCHAR(255) NULL,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_id),
    UNIQUE KEY uq_app_settings_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Views
CREATE OR REPLACE VIEW th_signage_v_user_effective_limits AS
SELECT
    u.user_id,
    p.plan_id,
    p.plan_name,
    COALESCE(ul.max_screens,    p.max_screens)    AS max_screens,
    COALESCE(ul.max_playlists,  p.max_playlists)  AS max_playlists,
    COALESCE(ul.max_devices,    p.max_devices)    AS max_devices,
    COALESCE(ul.max_storage_mb, p.max_storage_mb) AS max_storage_mb,
    COALESCE(ul.max_upload_mb,  p.max_upload_mb)  AS max_upload_mb,
    COALESCE(ul.allowed_widgets_json, JSON_EXTRACT(p.features_json, '$.allowed_widgets')) AS allowed_widgets_json,
    COALESCE(ul.can_upload_video,
             CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(p.features_json, '$.video_upload')) = 'true' THEN 1 ELSE 0 END) AS can_upload_video,
    COALESCE(ul.can_use_premium_templates,
             CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(p.features_json, '$.premium_templates')) = 'true' THEN 1 ELSE 0 END) AS can_use_premium_templates
FROM th_signage_users u
LEFT JOIN th_signage_user_subscriptions s
       ON s.subscription_id = (
            SELECT s2.subscription_id FROM th_signage_user_subscriptions s2
             WHERE s2.user_id = u.user_id AND s2.status = 'active'
               AND s2.start_date <= CURRENT_DATE
               AND (s2.end_date IS NULL OR s2.end_date >= CURRENT_DATE)
             ORDER BY s2.start_date DESC, s2.subscription_id DESC LIMIT 1)
LEFT JOIN th_signage_plans p
       ON p.plan_id = COALESCE(s.plan_id, (SELECT plan_id FROM th_signage_plans WHERE is_default = 1 ORDER BY plan_id LIMIT 1))
LEFT JOIN th_signage_user_limits ul ON ul.user_id = u.user_id
WHERE u.deleted_at IS NULL;

CREATE OR REPLACE VIEW th_signage_v_user_usage AS
SELECT
    u.user_id,
    (SELECT COUNT(*) FROM th_signage_screens   sc WHERE sc.user_id = u.user_id AND sc.deleted_at IS NULL) AS screens_used,
    (SELECT COUNT(*) FROM th_signage_playlists pl WHERE pl.user_id = u.user_id AND pl.deleted_at IS NULL) AS playlists_used,
    (SELECT COUNT(*) FROM th_signage_devices   d  WHERE d.user_id  = u.user_id AND d.deleted_at  IS NULL) AS devices_used,
    (SELECT COALESCE(SUM(m.file_size),0) FROM th_signage_media_library m WHERE m.user_id = u.user_id AND m.deleted_at IS NULL) AS storage_used_bytes
FROM th_signage_users u
WHERE u.deleted_at IS NULL;

-- 3. Reference data (existing rows are kept)
INSERT IGNORE INTO th_signage_roles (role_id, role_key, role_name, description) VALUES
(1, 'super_admin', 'Super Admin', 'Full platform control'),
(2, 'user', 'User', 'Business user managing own screens');

INSERT IGNORE INTO th_signage_permissions (permission_id, permission_key, permission_name, module, description) VALUES
(1, 'admin.access', 'Access admin panel', 'admin', NULL),
(2, 'admin.users.manage', 'Manage users', 'admin', NULL),
(3, 'admin.plans.manage', 'Manage plans', 'admin', NULL),
(4, 'admin.templates.manage', 'Manage templates', 'admin', NULL),
(5, 'admin.widgets.manage', 'Manage widget types', 'admin', NULL),
(6, 'admin.media.manage', 'Manage all media', 'admin', NULL),
(7, 'admin.devices.view', 'View all devices', 'admin', NULL),
(8, 'admin.activity.view', 'View system activity', 'admin', NULL),
(9, 'admin.settings.manage', 'Manage application settings', 'admin', NULL),
(10, 'screens.view', 'View screens', 'screens', NULL),
(11, 'screens.create', 'Create screens', 'screens', NULL),
(12, 'screens.edit', 'Edit screens', 'screens', NULL),
(13, 'screens.delete', 'Delete screens', 'screens', NULL),
(14, 'screens.publish', 'Publish screens', 'screens', NULL),
(15, 'screens.duplicate', 'Duplicate screens', 'screens', NULL),
(16, 'templates.use', 'Use templates', 'templates', NULL),
(17, 'templates.premium', 'Use premium templates', 'templates', NULL),
(18, 'templates.save_own', 'Save screen as template', 'templates', NULL),
(19, 'media.view', 'View media', 'media', NULL),
(20, 'media.upload', 'Upload images & documents', 'media', NULL),
(21, 'media.upload_video', 'Upload videos', 'media', NULL),
(22, 'media.delete', 'Delete media', 'media', NULL),
(23, 'playlists.view', 'View playlists', 'playlists', NULL),
(24, 'playlists.manage', 'Create & edit playlists', 'playlists', NULL),
(25, 'playlists.publish', 'Publish playlists', 'playlists', NULL),
(26, 'schedules.manage', 'Manage schedules', 'schedules', NULL),
(27, 'devices.view', 'View devices', 'devices', NULL),
(28, 'devices.pair', 'Pair devices', 'devices', NULL),
(29, 'devices.manage', 'Rename / assign / unpair devices', 'devices', NULL),
(30, 'devices.commands', 'Send remote commands', 'devices', NULL),
(31, 'emergency.broadcast', 'Broadcast emergency messages', 'devices', NULL),
(32, 'analytics.view', 'View playback analytics', 'analytics', NULL);

INSERT IGNORE INTO th_signage_role_permissions (role_id, permission_id) VALUES
(1, 1),
(1, 2),
(1, 3),
(1, 4),
(1, 5),
(1, 6),
(1, 7),
(1, 8),
(1, 9),
(1, 10),
(2, 10),
(1, 11),
(2, 11),
(1, 12),
(2, 12),
(1, 13),
(2, 13),
(1, 14),
(2, 14),
(1, 15),
(2, 15),
(1, 16),
(2, 16),
(1, 17),
(1, 18),
(2, 18),
(1, 19),
(2, 19),
(1, 20),
(2, 20),
(1, 21),
(2, 21),
(1, 22),
(2, 22),
(1, 23),
(2, 23),
(1, 24),
(2, 24),
(1, 25),
(2, 25),
(1, 26),
(2, 26),
(1, 27),
(2, 27),
(1, 28),
(2, 28),
(1, 29),
(2, 29),
(1, 30),
(2, 30),
(1, 31),
(2, 31),
(1, 32),
(2, 32);

INSERT IGNORE INTO th_signage_plans (plan_id, plan_key, plan_name, description, price_monthly, price_yearly, currency, max_screens, max_playlists, max_devices, max_storage_mb, max_upload_mb, features_json, sort_order, is_default, status) VALUES
(1, 'free', 'Free', 'Try the platform with one display', 0, 0, 'USD', 1, 1, 1, 100, 10, '{"video_upload":false,"premium_templates":false,"allowed_widgets":["image","image_carousel","heading","text","ticker","clock","qr_code","shape","logo","background_image","contact_info","opening_hours","announcement"],"remote_commands":false,"analytics":false,"emergency":false}', 1, 1, 'active'),
(2, 'starter', 'Starter', 'Small shops and cafes', 9, 90, 'USD', 3, 2, 2, 1024, 50, '{"video_upload":true,"premium_templates":false,"allowed_widgets":["image","image_carousel","heading","text","ticker","clock","qr_code","shape","logo","background_image","contact_info","opening_hours","announcement","video","menu_board","price_list","countdown","weather","daily_schedule","calendar","quote","daily_message"],"remote_commands":true,"analytics":false,"emergency":true}', 2, 0, 'active'),
(3, 'professional', 'Professional', 'Growing businesses with several screens', 29, 290, 'USD', 10, 10, 5, 5120, 200, '{"video_upload":true,"premium_templates":true,"allowed_widgets":["*"],"remote_commands":true,"analytics":true,"emergency":true}', 3, 0, 'active'),
(4, 'business', 'Business', 'Multi-location operations', 79, 790, 'USD', 50, 50, 25, 25600, 500, '{"video_upload":true,"premium_templates":true,"allowed_widgets":["*"],"remote_commands":true,"analytics":true,"emergency":true,"locations":true}', 4, 0, 'active'),
(5, 'enterprise', 'Enterprise', 'Unlimited scale with priority support', 0, 0, 'USD', -1, -1, -1, -1, 2048, '{"video_upload":true,"premium_templates":true,"allowed_widgets":["*"],"remote_commands":true,"analytics":true,"emergency":true,"locations":true,"custom_branding":true}', 5, 0, 'active');

INSERT IGNORE INTO th_signage_template_categories (category_id, category_key, category_name, description, icon, sort_order, status) VALUES
(1, 'business', 'Business & Corporate', 'Lobby welcome boards, KPIs and company information', 'business', 1, 'active'),
(2, 'restaurant', 'Restaurant & Cafe', 'Menus, specials and promotions for food service', 'restaurant', 2, 'active'),
(3, 'retail', 'Retail & Shopping', 'Product promotions and in-store offers', 'shopping_bag', 3, 'active'),
(4, 'healthcare', 'Hospital & Healthcare', 'Patient information, timings and wayfinding', 'local_hospital', 4, 'active'),
(5, 'education', 'Education & Schools', 'Notices, timetables and campus news', 'school', 5, 'active'),
(6, 'hospitality', 'Hotel & Hospitality', 'Guest welcome, events and local information', 'hotel', 6, 'active'),
(7, 'events', 'Events & Announcements', 'Countdowns, posters and event agendas', 'celebration', 7, 'active'),
(8, 'community', 'Religious & Community', 'Prayer times, community notices and quotes', 'groups', 8, 'active'),
(9, 'salon', 'Salon & Beauty', 'Service menus and price lists', 'spa', 9, 'active'),
(10, 'fitness', 'Gym & Fitness', 'Class schedules and motivation', 'fitness_center', 10, 'active'),
(11, 'real_estate', 'Real Estate', 'Property listings and showcases', 'real_estate_agent', 11, 'active'),
(12, 'minimal', 'Minimal & Creative', 'Clean, typographic and full-bleed layouts', 'auto_awesome', 12, 'active'),
(13, 'news', 'News & Information', 'Headlines, weather and clocks', 'newspaper', 13, 'active'),
(14, 'menu_boards', 'Digital Menu Boards', 'Multi-column menu boards for counters', 'menu_book', 14, 'active');

INSERT IGNORE INTO th_signage_widget_types (widget_type_id, widget_key, widget_name, description, category, icon, default_config_json, default_width, default_height, requires_network, is_premium, availability, sort_order, status) VALUES
(1, 'image', 'Image', 'Single image from the media library.', 'media', 'image', '{"media_id":null,"fit":"cover","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":null,"shadow_blur":30,"shadow_offset_x":0,"shadow_offset_y":18,"animation":"none","animation_duration_ms":600,"placeholder":"Image"}', 0.4, 0.4, 0, 0, 'stable', 1, 'active'),
(2, 'image_carousel', 'Image Carousel', 'Rotating images inside one zone.', 'media', 'view_carousel', '{"items":[],"fit":"cover","default_duration":5,"transition":"fade","transition_ms":800,"loop":true,"pause_ms":0,"shuffle":false,"border_radius":0}', 0.5, 0.5, 0, 0, 'stable', 2, 'active'),
(3, 'video', 'Video', 'MP4 (H.264/AAC) video or video sequence.', 'media', 'smart_display', '{"items":[],"autoplay":true,"loop":true,"muted":true,"start_sec":0,"end_sec":null,"fit":"cover","border_radius":0}', 0.5, 0.5, 0, 0, 'stable', 3, 'active'),
(4, 'logo', 'Logo', 'Business logo.', 'media', 'verified', '{"media_id":null,"fit":"contain","alignment":"center","opacity":1,"placeholder":"Logo"}', 0.15, 0.12, 0, 0, 'stable', 4, 'active'),
(5, 'background_image', 'Background Image', 'Full-zone decorative image with blur/overlay.', 'media', 'wallpaper', '{"media_id":null,"fit":"cover","blur":0,"overlay_color":"#000000","overlay_opacity":0}', 1, 1, 0, 0, 'stable', 5, 'active'),
(6, 'pdf_viewer', 'PDF Viewer', 'Cycles through PDF pages.', 'media', 'picture_as_pdf', '{"media_id":null,"page_duration":10,"fit":"contain","background_color":"#FFFFFF"}', 0.5, 0.7, 0, 0, 'planned', 6, 'active'),
(7, 'presentation', 'Presentation', 'PowerPoint deck (server-side conversion to images required).', 'media', 'slideshow', '{"media_id":null,"slide_duration":10}', 0.6, 0.6, 0, 1, 'planned', 7, 'active'),
(8, 'youtube', 'YouTube', 'YouTube embed where playback rights and device support permit.', 'embed', 'smart_display', '{"video_id":"","muted":true,"loop":true}', 0.6, 0.6, 1, 1, 'planned', 8, 'active'),
(9, 'heading', 'Heading', 'Large headline text.', 'text', 'title', '{"text":"Your headline","font_family":"Poppins","font_size":96,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"center","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}', 0.8, 0.15, 0, 0, 'stable', 9, 'active'),
(10, 'text', 'Text', 'Paragraph / rich text.', 'text', 'notes', '{"text":"Add your text here","spans":null,"font_family":"Poppins","font_size":40,"font_weight":400,"italic":false,"underline":false,"color":"#FFFFFF","background_color":null,"align":"left","vertical_align":"top","line_height":1.4,"letter_spacing":0,"text_direction":"ltr","padding":0,"border_radius":0,"opacity":1,"animation":"none","animation_duration_ms":600}', 0.6, 0.2, 0, 0, 'stable', 10, 'active'),
(11, 'ticker', 'Scrolling Ticker', 'Continuously scrolling messages.', 'text', 'text_rotation_none', '{"messages":["Welcome!"],"direction":"left","speed":120,"font_family":"Poppins","font_size":42,"font_weight":600,"color":"#FFFFFF","background_color":"#008C86","separator":"•","gap":80,"loop":true}', 1, 0.08, 0, 0, 'stable', 11, 'active'),
(12, 'announcement', 'Announcement Board', 'List of rotating notices.', 'text', 'campaign', '{"title":"Announcements","items":[{"title":"Notice","body":"Details go here"}],"rotate_seconds":8,"icon":"campaign","font_family":"Poppins","title_color":"#FFFFFF","color":"#E5F5F3","accent_color":"#008C86","background_color":"#202124CC","border_radius":24}', 0.5, 0.5, 0, 0, 'stable', 12, 'active'),
(13, 'quote', 'Quote of the Day', 'Rotating quotes with author.', 'text', 'format_quote', '{"quotes":[{"text":"Simplicity is the ultimate sophistication.","author":"Leonardo da Vinci"}],"mode":"rotate","rotate_seconds":15,"font_family":"Playfair Display","font_size":56,"color":"#FFFFFF","accent_color":"#008C86","align":"center"}', 0.6, 0.3, 0, 0, 'stable', 13, 'active'),
(14, 'daily_message', 'Daily Motivation', 'Different message each day.', 'text', 'self_improvement', '{"messages":["Every day is a fresh start.","Small steps, big results.","Make today count."],"mode":"daily","font_family":"Poppins","font_size":48,"font_weight":600,"color":"#FFFFFF","align":"center"}', 0.6, 0.2, 0, 0, 'stable', 14, 'active'),
(15, 'emergency', 'Emergency Banner', 'High-visibility alert.', 'system', 'warning', '{"title":"Attention","message":"Please follow staff instructions.","background_color":"#B00020","color":"#FFFFFF","flash":true,"font_family":"Poppins"}', 1, 1, 0, 0, 'stable', 15, 'active'),
(16, 'clock', 'Clock', 'Digital or analog clock with date.', 'time', 'schedule', '{"style":"digital","design":"minimal","format":"24h","show_seconds":false,"show_date":true,"show_day":true,"date_format":"EEEE, d MMMM yyyy","timezone":"device","font_family":"Poppins","font_size":120,"font_weight":600,"color":"#FFFFFF","accent_color":"#008C86","align":"center"}', 0.3, 0.2, 0, 0, 'stable', 16, 'active'),
(17, 'world_clock', 'World Clock', 'Several time zones side by side.', 'time', 'public', '{"zones":[{"label":"London","timezone":"Europe/London"},{"label":"Dubai","timezone":"Asia/Dubai"},{"label":"New York","timezone":"America/New_York"}],"format":"24h","font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86"}', 0.6, 0.2, 0, 0, 'stable', 17, 'active'),
(18, 'countdown', 'Countdown Timer', 'Counts down to a date/time.', 'time', 'hourglass_bottom', '{"target":"2026-12-31T23:59:59","timezone":"device","label":"Starts in","show_days":true,"show_seconds":true,"finished_text":"It''s time!","font_family":"Poppins","font_size":96,"color":"#FFFFFF","accent_color":"#008C86"}', 0.6, 0.25, 0, 0, 'stable', 18, 'active'),
(19, 'countup', 'Count-up Timer', 'Elapsed time since a date.', 'time', 'timer', '{"start":"2026-01-01T00:00:00","timezone":"device","label":"Days without incident","unit":"days","font_family":"Poppins","font_size":96,"color":"#FFFFFF"}', 0.5, 0.2, 0, 0, 'stable', 19, 'active'),
(20, 'calendar', 'Calendar', 'Month view with optional events.', 'time', 'calendar_month', '{"view":"month","first_day_of_week":1,"events":[],"font_family":"Poppins","color":"#FFFFFF","highlight_color":"#008C86","background_color":"#202124CC","border_radius":24}', 0.4, 0.5, 0, 0, 'stable', 20, 'active'),
(21, 'daily_schedule', 'Daily Schedule', 'Timetable that highlights the current slot.', 'time', 'event_note', '{"title":"Today''s Schedule","items":[{"start":"09:00","end":"10:00","title":"Session","subtitle":""}],"highlight_current":true,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","background_color":"#202124CC","border_radius":24}', 0.45, 0.6, 0, 0, 'stable', 21, 'active'),
(22, 'weather', 'Weather', 'Current weather + forecast via configurable provider.', 'data', 'partly_cloudy_day', '{"provider":"open_meteo","location_name":"Dubai","latitude":25.2048,"longitude":55.2708,"units":"metric","show_forecast":true,"forecast_days":3,"show_humidity":true,"show_wind":true,"refresh_minutes":30,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","background_color":null,"border_radius":24}', 0.35, 0.3, 1, 0, 'beta', 22, 'active'),
(23, 'rss_feed', 'RSS News Feed', 'Headlines from an RSS/Atom feed.', 'data', 'rss_feed', '{"url":"","max_items":10,"rotate_seconds":8,"show_image":true,"show_source":true,"refresh_minutes":15,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","background_color":"#202124CC","border_radius":24}', 0.6, 0.4, 1, 0, 'beta', 23, 'active'),
(24, 'live_data', 'Live Data', 'Value from a JSON endpoint.', 'data', 'monitoring', '{"url":"","json_path":"$.value","refresh_seconds":60,"label":"Live value","prefix":"","suffix":"","font_family":"Poppins","font_size":96,"color":"#FFFFFF"}', 0.3, 0.2, 1, 1, 'beta', 24, 'active'),
(25, 'battery_indicator', 'Battery Indicator', 'Device battery level (where supported).', 'system', 'battery_full', '{"show_percent":true,"color":"#FFFFFF","low_color":"#E53935"}', 0.12, 0.06, 0, 0, 'planned', 25, 'active'),
(26, 'qr_code', 'QR Code', 'QR code for any URL or text.', 'data', 'qr_code_2', '{"data":"https://example.com","foreground":"#202124","background":"#FFFFFF","label":"Scan me","label_color":"#FFFFFF","error_correction":"M","padding":16,"border_radius":16}', 0.18, 0.3, 0, 0, 'stable', 26, 'active'),
(27, 'social_feed', 'Social Media Feed', 'Posts from connected social accounts.', 'embed', 'share', '{"network":"instagram","account":"","max_items":6,"rotate_seconds":10}', 0.4, 0.6, 1, 1, 'planned', 27, 'active'),
(28, 'menu_board', 'Menu Board', 'Restaurant / cafe menu with sections.', 'business', 'restaurant_menu', '{"title":"Menu","currency":"$","columns":1,"sections":[{"name":"Mains","items":[{"name":"Dish","description":"","price":"9.90","tags":[]}]}],"font_family":"Poppins","title_color":"#FFFFFF","section_color":"#008C86","item_color":"#FFFFFF","description_color":"#B8BEC6","price_color":"#FFFFFF","background_color":null,"border_radius":0}', 0.45, 0.8, 0, 0, 'stable', 28, 'active'),
(29, 'price_list', 'Price List', 'Simple service / product prices.', 'business', 'sell', '{"title":"Prices","currency":"$","items":[{"name":"Service","price":"25","note":""}],"font_family":"Poppins","title_color":"#FFFFFF","item_color":"#FFFFFF","price_color":"#008C86","background_color":"#202124CC","border_radius":24}', 0.4, 0.6, 0, 0, 'stable', 29, 'active'),
(30, 'product_showcase', 'Product Showcase', 'Rotating product cards with price + badge.', 'business', 'shopping_bag', '{"items":[{"media_id":null,"name":"Product","description":"","price":"49.00","badge":"NEW"}],"currency":"$","rotate_seconds":8,"layout":"card","font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","background_color":"#202124CC","border_radius":24}', 0.5, 0.7, 0, 0, 'stable', 30, 'active'),
(31, 'contact_info', 'Contact Information', 'Phone, email, website and address.', 'business', 'contact_phone', '{"title":"Contact us","phone":"+1 555 0100","email":"hello@example.com","website":"www.example.com","address":"123 Main Street","show_icons":true,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","background_color":null}', 0.4, 0.35, 0, 0, 'stable', 31, 'active'),
(32, 'opening_hours', 'Opening Hours', 'Weekly business hours, today highlighted.', 'business', 'storefront', '{"title":"Opening Hours","days":[{"day":1,"open":"09:00","close":"18:00","closed":false},{"day":2,"open":"09:00","close":"18:00","closed":false},{"day":3,"open":"09:00","close":"18:00","closed":false},{"day":4,"open":"09:00","close":"18:00","closed":false},{"day":5,"open":"09:00","close":"18:00","closed":false},{"day":6,"open":"09:00","close":"18:00","closed":false},{"day":7,"open":"09:00","close":"18:00","closed":true}],"highlight_today":true,"closed_text":"Closed","format":"24h","font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","background_color":"#202124CC","border_radius":24}', 0.35, 0.5, 0, 0, 'stable', 32, 'active'),
(33, 'location_info', 'Location', 'Address / directions block.', 'business', 'location_on', '{"title":"Find us","address":"123 Main Street","directions":"","font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86"}', 0.4, 0.2, 0, 0, 'stable', 33, 'active'),
(34, 'webpage', 'Website / URL', 'Live web page (WebView).', 'embed', 'language', '{"url":"https://example.com","refresh_minutes":0,"zoom":1,"allow_interaction":false}', 0.6, 0.6, 1, 1, 'beta', 34, 'active'),
(35, 'custom_html', 'Custom HTML', 'Sandboxed HTML5 snippet.', 'embed', 'code', '{"html":"<div style=\\"color:#fff;font:48px sans-serif\\">Hello</div>","css":"","allow_scripts":false}', 0.6, 0.6, 0, 1, 'beta', 35, 'active'),
(36, 'shape', 'Shape / Panel', 'Rectangle, circle or line for layout panels.', 'layout', 'crop_square', '{"shape":"rectangle","fill_color":"#202124","gradient":null,"border_color":null,"border_width":0,"border_radius":24,"opacity":1,"shadow":false,"shadow_color":"#00000055","shadow_blur":30,"shadow_offset_x":0,"shadow_offset_y":12}', 0.3, 0.3, 0, 0, 'stable', 36, 'active');

INSERT IGNORE INTO th_signage_screen_templates (template_id, category_id, template_key, template_name, description, orientation, width, height, preview_image, template_json, tags, is_premium, usage_count, created_by, is_public, sort_order, status) VALUES
(1, 1, 'corp_welcome_l', 'Corporate Welcome', 'Logo, welcome headline, clock and news ticker.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":135,"colors":["#006B66","#17191C"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"logo","widget_name":"Logo","position_x":0.04,"position_y":0.06,"width":0.14,"height":0.12,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"media_id":null,"fit":"contain","alignment":"center","opacity":1,"placeholder":"Logo"}},{"widget_type":"clock","widget_name":"Clock","position_x":0.7,"position_y":0.05,"width":0.26,"height":0.16,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"style":"digital","design":"minimal","format":"24h","show_seconds":false,"show_date":true,"show_day":true,"date_format":"EEE, d MMM","timezone":"device","font_family":"Poppins","font_size":72,"font_weight":600,"color":"#FFFFFF","accent_color":"#008C86","align":"right"}},{"widget_type":"heading","widget_name":"Welcome","position_x":0.08,"position_y":0.32,"width":0.84,"height":0.18,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"text":"Welcome to Our Office","font_family":"Poppins","font_size":110,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"center","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"text","widget_name":"Subtitle","position_x":0.15,"position_y":0.52,"width":0.7,"height":0.1,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"text":"Please check in at reception","spans":null,"font_family":"Poppins","font_size":44,"font_weight":400,"italic":false,"underline":false,"color":"#E5F5F3","background_color":null,"align":"center","vertical_align":"top","line_height":1.4,"letter_spacing":0,"text_direction":"ltr","padding":0,"border_radius":0,"opacity":1,"animation":"none","animation_duration_ms":600}},{"widget_type":"ticker","widget_name":"Ticker","position_x":0,"position_y":0.92,"width":1,"height":0.08,"rotation":0,"z_index":5,"is_locked":false,"is_visible":true,"configuration":{"messages":["Visitors must wear a badge","Wi-Fi: Guest / welcome2026","Have a great day!"],"direction":"left","speed":120,"font_family":"Poppins","font_size":42,"font_weight":600,"color":"#FFFFFF","background_color":"#008C86","separator":"•","gap":80,"loop":true}}]}', 'welcome,lobby,office', 0, 0, NULL, 1, 1, 'active'),
(2, 1, 'corp_info_split_l', 'Company Info Split', 'Image left, company story and contact details right.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"color","value":"#17191C","media_id":null,"config":{"opacity":1}},"widgets":[{"widget_type":"image","widget_name":"Photo","position_x":0,"position_y":0,"width":0.5,"height":1,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"media_id":null,"fit":"cover","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":null,"shadow_blur":30,"shadow_offset_x":0,"shadow_offset_y":18,"animation":"none","animation_duration_ms":600,"placeholder":"Office photo"}},{"widget_type":"heading","widget_name":"Title","position_x":0.55,"position_y":0.1,"width":0.4,"height":0.14,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"text":"About Us","font_family":"Poppins","font_size":88,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"left","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"text","widget_name":"Story","position_x":0.55,"position_y":0.27,"width":0.4,"height":0.3,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"text":"We help local businesses grow with smart, beautiful technology. Founded in 2012, trusted by 4,000+ customers.","spans":null,"font_family":"Poppins","font_size":36,"font_weight":400,"italic":false,"underline":false,"color":"#D5D9DD","background_color":null,"align":"left","vertical_align":"top","line_height":1.4,"letter_spacing":0,"text_direction":"ltr","padding":0,"border_radius":0,"opacity":1,"animation":"none","animation_duration_ms":600}},{"widget_type":"contact_info","widget_name":"Contact","position_x":0.55,"position_y":0.62,"width":0.4,"height":0.3,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"title":"Contact us","phone":"+1 555 0100","email":"hello@example.com","website":"www.example.com","address":"123 Main Street","show_icons":true,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","background_color":null}}]}', 'split,about,company', 0, 0, NULL, 1, 2, 'active'),
(3, 1, 'corp_kpi_three_col_l', 'Three-Column Highlights', 'Three cards for KPIs, values or services.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"color","value":"#17191C","media_id":null,"config":{"opacity":1}},"widgets":[{"widget_type":"heading","widget_name":"Title","position_x":0.05,"position_y":0.06,"width":0.9,"height":0.14,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"text":"This Quarter at a Glance","font_family":"Poppins","font_size":80,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"center","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"shape","widget_name":"Card 0","position_x":0.05,"position_y":0.28,"width":0.28,"height":0.58,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"shape":"rectangle","fill_color":"#202124","gradient":null,"border_color":null,"border_width":0,"border_radius":32,"opacity":1,"shadow":false,"shadow_color":"#00000055","shadow_blur":30,"shadow_offset_x":0,"shadow_offset_y":12}},{"widget_type":"heading","widget_name":"Value 0","position_x":0.07,"position_y":0.36,"width":0.24,"height":0.18,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"text":"98%","font_family":"Poppins","font_size":120,"font_weight":700,"italic":false,"color":"#008C86","align":"center","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"text","widget_name":"Label 0","position_x":0.07,"position_y":0.58,"width":0.24,"height":0.2,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"text":"Customer satisfaction","spans":null,"font_family":"Poppins","font_size":36,"font_weight":400,"italic":false,"underline":false,"color":"#FFFFFF","background_color":null,"align":"center","vertical_align":"top","line_height":1.4,"letter_spacing":0,"text_direction":"ltr","padding":0,"border_radius":0,"opacity":1,"animation":"none","animation_duration_ms":600}},{"widget_type":"shape","widget_name":"Card 1","position_x":0.36,"position_y":0.28,"width":0.28,"height":0.58,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"shape":"rectangle","fill_color":"#202124","gradient":null,"border_color":null,"border_width":0,"border_radius":32,"opacity":1,"shadow":false,"shadow_color":"#00000055","shadow_blur":30,"shadow_offset_x":0,"shadow_offset_y":12}},{"widget_type":"heading","widget_name":"Value 1","position_x":0.38,"position_y":0.36,"width":0.24,"height":0.18,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"text":"+24%","font_family":"Poppins","font_size":120,"font_weight":700,"italic":false,"color":"#008C86","align":"center","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"text","widget_name":"Label 1","position_x":0.38,"position_y":0.58,"width":0.24,"height":0.2,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"text":"Revenue growth","spans":null,"font_family":"Poppins","font_size":36,"font_weight":400,"italic":false,"underline":false,"color":"#FFFFFF","background_color":null,"align":"center","vertical_align":"top","line_height":1.4,"letter_spacing":0,"text_direction":"ltr","padding":0,"border_radius":0,"opacity":1,"animation":"none","animation_duration_ms":600}},{"widget_type":"shape","widget_name":"Card 2","position_x":0.67,"position_y":0.28,"width":0.28,"height":0.58,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"shape":"rectangle","fill_color":"#202124","gradient":null,"border_color":null,"border_width":0,"border_radius":32,"opacity":1,"shadow":false,"shadow_color":"#00000055","shadow_blur":30,"shadow_offset_x":0,"shadow_offset_y":12}},{"widget_type":"heading","widget_name":"Value 2","position_x":0.69,"position_y":0.36,"width":0.24,"height":0.18,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"text":"1.2k","font_family":"Poppins","font_size":120,"font_weight":700,"italic":false,"color":"#008C86","align":"center","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"text","widget_name":"Label 2","position_x":0.69,"position_y":0.58,"width":0.24,"height":0.2,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"text":"New customers","spans":null,"font_family":"Poppins","font_size":36,"font_weight":400,"italic":false,"underline":false,"color":"#FFFFFF","background_color":null,"align":"center","vertical_align":"top","line_height":1.4,"letter_spacing":0,"text_direction":"ltr","padding":0,"border_radius":0,"opacity":1,"animation":"none","animation_duration_ms":600}}]}', 'three-column,kpi,cards', 0, 0, NULL, 1, 3, 'active'),
(4, 2, 'restaurant_menu_l', 'Restaurant Menu + Photo', 'Two-section menu with hero food photo.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"color","value":"#17191C","media_id":null,"config":{"opacity":1}},"widgets":[{"widget_type":"menu_board","widget_name":"Menu","position_x":0.04,"position_y":0.06,"width":0.52,"height":0.88,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"title":"Today''s Menu","currency":"$","columns":2,"sections":[{"name":"Starters","items":[{"name":"Tomato Soup","description":"Basil, cream","price":"6.50","tags":["V"]},{"name":"Caesar Salad","description":"Parmesan, croutons","price":"8.00","tags":[]}]},{"name":"Mains","items":[{"name":"Grilled Salmon","description":"Lemon butter","price":"18.90","tags":["GF"]},{"name":"Beef Burger","description":"Cheddar, fries","price":"14.50","tags":[]},{"name":"Mushroom Risotto","description":"Truffle oil","price":"13.00","tags":["V"]}]}],"font_family":"Poppins","title_color":"#FFFFFF","section_color":"#008C86","item_color":"#FFFFFF","description_color":"#B8BEC6","price_color":"#FFFFFF","background_color":null,"border_radius":0}},{"widget_type":"image","widget_name":"Food photo","position_x":0.6,"position_y":0.06,"width":0.36,"height":0.7,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"media_id":null,"fit":"cover","alignment":"center","border_radius":32,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":null,"shadow_blur":30,"shadow_offset_x":0,"shadow_offset_y":18,"animation":"none","animation_duration_ms":600,"placeholder":"Signature dish"}},{"widget_type":"heading","widget_name":"Special","position_x":0.6,"position_y":0.8,"width":0.36,"height":0.12,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"text":"Chef''s Special 15% off","font_family":"Poppins","font_size":48,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"center","vertical_align":"center","background_color":"#008C86","letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":24,"opacity":1,"animation":"fade_in","animation_duration_ms":800}}]}', 'menu,food,restaurant', 0, 0, NULL, 1, 4, 'active'),
(5, 2, 'cafe_menu_p', 'Cafe Menu Portrait', 'Coffee menu with header photo for portrait screens.', 'portrait', 1080, 1920, NULL, '{"schema_version":1,"canvas":{"orientation":"portrait","width":1080,"height":1920},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":180,"colors":["#202124","#17191C"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"image","widget_name":"Header photo","position_x":0,"position_y":0,"width":1,"height":0.3,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"media_id":null,"fit":"cover","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":null,"shadow_blur":30,"shadow_offset_x":0,"shadow_offset_y":18,"animation":"none","animation_duration_ms":600,"placeholder":"Coffee photo"}},{"widget_type":"heading","widget_name":"Title","position_x":0.06,"position_y":0.32,"width":0.88,"height":0.07,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"text":"Coffee & More","font_family":"Poppins","font_size":96,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"center","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"menu_board","widget_name":"Menu","position_x":0.08,"position_y":0.41,"width":0.84,"height":0.5,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"title":"","currency":"$","columns":1,"sections":[{"name":"Hot","items":[{"name":"Espresso","description":"","price":"2.80","tags":[]},{"name":"Flat White","description":"","price":"3.90","tags":[]},{"name":"Cappuccino","description":"","price":"3.80","tags":[]}]},{"name":"Cold","items":[{"name":"Iced Latte","description":"","price":"4.20","tags":[]},{"name":"Cold Brew","description":"","price":"4.50","tags":[]}]}],"font_family":"Poppins","title_color":"#FFFFFF","section_color":"#008C86","item_color":"#FFFFFF","description_color":"#B8BEC6","price_color":"#FFFFFF","background_color":null,"border_radius":0}},{"widget_type":"ticker","widget_name":"Ticker","position_x":0,"position_y":0.95,"width":1,"height":0.05,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"messages":["Oat milk available","Ask about our loyalty card"],"direction":"left","speed":120,"font_family":"Poppins","font_size":42,"font_weight":600,"color":"#FFFFFF","background_color":"#008C86","separator":"•","gap":80,"loop":true}}]}', 'cafe,coffee,menu,portrait', 0, 0, NULL, 1, 5, 'active'),
(6, 14, 'menu_three_col_l', 'Three-Column Menu Board', 'Counter menu board with three sections.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"color","value":"#17191C","media_id":null,"config":{"opacity":1}},"widgets":[{"widget_type":"heading","widget_name":"Title","position_x":0.04,"position_y":0.03,"width":0.92,"height":0.1,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"text":"ORDER HERE","font_family":"Poppins","font_size":72,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"center","vertical_align":"center","background_color":null,"letter_spacing":8,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"menu_board","widget_name":"Column 0","position_x":0.03,"position_y":0.16,"width":0.3,"height":0.8,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"title":"Burgers","currency":"$","columns":1,"sections":[{"name":"","items":[{"name":"Classic","description":"","price":"8.50","tags":[]},{"name":"Double Cheese","description":"","price":"10.90","tags":[]},{"name":"Chicken Crunch","description":"","price":"9.20","tags":[]},{"name":"Veggie","description":"","price":"8.00","tags":[]}]}],"font_family":"Poppins","title_color":"#008C86","section_color":"#008C86","item_color":"#FFFFFF","description_color":"#B8BEC6","price_color":"#FFFFFF","background_color":null,"border_radius":0}},{"widget_type":"menu_board","widget_name":"Column 1","position_x":0.355,"position_y":0.16,"width":0.3,"height":0.8,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"title":"Sides","currency":"$","columns":1,"sections":[{"name":"","items":[{"name":"Fries","description":"","price":"3.00","tags":[]},{"name":"Onion Rings","description":"","price":"3.50","tags":[]},{"name":"Salad","description":"","price":"4.00","tags":[]},{"name":"Nuggets","description":"","price":"4.50","tags":[]}]}],"font_family":"Poppins","title_color":"#008C86","section_color":"#008C86","item_color":"#FFFFFF","description_color":"#B8BEC6","price_color":"#FFFFFF","background_color":null,"border_radius":0}},{"widget_type":"menu_board","widget_name":"Column 2","position_x":0.68,"position_y":0.16,"width":0.3,"height":0.8,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"title":"Drinks","currency":"$","columns":1,"sections":[{"name":"","items":[{"name":"Soda","description":"","price":"2.00","tags":[]},{"name":"Milkshake","description":"","price":"4.50","tags":[]},{"name":"Lemonade","description":"","price":"3.00","tags":[]},{"name":"Water","description":"","price":"1.50","tags":[]}]}],"font_family":"Poppins","title_color":"#008C86","section_color":"#008C86","item_color":"#FFFFFF","description_color":"#B8BEC6","price_color":"#FFFFFF","background_color":null,"border_radius":0}}]}', 'menu,board,three-column,qsr', 1, 0, NULL, 1, -94, 'active'),
(7, 14, 'menu_specials_p', 'Daily Specials Portrait', 'Price list of daily specials with QR to full menu.', 'portrait', 1080, 1920, NULL, '{"schema_version":1,"canvas":{"orientation":"portrait","width":1080,"height":1920},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":180,"colors":["#006B66","#17191C"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"heading","widget_name":"Title","position_x":0.06,"position_y":0.05,"width":0.88,"height":0.08,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"text":"Today''s Specials","font_family":"Poppins","font_size":100,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"center","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"price_list","widget_name":"Specials","position_x":0.06,"position_y":0.16,"width":0.88,"height":0.56,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"title":"","currency":"$","items":[{"name":"Lamb Tagine","price":"16","note":"with couscous"},{"name":"Fish of the Day","price":"19","note":"market price"},{"name":"Pasta Primavera","price":"12","note":"vegetarian"}],"font_family":"Poppins","title_color":"#FFFFFF","item_color":"#FFFFFF","price_color":"#008C86","background_color":"#202124CC","border_radius":24}},{"widget_type":"qr_code","widget_name":"Menu QR","position_x":0.32,"position_y":0.76,"width":0.36,"height":0.18,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"data":"https://example.com/menu","foreground":"#202124","background":"#FFFFFF","label":"Full menu","label_color":"#FFFFFF","error_correction":"M","padding":16,"border_radius":16}}]}', 'specials,menu,portrait,qr', 0, 0, NULL, 1, -93, 'active'),
(8, 3, 'retail_promo_video_l', 'Video Promotion', 'Full-screen video with promotional text overlay.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"color","value":"#000000","media_id":null,"config":{"opacity":1}},"widgets":[{"widget_type":"video","widget_name":"Promo video","position_x":0,"position_y":0,"width":1,"height":1,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"items":[],"autoplay":true,"loop":true,"muted":true,"start_sec":0,"end_sec":null,"fit":"cover","border_radius":0}},{"widget_type":"shape","widget_name":"Overlay","position_x":0,"position_y":0.62,"width":1,"height":0.38,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"shape":"rectangle","fill_color":"#00000099","gradient":null,"border_color":null,"border_width":0,"border_radius":0,"opacity":1,"shadow":false,"shadow_color":"#00000055","shadow_blur":30,"shadow_offset_x":0,"shadow_offset_y":12}},{"widget_type":"heading","widget_name":"Offer","position_x":0.05,"position_y":0.66,"width":0.6,"height":0.16,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"text":"Summer Sale","font_family":"Poppins","font_size":110,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"left","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"text","widget_name":"Detail","position_x":0.05,"position_y":0.83,"width":0.6,"height":0.1,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"text":"Up to 50% off selected items — this week only","spans":null,"font_family":"Poppins","font_size":40,"font_weight":400,"italic":false,"underline":false,"color":"#FFFFFF","background_color":null,"align":"left","vertical_align":"top","line_height":1.4,"letter_spacing":0,"text_direction":"ltr","padding":0,"border_radius":0,"opacity":1,"animation":"none","animation_duration_ms":600}},{"widget_type":"heading","widget_name":"Badge","position_x":0.72,"position_y":0.68,"width":0.22,"height":0.24,"rotation":0,"z_index":5,"is_locked":false,"is_visible":true,"configuration":{"text":"-50%","font_family":"Poppins","font_size":110,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"center","vertical_align":"center","background_color":"#008C86","letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":200,"opacity":1,"animation":"fade_in","animation_duration_ms":800}}]}', 'video,promo,sale', 0, 0, NULL, 1, 8, 'active'),
(9, 3, 'retail_product_p', 'Product Showcase Portrait', 'Rotating product cards with prices.', 'portrait', 1080, 1920, NULL, '{"schema_version":1,"canvas":{"orientation":"portrait","width":1080,"height":1920},"background":{"type":"color","value":"#17191C","media_id":null,"config":{"opacity":1}},"widgets":[{"widget_type":"logo","widget_name":"Logo","position_x":0.35,"position_y":0.03,"width":0.3,"height":0.06,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"media_id":null,"fit":"contain","alignment":"center","opacity":1,"placeholder":"Logo"}},{"widget_type":"product_showcase","widget_name":"Products","position_x":0.06,"position_y":0.12,"width":0.88,"height":0.7,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"items":[{"media_id":null,"name":"Wireless Headphones","description":"40h battery, ANC","price":"129.00","badge":"BESTSELLER"},{"media_id":null,"name":"Smart Watch","description":"Health + GPS","price":"199.00","badge":"NEW"}],"currency":"$","rotate_seconds":8,"layout":"card","font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","background_color":"#202124CC","border_radius":24}},{"widget_type":"ticker","widget_name":"Ticker","position_x":0,"position_y":0.92,"width":1,"height":0.05,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"messages":["Free delivery over $50","Ask our staff for a demo"],"direction":"left","speed":120,"font_family":"Poppins","font_size":42,"font_weight":600,"color":"#FFFFFF","background_color":"#008C86","separator":"•","gap":80,"loop":true}}]}', 'product,showcase,portrait', 0, 0, NULL, 1, 9, 'active'),
(10, 3, 'retail_image_ticker_l', 'Image with Ticker', 'Full-bleed image with scrolling offers.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"color","value":"#17191C","media_id":null,"config":{"opacity":1}},"widgets":[{"widget_type":"image","widget_name":"Hero image","position_x":0,"position_y":0,"width":1,"height":0.91,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"media_id":null,"fit":"cover","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":null,"shadow_blur":30,"shadow_offset_x":0,"shadow_offset_y":18,"animation":"none","animation_duration_ms":600,"placeholder":"Promotion image"}},{"widget_type":"ticker","widget_name":"Ticker","position_x":0,"position_y":0.91,"width":1,"height":0.09,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"messages":["New arrivals every Monday","Members get 10% off","Open until 10 PM"],"direction":"left","speed":120,"font_family":"Poppins","font_size":42,"font_weight":600,"color":"#FFFFFF","background_color":"#008C86","separator":"•","gap":80,"loop":true}}]}', 'image,ticker,offers', 0, 0, NULL, 1, 10, 'active'),
(11, 4, 'health_info_l', 'Clinic Information', 'Doctor timings, clock and patient notices.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":135,"colors":["#F5F6F7","#E5F5F3"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"heading","widget_name":"Title","position_x":0.04,"position_y":0.05,"width":0.6,"height":0.12,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"text":"Outpatient Clinic","font_family":"Poppins","font_size":80,"font_weight":700,"italic":false,"color":"#202124","align":"left","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"clock","widget_name":"Clock","position_x":0.68,"position_y":0.04,"width":0.28,"height":0.15,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"style":"digital","design":"minimal","format":"24h","show_seconds":false,"show_date":true,"show_day":true,"date_format":"EEEE, d MMMM yyyy","timezone":"device","font_family":"Poppins","font_size":70,"font_weight":600,"color":"#202124","accent_color":"#008C86","align":"right"}},{"widget_type":"daily_schedule","widget_name":"Doctors","position_x":0.04,"position_y":0.22,"width":0.55,"height":0.64,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"title":"Doctors on Duty","items":[{"start":"08:00","end":"12:00","title":"Dr. Amina Khan","subtitle":"General Medicine · Room 4"},{"start":"12:00","end":"16:00","title":"Dr. Lucas Meyer","subtitle":"Pediatrics · Room 2"},{"start":"16:00","end":"20:00","title":"Dr. Sofia Rossi","subtitle":"Cardiology · Room 7"}],"highlight_current":true,"font_family":"Poppins","color":"#202124","accent_color":"#008C86","background_color":"#FFFFFF","border_radius":24}},{"widget_type":"announcement","widget_name":"Notices","position_x":0.62,"position_y":0.22,"width":0.34,"height":0.64,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"title":"Patient Notices","items":[{"title":"Flu vaccines","body":"Available at the pharmacy desk"},{"title":"Quiet please","body":"Keep phones on silent"}],"rotate_seconds":8,"icon":"campaign","font_family":"Poppins","title_color":"#FFFFFF","color":"#E5F5F3","accent_color":"#008C86","background_color":"#008C86","border_radius":24}},{"widget_type":"ticker","widget_name":"Ticker","position_x":0,"position_y":0.91,"width":1,"height":0.09,"rotation":0,"z_index":5,"is_locked":false,"is_visible":true,"configuration":{"messages":["In an emergency call 112","Please sanitize your hands"],"direction":"left","speed":120,"font_family":"Poppins","font_size":42,"font_weight":600,"color":"#FFFFFF","background_color":"#008C86","separator":"•","gap":80,"loop":true}}]}', 'clinic,hospital,timings', 0, 0, NULL, 1, 11, 'active'),
(12, 4, 'health_wayfinding_p', 'Wayfinding Portrait', 'Directions board for lobbies and corridors.', 'portrait', 1080, 1920, NULL, '{"schema_version":1,"canvas":{"orientation":"portrait","width":1080,"height":1920},"background":{"type":"color","value":"#17191C","media_id":null,"config":{"opacity":1}},"widgets":[{"widget_type":"heading","widget_name":"Title","position_x":0.06,"position_y":0.04,"width":0.88,"height":0.08,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"text":"Directory","font_family":"Poppins","font_size":100,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"center","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"price_list","widget_name":"Departments","position_x":0.06,"position_y":0.15,"width":0.88,"height":0.6,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"title":"","currency":"","items":[{"name":"Emergency","price":"G","note":"Ground floor"},{"name":"Radiology","price":"1","note":"Level 1"},{"name":"Maternity","price":"2","note":"Level 2"},{"name":"Cafeteria","price":"3","note":"Level 3"}],"font_family":"Poppins","title_color":"#FFFFFF","item_color":"#FFFFFF","price_color":"#008C86","background_color":"#202124CC","border_radius":24}},{"widget_type":"qr_code","widget_name":"Map QR","position_x":0.3,"position_y":0.79,"width":0.4,"height":0.17,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"data":"https://example.com/map","foreground":"#202124","background":"#FFFFFF","label":"Interactive map","label_color":"#FFFFFF","error_correction":"M","padding":16,"border_radius":16}}]}', 'wayfinding,directions,hospital', 0, 0, NULL, 1, 12, 'active'),
(13, 5, 'edu_notice_l', 'School Notice Board', 'Announcements, calendar and time.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":135,"colors":["#006B66","#202124"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"heading","widget_name":"Title","position_x":0.04,"position_y":0.05,"width":0.6,"height":0.12,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"text":"Campus Notices","font_family":"Poppins","font_size":80,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"left","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"clock","widget_name":"Clock","position_x":0.68,"position_y":0.04,"width":0.28,"height":0.15,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"style":"digital","design":"minimal","format":"24h","show_seconds":false,"show_date":true,"show_day":true,"date_format":"EEEE, d MMMM yyyy","timezone":"device","font_family":"Poppins","font_size":70,"font_weight":600,"color":"#FFFFFF","accent_color":"#008C86","align":"right"}},{"widget_type":"announcement","widget_name":"Notices","position_x":0.04,"position_y":0.22,"width":0.54,"height":0.7,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"title":"Announcements","items":[{"title":"Science Fair","body":"Friday, Main Hall, 10:00"},{"title":"Library hours","body":"Open until 19:00 during exams"},{"title":"Sports Day","body":"Register with your class teacher"}],"rotate_seconds":8,"icon":"campaign","font_family":"Poppins","title_color":"#FFFFFF","color":"#E5F5F3","accent_color":"#008C86","background_color":"#202124CC","border_radius":24}},{"widget_type":"calendar","widget_name":"Calendar","position_x":0.62,"position_y":0.22,"width":0.34,"height":0.7,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"view":"month","first_day_of_week":1,"events":[],"font_family":"Poppins","color":"#FFFFFF","highlight_color":"#008C86","background_color":"#202124CC","border_radius":24}}]}', 'school,notice,calendar', 0, 0, NULL, 1, 13, 'active'),
(14, 6, 'hotel_welcome_l', 'Hotel Welcome', 'Guest welcome over photo, with weather and clock.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"color","value":"#17191C","media_id":null,"config":{"opacity":1}},"widgets":[{"widget_type":"background_image","widget_name":"Lobby photo","position_x":0,"position_y":0,"width":1,"height":1,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"media_id":null,"fit":"cover","blur":0,"overlay_color":"#000000","overlay_opacity":0.45}},{"widget_type":"heading","widget_name":"Welcome","position_x":0.06,"position_y":0.3,"width":0.6,"height":0.18,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"text":"Welcome, Guests","font_family":"Playfair Display","font_size":120,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"left","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"text","widget_name":"Info","position_x":0.06,"position_y":0.5,"width":0.55,"height":0.16,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"text":"Breakfast 06:30 – 10:30 · Pool 07:00 – 21:00 · Spa on Level 2","spans":null,"font_family":"Poppins","font_size":38,"font_weight":400,"italic":false,"underline":false,"color":"#FFFFFF","background_color":null,"align":"left","vertical_align":"top","line_height":1.4,"letter_spacing":0,"text_direction":"ltr","padding":0,"border_radius":0,"opacity":1,"animation":"none","animation_duration_ms":600}},{"widget_type":"weather","widget_name":"Weather","position_x":0.7,"position_y":0.08,"width":0.26,"height":0.32,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"provider":"open_meteo","location_name":"Dubai","latitude":25.2048,"longitude":55.2708,"units":"metric","show_forecast":true,"forecast_days":3,"show_humidity":true,"show_wind":true,"refresh_minutes":30,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","background_color":"#00000055","border_radius":24}},{"widget_type":"clock","widget_name":"Clock","position_x":0.7,"position_y":0.74,"width":0.26,"height":0.18,"rotation":0,"z_index":5,"is_locked":false,"is_visible":true,"configuration":{"style":"digital","design":"minimal","format":"24h","show_seconds":false,"show_date":true,"show_day":true,"date_format":"EEEE, d MMMM yyyy","timezone":"device","font_family":"Poppins","font_size":80,"font_weight":600,"color":"#FFFFFF","accent_color":"#008C86","align":"right"}}]}', 'hotel,welcome,weather', 1, 0, NULL, 1, 14, 'active'),
(15, 7, 'event_countdown_l', 'Event Countdown', 'Big countdown with event details and RSVP QR.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":160,"colors":["#008C86","#17191C"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"heading","widget_name":"Event","position_x":0.05,"position_y":0.1,"width":0.9,"height":0.16,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"text":"Grand Opening","font_family":"Poppins","font_size":120,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"center","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"countdown","widget_name":"Countdown","position_x":0.15,"position_y":0.32,"width":0.7,"height":0.3,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"target":"2026-12-12T18:00:00","timezone":"device","label":"Doors open in","show_days":true,"show_seconds":true,"finished_text":"It''s time!","font_family":"Poppins","font_size":96,"color":"#FFFFFF","accent_color":"#008C86"}},{"widget_type":"text","widget_name":"Details","position_x":0.05,"position_y":0.72,"width":0.65,"height":0.18,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"text":"12 December · 6 PM\\nMain Atrium · Live music & giveaways","spans":null,"font_family":"Poppins","font_size":40,"font_weight":400,"italic":false,"underline":false,"color":"#FFFFFF","background_color":null,"align":"left","vertical_align":"top","line_height":1.4,"letter_spacing":0,"text_direction":"ltr","padding":0,"border_radius":0,"opacity":1,"animation":"none","animation_duration_ms":600}},{"widget_type":"qr_code","widget_name":"RSVP","position_x":0.78,"position_y":0.64,"width":0.17,"height":0.3,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"data":"https://example.com/rsvp","foreground":"#202124","background":"#FFFFFF","label":"RSVP","label_color":"#FFFFFF","error_correction":"M","padding":16,"border_radius":16}}]}', 'event,countdown,launch', 0, 0, NULL, 1, 15, 'active'),
(16, 7, 'event_poster_p', 'Event Poster Portrait', 'Image-led event poster with date and QR.', 'portrait', 1080, 1920, NULL, '{"schema_version":1,"canvas":{"orientation":"portrait","width":1080,"height":1920},"background":{"type":"color","value":"#17191C","media_id":null,"config":{"opacity":1}},"widgets":[{"widget_type":"image","widget_name":"Poster image","position_x":0,"position_y":0,"width":1,"height":0.5,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"media_id":null,"fit":"cover","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":null,"shadow_blur":30,"shadow_offset_x":0,"shadow_offset_y":18,"animation":"none","animation_duration_ms":600,"placeholder":"Event photo"}},{"widget_type":"heading","widget_name":"Title","position_x":0.06,"position_y":0.53,"width":0.88,"height":0.1,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"text":"Jazz Night","font_family":"Poppins","font_size":130,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"center","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"text","widget_name":"Date","position_x":0.06,"position_y":0.64,"width":0.88,"height":0.1,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"text":"Every Friday · 8 PM\\nRooftop Terrace","spans":null,"font_family":"Poppins","font_size":48,"font_weight":400,"italic":false,"underline":false,"color":"#E5F5F3","background_color":null,"align":"center","vertical_align":"top","line_height":1.4,"letter_spacing":0,"text_direction":"ltr","padding":0,"border_radius":0,"opacity":1,"animation":"none","animation_duration_ms":600}},{"widget_type":"qr_code","widget_name":"Tickets","position_x":0.33,"position_y":0.78,"width":0.34,"height":0.18,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"data":"https://example.com/tickets","foreground":"#202124","background":"#FFFFFF","label":"Book a table","label_color":"#FFFFFF","error_correction":"M","padding":16,"border_radius":16}}]}', 'poster,event,portrait', 0, 0, NULL, 1, 16, 'active'),
(17, 8, 'community_times_p', 'Community Times', 'Daily times board with clock and inspirational quote.', 'portrait', 1080, 1920, NULL, '{"schema_version":1,"canvas":{"orientation":"portrait","width":1080,"height":1920},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":180,"colors":["#006B66","#17191C"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"clock","widget_name":"Clock","position_x":0.06,"position_y":0.03,"width":0.88,"height":0.14,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"style":"digital","design":"minimal","format":"24h","show_seconds":false,"show_date":true,"show_day":true,"date_format":"EEEE, d MMMM yyyy","timezone":"device","font_family":"Poppins","font_size":150,"font_weight":600,"color":"#FFFFFF","accent_color":"#008C86","align":"center"}},{"widget_type":"daily_schedule","widget_name":"Times","position_x":0.06,"position_y":0.2,"width":0.88,"height":0.52,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"title":"Daily Times","items":[{"start":"05:10","end":"05:40","title":"Morning","subtitle":""},{"start":"12:30","end":"13:00","title":"Midday","subtitle":""},{"start":"15:45","end":"16:15","title":"Afternoon","subtitle":""},{"start":"18:20","end":"18:50","title":"Evening","subtitle":""},{"start":"19:45","end":"20:15","title":"Night","subtitle":""}],"highlight_current":true,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","background_color":"#202124CC","border_radius":24}},{"widget_type":"quote","widget_name":"Quote","position_x":0.06,"position_y":0.76,"width":0.88,"height":0.18,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"quotes":[{"text":"Kindness is a language everyone understands.","author":""}],"mode":"rotate","rotate_seconds":15,"font_family":"Playfair Display","font_size":44,"color":"#FFFFFF","accent_color":"#008C86","align":"center"}}]}', 'prayer,community,times', 0, 0, NULL, 1, 17, 'active'),
(18, 9, 'salon_services_p', 'Salon Services', 'Service menu with photo for beauty salons.', 'portrait', 1080, 1920, NULL, '{"schema_version":1,"canvas":{"orientation":"portrait","width":1080,"height":1920},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":180,"colors":["#2A2D31","#17191C"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"image","widget_name":"Photo","position_x":0,"position_y":0,"width":1,"height":0.32,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"media_id":null,"fit":"cover","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":null,"shadow_blur":30,"shadow_offset_x":0,"shadow_offset_y":18,"animation":"none","animation_duration_ms":600,"placeholder":"Salon photo"}},{"widget_type":"heading","widget_name":"Title","position_x":0.06,"position_y":0.34,"width":0.88,"height":0.07,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"text":"Our Services","font_family":"Playfair Display","font_size":96,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"center","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"price_list","widget_name":"Services","position_x":0.06,"position_y":0.43,"width":0.88,"height":0.46,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"title":"","currency":"$","items":[{"name":"Haircut & Style","price":"35","note":"45 min"},{"name":"Colour","price":"80","note":"from"},{"name":"Manicure","price":"25","note":""},{"name":"Facial","price":"60","note":"60 min"}],"font_family":"Poppins","title_color":"#FFFFFF","item_color":"#FFFFFF","price_color":"#008C86","background_color":"#202124CC","border_radius":24}},{"widget_type":"contact_info","widget_name":"Book","position_x":0.06,"position_y":0.9,"width":0.88,"height":0.08,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"title":"","phone":"Book: +1 555 0144","email":"","website":"","address":"","show_icons":true,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","background_color":null}}]}', 'salon,beauty,price-list', 0, 0, NULL, 1, 18, 'active'),
(19, 10, 'gym_classes_l', 'Gym Class Schedule', 'Class timetable with motivation and clock.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"color","value":"#17191C","media_id":null,"config":{"opacity":1}},"widgets":[{"widget_type":"heading","widget_name":"Title","position_x":0.04,"position_y":0.05,"width":0.55,"height":0.12,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"text":"TODAY''S CLASSES","font_family":"Poppins","font_size":80,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"left","vertical_align":"center","background_color":null,"letter_spacing":4,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"clock","widget_name":"Clock","position_x":0.68,"position_y":0.04,"width":0.28,"height":0.15,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"style":"digital","design":"minimal","format":"24h","show_seconds":false,"show_date":true,"show_day":true,"date_format":"EEEE, d MMMM yyyy","timezone":"device","font_family":"Poppins","font_size":72,"font_weight":600,"color":"#008C86","accent_color":"#008C86","align":"right"}},{"widget_type":"daily_schedule","widget_name":"Classes","position_x":0.04,"position_y":0.22,"width":0.56,"height":0.72,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"title":"","items":[{"start":"07:00","end":"08:00","title":"HIIT","subtitle":"Studio A · Coach Mia"},{"start":"12:00","end":"12:45","title":"Spin","subtitle":"Studio B · Coach Leo"},{"start":"18:00","end":"19:00","title":"Yoga Flow","subtitle":"Studio A · Coach Ana"},{"start":"19:15","end":"20:00","title":"Boxing","subtitle":"Ring · Coach Sam"}],"highlight_current":true,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","background_color":"#202124CC","border_radius":24}},{"widget_type":"shape","widget_name":"Panel","position_x":0.63,"position_y":0.22,"width":0.33,"height":0.72,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"shape":"rectangle","fill_color":"#008C86","gradient":null,"border_color":null,"border_width":0,"border_radius":32,"opacity":1,"shadow":false,"shadow_color":"#00000055","shadow_blur":30,"shadow_offset_x":0,"shadow_offset_y":12}},{"widget_type":"daily_message","widget_name":"Motivation","position_x":0.65,"position_y":0.3,"width":0.29,"height":0.56,"rotation":0,"z_index":5,"is_locked":false,"is_visible":true,"configuration":{"messages":["Every day is a fresh start.","Small steps, big results.","Make today count."],"mode":"daily","font_family":"Poppins","font_size":56,"font_weight":700,"color":"#FFFFFF","align":"center"}}]}', 'gym,fitness,classes', 0, 0, NULL, 1, 19, 'active'),
(20, 11, 'real_estate_listing_l', 'Property Listing', 'Photo carousel with price, features and agent contact.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"color","value":"#17191C","media_id":null,"config":{"opacity":1}},"widgets":[{"widget_type":"image_carousel","widget_name":"Photos","position_x":0,"position_y":0,"width":0.6,"height":1,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"items":[],"fit":"cover","default_duration":5,"transition":"fade","transition_ms":800,"loop":true,"pause_ms":0,"shuffle":false,"border_radius":0}},{"widget_type":"heading","widget_name":"Price","position_x":0.64,"position_y":0.08,"width":0.32,"height":0.12,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"text":"$ 685,000","font_family":"Poppins","font_size":88,"font_weight":700,"italic":false,"color":"#008C86","align":"left","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"heading","widget_name":"Title","position_x":0.64,"position_y":0.21,"width":0.32,"height":0.1,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"text":"Modern 3-Bed Villa","font_family":"Poppins","font_size":52,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"left","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":800}},{"widget_type":"text","widget_name":"Features","position_x":0.64,"position_y":0.33,"width":0.32,"height":0.26,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"text":"• 3 bedrooms · 2 baths\\n• 210 m² · private garden\\n• 5 min to city centre","spans":null,"font_family":"Poppins","font_size":34,"font_weight":400,"italic":false,"underline":false,"color":"#FFFFFF","background_color":null,"align":"left","vertical_align":"top","line_height":1.4,"letter_spacing":0,"text_direction":"ltr","padding":0,"border_radius":0,"opacity":1,"animation":"none","animation_duration_ms":600}},{"widget_type":"contact_info","widget_name":"Agent","position_x":0.64,"position_y":0.62,"width":0.2,"height":0.32,"rotation":0,"z_index":5,"is_locked":false,"is_visible":true,"configuration":{"title":"Your agent","phone":"+1 555 0100","email":"hello@example.com","website":"","address":"","show_icons":true,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","background_color":null}},{"widget_type":"qr_code","widget_name":"Tour QR","position_x":0.85,"position_y":0.66,"width":0.12,"height":0.24,"rotation":0,"z_index":6,"is_locked":false,"is_visible":true,"configuration":{"data":"https://example.com/tour","foreground":"#202124","background":"#FFFFFF","label":"3D tour","label_color":"#FFFFFF","error_correction":"M","padding":8,"border_radius":16}}]}', 'property,listing,carousel', 1, 0, NULL, 1, 20, 'active'),
(21, 12, 'minimal_clock_l', 'Minimal Clock', 'Large typographic clock with date.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"color","value":"#17191C","media_id":null,"config":{"opacity":1}},"widgets":[{"widget_type":"clock","widget_name":"Clock","position_x":0.1,"position_y":0.25,"width":0.8,"height":0.5,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"style":"digital","design":"minimal","format":"24h","show_seconds":false,"show_date":true,"show_day":true,"date_format":"EEEE · d MMMM","timezone":"device","font_family":"Poppins","font_size":300,"font_weight":300,"color":"#FFFFFF","accent_color":"#008C86","align":"center"}}]}', 'clock,minimal,date', 0, 0, NULL, 1, 21, 'active'),
(22, 12, 'minimal_analog_s', 'Analog Clock Square', 'Analog clock for square displays.', 'square', 1080, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"square","width":1080,"height":1080},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":135,"colors":["#202124","#17191C"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"clock","widget_name":"Analog clock","position_x":0.15,"position_y":0.1,"width":0.7,"height":0.7,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"style":"analog","design":"minimal","format":"24h","show_seconds":false,"show_date":false,"show_day":true,"date_format":"EEEE, d MMMM yyyy","timezone":"device","font_family":"Poppins","font_size":120,"font_weight":600,"color":"#FFFFFF","accent_color":"#008C86","align":"center"}},{"widget_type":"text","widget_name":"Date","position_x":0.1,"position_y":0.82,"width":0.8,"height":0.1,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"text":"Good day","spans":null,"font_family":"Poppins","font_size":40,"font_weight":400,"italic":false,"underline":false,"color":"#858B93","background_color":null,"align":"center","vertical_align":"top","line_height":1.4,"letter_spacing":0,"text_direction":"ltr","padding":0,"border_radius":0,"opacity":1,"animation":"none","animation_duration_ms":600}}]}', 'analog,clock,square', 0, 0, NULL, 1, 22, 'active'),
(23, 12, 'minimal_fullscreen_image_l', 'Full-screen Image', 'One edge-to-edge image.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"color","value":"#000000","media_id":null,"config":{"opacity":1}},"widgets":[{"widget_type":"image","widget_name":"Image","position_x":0,"position_y":0,"width":1,"height":1,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"media_id":null,"fit":"cover","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":null,"shadow_blur":30,"shadow_offset_x":0,"shadow_offset_y":18,"animation":"none","animation_duration_ms":600,"placeholder":"Full-screen image"}}]}', 'image,fullscreen,poster', 0, 0, NULL, 1, 23, 'active'),
(24, 12, 'minimal_quote_p', 'Typographic Quote', 'Elegant quote on soft gradient.', 'portrait', 1080, 1920, NULL, '{"schema_version":1,"canvas":{"orientation":"portrait","width":1080,"height":1920},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":180,"colors":["#E5F5F3","#FFFFFF"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"quote","widget_name":"Quote","position_x":0.08,"position_y":0.3,"width":0.84,"height":0.4,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"quotes":[{"text":"Simplicity is the ultimate sophistication.","author":"Leonardo da Vinci"}],"mode":"rotate","rotate_seconds":15,"font_family":"Playfair Display","font_size":80,"color":"#202124","accent_color":"#008C86","align":"center"}}]}', 'quote,typography', 0, 0, NULL, 1, 24, 'active'),
(25, 13, 'news_dashboard_l', 'News Dashboard', 'Headlines, weather, clock and ticker.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"color","value":"#17191C","media_id":null,"config":{"opacity":1}},"widgets":[{"widget_type":"rss_feed","widget_name":"Headlines","position_x":0.03,"position_y":0.05,"width":0.62,"height":0.82,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"url":"https://feeds.bbci.co.uk/news/rss.xml","max_items":10,"rotate_seconds":8,"show_image":true,"show_source":true,"refresh_minutes":15,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","background_color":"#202124CC","border_radius":24}},{"widget_type":"clock","widget_name":"Clock","position_x":0.68,"position_y":0.05,"width":0.29,"height":0.2,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"style":"digital","design":"minimal","format":"24h","show_seconds":false,"show_date":true,"show_day":true,"date_format":"EEEE, d MMMM yyyy","timezone":"device","font_family":"Poppins","font_size":90,"font_weight":600,"color":"#FFFFFF","accent_color":"#008C86","align":"center"}},{"widget_type":"weather","widget_name":"Weather","position_x":0.68,"position_y":0.3,"width":0.29,"height":0.57,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"provider":"open_meteo","location_name":"Dubai","latitude":25.2048,"longitude":55.2708,"units":"metric","show_forecast":true,"forecast_days":3,"show_humidity":true,"show_wind":true,"refresh_minutes":30,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","background_color":"#202124","border_radius":24}},{"widget_type":"ticker","widget_name":"Ticker","position_x":0,"position_y":0.91,"width":1,"height":0.09,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"messages":["Stay informed","Updated every 15 minutes"],"direction":"left","speed":120,"font_family":"Poppins","font_size":42,"font_weight":600,"color":"#FFFFFF","background_color":"#008C86","separator":"•","gap":80,"loop":true}}]}', 'news,rss,weather', 1, 0, NULL, 1, 25, 'active'),
(26, 13, 'weather_clock_p', 'Weather & Clock Portrait', 'Clock, date and forecast stacked.', 'portrait', 1080, 1920, NULL, '{"schema_version":1,"canvas":{"orientation":"portrait","width":1080,"height":1920},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":180,"colors":["#008C86","#17191C"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"clock","widget_name":"Clock","position_x":0.06,"position_y":0.08,"width":0.88,"height":0.25,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"style":"digital","design":"minimal","format":"24h","show_seconds":false,"show_date":true,"show_day":true,"date_format":"EEEE, d MMMM yyyy","timezone":"device","font_family":"Poppins","font_size":200,"font_weight":600,"color":"#FFFFFF","accent_color":"#008C86","align":"center"}},{"widget_type":"weather","widget_name":"Weather","position_x":0.06,"position_y":0.4,"width":0.88,"height":0.4,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"provider":"open_meteo","location_name":"Dubai","latitude":25.2048,"longitude":55.2708,"units":"metric","show_forecast":true,"forecast_days":5,"show_humidity":true,"show_wind":true,"refresh_minutes":30,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","background_color":null,"border_radius":24}},{"widget_type":"world_clock","widget_name":"World clock","position_x":0.06,"position_y":0.84,"width":0.88,"height":0.12,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"zones":[{"label":"London","timezone":"Europe/London"},{"label":"Dubai","timezone":"Asia/Dubai"},{"label":"New York","timezone":"America/New_York"}],"format":"24h","font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86"}}]}', 'weather,clock,portrait', 0, 0, NULL, 1, 26, 'active'),
(27, 2, 'menu_fresh_feature_l', 'Fresh Menu · Feature Dish', 'Hero dish with handwritten title, description and round price badge.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"image","value":"6","media_id":6,"config":{"fit":"cover","position":"center","opacity":1,"blur":0,"overlay_color":"#000000","overlay_opacity":0}},"widgets":[{"widget_type":"heading","widget_name":"Brand","position_x":0.06,"position_y":0.07,"width":0.16,"height":0.13,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"text":"ORGANIC\\nFOOD","font_family":"Amatic SC","font_size":54,"font_weight":700,"italic":false,"color":"#222222","align":"left","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":0.9,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"slide_up","animation_duration_ms":850,"animation_delay_ms":150,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"heading","widget_name":"Dish name","position_x":0.06,"position_y":0.25,"width":0.36,"height":0.3,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"text":"SUMMER\\nBREEZE","font_family":"Amatic SC","font_size":170,"font_weight":700,"italic":false,"color":"#222222","align":"left","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":0.92,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"slide_up","animation_duration_ms":850,"animation_delay_ms":930,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"text","widget_name":"Description","position_x":0.06,"position_y":0.57,"width":0.27,"height":0.13,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"text":"Lettuce, Parmesan cheese,\\nCrisp croutons, Caesar salad","spans":null,"font_family":"Poppins","font_size":30,"font_weight":400,"italic":false,"underline":false,"color":"#444444","background_color":null,"align":"left","vertical_align":"top","line_height":1.35,"letter_spacing":0,"text_direction":"ltr","padding":0,"border_radius":0,"opacity":1,"animation":"slide_up","animation_duration_ms":850,"animation_delay_ms":1190,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"text","widget_name":"Weight","position_x":0.06,"position_y":0.72,"width":0.1,"height":0.06,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"text":"300g","spans":null,"font_family":"Poppins","font_size":30,"font_weight":700,"italic":false,"underline":false,"color":"#444444","background_color":null,"align":"left","vertical_align":"top","line_height":1.35,"letter_spacing":0,"text_direction":"ltr","padding":0,"border_radius":0,"opacity":1,"animation":"slide_up","animation_duration_ms":850,"animation_delay_ms":1970,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"image","widget_name":"Tomato","position_x":0.34,"position_y":0.03,"width":0.07,"height":0.125,"rotation":0,"z_index":5,"is_locked":false,"is_visible":true,"configuration":{"media_id":14,"fit":"contain","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":"#00000030","shadow_blur":16,"shadow_offset_x":0,"shadow_offset_y":8,"animation":"zoom_in","animation_duration_ms":850,"placeholder":"Image","animation_delay_ms":410,"animation_replay_seconds":15,"loop_animation":"sway","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"image","widget_name":"Basil","position_x":0.86,"position_y":0.68,"width":0.1,"height":0.18,"rotation":20,"z_index":5,"is_locked":false,"is_visible":true,"configuration":{"media_id":15,"fit":"contain","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":"#00000030","shadow_blur":16,"shadow_offset_x":0,"shadow_offset_y":8,"animation":"zoom_in","animation_duration_ms":850,"placeholder":"Image","animation_delay_ms":2230,"animation_replay_seconds":15,"loop_animation":"sway","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"image","widget_name":"Dish photo","position_x":0.43,"position_y":0.04,"width":0.5,"height":0.89,"rotation":0,"z_index":6,"is_locked":false,"is_visible":true,"configuration":{"media_id":7,"fit":"contain","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":"#00000040","shadow_blur":40,"shadow_offset_x":0,"shadow_offset_y":24,"animation":"zoom_in","animation_duration_ms":850,"placeholder":"Image","animation_delay_ms":670,"animation_replay_seconds":15,"loop_animation":"float","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"shape","widget_name":"Price badge","position_x":0.36,"position_y":0.6,"width":0.14,"height":0.248889,"rotation":0,"z_index":8,"is_locked":false,"is_visible":true,"configuration":{"shape":"circle","fill_color":"#F07B1F","gradient":null,"border_color":null,"border_width":0,"border_radius":24,"opacity":1,"shadow":true,"shadow_color":"#00000055","shadow_blur":28,"shadow_offset_x":0,"shadow_offset_y":14,"animation":"pop","animation_duration_ms":850,"animation_delay_ms":1450,"animation_replay_seconds":15,"loop_animation":"pulse","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"heading","widget_name":"Price","position_x":0.36,"position_y":0.6,"width":0.14,"height":0.248889,"rotation":-8,"z_index":9,"is_locked":false,"is_visible":true,"configuration":{"text":"9.25","font_family":"Poppins","font_size":96,"font_weight":800,"italic":false,"color":"#FFFFFF","align":"center","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"slide_up","animation_duration_ms":850,"animation_delay_ms":1710,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}}]}', 'menu,food,salad,price,badge,restaurant', 0, 0, NULL, 1, -73, 'active'),
(28, 14, 'menu_fresh_pricelist_l', 'Fresh Menu · Price List', 'Three menu sections with green headings, red prices and food accents.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"image","value":"6","media_id":6,"config":{"fit":"cover","position":"center","opacity":1,"blur":0,"overlay_color":"#000000","overlay_opacity":0}},"widgets":[{"widget_type":"image","widget_name":"Pasta","position_x":-0.04,"position_y":-0.12,"width":0.2,"height":0.36,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"media_id":8,"fit":"contain","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":"#00000040","shadow_blur":40,"shadow_offset_x":0,"shadow_offset_y":24,"animation":"zoom_in","animation_duration_ms":850,"placeholder":"Image","animation_delay_ms":150,"animation_replay_seconds":15,"loop_animation":"float","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"image","widget_name":"Kiwi","position_x":0.47,"position_y":0.02,"width":0.06,"height":0.11,"rotation":10,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"media_id":16,"fit":"contain","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":"#00000030","shadow_blur":16,"shadow_offset_x":0,"shadow_offset_y":8,"animation":"zoom_in","animation_duration_ms":850,"placeholder":"Image","animation_delay_ms":410,"animation_replay_seconds":15,"loop_animation":"sway","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"image","widget_name":"Basil","position_x":0.42,"position_y":0.78,"width":0.08,"height":0.14,"rotation":-30,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"media_id":15,"fit":"contain","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":"#00000030","shadow_blur":16,"shadow_offset_x":0,"shadow_offset_y":8,"animation":"zoom_in","animation_duration_ms":850,"placeholder":"Image","animation_delay_ms":1710,"animation_replay_seconds":15,"loop_animation":"sway","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"image","widget_name":"Fruit bowl","position_x":0.84,"position_y":0.66,"width":0.18,"height":0.32,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"media_id":9,"fit":"contain","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":"#00000040","shadow_blur":40,"shadow_offset_x":0,"shadow_offset_y":24,"animation":"zoom_in","animation_duration_ms":850,"placeholder":"Image","animation_delay_ms":1450,"animation_replay_seconds":15,"loop_animation":"float","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"menu_board","widget_name":"Second courses","position_x":0.05,"position_y":0.3,"width":0.3,"height":0.66,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"title":"","currency":"","columns":1,"sections":[{"name":"Second courses","items":[{"name":"Aila Puttanesca","description":"Lettuce, Parmesan cheese, croutons","price":"12.55","tags":[]},{"name":"Cabbage Steak","description":"Lettuce, Parmesan cheese, croutons","price":"12.55","tags":[]},{"name":"Marinated Summer Squash","description":"Lettuce, Parmesan cheese, croutons","price":"12.55","tags":[]}]}],"font_family":"Poppins","title_color":"#FFFFFF","section_color":"#3BA935","item_color":"#222222","description_color":"#666666","price_color":"#E2462B","background_color":null,"border_radius":0,"animation":"fade_in","animation_duration_ms":850,"animation_delay_ms":1190,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"menu_board","widget_name":"Salads","position_x":0.38,"position_y":0.12,"width":0.27,"height":0.84,"rotation":0,"z_index":5,"is_locked":false,"is_visible":true,"configuration":{"title":"","currency":"","columns":1,"sections":[{"name":"Salads","items":[{"name":"Caesar","description":"Lettuce, Parmesan cheese, croutons","price":"12.55","tags":[]},{"name":"Summer Breeze","description":"Lettuce, Parmesan cheese, croutons","price":"12.55","tags":[]},{"name":"Tuna Vegetable","description":"Lettuce, Parmesan cheese, croutons","price":"12.55","tags":[]},{"name":"Leopold","description":"Lettuce, Parmesan cheese, croutons","price":"12.55","tags":[]},{"name":"Portobello","description":"Lettuce, Parmesan cheese, croutons","price":"12.55","tags":[]}]}],"font_family":"Poppins","title_color":"#FFFFFF","section_color":"#3BA935","item_color":"#222222","description_color":"#666666","price_color":"#E2462B","background_color":null,"border_radius":0,"animation":"fade_in","animation_duration_ms":850,"animation_delay_ms":670,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"menu_board","widget_name":"Drinks","position_x":0.68,"position_y":0.12,"width":0.27,"height":0.54,"rotation":0,"z_index":6,"is_locked":false,"is_visible":true,"configuration":{"title":"","currency":"","columns":1,"sections":[{"name":"Drinks","items":[{"name":"Ice tea","description":"","price":"12.55","tags":[]},{"name":"Espresso","description":"","price":"12.55","tags":[]},{"name":"Fruit juices assorted","description":"","price":"12.55","tags":[]},{"name":"Mojito","description":"","price":"12.55","tags":[]},{"name":"Cola Zero","description":"","price":"12.55","tags":[]}]}],"font_family":"Poppins","title_color":"#FFFFFF","section_color":"#3BA935","item_color":"#222222","description_color":"#666666","price_color":"#E2462B","background_color":null,"border_radius":0,"animation":"fade_in","animation_duration_ms":850,"animation_delay_ms":930,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}}]}', 'menu,price list,drinks,salads,restaurant,board', 0, 0, NULL, 1, -72, 'active'),
(29, 2, 'menu_fresh_duo_l', 'Fresh Menu · Two Dishes', 'Two featured dishes with names, details and colour price badges.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"image","value":"6","media_id":6,"config":{"fit":"cover","position":"center","opacity":1,"blur":0,"overlay_color":"#000000","overlay_opacity":0}},"widgets":[{"widget_type":"heading","widget_name":"Dish 1 name","position_x":0.05,"position_y":0.08,"width":0.3,"height":0.2,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"text":"SALAD\\nSLICED MIX","font_family":"Amatic SC","font_size":96,"font_weight":700,"italic":false,"color":"#222222","align":"left","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":0.92,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"slide_up","animation_duration_ms":850,"animation_delay_ms":410,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"text","widget_name":"Dish 1 details","position_x":0.05,"position_y":0.29,"width":0.3,"height":0.12,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"text":"Lettuce, Parmesan cheese,\\nCrisp croutons, Caesar salad","spans":null,"font_family":"Poppins","font_size":30,"font_weight":400,"italic":false,"underline":false,"color":"#444444","background_color":null,"align":"left","vertical_align":"top","line_height":1.35,"letter_spacing":0,"text_direction":"ltr","padding":0,"border_radius":0,"opacity":1,"animation":"slide_up","animation_duration_ms":850,"animation_delay_ms":930,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"text","widget_name":"Dish 1 weight","position_x":0.05,"position_y":0.42,"width":0.3,"height":0.06,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"text":"300g","spans":null,"font_family":"Poppins","font_size":30,"font_weight":700,"italic":false,"underline":false,"color":"#444444","background_color":null,"align":"left","vertical_align":"top","line_height":1.35,"letter_spacing":0,"text_direction":"ltr","padding":0,"border_radius":0,"opacity":1,"animation":"slide_up","animation_duration_ms":850,"animation_delay_ms":1190,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"image","widget_name":"Dish 1 photo","position_x":0.24,"position_y":0.4,"width":0.34,"height":0.6,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"media_id":7,"fit":"contain","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":"#00000040","shadow_blur":40,"shadow_offset_x":0,"shadow_offset_y":24,"animation":"zoom_in","animation_duration_ms":850,"placeholder":"Image","animation_delay_ms":1450,"animation_replay_seconds":15,"loop_animation":"float","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"image","widget_name":"Dish 2 photo","position_x":0.6,"position_y":0.02,"width":0.32,"height":0.57,"rotation":0,"z_index":5,"is_locked":false,"is_visible":true,"configuration":{"media_id":8,"fit":"contain","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":"#00000040","shadow_blur":40,"shadow_offset_x":0,"shadow_offset_y":24,"animation":"zoom_in","animation_duration_ms":850,"placeholder":"Image","animation_delay_ms":150,"animation_replay_seconds":15,"loop_animation":"float","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"heading","widget_name":"Dish 2 name","position_x":0.64,"position_y":0.6,"width":0.32,"height":0.2,"rotation":0,"z_index":6,"is_locked":false,"is_visible":true,"configuration":{"text":"BOLOGNESE\\nPASTA","font_family":"Amatic SC","font_size":96,"font_weight":700,"italic":false,"color":"#222222","align":"left","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":0.92,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"slide_up","animation_duration_ms":850,"animation_delay_ms":3010,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"text","widget_name":"Dish 2 details","position_x":0.64,"position_y":0.8,"width":0.32,"height":0.1,"rotation":0,"z_index":7,"is_locked":false,"is_visible":true,"configuration":{"text":"Lettuce, Parmesan cheese,\\nCrisp croutons, Caesar salad","spans":null,"font_family":"Poppins","font_size":30,"font_weight":400,"italic":false,"underline":false,"color":"#444444","background_color":null,"align":"left","vertical_align":"top","line_height":1.35,"letter_spacing":0,"text_direction":"ltr","padding":0,"border_radius":0,"opacity":1,"animation":"slide_up","animation_duration_ms":850,"animation_delay_ms":3270,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"text","widget_name":"Dish 2 weight","position_x":0.64,"position_y":0.9,"width":0.32,"height":0.06,"rotation":0,"z_index":8,"is_locked":false,"is_visible":true,"configuration":{"text":"300g","spans":null,"font_family":"Poppins","font_size":30,"font_weight":700,"italic":false,"underline":false,"color":"#444444","background_color":null,"align":"left","vertical_align":"top","line_height":1.35,"letter_spacing":0,"text_direction":"ltr","padding":0,"border_radius":0,"opacity":1,"animation":"slide_up","animation_duration_ms":850,"animation_delay_ms":3530,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"image","widget_name":"Tomato","position_x":0.58,"position_y":0.62,"width":0.05,"height":0.09,"rotation":0,"z_index":9,"is_locked":false,"is_visible":true,"configuration":{"media_id":14,"fit":"contain","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":"#00000030","shadow_blur":16,"shadow_offset_x":0,"shadow_offset_y":8,"animation":"zoom_in","animation_duration_ms":850,"placeholder":"Image","animation_delay_ms":2750,"animation_replay_seconds":15,"loop_animation":"sway","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"image","widget_name":"Basil","position_x":0.51,"position_y":0.18,"width":0.08,"height":0.14,"rotation":40,"z_index":9,"is_locked":false,"is_visible":true,"configuration":{"media_id":15,"fit":"contain","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":"#00000030","shadow_blur":16,"shadow_offset_x":0,"shadow_offset_y":8,"animation":"zoom_in","animation_duration_ms":850,"placeholder":"Image","animation_delay_ms":670,"animation_replay_seconds":15,"loop_animation":"sway","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"shape","widget_name":"Price badge","position_x":0.22,"position_y":0.52,"width":0.11,"height":0.195556,"rotation":0,"z_index":10,"is_locked":false,"is_visible":true,"configuration":{"shape":"circle","fill_color":"#F07B1F","gradient":null,"border_color":null,"border_width":0,"border_radius":24,"opacity":1,"shadow":true,"shadow_color":"#00000055","shadow_blur":28,"shadow_offset_x":0,"shadow_offset_y":14,"animation":"pop","animation_duration_ms":850,"animation_delay_ms":2230,"animation_replay_seconds":15,"loop_animation":"pulse","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"heading","widget_name":"Price","position_x":0.22,"position_y":0.52,"width":0.11,"height":0.195556,"rotation":-8,"z_index":11,"is_locked":false,"is_visible":true,"configuration":{"text":"9.25","font_family":"Poppins","font_size":96,"font_weight":800,"italic":false,"color":"#FFFFFF","align":"center","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"slide_up","animation_duration_ms":850,"animation_delay_ms":2490,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"shape","widget_name":"Price badge","position_x":0.86,"position_y":0.38,"width":0.11,"height":0.195556,"rotation":0,"z_index":12,"is_locked":false,"is_visible":true,"configuration":{"shape":"circle","fill_color":"#2DB842","gradient":null,"border_color":null,"border_width":0,"border_radius":24,"opacity":1,"shadow":true,"shadow_color":"#00000055","shadow_blur":28,"shadow_offset_x":0,"shadow_offset_y":14,"animation":"pop","animation_duration_ms":850,"animation_delay_ms":1710,"animation_replay_seconds":15,"loop_animation":"pulse","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"heading","widget_name":"Price","position_x":0.86,"position_y":0.38,"width":0.11,"height":0.195556,"rotation":-8,"z_index":13,"is_locked":false,"is_visible":true,"configuration":{"text":"9.25","font_family":"Poppins","font_size":96,"font_weight":800,"italic":false,"color":"#FFFFFF","align":"center","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"slide_up","animation_duration_ms":850,"animation_delay_ms":1970,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}}]}', 'menu,pasta,salad,badge,restaurant', 0, 0, NULL, 1, -71, 'active'),
(30, 2, 'menu_combo_deal_p', 'Combo Deal Poster', 'Bold portrait promo with price banner and burger.', 'portrait', 1080, 1920, NULL, '{"schema_version":1,"canvas":{"orientation":"portrait","width":1080,"height":1920},"background":{"type":"image","value":"18","media_id":18,"config":{"fit":"cover","position":"center","opacity":1,"blur":0,"overlay_color":"#000000","overlay_opacity":0}},"widgets":[{"widget_type":"shape","widget_name":"Banner","position_x":-0.05,"position_y":0.06,"width":0.75,"height":0.1,"rotation":-6,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"shape":"rectangle","fill_color":"#D62828","gradient":null,"border_color":null,"border_width":0,"border_radius":0,"opacity":1,"shadow":true,"shadow_color":"#00000055","shadow_blur":20,"shadow_offset_x":0,"shadow_offset_y":10,"animation":"pop","animation_duration_ms":700,"animation_delay_ms":150,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"heading","widget_name":"Banner text","position_x":0,"position_y":0.065,"width":0.66,"height":0.09,"rotation":-6,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"text":"COMBO","font_family":"Bebas Neue","font_size":150,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"center","vertical_align":"center","background_color":null,"letter_spacing":6,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"bounce_in","animation_duration_ms":700,"animation_delay_ms":330,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"heading","widget_name":"Price","position_x":0.08,"position_y":0.18,"width":0.84,"height":0.13,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"text":"$3.29","font_family":"Bebas Neue","font_size":260,"font_weight":700,"italic":false,"color":"#1B1B1B","align":"center","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"shadow","effect_color":"#FFFFFF99","effect_blur":0,"effect_offset_y":6,"padding":0,"border_radius":0,"opacity":1,"animation":"bounce_in","animation_duration_ms":700,"animation_delay_ms":510,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"image","widget_name":"Burger","position_x":0.03,"position_y":0.33,"width":0.94,"height":0.53,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"media_id":11,"fit":"contain","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":"#00000040","shadow_blur":40,"shadow_offset_x":0,"shadow_offset_y":24,"animation":"pop","animation_duration_ms":700,"placeholder":"Image","animation_delay_ms":690,"animation_replay_seconds":15,"loop_animation":"bounce","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"shape","widget_name":"Footer","position_x":0,"position_y":0.88,"width":1,"height":0.12,"rotation":0,"z_index":5,"is_locked":false,"is_visible":true,"configuration":{"shape":"rectangle","fill_color":"#1B1B1B","gradient":null,"border_color":null,"border_width":0,"border_radius":0,"opacity":1,"shadow":false,"shadow_color":"#00000055","shadow_blur":30,"shadow_offset_x":0,"shadow_offset_y":12,"animation":"pop","animation_duration_ms":700,"animation_delay_ms":870,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"heading","widget_name":"Footer text","position_x":0.05,"position_y":0.89,"width":0.9,"height":0.1,"rotation":0,"z_index":6,"is_locked":false,"is_visible":true,"configuration":{"text":"BURGER + FRIES + DRINK","font_family":"Bebas Neue","font_size":96,"font_weight":700,"italic":false,"color":"#FFC928","align":"center","vertical_align":"center","background_color":null,"letter_spacing":4,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"bounce_in","animation_duration_ms":700,"animation_delay_ms":1050,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}}]}', 'combo,burger,fast food,promo,portrait,price', 0, 0, NULL, 1, -70, 'active'),
(31, 2, 'menu_steakhouse_l', 'Steakhouse Dark Menu', 'Dark slate menu with hero steak, gold prices and specials.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"image","value":"17","media_id":17,"config":{"fit":"cover","position":"center","opacity":1,"blur":0,"overlay_color":"#000000","overlay_opacity":0}},"widgets":[{"widget_type":"image","widget_name":"Steak photo","position_x":0,"position_y":0.08,"width":0.5,"height":0.89,"rotation":-6,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"media_id":10,"fit":"contain","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":"#00000040","shadow_blur":40,"shadow_offset_x":0,"shadow_offset_y":24,"animation":"blur_in","animation_duration_ms":1200,"placeholder":"Image","animation_delay_ms":150,"animation_replay_seconds":15,"loop_animation":"float","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"heading","widget_name":"Title","position_x":0.52,"position_y":0.06,"width":0.44,"height":0.16,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"text":"THE GRILL","font_family":"Bebas Neue","font_size":150,"font_weight":700,"italic":false,"color":"#FFFFFF","align":"left","vertical_align":"center","background_color":null,"letter_spacing":10,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"wipe_right","animation_duration_ms":1200,"animation_delay_ms":1350,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"shape","widget_name":"Rule","position_x":0.525,"position_y":0.22,"width":0.1,"height":0.008,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"shape":"rectangle","fill_color":"#C9A24B","gradient":null,"border_color":null,"border_width":0,"border_radius":4,"opacity":1,"shadow":false,"shadow_color":"#00000055","shadow_blur":30,"shadow_offset_x":0,"shadow_offset_y":12,"animation":"fade_in","animation_duration_ms":1200,"animation_delay_ms":1750,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"menu_board","widget_name":"Menu","position_x":0.52,"position_y":0.27,"width":0.44,"height":0.68,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"title":"","currency":"$","columns":1,"sections":[{"name":"From the grill","items":[{"name":"Ribeye 300g","description":"Fries, green salad, pepper sauce","price":"24.90","tags":[]},{"name":"Sirloin 250g","description":"Grilled vegetables, garlic butter","price":"21.50","tags":[]},{"name":"Smash Burger","description":"Cheddar, pickles, house sauce","price":"14.00","tags":[]},{"name":"Half Chicken","description":"Lemon, herbs, roasted potatoes","price":"16.50","tags":[]}]}],"font_family":"Oswald","title_color":"#FFFFFF","section_color":"#C9A24B","item_color":"#FFFFFF","description_color":"#B0B4BA","price_color":"#C9A24B","background_color":null,"border_radius":0,"animation":"fade_in","animation_duration_ms":1200,"animation_delay_ms":2150,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"shape","widget_name":"Price badge","position_x":0.4,"position_y":0.1,"width":0.1,"height":0.177778,"rotation":0,"z_index":6,"is_locked":false,"is_visible":true,"configuration":{"shape":"circle","fill_color":"#C9A24B","gradient":null,"border_color":null,"border_width":0,"border_radius":24,"opacity":1,"shadow":true,"shadow_color":"#00000055","shadow_blur":28,"shadow_offset_x":0,"shadow_offset_y":14,"animation":"fade_in","animation_duration_ms":1200,"animation_delay_ms":550,"animation_replay_seconds":15,"loop_animation":"breathe","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"heading","widget_name":"Price","position_x":0.4,"position_y":0.1,"width":0.1,"height":0.177778,"rotation":-8,"z_index":7,"is_locked":false,"is_visible":true,"configuration":{"text":"NEW","font_family":"Poppins","font_size":96,"font_weight":800,"italic":false,"color":"#FFFFFF","align":"center","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"wipe_right","animation_duration_ms":1200,"animation_delay_ms":950,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}}]}', 'steak,grill,dark,menu,premium', 1, 0, NULL, 1, -69, 'active'),
(32, 2, 'menu_cafe_wood_l', 'Café Coffee Board', 'Warm wood background, coffee cup and drinks price list.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"image","value":"19","media_id":19,"config":{"fit":"cover","position":"center","opacity":1,"blur":0,"overlay_color":"#000000","overlay_opacity":0}},"widgets":[{"widget_type":"shape","widget_name":"Card","position_x":0.05,"position_y":0.08,"width":0.5,"height":0.84,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"shape":"rectangle","fill_color":"#FFF8EEF0","gradient":null,"border_color":null,"border_width":0,"border_radius":36,"opacity":1,"shadow":true,"shadow_color":"#00000066","shadow_blur":40,"shadow_offset_x":0,"shadow_offset_y":18,"animation":"fade_in","animation_duration_ms":1200,"animation_delay_ms":150,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"heading","widget_name":"Title","position_x":0.08,"position_y":0.12,"width":0.44,"height":0.14,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"text":"Coffee & Co.","font_family":"Pacifico","font_size":110,"font_weight":700,"italic":false,"color":"#5D3A25","align":"left","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"wipe_right","animation_duration_ms":1200,"animation_delay_ms":550,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"price_list","widget_name":"Drinks","position_x":0.08,"position_y":0.28,"width":0.44,"height":0.6,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"title":"","currency":"$","items":[{"name":"Espresso","price":"2.80","note":"single / double"},{"name":"Flat White","price":"3.90","note":""},{"name":"Cappuccino","price":"3.80","note":""},{"name":"Iced Latte","price":"4.20","note":"oat milk available"}],"font_family":"Poppins","title_color":"#FFFFFF","item_color":"#3E2A1E","price_color":"#B5651D","background_color":null,"border_radius":24,"animation":"fade_in","animation_duration_ms":1200,"animation_delay_ms":1350,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"image","widget_name":"Coffee","position_x":0.58,"position_y":0.12,"width":0.4,"height":0.71,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"media_id":12,"fit":"contain","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":"#00000040","shadow_blur":40,"shadow_offset_x":0,"shadow_offset_y":24,"animation":"blur_in","animation_duration_ms":1200,"placeholder":"Image","animation_delay_ms":950,"animation_replay_seconds":15,"loop_animation":"float","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"heading","widget_name":"Tagline","position_x":0.58,"position_y":0.82,"width":0.4,"height":0.1,"rotation":0,"z_index":5,"is_locked":false,"is_visible":true,"configuration":{"text":"Freshly roasted every morning","font_family":"Caveat","font_size":64,"font_weight":700,"italic":false,"color":"#FFF3E0","align":"center","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"wipe_right","animation_duration_ms":1200,"animation_delay_ms":1750,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}}]}', 'cafe,coffee,drinks,wood,menu', 0, 0, NULL, 1, -68, 'active'),
(33, 2, 'menu_asian_kitchen_l', 'Asian Kitchen Board', 'Clean white board with noodle bowl and two-column prices.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"color","value":"#FFFFFF","media_id":null,"config":{"opacity":1}},"widgets":[{"widget_type":"shape","widget_name":"Accent","position_x":0,"position_y":0,"width":0.42,"height":1,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"shape":"rectangle","fill_color":"#B71C1C","gradient":null,"border_color":null,"border_width":0,"border_radius":0,"opacity":1,"shadow":false,"shadow_color":"#00000055","shadow_blur":30,"shadow_offset_x":0,"shadow_offset_y":12,"animation":"pop","animation_duration_ms":850,"animation_delay_ms":150,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"image","widget_name":"Noodles","position_x":0.1,"position_y":0.12,"width":0.42,"height":0.75,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"media_id":13,"fit":"contain","alignment":"center","border_radius":0,"opacity":1,"border_width":0,"border_color":"#FFFFFF","background_color":null,"shadow_color":"#00000040","shadow_blur":40,"shadow_offset_x":0,"shadow_offset_y":24,"animation":"zoom_in","animation_duration_ms":850,"placeholder":"Image","animation_delay_ms":410,"animation_replay_seconds":15,"loop_animation":"float","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"heading","widget_name":"Title","position_x":0.56,"position_y":0.08,"width":0.4,"height":0.14,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"text":"NOODLE BAR","font_family":"Oswald","font_size":110,"font_weight":700,"italic":false,"color":"#B71C1C","align":"left","vertical_align":"center","background_color":null,"letter_spacing":6,"line_height":1.1,"text_effect":"none","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"slide_up","animation_duration_ms":850,"animation_delay_ms":670,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}},{"widget_type":"menu_board","widget_name":"Menu","position_x":0.56,"position_y":0.25,"width":0.4,"height":0.7,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"title":"","currency":"¥","columns":1,"sections":[{"name":"Bowls","items":[{"name":"Shrimp Ramen","description":"Egg, scallions, sesame","price":"58","tags":[]},{"name":"Spicy Beef Noodles","description":"Chili oil, bok choy","price":"62","tags":["HOT"]},{"name":"Veggie Udon","description":"Mushrooms, tofu","price":"48","tags":["V"]}]}],"font_family":"Poppins","title_color":"#FFFFFF","section_color":"#B71C1C","item_color":"#222222","description_color":"#777777","price_color":"#222222","background_color":null,"border_radius":0,"animation":"fade_in","animation_duration_ms":850,"animation_delay_ms":930,"animation_replay_seconds":15,"loop_animation":"none","loop_duration_ms":0,"loop_intensity":1}}]}', 'asian,noodles,ramen,menu,white', 0, 0, NULL, 1, -67, 'active');

INSERT IGNORE INTO th_signage_app_settings (setting_key, setting_value, value_type, is_public, description) VALUES
('app_name', 'Signal Signage', 'string', 1, 'Product name shown in apps'),
('brand_primary_color', '#008C86', 'string', 1, 'Primary brand colour'),
('support_email', 'support@signage.local', 'string', 1, 'Support contact'),
('token_ttl_days', '30', 'int', 0, 'API token lifetime for management apps'),
('pairing_code_ttl_minutes', '15', 'int', 0, 'Lifetime of a TV pairing code'),
('heartbeat_interval_seconds', '60', 'int', 1, 'How often players report in'),
('offline_after_seconds', '180', 'int', 0, 'Device considered offline after this silence'),
('sync_interval_seconds', '120', 'int', 1, 'How often players poll for new versions'),
('max_image_upload_mb', '20', 'int', 0, 'Global ceiling for image uploads'),
('max_video_upload_mb', '500', 'int', 0, 'Global ceiling for video uploads'),
('allowed_image_mimes', '["image/jpeg","image/png","image/webp","image/gif"]', 'json', 0, 'Accepted image MIME types'),
('allowed_video_mimes', '["video/mp4"]', 'json', 0, 'Accepted video MIME types (H.264/AAC MP4 for Android TV)'),
('allowed_document_mimes', '["application/pdf"]', 'json', 0, 'Accepted document MIME types'),
('weather_provider', 'open_meteo', 'string', 0, 'open_meteo (no key) | openweathermap (needs key)'),
('weather_api_key', '', 'string', 0, 'API key for key-based weather providers'),
('storage_driver', 'local', 'string', 0, 'local | s3'),
('login_rate_limit_per_15min', '10', 'int', 0, 'Login attempts per IP per 15 minutes'),
('maintenance_mode', 'false', 'bool', 1, 'Blocks non-admin API access when true');

-- Built-in templates belong to no account
UPDATE th_signage_screen_templates SET created_by = NULL WHERE created_by IS NOT NULL AND created_by NOT IN (SELECT user_id FROM th_signage_users);
UPDATE th_signage_app_settings SET setting_value = 'The Hashir Screens' WHERE setting_key = 'app_name' AND setting_value = 'Signal Signage';

SET FOREIGN_KEY_CHECKS = 1;

-- 4. Masjid widgets, Masjid plan and mosque templates
-- =============================================================================
--  The Hashir integration — Masjid widgets, Masjid plan and mosque templates
--  Safe to run more than once (upserts by unique keys). Take a backup first.
-- =============================================================================
SET NAMES utf8mb4;
START TRANSACTION;

-- 1. Widget types (category 'time'; the editors show them in their own 'Masjid' group)
INSERT INTO th_signage_widget_types (widget_key, widget_name, description, category, icon, default_config_json, default_width, default_height, requires_network, is_premium, availability, sort_order, status) VALUES ('masjid_prayer_times', 'Prayer Times', 'Daily Adhan and Iqamah times from The Hashir, next prayer highlighted.', 'time', 'mosque', '{"venue_id":null,"title":"Prayer Times","display_style":"vertical","format":"12h","show_iqamah":true,"show_sunrise":true,"show_date":true,"show_hijri":true,"show_arabic":true,"highlight_next":true,"friday_jummah":true,"adhan_label":"Adhan","iqamah_label":"Iqamah","font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","next_color":"#F5A524","background_color":"#00000059","border_radius":28}', 0.4, 0.6, 1, 0, 'stable', 101, 'active')
  ON DUPLICATE KEY UPDATE widget_name = VALUES(widget_name), description = VALUES(description), icon = VALUES(icon), default_config_json = VALUES(default_config_json), default_width = VALUES(default_width), default_height = VALUES(default_height), requires_network = 1, availability = 'stable', sort_order = VALUES(sort_order), status = 'active';
INSERT INTO th_signage_widget_types (widget_key, widget_name, description, category, icon, default_config_json, default_width, default_height, requires_network, is_premium, availability, sort_order, status) VALUES ('masjid_next_prayer', 'Next Prayer Countdown', 'Next Adhan / Iqamah with a live countdown.', 'time', 'hourglass_top', '{"venue_id":null,"label":"Next prayer","next_target":"auto","show_countdown":true,"show_seconds":true,"show_time":true,"format":"12h","font_family":"Poppins","color":"#FFFFFF","accent_color":"#F5A524","background_color":null,"border_radius":28}', 0.45, 0.3, 1, 0, 'stable', 102, 'active')
  ON DUPLICATE KEY UPDATE widget_name = VALUES(widget_name), description = VALUES(description), icon = VALUES(icon), default_config_json = VALUES(default_config_json), default_width = VALUES(default_width), default_height = VALUES(default_height), requires_network = 1, availability = 'stable', sort_order = VALUES(sort_order), status = 'active';
INSERT INTO th_signage_widget_types (widget_key, widget_name, description, category, icon, default_config_json, default_width, default_height, requires_network, is_premium, availability, sort_order, status) VALUES ('masjid_jummah', 'Jumu''ah Times', 'Friday prayer sessions: khutbah, salah and khateeb.', 'time', 'groups', '{"venue_id":null,"title":"Jumu''ah","format":"12h","show_khutbah":true,"show_imam":true,"show_place":true,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#F5A524","background_color":"#0B4746E6","border_radius":28}', 0.35, 0.35, 1, 0, 'stable', 103, 'active')
  ON DUPLICATE KEY UPDATE widget_name = VALUES(widget_name), description = VALUES(description), icon = VALUES(icon), default_config_json = VALUES(default_config_json), default_width = VALUES(default_width), default_height = VALUES(default_height), requires_network = 1, availability = 'stable', sort_order = VALUES(sort_order), status = 'active';
INSERT INTO th_signage_widget_types (widget_key, widget_name, description, category, icon, default_config_json, default_width, default_height, requires_network, is_premium, availability, sort_order, status) VALUES ('masjid_profile', 'Masjid Name & Logo', 'Mosque logo, name, address and contact details from The Hashir.', 'time', 'account_balance', '{"venue_id":null,"show_logo":true,"show_name":true,"show_address":true,"show_contact":false,"show_website":false,"name_size":64,"align":"left","font_family":"Poppins","color":"#FFFFFF","accent_color":"#9FE3DC","background_color":null,"border_radius":0}', 0.5, 0.15, 1, 0, 'stable', 104, 'active')
  ON DUPLICATE KEY UPDATE widget_name = VALUES(widget_name), description = VALUES(description), icon = VALUES(icon), default_config_json = VALUES(default_config_json), default_width = VALUES(default_width), default_height = VALUES(default_height), requires_network = 1, availability = 'stable', sort_order = VALUES(sort_order), status = 'active';
INSERT INTO th_signage_widget_types (widget_key, widget_name, description, category, icon, default_config_json, default_width, default_height, requires_network, is_premium, availability, sort_order, status) VALUES ('masjid_date', 'Hijri & Gregorian Date', 'Current time with Hijri and Gregorian dates.', 'time', 'calendar_today', '{"venue_id":null,"show_time":true,"show_seconds":false,"show_gregorian":true,"show_hijri":true,"format":"12h","align":"right","font_family":"Poppins","color":"#FFFFFF","accent_color":"#9FE3DC"}', 0.35, 0.15, 1, 0, 'stable', 105, 'active')
  ON DUPLICATE KEY UPDATE widget_name = VALUES(widget_name), description = VALUES(description), icon = VALUES(icon), default_config_json = VALUES(default_config_json), default_width = VALUES(default_width), default_height = VALUES(default_height), requires_network = 1, availability = 'stable', sort_order = VALUES(sort_order), status = 'active';
INSERT INTO th_signage_widget_types (widget_key, widget_name, description, category, icon, default_config_json, default_width, default_height, requires_network, is_premium, availability, sort_order, status) VALUES ('masjid_announcements', 'Masjid Announcements', 'Rotating announcements published on The Hashir.', 'time', 'campaign', '{"venue_id":null,"title":"Announcements","max_items":6,"rotate_seconds":10,"show_image":true,"show_date":true,"empty_text":"","font_family":"Poppins","title_color":"#FFFFFF","color":"#E5F5F3","accent_color":"#F5A524","background_color":"#00000059","border_radius":28}', 0.45, 0.45, 1, 0, 'stable', 106, 'active')
  ON DUPLICATE KEY UPDATE widget_name = VALUES(widget_name), description = VALUES(description), icon = VALUES(icon), default_config_json = VALUES(default_config_json), default_width = VALUES(default_width), default_height = VALUES(default_height), requires_network = 1, availability = 'stable', sort_order = VALUES(sort_order), status = 'active';
INSERT INTO th_signage_widget_types (widget_key, widget_name, description, category, icon, default_config_json, default_width, default_height, requires_network, is_premium, availability, sort_order, status) VALUES ('masjid_events', 'Masjid Events & Programs', 'Upcoming events and weekly programs from The Hashir.', 'time', 'event', '{"venue_id":null,"title":"Upcoming events","kinds":"both","max_items":8,"rotate_seconds":10,"show_image":true,"empty_text":"","font_family":"Poppins","title_color":"#FFFFFF","color":"#E5F5F3","accent_color":"#F5A524","background_color":"#00000059","border_radius":28}', 0.45, 0.45, 1, 0, 'stable', 107, 'active')
  ON DUPLICATE KEY UPDATE widget_name = VALUES(widget_name), description = VALUES(description), icon = VALUES(icon), default_config_json = VALUES(default_config_json), default_width = VALUES(default_width), default_height = VALUES(default_height), requires_network = 1, availability = 'stable', sort_order = VALUES(sort_order), status = 'active';

-- 2. Plan for accounts created from The Hashir (change limits here or in Admin → Plans)
INSERT INTO th_signage_plans (plan_key, plan_name, description, price_monthly, price_yearly, currency, max_screens, max_playlists, max_devices, max_storage_mb, max_upload_mb, features_json, sort_order, is_default, status) VALUES ('masjid', 'Masjid', 'Mosques connected from The Hashir', 0, 0, 'USD', 5, 3, 3, 1024, 50, '{"video_upload":true,"premium_templates":false,"allowed_widgets":["image","image_carousel","heading","text","ticker","clock","qr_code","shape","logo","background_image","announcement","countdown","quote","daily_message","video","emergency","masjid_prayer_times","masjid_next_prayer","masjid_jummah","masjid_profile","masjid_date","masjid_announcements","masjid_events"],"remote_commands":true,"analytics":false,"emergency":true}', 6, 0, 'active')
  ON DUPLICATE KEY UPDATE features_json = VALUES(features_json);

-- 3. Plans with an explicit widget list also get the Masjid widgets ('*' plans already include them)
UPDATE th_signage_plans SET features_json = JSON_ARRAY_APPEND(features_json, '$.allowed_widgets', 'masjid_prayer_times')
  WHERE JSON_TYPE(JSON_EXTRACT(features_json, '$.allowed_widgets')) = 'ARRAY' AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', '*') IS NULL AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', 'masjid_prayer_times') IS NULL;
UPDATE th_signage_plans SET features_json = JSON_ARRAY_APPEND(features_json, '$.allowed_widgets', 'masjid_next_prayer')
  WHERE JSON_TYPE(JSON_EXTRACT(features_json, '$.allowed_widgets')) = 'ARRAY' AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', '*') IS NULL AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', 'masjid_next_prayer') IS NULL;
UPDATE th_signage_plans SET features_json = JSON_ARRAY_APPEND(features_json, '$.allowed_widgets', 'masjid_jummah')
  WHERE JSON_TYPE(JSON_EXTRACT(features_json, '$.allowed_widgets')) = 'ARRAY' AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', '*') IS NULL AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', 'masjid_jummah') IS NULL;
UPDATE th_signage_plans SET features_json = JSON_ARRAY_APPEND(features_json, '$.allowed_widgets', 'masjid_profile')
  WHERE JSON_TYPE(JSON_EXTRACT(features_json, '$.allowed_widgets')) = 'ARRAY' AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', '*') IS NULL AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', 'masjid_profile') IS NULL;
UPDATE th_signage_plans SET features_json = JSON_ARRAY_APPEND(features_json, '$.allowed_widgets', 'masjid_date')
  WHERE JSON_TYPE(JSON_EXTRACT(features_json, '$.allowed_widgets')) = 'ARRAY' AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', '*') IS NULL AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', 'masjid_date') IS NULL;
UPDATE th_signage_plans SET features_json = JSON_ARRAY_APPEND(features_json, '$.allowed_widgets', 'masjid_announcements')
  WHERE JSON_TYPE(JSON_EXTRACT(features_json, '$.allowed_widgets')) = 'ARRAY' AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', '*') IS NULL AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', 'masjid_announcements') IS NULL;
UPDATE th_signage_plans SET features_json = JSON_ARRAY_APPEND(features_json, '$.allowed_widgets', 'masjid_events')
  WHERE JSON_TYPE(JSON_EXTRACT(features_json, '$.allowed_widgets')) = 'ARRAY' AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', '*') IS NULL AND JSON_SEARCH(JSON_EXTRACT(features_json, '$.allowed_widgets'), 'one', 'masjid_events') IS NULL;

-- 4. Templates in 'Religious & Community'
INSERT INTO th_signage_screen_templates (category_id, template_key, template_name, description, orientation, width, height, preview_image, template_json, tags, is_premium, usage_count, created_by, is_public, sort_order, status)
  SELECT category_id, 'masjid_board_l', 'Masjid Prayer Board', 'Mosque name, date, next-prayer countdown, prayer times and announcements.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":160,"colors":["#00403E","#0B1F1E"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"masjid_profile","widget_name":"Masjid","position_x":0.03,"position_y":0.04,"width":0.55,"height":0.14,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"show_logo":true,"show_name":true,"show_address":true,"show_contact":false,"show_website":false,"name_size":64,"align":"left","font_family":"Poppins","color":"#FFFFFF","accent_color":"#9FE3DC","background_color":null,"border_radius":0}},{"widget_type":"masjid_date","widget_name":"Date","position_x":0.62,"position_y":0.04,"width":0.35,"height":0.14,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"show_time":true,"show_seconds":false,"show_gregorian":true,"show_hijri":true,"format":"12h","align":"right","font_family":"Poppins","color":"#FFFFFF","accent_color":"#9FE3DC"}},{"widget_type":"masjid_next_prayer","widget_name":"Next prayer","position_x":0.03,"position_y":0.22,"width":0.44,"height":0.38,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"label":"Next prayer","next_target":"auto","show_countdown":true,"show_seconds":true,"show_time":true,"format":"12h","font_family":"Poppins","color":"#FFFFFF","accent_color":"#F5A524","background_color":null,"border_radius":28}},{"widget_type":"masjid_announcements","widget_name":"Announcements","position_x":0.5,"position_y":0.22,"width":0.47,"height":0.38,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"title":"Announcements","max_items":6,"rotate_seconds":10,"show_image":true,"show_date":true,"empty_text":"","font_family":"Poppins","title_color":"#FFFFFF","color":"#E5F5F3","accent_color":"#F5A524","background_color":"#00000059","border_radius":28}},{"widget_type":"masjid_prayer_times","widget_name":"Prayer times","position_x":0.03,"position_y":0.63,"width":0.94,"height":0.26,"rotation":0,"z_index":5,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"title":"","display_style":"horizontal","format":"12h","show_iqamah":true,"show_sunrise":true,"show_date":false,"show_hijri":false,"show_arabic":true,"highlight_next":true,"friday_jummah":true,"adhan_label":"Adhan","iqamah_label":"Iqamah","font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","next_color":"#F5A524","background_color":"#00000059","border_radius":28}},{"widget_type":"ticker","widget_name":"Notices","position_x":0,"position_y":0.92,"width":1,"height":0.08,"rotation":0,"z_index":6,"is_locked":false,"is_visible":true,"configuration":{"messages":["Please switch off your mobile phone in the prayer hall","Straighten the rows and fill the gaps","Support your masjid — donate today"],"direction":"left","speed":110,"font_family":"Poppins","font_size":40,"font_weight":600,"color":"#FFFFFF","background_color":"#00403E","separator":"✦","gap":90,"loop":true}}]}', 'prayer,masjid,mosque,salah,hashir', 0, 0, NULL, 1, 1, 'active' FROM th_signage_template_categories WHERE category_key = 'community'
  ON DUPLICATE KEY UPDATE template_name = VALUES(template_name), description = VALUES(description), template_json = VALUES(template_json), tags = VALUES(tags), status = 'active';
INSERT INTO th_signage_screen_templates (category_id, template_key, template_name, description, orientation, width, height, preview_image, template_json, tags, is_premium, usage_count, created_by, is_public, sort_order, status)
  SELECT category_id, 'masjid_board_p', 'Masjid Prayer Board (portrait)', 'Tall prayer board for entrances and corridors.', 'portrait', 1080, 1920, NULL, '{"schema_version":1,"canvas":{"orientation":"portrait","width":1080,"height":1920},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":180,"colors":["#00403E","#0B1F1E"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"masjid_profile","widget_name":"Masjid","position_x":0.05,"position_y":0.025,"width":0.9,"height":0.08,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"show_logo":true,"show_name":true,"show_address":true,"show_contact":false,"show_website":false,"name_size":56,"align":"center","font_family":"Poppins","color":"#FFFFFF","accent_color":"#9FE3DC","background_color":null,"border_radius":0}},{"widget_type":"masjid_date","widget_name":"Date","position_x":0.05,"position_y":0.115,"width":0.9,"height":0.08,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"show_time":true,"show_seconds":false,"show_gregorian":true,"show_hijri":true,"format":"12h","align":"center","font_family":"Poppins","color":"#FFFFFF","accent_color":"#9FE3DC"}},{"widget_type":"masjid_next_prayer","widget_name":"Next prayer","position_x":0.05,"position_y":0.21,"width":0.9,"height":0.16,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"label":"Next prayer","next_target":"auto","show_countdown":true,"show_seconds":true,"show_time":true,"format":"12h","font_family":"Poppins","color":"#FFFFFF","accent_color":"#F5A524","background_color":null,"border_radius":28}},{"widget_type":"masjid_prayer_times","widget_name":"Prayer times","position_x":0.05,"position_y":0.385,"width":0.9,"height":0.37,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"title":"","display_style":"vertical","format":"12h","show_iqamah":true,"show_sunrise":true,"show_date":false,"show_hijri":false,"show_arabic":true,"highlight_next":true,"friday_jummah":true,"adhan_label":"Adhan","iqamah_label":"Iqamah","font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","next_color":"#F5A524","background_color":"#00000059","border_radius":28}},{"widget_type":"masjid_jummah","widget_name":"Jumuah","position_x":0.05,"position_y":0.77,"width":0.9,"height":0.15,"rotation":0,"z_index":5,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"title":"Jumu''ah","format":"12h","show_khutbah":true,"show_imam":true,"show_place":true,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#F5A524","background_color":"#0B4746E6","border_radius":28}},{"widget_type":"ticker","widget_name":"Notices","position_x":0,"position_y":0.94,"width":1,"height":0.06,"rotation":0,"z_index":6,"is_locked":false,"is_visible":true,"configuration":{"messages":["Please switch off your mobile phone in the prayer hall","Straighten the rows and fill the gaps","Support your masjid — donate today"],"direction":"left","speed":110,"font_family":"Poppins","font_size":40,"font_weight":600,"color":"#FFFFFF","background_color":"#00403E","separator":"✦","gap":90,"loop":true}}]}', 'prayer,masjid,portrait,hashir', 0, 0, NULL, 1, 2, 'active' FROM th_signage_template_categories WHERE category_key = 'community'
  ON DUPLICATE KEY UPDATE template_name = VALUES(template_name), description = VALUES(description), template_json = VALUES(template_json), tags = VALUES(tags), status = 'active';
INSERT INTO th_signage_screen_templates (category_id, template_key, template_name, description, orientation, width, height, preview_image, template_json, tags, is_premium, usage_count, created_by, is_public, sort_order, status)
  SELECT category_id, 'masjid_jummah_l', 'Jumu''ah Mubarak', 'Friday screen with Jumu''ah sessions, prayer times and events.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":135,"colors":["#0B4746","#2B1B0E"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"heading","widget_name":"Title","position_x":0.04,"position_y":0.05,"width":0.6,"height":0.14,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"text":"Jumu''ah Mubarak","font_family":"Playfair Display","font_size":110,"font_weight":700,"italic":false,"color":"#F5D38A","align":"left","vertical_align":"center","background_color":null,"letter_spacing":0,"line_height":1.1,"text_effect":"shadow","effect_color":"#00000066","effect_blur":12,"effect_offset_y":4,"padding":0,"border_radius":0,"opacity":1,"animation":"fade_in","animation_duration_ms":900}},{"widget_type":"masjid_date","widget_name":"Date","position_x":0.64,"position_y":0.05,"width":0.32,"height":0.14,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"show_time":true,"show_seconds":false,"show_gregorian":true,"show_hijri":true,"format":"12h","align":"right","font_family":"Poppins","color":"#FFFFFF","accent_color":"#9FE3DC"}},{"widget_type":"masjid_jummah","widget_name":"Jumuah","position_x":0.04,"position_y":0.24,"width":0.44,"height":0.5,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"title":"Friday prayer","format":"12h","show_khutbah":true,"show_imam":true,"show_place":true,"font_family":"Poppins","color":"#FFFFFF","accent_color":"#F5A524","background_color":"#0B4746E6","border_radius":28}},{"widget_type":"masjid_events","widget_name":"Events","position_x":0.52,"position_y":0.24,"width":0.44,"height":0.5,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"title":"Upcoming events","kinds":"both","max_items":8,"rotate_seconds":10,"show_image":true,"empty_text":"","font_family":"Poppins","title_color":"#FFFFFF","color":"#E5F5F3","accent_color":"#F5A524","background_color":"#00000059","border_radius":28}},{"widget_type":"masjid_prayer_times","widget_name":"Prayer times","position_x":0.04,"position_y":0.78,"width":0.92,"height":0.18,"rotation":0,"z_index":5,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"title":"","display_style":"horizontal","format":"12h","show_iqamah":false,"show_sunrise":true,"show_date":false,"show_hijri":false,"show_arabic":true,"highlight_next":true,"friday_jummah":true,"adhan_label":"Adhan","iqamah_label":"Iqamah","font_family":"Poppins","color":"#FFFFFF","accent_color":"#008C86","next_color":"#F5A524","background_color":"#00000059","border_radius":28}}]}', 'jummah,friday,masjid,hashir', 0, 0, NULL, 1, 3, 'active' FROM th_signage_template_categories WHERE category_key = 'community'
  ON DUPLICATE KEY UPDATE template_name = VALUES(template_name), description = VALUES(description), template_json = VALUES(template_json), tags = VALUES(tags), status = 'active';
INSERT INTO th_signage_screen_templates (category_id, template_key, template_name, description, orientation, width, height, preview_image, template_json, tags, is_premium, usage_count, created_by, is_public, sort_order, status)
  SELECT category_id, 'masjid_notice_l', 'Masjid Notice Board', 'Announcements and events with the next prayer.', 'landscape', 1920, 1080, NULL, '{"schema_version":1,"canvas":{"orientation":"landscape","width":1920,"height":1080},"background":{"type":"gradient","value":null,"media_id":null,"config":{"gradient":{"type":"linear","angle":135,"colors":["#123B39","#0B1F1E"],"stops":[0,1]},"opacity":1}},"widgets":[{"widget_type":"masjid_profile","widget_name":"Masjid","position_x":0.03,"position_y":0.04,"width":0.6,"height":0.13,"rotation":0,"z_index":1,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"show_logo":true,"show_name":true,"show_address":true,"show_contact":false,"show_website":false,"name_size":64,"align":"left","font_family":"Poppins","color":"#FFFFFF","accent_color":"#9FE3DC","background_color":null,"border_radius":0}},{"widget_type":"masjid_next_prayer","widget_name":"Next prayer","position_x":0.66,"position_y":0.03,"width":0.31,"height":0.16,"rotation":0,"z_index":2,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"label":"Next prayer","next_target":"auto","show_countdown":true,"show_seconds":false,"show_time":true,"format":"12h","font_family":"Poppins","color":"#FFFFFF","accent_color":"#F5A524","background_color":null,"border_radius":28}},{"widget_type":"masjid_announcements","widget_name":"Announcements","position_x":0.03,"position_y":0.22,"width":0.46,"height":0.7,"rotation":0,"z_index":3,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"title":"Announcements","max_items":6,"rotate_seconds":10,"show_image":true,"show_date":true,"empty_text":"","font_family":"Poppins","title_color":"#FFFFFF","color":"#E5F5F3","accent_color":"#F5A524","background_color":"#00000059","border_radius":28}},{"widget_type":"masjid_events","widget_name":"Events","position_x":0.51,"position_y":0.22,"width":0.46,"height":0.7,"rotation":0,"z_index":4,"is_locked":false,"is_visible":true,"configuration":{"venue_id":null,"title":"Upcoming events","kinds":"both","max_items":8,"rotate_seconds":10,"show_image":true,"empty_text":"","font_family":"Poppins","title_color":"#FFFFFF","color":"#E5F5F3","accent_color":"#F5A524","background_color":"#00000059","border_radius":28}}]}', 'announcements,events,masjid,hashir', 0, 0, NULL, 1, 4, 'active' FROM th_signage_template_categories WHERE category_key = 'community'
  ON DUPLICATE KEY UPDATE template_name = VALUES(template_name), description = VALUES(description), template_json = VALUES(template_json), tags = VALUES(tags), status = 'active';

-- 5. Public flag: login screens mention Hashir usernames
INSERT INTO th_signage_app_settings (setting_key, setting_value, value_type, is_public, description) VALUES ('hashir_enabled', 'true', 'bool', 1, 'Show Sign in with The Hashir')
  ON DUPLICATE KEY UPDATE setting_value = 'true', is_public = 1;

COMMIT;
