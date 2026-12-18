-- Dynamic Form Builder & Form Management Portal
-- Manual install: import this file, create config.local.php (see config.sample.php),
-- then log in with  admin / ChangeMe123!  and change the password in Profile.
-- The four prebuilt forms are created automatically on first visit to admin/login.php.
-- (Recommended instead: run install.php in your browser.)

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS admins (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
    setting_key VARCHAR(80) NOT NULL,
    setting_value TEXT NULL,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS forms (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS form_fields (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS form_field_options (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    field_id INT UNSIGNED NOT NULL,
    label VARCHAR(255) NOT NULL,
    value VARCHAR(255) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_opt_field (field_id, sort_order),
    CONSTRAINT fk_opt_field FOREIGN KEY (field_id) REFERENCES form_fields(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS form_submissions (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS form_submission_values (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS child_submissions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    submission_id INT UNSIGNED NOT NULL,
    form_id INT UNSIGNED NOT NULL,
    repeater_name VARCHAR(64) NOT NULL DEFAULT '',
    group_index INT UNSIGNED NOT NULL DEFAULT 0,
    first_name VARCHAR(120) NOT NULL DEFAULT '',
    last_name VARCHAR(120) NOT NULL DEFAULT '',
    relationship VARCHAR(60) NOT NULL DEFAULT '',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS child_submission_values (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_pools (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    prefix VARCHAR(10) NOT NULL DEFAULT '',
    pad TINYINT UNSIGNED NOT NULL DEFAULT 4,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_numbers (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_assignments (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tab_groups (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(190) NOT NULL,
    slug VARCHAR(100) NOT NULL,
    tabs LONGTEXT NULL,
    settings LONGTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tab_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS submission_logs (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    action VARCHAR(30) NOT NULL,
    identifier VARCHAR(64) NOT NULL DEFAULT '',
    ip VARCHAR(45) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_rate (action, ip, identifier, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
('site_name','Form Portal'),('pretty_urls','1'),('rate_limit','10'),('ticket_pad','4'),('date_format','d M Y'),('timezone','UTC'),('per_page','25'),('prebuilt_seeded','0'),('paypal_mode','sandbox'),('db_version','4');

INSERT IGNORE INTO admins (name, username, email, password_hash, created_at) VALUES ('Administrator', 'admin', 'admin@example.com', '$2y$10$oqA6.uNQWHS/aSyBmb7h3.Lt3litdeC7NmSHkW5EQVIabO69218Em', NOW());

INSERT IGNORE INTO ticket_pools (id, name, prefix, pad, created_at) VALUES (1, 'Main Ticket Pool', '', 4, NOW());

-- Ticket pool 0001 - 0700 (stored as text to keep leading zeros)
INSERT IGNORE INTO ticket_numbers (pool_id, ticket_number, status) VALUES
(1,'0001','available'),(1,'0002','available'),(1,'0003','available'),(1,'0004','available'),(1,'0005','available'),(1,'0006','available'),(1,'0007','available'),(1,'0008','available'),(1,'0009','available'),(1,'0010','available'),
(1,'0011','available'),(1,'0012','available'),(1,'0013','available'),(1,'0014','available'),(1,'0015','available'),(1,'0016','available'),(1,'0017','available'),(1,'0018','available'),(1,'0019','available'),(1,'0020','available'),
(1,'0021','available'),(1,'0022','available'),(1,'0023','available'),(1,'0024','available'),(1,'0025','available'),(1,'0026','available'),(1,'0027','available'),(1,'0028','available'),(1,'0029','available'),(1,'0030','available'),
(1,'0031','available'),(1,'0032','available'),(1,'0033','available'),(1,'0034','available'),(1,'0035','available'),(1,'0036','available'),(1,'0037','available'),(1,'0038','available'),(1,'0039','available'),(1,'0040','available'),
(1,'0041','available'),(1,'0042','available'),(1,'0043','available'),(1,'0044','available'),(1,'0045','available'),(1,'0046','available'),(1,'0047','available'),(1,'0048','available'),(1,'0049','available'),(1,'0050','available'),
(1,'0051','available'),(1,'0052','available'),(1,'0053','available'),(1,'0054','available'),(1,'0055','available'),(1,'0056','available'),(1,'0057','available'),(1,'0058','available'),(1,'0059','available'),(1,'0060','available'),
(1,'0061','available'),(1,'0062','available'),(1,'0063','available'),(1,'0064','available'),(1,'0065','available'),(1,'0066','available'),(1,'0067','available'),(1,'0068','available'),(1,'0069','available'),(1,'0070','available'),
(1,'0071','available'),(1,'0072','available'),(1,'0073','available'),(1,'0074','available'),(1,'0075','available'),(1,'0076','available'),(1,'0077','available'),(1,'0078','available'),(1,'0079','available'),(1,'0080','available'),
(1,'0081','available'),(1,'0082','available'),(1,'0083','available'),(1,'0084','available'),(1,'0085','available'),(1,'0086','available'),(1,'0087','available'),(1,'0088','available'),(1,'0089','available'),(1,'0090','available'),
(1,'0091','available'),(1,'0092','available'),(1,'0093','available'),(1,'0094','available'),(1,'0095','available'),(1,'0096','available'),(1,'0097','available'),(1,'0098','available'),(1,'0099','available'),(1,'0100','available'),
(1,'0101','available'),(1,'0102','available'),(1,'0103','available'),(1,'0104','available'),(1,'0105','available'),(1,'0106','available'),(1,'0107','available'),(1,'0108','available'),(1,'0109','available'),(1,'0110','available'),
(1,'0111','available'),(1,'0112','available'),(1,'0113','available'),(1,'0114','available'),(1,'0115','available'),(1,'0116','available'),(1,'0117','available'),(1,'0118','available'),(1,'0119','available'),(1,'0120','available'),
(1,'0121','available'),(1,'0122','available'),(1,'0123','available'),(1,'0124','available'),(1,'0125','available'),(1,'0126','available'),(1,'0127','available'),(1,'0128','available'),(1,'0129','available'),(1,'0130','available'),
(1,'0131','available'),(1,'0132','available'),(1,'0133','available'),(1,'0134','available'),(1,'0135','available'),(1,'0136','available'),(1,'0137','available'),(1,'0138','available'),(1,'0139','available'),(1,'0140','available'),
(1,'0141','available'),(1,'0142','available'),(1,'0143','available'),(1,'0144','available'),(1,'0145','available'),(1,'0146','available'),(1,'0147','available'),(1,'0148','available'),(1,'0149','available'),(1,'0150','available'),
(1,'0151','available'),(1,'0152','available'),(1,'0153','available'),(1,'0154','available'),(1,'0155','available'),(1,'0156','available'),(1,'0157','available'),(1,'0158','available'),(1,'0159','available'),(1,'0160','available'),
(1,'0161','available'),(1,'0162','available'),(1,'0163','available'),(1,'0164','available'),(1,'0165','available'),(1,'0166','available'),(1,'0167','available'),(1,'0168','available'),(1,'0169','available'),(1,'0170','available'),
(1,'0171','available'),(1,'0172','available'),(1,'0173','available'),(1,'0174','available'),(1,'0175','available'),(1,'0176','available'),(1,'0177','available'),(1,'0178','available'),(1,'0179','available'),(1,'0180','available'),
(1,'0181','available'),(1,'0182','available'),(1,'0183','available'),(1,'0184','available'),(1,'0185','available'),(1,'0186','available'),(1,'0187','available'),(1,'0188','available'),(1,'0189','available'),(1,'0190','available'),
(1,'0191','available'),(1,'0192','available'),(1,'0193','available'),(1,'0194','available'),(1,'0195','available'),(1,'0196','available'),(1,'0197','available'),(1,'0198','available'),(1,'0199','available'),(1,'0200','available'),
(1,'0201','available'),(1,'0202','available'),(1,'0203','available'),(1,'0204','available'),(1,'0205','available'),(1,'0206','available'),(1,'0207','available'),(1,'0208','available'),(1,'0209','available'),(1,'0210','available'),
(1,'0211','available'),(1,'0212','available'),(1,'0213','available'),(1,'0214','available'),(1,'0215','available'),(1,'0216','available'),(1,'0217','available'),(1,'0218','available'),(1,'0219','available'),(1,'0220','available'),
(1,'0221','available'),(1,'0222','available'),(1,'0223','available'),(1,'0224','available'),(1,'0225','available'),(1,'0226','available'),(1,'0227','available'),(1,'0228','available'),(1,'0229','available'),(1,'0230','available'),
(1,'0231','available'),(1,'0232','available'),(1,'0233','available'),(1,'0234','available'),(1,'0235','available'),(1,'0236','available'),(1,'0237','available'),(1,'0238','available'),(1,'0239','available'),(1,'0240','available'),
(1,'0241','available'),(1,'0242','available'),(1,'0243','available'),(1,'0244','available'),(1,'0245','available'),(1,'0246','available'),(1,'0247','available'),(1,'0248','available'),(1,'0249','available'),(1,'0250','available'),
(1,'0251','available'),(1,'0252','available'),(1,'0253','available'),(1,'0254','available'),(1,'0255','available'),(1,'0256','available'),(1,'0257','available'),(1,'0258','available'),(1,'0259','available'),(1,'0260','available'),
(1,'0261','available'),(1,'0262','available'),(1,'0263','available'),(1,'0264','available'),(1,'0265','available'),(1,'0266','available'),(1,'0267','available'),(1,'0268','available'),(1,'0269','available'),(1,'0270','available'),
(1,'0271','available'),(1,'0272','available'),(1,'0273','available'),(1,'0274','available'),(1,'0275','available'),(1,'0276','available'),(1,'0277','available'),(1,'0278','available'),(1,'0279','available'),(1,'0280','available'),
(1,'0281','available'),(1,'0282','available'),(1,'0283','available'),(1,'0284','available'),(1,'0285','available'),(1,'0286','available'),(1,'0287','available'),(1,'0288','available'),(1,'0289','available'),(1,'0290','available'),
(1,'0291','available'),(1,'0292','available'),(1,'0293','available'),(1,'0294','available'),(1,'0295','available'),(1,'0296','available'),(1,'0297','available'),(1,'0298','available'),(1,'0299','available'),(1,'0300','available'),
(1,'0301','available'),(1,'0302','available'),(1,'0303','available'),(1,'0304','available'),(1,'0305','available'),(1,'0306','available'),(1,'0307','available'),(1,'0308','available'),(1,'0309','available'),(1,'0310','available'),
(1,'0311','available'),(1,'0312','available'),(1,'0313','available'),(1,'0314','available'),(1,'0315','available'),(1,'0316','available'),(1,'0317','available'),(1,'0318','available'),(1,'0319','available'),(1,'0320','available'),
(1,'0321','available'),(1,'0322','available'),(1,'0323','available'),(1,'0324','available'),(1,'0325','available'),(1,'0326','available'),(1,'0327','available'),(1,'0328','available'),(1,'0329','available'),(1,'0330','available'),
(1,'0331','available'),(1,'0332','available'),(1,'0333','available'),(1,'0334','available'),(1,'0335','available'),(1,'0336','available'),(1,'0337','available'),(1,'0338','available'),(1,'0339','available'),(1,'0340','available'),
(1,'0341','available'),(1,'0342','available'),(1,'0343','available'),(1,'0344','available'),(1,'0345','available'),(1,'0346','available'),(1,'0347','available'),(1,'0348','available'),(1,'0349','available'),(1,'0350','available'),
(1,'0351','available'),(1,'0352','available'),(1,'0353','available'),(1,'0354','available'),(1,'0355','available'),(1,'0356','available'),(1,'0357','available'),(1,'0358','available'),(1,'0359','available'),(1,'0360','available'),
(1,'0361','available'),(1,'0362','available'),(1,'0363','available'),(1,'0364','available'),(1,'0365','available'),(1,'0366','available'),(1,'0367','available'),(1,'0368','available'),(1,'0369','available'),(1,'0370','available'),
(1,'0371','available'),(1,'0372','available'),(1,'0373','available'),(1,'0374','available'),(1,'0375','available'),(1,'0376','available'),(1,'0377','available'),(1,'0378','available'),(1,'0379','available'),(1,'0380','available'),
(1,'0381','available'),(1,'0382','available'),(1,'0383','available'),(1,'0384','available'),(1,'0385','available'),(1,'0386','available'),(1,'0387','available'),(1,'0388','available'),(1,'0389','available'),(1,'0390','available'),
(1,'0391','available'),(1,'0392','available'),(1,'0393','available'),(1,'0394','available'),(1,'0395','available'),(1,'0396','available'),(1,'0397','available'),(1,'0398','available'),(1,'0399','available'),(1,'0400','available'),
(1,'0401','available'),(1,'0402','available'),(1,'0403','available'),(1,'0404','available'),(1,'0405','available'),(1,'0406','available'),(1,'0407','available'),(1,'0408','available'),(1,'0409','available'),(1,'0410','available'),
(1,'0411','available'),(1,'0412','available'),(1,'0413','available'),(1,'0414','available'),(1,'0415','available'),(1,'0416','available'),(1,'0417','available'),(1,'0418','available'),(1,'0419','available'),(1,'0420','available'),
(1,'0421','available'),(1,'0422','available'),(1,'0423','available'),(1,'0424','available'),(1,'0425','available'),(1,'0426','available'),(1,'0427','available'),(1,'0428','available'),(1,'0429','available'),(1,'0430','available'),
(1,'0431','available'),(1,'0432','available'),(1,'0433','available'),(1,'0434','available'),(1,'0435','available'),(1,'0436','available'),(1,'0437','available'),(1,'0438','available'),(1,'0439','available'),(1,'0440','available'),
(1,'0441','available'),(1,'0442','available'),(1,'0443','available'),(1,'0444','available'),(1,'0445','available'),(1,'0446','available'),(1,'0447','available'),(1,'0448','available'),(1,'0449','available'),(1,'0450','available'),
(1,'0451','available'),(1,'0452','available'),(1,'0453','available'),(1,'0454','available'),(1,'0455','available'),(1,'0456','available'),(1,'0457','available'),(1,'0458','available'),(1,'0459','available'),(1,'0460','available'),
(1,'0461','available'),(1,'0462','available'),(1,'0463','available'),(1,'0464','available'),(1,'0465','available'),(1,'0466','available'),(1,'0467','available'),(1,'0468','available'),(1,'0469','available'),(1,'0470','available'),
(1,'0471','available'),(1,'0472','available'),(1,'0473','available'),(1,'0474','available'),(1,'0475','available'),(1,'0476','available'),(1,'0477','available'),(1,'0478','available'),(1,'0479','available'),(1,'0480','available'),
(1,'0481','available'),(1,'0482','available'),(1,'0483','available'),(1,'0484','available'),(1,'0485','available'),(1,'0486','available'),(1,'0487','available'),(1,'0488','available'),(1,'0489','available'),(1,'0490','available'),
(1,'0491','available'),(1,'0492','available'),(1,'0493','available'),(1,'0494','available'),(1,'0495','available'),(1,'0496','available'),(1,'0497','available'),(1,'0498','available'),(1,'0499','available'),(1,'0500','available'),
(1,'0501','available'),(1,'0502','available'),(1,'0503','available'),(1,'0504','available'),(1,'0505','available'),(1,'0506','available'),(1,'0507','available'),(1,'0508','available'),(1,'0509','available'),(1,'0510','available'),
(1,'0511','available'),(1,'0512','available'),(1,'0513','available'),(1,'0514','available'),(1,'0515','available'),(1,'0516','available'),(1,'0517','available'),(1,'0518','available'),(1,'0519','available'),(1,'0520','available'),
(1,'0521','available'),(1,'0522','available'),(1,'0523','available'),(1,'0524','available'),(1,'0525','available'),(1,'0526','available'),(1,'0527','available'),(1,'0528','available'),(1,'0529','available'),(1,'0530','available'),
(1,'0531','available'),(1,'0532','available'),(1,'0533','available'),(1,'0534','available'),(1,'0535','available'),(1,'0536','available'),(1,'0537','available'),(1,'0538','available'),(1,'0539','available'),(1,'0540','available'),
(1,'0541','available'),(1,'0542','available'),(1,'0543','available'),(1,'0544','available'),(1,'0545','available'),(1,'0546','available'),(1,'0547','available'),(1,'0548','available'),(1,'0549','available'),(1,'0550','available'),
(1,'0551','available'),(1,'0552','available'),(1,'0553','available'),(1,'0554','available'),(1,'0555','available'),(1,'0556','available'),(1,'0557','available'),(1,'0558','available'),(1,'0559','available'),(1,'0560','available'),
(1,'0561','available'),(1,'0562','available'),(1,'0563','available'),(1,'0564','available'),(1,'0565','available'),(1,'0566','available'),(1,'0567','available'),(1,'0568','available'),(1,'0569','available'),(1,'0570','available'),
(1,'0571','available'),(1,'0572','available'),(1,'0573','available'),(1,'0574','available'),(1,'0575','available'),(1,'0576','available'),(1,'0577','available'),(1,'0578','available'),(1,'0579','available'),(1,'0580','available'),
(1,'0581','available'),(1,'0582','available'),(1,'0583','available'),(1,'0584','available'),(1,'0585','available'),(1,'0586','available'),(1,'0587','available'),(1,'0588','available'),(1,'0589','available'),(1,'0590','available'),
(1,'0591','available'),(1,'0592','available'),(1,'0593','available'),(1,'0594','available'),(1,'0595','available'),(1,'0596','available'),(1,'0597','available'),(1,'0598','available'),(1,'0599','available'),(1,'0600','available'),
(1,'0601','available'),(1,'0602','available'),(1,'0603','available'),(1,'0604','available'),(1,'0605','available'),(1,'0606','available'),(1,'0607','available'),(1,'0608','available'),(1,'0609','available'),(1,'0610','available'),
(1,'0611','available'),(1,'0612','available'),(1,'0613','available'),(1,'0614','available'),(1,'0615','available'),(1,'0616','available'),(1,'0617','available'),(1,'0618','available'),(1,'0619','available'),(1,'0620','available'),
(1,'0621','available'),(1,'0622','available'),(1,'0623','available'),(1,'0624','available'),(1,'0625','available'),(1,'0626','available'),(1,'0627','available'),(1,'0628','available'),(1,'0629','available'),(1,'0630','available'),
(1,'0631','available'),(1,'0632','available'),(1,'0633','available'),(1,'0634','available'),(1,'0635','available'),(1,'0636','available'),(1,'0637','available'),(1,'0638','available'),(1,'0639','available'),(1,'0640','available'),
(1,'0641','available'),(1,'0642','available'),(1,'0643','available'),(1,'0644','available'),(1,'0645','available'),(1,'0646','available'),(1,'0647','available'),(1,'0648','available'),(1,'0649','available'),(1,'0650','available'),
(1,'0651','available'),(1,'0652','available'),(1,'0653','available'),(1,'0654','available'),(1,'0655','available'),(1,'0656','available'),(1,'0657','available'),(1,'0658','available'),(1,'0659','available'),(1,'0660','available'),
(1,'0661','available'),(1,'0662','available'),(1,'0663','available'),(1,'0664','available'),(1,'0665','available'),(1,'0666','available'),(1,'0667','available'),(1,'0668','available'),(1,'0669','available'),(1,'0670','available'),
(1,'0671','available'),(1,'0672','available'),(1,'0673','available'),(1,'0674','available'),(1,'0675','available'),(1,'0676','available'),(1,'0677','available'),(1,'0678','available'),(1,'0679','available'),(1,'0680','available'),
(1,'0681','available'),(1,'0682','available'),(1,'0683','available'),(1,'0684','available'),(1,'0685','available'),(1,'0686','available'),(1,'0687','available'),(1,'0688','available'),(1,'0689','available'),(1,'0690','available'),
(1,'0691','available'),(1,'0692','available'),(1,'0693','available'),(1,'0694','available'),(1,'0695','available'),(1,'0696','available'),(1,'0697','available'),(1,'0698','available'),(1,'0699','available'),(1,'0700','available');
