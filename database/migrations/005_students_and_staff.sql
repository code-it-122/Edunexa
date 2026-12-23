-- ============================================================
-- 005_students_and_staff.sql (Phase 1 – Student & Staff Profiles, ADD-only)
-- Adds student admission fields, education/class history tables,
-- and staff_profiles, staff_qualifications, staff_work_history tables.
-- Backfills initial admission history for existing students and
-- staff_profiles (needs_review=1) for existing principal/admin/teacher users.
-- ============================================================

-- 1. Extend students table (ADD-only, nullable / defaulted)
ALTER TABLE students
    ADD COLUMN admission_date DATE NULL AFTER admission_number,
    ADD COLUMN admission_type ENUM('new','transfer','readmission') NOT NULL DEFAULT 'new' AFTER admission_date,
    ADD COLUMN phone VARCHAR(30) NULL AFTER gender,
    ADD COLUMN status ENUM('active','transferred','graduated','withdrawn') NOT NULL DEFAULT 'active' AFTER address;

-- 2. Student previous education history
CREATE TABLE IF NOT EXISTS student_education_history (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id      INT UNSIGNED NOT NULL,
    institution     VARCHAR(180) NOT NULL,
    previous_grade  VARCHAR(60)  NOT NULL,
    academic_year   VARCHAR(20)  NULL,
    board           VARCHAR(80)  NULL,
    result_summary  VARCHAR(150) NULL,
    leaving_date    DATE         NULL,
    tc_number       VARCHAR(60)  NULL,
    notes           TEXT         NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_seh_student (student_id),
    CONSTRAINT fk_seh_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Student admission / class movement history
CREATE TABLE IF NOT EXISTS student_class_history (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id       INT UNSIGNED NOT NULL,
    class_id         INT UNSIGNED NULL,
    academic_year_id INT UNSIGNED NULL,
    event            ENUM('admission','promotion','transfer_in_school','repeat') NOT NULL DEFAULT 'admission',
    effective_on     DATE         NOT NULL,
    notes            TEXT         NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_sch_student (student_id),
    KEY idx_sch_class (class_id),
    CONSTRAINT fk_sch_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    CONSTRAINT fk_sch_class   FOREIGN KEY (class_id)   REFERENCES classes(id)  ON DELETE SET NULL,
    CONSTRAINT fk_sch_ay      FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backfill one admission row per existing student
INSERT INTO student_class_history (student_id, class_id, academic_year_id, event, effective_on, notes)
SELECT s.id,
       s.class_id,
       c.academic_year_id,
       'admission',
       COALESCE(s.admission_date, DATE(s.created_at)),
       'Backfilled initial admission record'
FROM students s
LEFT JOIN classes c ON c.id = s.class_id
WHERE NOT EXISTS (
    SELECT 1
    FROM student_class_history sch
    WHERE sch.student_id = s.id AND sch.event = 'admission'
);

-- 4. Staff HR profiles (for principal, admin, teacher)
CREATE TABLE IF NOT EXISTS staff_profiles (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         INT UNSIGNED NOT NULL,
    employee_id     VARCHAR(40)  NOT NULL,
    designation     VARCHAR(100) NULL,
    department      VARCHAR(100) NULL,
    employment_type ENUM('full_time','part_time','contract','visiting') NOT NULL DEFAULT 'full_time',
    joining_date    DATE         NULL,
    phone           VARCHAR(30)  NULL,
    address         TEXT         NULL,
    status          ENUM('active','on_leave','resigned','retired','inactive') NOT NULL DEFAULT 'active',
    needs_review    TINYINT(1)   NOT NULL DEFAULT 0,
    is_demo         TINYINT(1)   NOT NULL DEFAULT 0,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_staff_user (user_id),
    UNIQUE KEY uq_staff_emp_id (employee_id),
    KEY idx_staff_status (status),
    CONSTRAINT fk_staff_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Staff qualifications
CREATE TABLE IF NOT EXISTS staff_qualifications (
    id             INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    staff_id       INT UNSIGNED      NOT NULL,
    degree         VARCHAR(150)      NOT NULL,
    institution    VARCHAR(180)      NOT NULL,
    year_completed SMALLINT UNSIGNED NULL,
    created_at     DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_sq_staff (staff_id),
    CONSTRAINT fk_sq_staff FOREIGN KEY (staff_id) REFERENCES staff_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Staff prior work history
CREATE TABLE IF NOT EXISTS staff_work_history (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id     INT UNSIGNED NOT NULL,
    organisation VARCHAR(180) NOT NULL,
    position     VARCHAR(120) NOT NULL,
    from_date    DATE         NOT NULL,
    to_date      DATE         NULL,
    notes        TEXT         NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_swh_staff (staff_id),
    CONSTRAINT fk_swh_staff FOREIGN KEY (staff_id) REFERENCES staff_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backfill one staff_profiles row per existing principal/admin/teacher user (no invented histories/qualifications)
INSERT INTO staff_profiles (user_id, employee_id, joining_date, status, needs_review, is_demo)
SELECT u.id,
       CONCAT('EMP-', LPAD(u.id, 4, '0')),
       DATE(u.created_at),
       IF(u.is_active = 1, 'active', 'inactive'),
       1,
       u.is_demo
FROM users u
WHERE u.role IN ('principal', 'admin', 'teacher')
  AND NOT EXISTS (
      SELECT 1
      FROM staff_profiles sp
      WHERE sp.user_id = u.id
  );
