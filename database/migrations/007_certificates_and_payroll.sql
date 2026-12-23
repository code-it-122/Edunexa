-- ============================================================
-- Migration 007: School Settings, Certificates & Payroll (Module D)
-- Additive only. Single empty school_settings row (no fake details).
-- ============================================================

CREATE TABLE IF NOT EXISTS school_settings (
    id                     TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    school_name            VARCHAR(200) NULL,
    school_address         VARCHAR(300) NULL,
    school_phone           VARCHAR(50)  NULL,
    school_email           VARCHAR(150) NULL,
    school_website         VARCHAR(150) NULL,
    logo_path              VARCHAR(255) NULL,
    signatory_name         VARCHAR(150) NULL,
    signatory_designation  VARCHAR(150) NULL,
    signature_image_path   VARCHAR(255) NULL,
    stamp_image_path       VARCHAR(255) NULL,
    attendance_edit_window_days INT UNSIGNED NOT NULL DEFAULT 2,
    updated_by             INT UNSIGNED NULL,
    updated_at             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed single empty row so schools fill in their own details
INSERT IGNORE INTO school_settings (id, attendance_edit_window_days) VALUES (1, 2);

CREATE TABLE IF NOT EXISTS certificate_counters (
    year_num   SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
    last_seq   INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS certificates (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    certificate_no VARCHAR(40)  NOT NULL,
    staff_id       INT UNSIGNED NOT NULL,
    user_id        INT UNSIGNED NOT NULL,
    cert_type      VARCHAR(80)  NOT NULL DEFAULT 'service',
    title          VARCHAR(180) NOT NULL,
    body_text      TEXT         NULL,
    issue_date     DATE         NOT NULL,
    snapshot_json  LONGTEXT     NOT NULL,
    status         ENUM('issued','revoked') NOT NULL DEFAULT 'issued',
    revoke_reason  VARCHAR(255) NULL,
    revoked_by     INT UNSIGNED NULL,
    revoked_at     DATETIME     NULL,
    issued_by      INT UNSIGNED NOT NULL,
    is_demo        TINYINT(1) NOT NULL DEFAULT 0,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_certificate_no (certificate_no),
    KEY idx_cert_staff (staff_id),
    KEY idx_cert_user  (user_id),
    KEY idx_cert_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salary_structures (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    staff_id     INT UNSIGNED NOT NULL,
    basic_salary DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    effective_from DATE NOT NULL,
    is_active    TINYINT(1) NOT NULL DEFAULT 1,
    notes        VARCHAR(255) NULL,
    created_by   INT UNSIGNED NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_sal_struct_staff (staff_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salary_structure_items (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    structure_id INT UNSIGNED NOT NULL,
    item_type    ENUM('allowance','deduction') NOT NULL,
    label        VARCHAR(120) NOT NULL,
    amount       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    KEY idx_sal_struct_items (structure_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_bank_details (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    staff_id          INT UNSIGNED NOT NULL,
    bank_name         VARCHAR(150) NULL,
    account_holder    VARCHAR(150) NULL,
    account_last4     CHAR(4)      NULL,
    ifsc_or_routing   VARCHAR(40)  NULL,
    updated_by        INT UNSIGNED NULL,
    updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_staff_bank (staff_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salary_slips (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slip_no          VARCHAR(40)  NOT NULL,
    staff_id         INT UNSIGNED NOT NULL,
    user_id          INT UNSIGNED NOT NULL,
    pay_month        CHAR(7)      NOT NULL,
    basic_amount     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_allowances DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_deductions DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    net_amount       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status           ENUM('draft','approved','paid','void') NOT NULL DEFAULT 'draft',
    payment_date     DATE         NULL,
    payment_mode     ENUM('bank_transfer','cash','cheque','other') NULL,
    payment_ref      VARCHAR(100) NULL,
    void_reason      VARCHAR(255) NULL,
    voided_by        INT UNSIGNED NULL,
    voided_at        DATETIME     NULL,
    approved_by      INT UNSIGNED NULL,
    approved_at      DATETIME     NULL,
    paid_by          INT UNSIGNED NULL,
    paid_at          DATETIME     NULL,
    snapshot_json    LONGTEXT     NULL,
    is_demo          TINYINT(1) NOT NULL DEFAULT 0,
    created_by       INT UNSIGNED NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_slip_no (slip_no),
    UNIQUE KEY uq_staff_month (staff_id, pay_month),
    KEY idx_slip_user   (user_id),
    KEY idx_slip_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salary_slip_items (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slip_id   INT UNSIGNED NOT NULL,
    item_type ENUM('allowance','deduction') NOT NULL,
    label     VARCHAR(120) NOT NULL,
    amount    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    KEY idx_slip_items_slip (slip_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
