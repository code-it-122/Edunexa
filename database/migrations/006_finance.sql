-- ============================================================
-- Migration 006: Finance Module (Module B)
-- Additive only. Money is DECIMAL(12,2). Never delete; use status/void.
-- Identity enforced in includes/finance.php:
--   gross = collected + pending + concessions + scholarships
-- ============================================================

CREATE TABLE IF NOT EXISTS fee_structures (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    academic_year_id INT UNSIGNED NULL,
    class_id         INT UNSIGNED NULL,
    name             VARCHAR(150) NOT NULL,
    category         VARCHAR(80)  NOT NULL DEFAULT 'tuition',
    amount           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    due_date         DATE NULL,
    is_active        TINYINT(1) NOT NULL DEFAULT 1,
    is_demo          TINYINT(1) NOT NULL DEFAULT 0,
    created_by       INT UNSIGNED NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_fee_struct_class (class_id),
    KEY idx_fee_struct_year  (academic_year_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_invoices (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_no       VARCHAR(40)  NOT NULL,
    student_id       INT UNSIGNED NOT NULL,
    class_id         INT UNSIGNED NULL,
    academic_year_id INT UNSIGNED NULL,
    billing_month    CHAR(7)      NULL,
    issue_date       DATE         NOT NULL,
    due_date         DATE         NULL,
    gross_amount     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status           ENUM('open','partial','paid','void') NOT NULL DEFAULT 'open',
    void_reason      VARCHAR(255) NULL,
    voided_by        INT UNSIGNED NULL,
    voided_at        DATETIME     NULL,
    notes            TEXT         NULL,
    is_demo          TINYINT(1) NOT NULL DEFAULT 0,
    created_by       INT UNSIGNED NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_invoice_no (invoice_no),
    KEY idx_inv_student (student_id),
    KEY idx_inv_status  (status),
    KEY idx_inv_month   (billing_month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoice_items (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id       INT UNSIGNED NOT NULL,
    fee_structure_id INT UNSIGNED NULL,
    description      VARCHAR(200) NOT NULL,
    amount           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_inv_items_invoice (invoice_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fee_concessions (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id  INT UNSIGNED NOT NULL,
    student_id  INT UNSIGNED NOT NULL,
    reason      VARCHAR(200) NOT NULL,
    amount      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status      ENUM('active','void') NOT NULL DEFAULT 'active',
    void_reason VARCHAR(255) NULL,
    voided_by   INT UNSIGNED NULL,
    voided_at   DATETIME     NULL,
    approved_by INT UNSIGNED NULL,
    is_demo     TINYINT(1) NOT NULL DEFAULT 0,
    created_by  INT UNSIGNED NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_conc_invoice (invoice_id),
    KEY idx_conc_student (student_id),
    KEY idx_conc_status  (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS scholarships (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(150) NOT NULL,
    description VARCHAR(255) NULL,
    max_amount  DECIMAL(12,2) NULL,
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    is_demo     TINYINT(1) NOT NULL DEFAULT 0,
    created_by  INT UNSIGNED NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS scholarship_applications (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    scholarship_id INT UNSIGNED NOT NULL,
    invoice_id     INT UNSIGNED NOT NULL,
    student_id     INT UNSIGNED NOT NULL,
    amount         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status         ENUM('pending','active','rejected','void') NOT NULL DEFAULT 'active',
    reason         VARCHAR(255) NULL,
    void_reason    VARCHAR(255) NULL,
    voided_by      INT UNSIGNED NULL,
    voided_at      DATETIME     NULL,
    approved_by    INT UNSIGNED NULL,
    is_demo        TINYINT(1) NOT NULL DEFAULT 0,
    created_by     INT UNSIGNED NULL,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_sch_app_invoice (invoice_id),
    KEY idx_sch_app_student (student_id),
    KEY idx_sch_app_status  (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fee_payments (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    receipt_no   VARCHAR(40)  NOT NULL,
    invoice_id   INT UNSIGNED NOT NULL,
    student_id   INT UNSIGNED NOT NULL,
    payment_date DATE         NOT NULL,
    amount       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    payment_mode ENUM('cash','bank_transfer','card','cheque','online','other') NOT NULL DEFAULT 'cash',
    reference_no VARCHAR(100) NULL,
    status       ENUM('posted','void') NOT NULL DEFAULT 'posted',
    void_reason  VARCHAR(255) NULL,
    voided_by    INT UNSIGNED NULL,
    voided_at    DATETIME     NULL,
    notes        VARCHAR(255) NULL,
    is_demo      TINYINT(1) NOT NULL DEFAULT 0,
    recorded_by  INT UNSIGNED NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_receipt_no (receipt_no),
    KEY idx_pay_invoice (invoice_id),
    KEY idx_pay_student (student_id),
    KEY idx_pay_date    (payment_date),
    KEY idx_pay_status  (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS expense_categories (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    slug        VARCHAR(100) NOT NULL,
    is_system   TINYINT(1) NOT NULL DEFAULT 0,
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_exp_cat_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed system-managed Salaries category (idempotent)
INSERT IGNORE INTO expense_categories (name, slug, is_system, is_active)
VALUES ('Salaries', 'salaries', 1, 1);

CREATE TABLE IF NOT EXISTS expenses (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id    INT UNSIGNED NOT NULL,
    expense_date   DATE         NOT NULL,
    description    VARCHAR(255) NOT NULL,
    vendor         VARCHAR(150) NULL,
    amount         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    payment_mode   ENUM('cash','bank_transfer','card','cheque','online','other') NOT NULL DEFAULT 'bank_transfer',
    reference_no   VARCHAR(100) NULL,
    source_type    VARCHAR(40)  NULL,
    source_id      INT UNSIGNED NULL,
    status         ENUM('posted','void') NOT NULL DEFAULT 'posted',
    void_reason    VARCHAR(255) NULL,
    voided_by      INT UNSIGNED NULL,
    voided_at      DATETIME     NULL,
    is_demo        TINYINT(1) NOT NULL DEFAULT 0,
    recorded_by    INT UNSIGNED NULL,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_expense_source (source_type, source_id),
    KEY idx_exp_cat    (category_id),
    KEY idx_exp_date   (expense_date),
    KEY idx_exp_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS other_income (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    income_date  DATE         NOT NULL,
    source       VARCHAR(150) NOT NULL,
    description  VARCHAR(255) NULL,
    amount       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    payment_mode ENUM('cash','bank_transfer','card','cheque','online','other') NOT NULL DEFAULT 'bank_transfer',
    reference_no VARCHAR(100) NULL,
    status       ENUM('posted','void') NOT NULL DEFAULT 'posted',
    void_reason  VARCHAR(255) NULL,
    voided_by    INT UNSIGNED NULL,
    voided_at    DATETIME     NULL,
    is_demo      TINYINT(1) NOT NULL DEFAULT 0,
    recorded_by  INT UNSIGNED NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_oi_date   (income_date),
    KEY idx_oi_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS budgets (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    academic_year_id INT UNSIGNED NULL,
    fiscal_year      VARCHAR(20)  NOT NULL,
    category_id      INT UNSIGNED NOT NULL,
    allocated_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    notes            VARCHAR(255) NULL,
    status           ENUM('active','void') NOT NULL DEFAULT 'active',
    created_by       INT UNSIGNED NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_budget_year_cat (fiscal_year, category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
