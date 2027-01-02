<?php
/**
 * Database schema. Used by install.php and to generate database.sql.
 * All tables are InnoDB (required for transactions + row locks on tickets).
 */
function schema_sql()
{
    return [
        "CREATE TABLE IF NOT EXISTS admins (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(120) NOT NULL DEFAULT '',
            username VARCHAR(60) NOT NULL,
            email VARCHAR(190) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            last_login DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_admin_username (username),
            UNIQUE KEY uq_admin_email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS settings (
            setting_key VARCHAR(80) NOT NULL,
            setting_value TEXT NULL,
            PRIMARY KEY (setting_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS forms (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            title VARCHAR(190) NOT NULL,
            slug VARCHAR(100) NOT NULL,
            description TEXT NULL,
            status ENUM('active','inactive') NOT NULL DEFAULT 'active',
            is_prebuilt TINYINT(1) NOT NULL DEFAULT 0,
            settings LONGTEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_form_slug (slug),
            KEY idx_form_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS form_fields (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            form_id INT UNSIGNED NOT NULL,
            parent_id INT UNSIGNED NULL,
            field_type VARCHAR(30) NOT NULL,
            label VARCHAR(255) NOT NULL DEFAULT '',
            name VARCHAR(64) NOT NULL,
            width TINYINT UNSIGNED NOT NULL DEFAULT 100,
            sort_order INT NOT NULL DEFAULT 0,
            config LONGTEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_field_form (form_id, parent_id, sort_order),
            CONSTRAINT fk_field_form FOREIGN KEY (form_id) REFERENCES forms(id) ON DELETE CASCADE,
            CONSTRAINT fk_field_parent FOREIGN KEY (parent_id) REFERENCES form_fields(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS form_field_options (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            field_id INT UNSIGNED NOT NULL,
            label VARCHAR(255) NOT NULL,
            value VARCHAR(255) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY idx_opt_field (field_id, sort_order),
            CONSTRAINT fk_opt_field FOREIGN KEY (field_id) REFERENCES form_fields(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS form_submissions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            form_id INT UNSIGNED NOT NULL,
            submission_uid VARCHAR(20) NOT NULL,
            first_name VARCHAR(120) NOT NULL DEFAULT '',
            last_name VARCHAR(120) NOT NULL DEFAULT '',
            email VARCHAR(190) NOT NULL DEFAULT '',
            phone VARCHAR(60) NOT NULL DEFAULT '',
            reference VARCHAR(255) NOT NULL DEFAULT '',
            age VARCHAR(10) NOT NULL DEFAULT '',
            ticket_number VARCHAR(20) NOT NULL DEFAULT '',
            ticket_count INT UNSIGNED NOT NULL DEFAULT 0,
            status ENUM('new','confirmed','pending','cancelled') NOT NULL DEFAULT 'new',
            payment_status ENUM('none','pending','paid','failed','cancelled','refunded') NOT NULL DEFAULT 'none',
            attended_at DATETIME NULL,
            attended_by VARCHAR(120) NOT NULL DEFAULT '',
            payment_method VARCHAR(120) NOT NULL DEFAULT '',
            amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            currency VARCHAR(3) NOT NULL DEFAULT '',
            submit_token VARCHAR(40) NULL,
            ip VARCHAR(45) NOT NULL DEFAULT '',
            user_agent VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_sub_uid (submission_uid),
            UNIQUE KEY uq_sub_token (submit_token),
            KEY idx_sub_form (form_id, created_at),
            KEY idx_sub_created (created_at),
            KEY idx_sub_email (email),
            KEY idx_sub_phone (phone),
            KEY idx_sub_name (last_name, first_name),
            KEY idx_sub_ticket (ticket_number),
            KEY idx_sub_status (status),
            KEY idx_sub_payment (payment_status),
            CONSTRAINT fk_sub_form FOREIGN KEY (form_id) REFERENCES forms(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS form_submission_values (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            submission_id INT UNSIGNED NOT NULL,
            field_id INT UNSIGNED NULL,
            field_name VARCHAR(64) NOT NULL,
            field_label VARCHAR(255) NOT NULL DEFAULT '',
            field_type VARCHAR(30) NOT NULL DEFAULT '',
            value MEDIUMTEXT NULL,
            PRIMARY KEY (id),
            KEY idx_val_sub (submission_id),
            KEY idx_val_field (field_name),
            CONSTRAINT fk_val_sub FOREIGN KEY (submission_id) REFERENCES form_submissions(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS child_submissions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            submission_id INT UNSIGNED NOT NULL,
            form_id INT UNSIGNED NOT NULL,
            repeater_name VARCHAR(64) NOT NULL DEFAULT '',
            group_index INT UNSIGNED NOT NULL DEFAULT 0,
            first_name VARCHAR(120) NOT NULL DEFAULT '',
            last_name VARCHAR(120) NOT NULL DEFAULT '',
            relationship VARCHAR(60) NOT NULL DEFAULT '',
            attended_at DATETIME NULL,
            attended_by VARCHAR(120) NOT NULL DEFAULT '',
            ticket_number VARCHAR(20) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_child_sub (submission_id, group_index),
            KEY idx_child_form (form_id),
            KEY idx_child_ticket (ticket_number),
            KEY idx_child_name (last_name, first_name),
            KEY idx_child_rel (relationship),
            CONSTRAINT fk_child_sub FOREIGN KEY (submission_id) REFERENCES form_submissions(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS child_submission_values (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            child_id INT UNSIGNED NOT NULL,
            field_id INT UNSIGNED NULL,
            field_name VARCHAR(64) NOT NULL,
            field_label VARCHAR(255) NOT NULL DEFAULT '',
            field_type VARCHAR(30) NOT NULL DEFAULT '',
            value MEDIUMTEXT NULL,
            PRIMARY KEY (id),
            KEY idx_cval_child (child_id),
            KEY idx_cval_field (field_name),
            CONSTRAINT fk_cval_child FOREIGN KEY (child_id) REFERENCES child_submissions(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS ticket_pools (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(120) NOT NULL,
            prefix VARCHAR(10) NOT NULL DEFAULT '',
            pad TINYINT UNSIGNED NOT NULL DEFAULT 4,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS ticket_numbers (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            pool_id INT UNSIGNED NOT NULL DEFAULT 1,
            ticket_number VARCHAR(20) NOT NULL,
            status ENUM('available','assigned','unavailable') NOT NULL DEFAULT 'available',
            submission_id INT UNSIGNED NULL,
            child_submission_id INT UNSIGNED NULL,
            note VARCHAR(255) NOT NULL DEFAULT '',
            assigned_at DATETIME NULL,
            updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_pool_ticket (pool_id, ticket_number),
            KEY idx_ticket_status (status),
            KEY idx_ticket_sub (submission_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS ticket_assignments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            pool_id INT UNSIGNED NOT NULL DEFAULT 1,
            ticket_number VARCHAR(20) NOT NULL,
            submission_id INT UNSIGNED NOT NULL,
            child_submission_id INT UNSIGNED NULL,
            form_id INT UNSIGNED NOT NULL,
            assigned_by ENUM('public','admin') NOT NULL DEFAULT 'public',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_assign_pool_ticket (pool_id, ticket_number),
            KEY idx_assign_sub (submission_id),
            CONSTRAINT fk_assign_sub FOREIGN KEY (submission_id) REFERENCES form_submissions(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS payments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            submission_id INT UNSIGNED NOT NULL,
            method VARCHAR(20) NOT NULL,
            method_label VARCHAR(120) NOT NULL DEFAULT '',
            amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            currency VARCHAR(3) NOT NULL DEFAULT 'USD',
            status ENUM('pending','paid','failed','cancelled','refunded') NOT NULL DEFAULT 'pending',
            provider_ref VARCHAR(191) NOT NULL DEFAULT '',
            transaction_id VARCHAR(191) NOT NULL DEFAULT '',
            note VARCHAR(255) NOT NULL DEFAULT '',
            raw_response MEDIUMTEXT NULL,
            paid_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_pay_sub (submission_id),
            KEY idx_pay_ref (provider_ref),
            KEY idx_pay_status (status),
            CONSTRAINT fk_pay_sub FOREIGN KEY (submission_id) REFERENCES form_submissions(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS tab_groups (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(190) NOT NULL,
            slug VARCHAR(100) NOT NULL,
            tabs LONGTEXT NULL,
            settings LONGTEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_tab_slug (slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS checkin_pages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(190) NOT NULL,
            slug VARCHAR(100) NOT NULL,
            enabled TINYINT(1) NOT NULL DEFAULT 1,
            code_hash VARCHAR(255) NOT NULL DEFAULT '',
            form_ids VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_checkin_slug (slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS submission_logs (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            submission_id INT UNSIGNED NULL,
            admin_id INT UNSIGNED NULL,
            action VARCHAR(60) NOT NULL,
            details TEXT NULL,
            ip VARCHAR(45) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_log_sub (submission_id),
            KEY idx_log_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS rate_limits (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            action VARCHAR(30) NOT NULL,
            identifier VARCHAR(64) NOT NULL DEFAULT '',
            ip VARCHAR(45) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_rate (action, ip, identifier, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
}
