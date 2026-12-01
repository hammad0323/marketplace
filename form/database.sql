-- Dynamic Form Builder & Form Management Portal
-- Manual install: import this file, create config.local.php (see config.sample.php),
-- then log in with  admin / ChangeMe123!  and change the password in Profile.
-- The two prebuilt forms are created automatically on first visit to admin/login.php.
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
    payment_method VARCHAR(20) NOT NULL DEFAULT '',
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

CREATE TABLE IF NOT EXISTS ticket_numbers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_number VARCHAR(20) NOT NULL,
    status ENUM('available','assigned','unavailable') NOT NULL DEFAULT 'available',
    submission_id INT UNSIGNED NULL,
    child_submission_id INT UNSIGNED NULL,
    note VARCHAR(255) NOT NULL DEFAULT '',
    assigned_at DATETIME NULL,
    updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ticket_number (ticket_number),
    KEY idx_ticket_status (status),
    KEY idx_ticket_sub (submission_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_assignments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_number VARCHAR(20) NOT NULL,
    submission_id INT UNSIGNED NOT NULL,
    child_submission_id INT UNSIGNED NULL,
    form_id INT UNSIGNED NOT NULL,
    assigned_by ENUM('public','admin') NOT NULL DEFAULT 'public',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_assign_ticket (ticket_number),
    KEY idx_assign_sub (submission_id),
    CONSTRAINT fk_assign_sub FOREIGN KEY (submission_id) REFERENCES form_submissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    submission_id INT UNSIGNED NOT NULL,
    method ENUM('stripe','paypal','bank','cheque') NOT NULL,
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
('site_name','Form Portal'),('pretty_urls','1'),('rate_limit','10'),('ticket_pad','4'),('date_format','d M Y'),('timezone','UTC'),('per_page','25'),('prebuilt_seeded','0'),('paypal_mode','sandbox');

INSERT IGNORE INTO admins (name, username, email, password_hash, created_at) VALUES ('Administrator', 'admin', 'admin@example.com', '$2y$10$tKu16ScwXMkxmUQCTfDO..UZ3Nvf2dX5Uiss.0Iar6KP/CfrwZGLK', NOW());

-- Ticket pool 0001 - 0700 (stored as text to keep leading zeros)
INSERT IGNORE INTO ticket_numbers (ticket_number, status) VALUES
('0001','available'),('0002','available'),('0003','available'),('0004','available'),('0005','available'),('0006','available'),('0007','available'),('0008','available'),('0009','available'),('0010','available'),
('0011','available'),('0012','available'),('0013','available'),('0014','available'),('0015','available'),('0016','available'),('0017','available'),('0018','available'),('0019','available'),('0020','available'),
('0021','available'),('0022','available'),('0023','available'),('0024','available'),('0025','available'),('0026','available'),('0027','available'),('0028','available'),('0029','available'),('0030','available'),
('0031','available'),('0032','available'),('0033','available'),('0034','available'),('0035','available'),('0036','available'),('0037','available'),('0038','available'),('0039','available'),('0040','available'),
('0041','available'),('0042','available'),('0043','available'),('0044','available'),('0045','available'),('0046','available'),('0047','available'),('0048','available'),('0049','available'),('0050','available'),
('0051','available'),('0052','available'),('0053','available'),('0054','available'),('0055','available'),('0056','available'),('0057','available'),('0058','available'),('0059','available'),('0060','available'),
('0061','available'),('0062','available'),('0063','available'),('0064','available'),('0065','available'),('0066','available'),('0067','available'),('0068','available'),('0069','available'),('0070','available'),
('0071','available'),('0072','available'),('0073','available'),('0074','available'),('0075','available'),('0076','available'),('0077','available'),('0078','available'),('0079','available'),('0080','available'),
('0081','available'),('0082','available'),('0083','available'),('0084','available'),('0085','available'),('0086','available'),('0087','available'),('0088','available'),('0089','available'),('0090','available'),
('0091','available'),('0092','available'),('0093','available'),('0094','available'),('0095','available'),('0096','available'),('0097','available'),('0098','available'),('0099','available'),('0100','available'),
('0101','available'),('0102','available'),('0103','available'),('0104','available'),('0105','available'),('0106','available'),('0107','available'),('0108','available'),('0109','available'),('0110','available'),
('0111','available'),('0112','available'),('0113','available'),('0114','available'),('0115','available'),('0116','available'),('0117','available'),('0118','available'),('0119','available'),('0120','available'),
('0121','available'),('0122','available'),('0123','available'),('0124','available'),('0125','available'),('0126','available'),('0127','available'),('0128','available'),('0129','available'),('0130','available'),
('0131','available'),('0132','available'),('0133','available'),('0134','available'),('0135','available'),('0136','available'),('0137','available'),('0138','available'),('0139','available'),('0140','available'),
('0141','available'),('0142','available'),('0143','available'),('0144','available'),('0145','available'),('0146','available'),('0147','available'),('0148','available'),('0149','available'),('0150','available'),
('0151','available'),('0152','available'),('0153','available'),('0154','available'),('0155','available'),('0156','available'),('0157','available'),('0158','available'),('0159','available'),('0160','available'),
('0161','available'),('0162','available'),('0163','available'),('0164','available'),('0165','available'),('0166','available'),('0167','available'),('0168','available'),('0169','available'),('0170','available'),
('0171','available'),('0172','available'),('0173','available'),('0174','available'),('0175','available'),('0176','available'),('0177','available'),('0178','available'),('0179','available'),('0180','available'),
('0181','available'),('0182','available'),('0183','available'),('0184','available'),('0185','available'),('0186','available'),('0187','available'),('0188','available'),('0189','available'),('0190','available'),
('0191','available'),('0192','available'),('0193','available'),('0194','available'),('0195','available'),('0196','available'),('0197','available'),('0198','available'),('0199','available'),('0200','available'),
('0201','available'),('0202','available'),('0203','available'),('0204','available'),('0205','available'),('0206','available'),('0207','available'),('0208','available'),('0209','available'),('0210','available'),
('0211','available'),('0212','available'),('0213','available'),('0214','available'),('0215','available'),('0216','available'),('0217','available'),('0218','available'),('0219','available'),('0220','available'),
('0221','available'),('0222','available'),('0223','available'),('0224','available'),('0225','available'),('0226','available'),('0227','available'),('0228','available'),('0229','available'),('0230','available'),
('0231','available'),('0232','available'),('0233','available'),('0234','available'),('0235','available'),('0236','available'),('0237','available'),('0238','available'),('0239','available'),('0240','available'),
('0241','available'),('0242','available'),('0243','available'),('0244','available'),('0245','available'),('0246','available'),('0247','available'),('0248','available'),('0249','available'),('0250','available'),
('0251','available'),('0252','available'),('0253','available'),('0254','available'),('0255','available'),('0256','available'),('0257','available'),('0258','available'),('0259','available'),('0260','available'),
('0261','available'),('0262','available'),('0263','available'),('0264','available'),('0265','available'),('0266','available'),('0267','available'),('0268','available'),('0269','available'),('0270','available'),
('0271','available'),('0272','available'),('0273','available'),('0274','available'),('0275','available'),('0276','available'),('0277','available'),('0278','available'),('0279','available'),('0280','available'),
('0281','available'),('0282','available'),('0283','available'),('0284','available'),('0285','available'),('0286','available'),('0287','available'),('0288','available'),('0289','available'),('0290','available'),
('0291','available'),('0292','available'),('0293','available'),('0294','available'),('0295','available'),('0296','available'),('0297','available'),('0298','available'),('0299','available'),('0300','available'),
('0301','available'),('0302','available'),('0303','available'),('0304','available'),('0305','available'),('0306','available'),('0307','available'),('0308','available'),('0309','available'),('0310','available'),
('0311','available'),('0312','available'),('0313','available'),('0314','available'),('0315','available'),('0316','available'),('0317','available'),('0318','available'),('0319','available'),('0320','available'),
('0321','available'),('0322','available'),('0323','available'),('0324','available'),('0325','available'),('0326','available'),('0327','available'),('0328','available'),('0329','available'),('0330','available'),
('0331','available'),('0332','available'),('0333','available'),('0334','available'),('0335','available'),('0336','available'),('0337','available'),('0338','available'),('0339','available'),('0340','available'),
('0341','available'),('0342','available'),('0343','available'),('0344','available'),('0345','available'),('0346','available'),('0347','available'),('0348','available'),('0349','available'),('0350','available'),
('0351','available'),('0352','available'),('0353','available'),('0354','available'),('0355','available'),('0356','available'),('0357','available'),('0358','available'),('0359','available'),('0360','available'),
('0361','available'),('0362','available'),('0363','available'),('0364','available'),('0365','available'),('0366','available'),('0367','available'),('0368','available'),('0369','available'),('0370','available'),
('0371','available'),('0372','available'),('0373','available'),('0374','available'),('0375','available'),('0376','available'),('0377','available'),('0378','available'),('0379','available'),('0380','available'),
('0381','available'),('0382','available'),('0383','available'),('0384','available'),('0385','available'),('0386','available'),('0387','available'),('0388','available'),('0389','available'),('0390','available'),
('0391','available'),('0392','available'),('0393','available'),('0394','available'),('0395','available'),('0396','available'),('0397','available'),('0398','available'),('0399','available'),('0400','available'),
('0401','available'),('0402','available'),('0403','available'),('0404','available'),('0405','available'),('0406','available'),('0407','available'),('0408','available'),('0409','available'),('0410','available'),
('0411','available'),('0412','available'),('0413','available'),('0414','available'),('0415','available'),('0416','available'),('0417','available'),('0418','available'),('0419','available'),('0420','available'),
('0421','available'),('0422','available'),('0423','available'),('0424','available'),('0425','available'),('0426','available'),('0427','available'),('0428','available'),('0429','available'),('0430','available'),
('0431','available'),('0432','available'),('0433','available'),('0434','available'),('0435','available'),('0436','available'),('0437','available'),('0438','available'),('0439','available'),('0440','available'),
('0441','available'),('0442','available'),('0443','available'),('0444','available'),('0445','available'),('0446','available'),('0447','available'),('0448','available'),('0449','available'),('0450','available'),
('0451','available'),('0452','available'),('0453','available'),('0454','available'),('0455','available'),('0456','available'),('0457','available'),('0458','available'),('0459','available'),('0460','available'),
('0461','available'),('0462','available'),('0463','available'),('0464','available'),('0465','available'),('0466','available'),('0467','available'),('0468','available'),('0469','available'),('0470','available'),
('0471','available'),('0472','available'),('0473','available'),('0474','available'),('0475','available'),('0476','available'),('0477','available'),('0478','available'),('0479','available'),('0480','available'),
('0481','available'),('0482','available'),('0483','available'),('0484','available'),('0485','available'),('0486','available'),('0487','available'),('0488','available'),('0489','available'),('0490','available'),
('0491','available'),('0492','available'),('0493','available'),('0494','available'),('0495','available'),('0496','available'),('0497','available'),('0498','available'),('0499','available'),('0500','available'),
('0501','available'),('0502','available'),('0503','available'),('0504','available'),('0505','available'),('0506','available'),('0507','available'),('0508','available'),('0509','available'),('0510','available'),
('0511','available'),('0512','available'),('0513','available'),('0514','available'),('0515','available'),('0516','available'),('0517','available'),('0518','available'),('0519','available'),('0520','available'),
('0521','available'),('0522','available'),('0523','available'),('0524','available'),('0525','available'),('0526','available'),('0527','available'),('0528','available'),('0529','available'),('0530','available'),
('0531','available'),('0532','available'),('0533','available'),('0534','available'),('0535','available'),('0536','available'),('0537','available'),('0538','available'),('0539','available'),('0540','available'),
('0541','available'),('0542','available'),('0543','available'),('0544','available'),('0545','available'),('0546','available'),('0547','available'),('0548','available'),('0549','available'),('0550','available'),
('0551','available'),('0552','available'),('0553','available'),('0554','available'),('0555','available'),('0556','available'),('0557','available'),('0558','available'),('0559','available'),('0560','available'),
('0561','available'),('0562','available'),('0563','available'),('0564','available'),('0565','available'),('0566','available'),('0567','available'),('0568','available'),('0569','available'),('0570','available'),
('0571','available'),('0572','available'),('0573','available'),('0574','available'),('0575','available'),('0576','available'),('0577','available'),('0578','available'),('0579','available'),('0580','available'),
('0581','available'),('0582','available'),('0583','available'),('0584','available'),('0585','available'),('0586','available'),('0587','available'),('0588','available'),('0589','available'),('0590','available'),
('0591','available'),('0592','available'),('0593','available'),('0594','available'),('0595','available'),('0596','available'),('0597','available'),('0598','available'),('0599','available'),('0600','available'),
('0601','available'),('0602','available'),('0603','available'),('0604','available'),('0605','available'),('0606','available'),('0607','available'),('0608','available'),('0609','available'),('0610','available'),
('0611','available'),('0612','available'),('0613','available'),('0614','available'),('0615','available'),('0616','available'),('0617','available'),('0618','available'),('0619','available'),('0620','available'),
('0621','available'),('0622','available'),('0623','available'),('0624','available'),('0625','available'),('0626','available'),('0627','available'),('0628','available'),('0629','available'),('0630','available'),
('0631','available'),('0632','available'),('0633','available'),('0634','available'),('0635','available'),('0636','available'),('0637','available'),('0638','available'),('0639','available'),('0640','available'),
('0641','available'),('0642','available'),('0643','available'),('0644','available'),('0645','available'),('0646','available'),('0647','available'),('0648','available'),('0649','available'),('0650','available'),
('0651','available'),('0652','available'),('0653','available'),('0654','available'),('0655','available'),('0656','available'),('0657','available'),('0658','available'),('0659','available'),('0660','available'),
('0661','available'),('0662','available'),('0663','available'),('0664','available'),('0665','available'),('0666','available'),('0667','available'),('0668','available'),('0669','available'),('0670','available'),
('0671','available'),('0672','available'),('0673','available'),('0674','available'),('0675','available'),('0676','available'),('0677','available'),('0678','available'),('0679','available'),('0680','available'),
('0681','available'),('0682','available'),('0683','available'),('0684','available'),('0685','available'),('0686','available'),('0687','available'),('0688','available'),('0689','available'),('0690','available'),
('0691','available'),('0692','available'),('0693','available'),('0694','available'),('0695','available'),('0696','available'),('0697','available'),('0698','available'),('0699','available'),('0700','available');
