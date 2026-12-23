-- ============================================================
-- Migration 008: School Calendar & New Attendance Table (Module E)
-- Keeps legacy `attendance` table read-only as historical archive.
-- ============================================================

CREATE TABLE IF NOT EXISTS school_calendar (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    calendar_date DATE         NOT NULL,
    day_type      ENUM('working','holiday','weekend','exam','event') NOT NULL DEFAULT 'working',
    label         VARCHAR(150) NULL,
    is_demo       TINYINT(1) NOT NULL DEFAULT 0,
    created_by    INT UNSIGNED NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_calendar_date (calendar_date),
    KEY idx_cal_type (day_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_attendance (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id      INT UNSIGNED NOT NULL,
    class_id        INT UNSIGNED NOT NULL,
    attendance_date DATE         NOT NULL,
    session         ENUM('morning','afternoon') NOT NULL DEFAULT 'morning',
    status          ENUM('present','absent','leave') NOT NULL,
    marked_by       INT UNSIGNED NOT NULL,
    remarks         VARCHAR(255) NULL,
    is_demo         TINYINT(1) NOT NULL DEFAULT 0,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_stu_att_session (student_id, attendance_date, session),
    KEY idx_sa_class_date (class_id, attendance_date),
    KEY idx_sa_date       (attendance_date),
    KEY idx_sa_status     (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
