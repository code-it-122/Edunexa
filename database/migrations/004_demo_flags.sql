-- ============================================================
-- 004_demo_flags.sql (Phase 1 – Demo Flag Tracking)
-- Adds is_demo TINYINT(1) DEFAULT 0 to users, students, classes.
-- Backfills from @demo.caspa emails and DEMO- admission numbers.
-- Note: Numbered 004 after existing 001_academics, 002_platform, 003_approvals_and_roles.
-- ============================================================

ALTER TABLE users
    ADD COLUMN is_demo TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active;

ALTER TABLE students
    ADD COLUMN is_demo TINYINT(1) NOT NULL DEFAULT 0 AFTER address;

ALTER TABLE classes
    ADD COLUMN is_demo TINYINT(1) NOT NULL DEFAULT 0 AFTER class_teacher_id;

UPDATE users
SET is_demo = 1
WHERE email LIKE '%@demo.caspa';

UPDATE students s
LEFT JOIN users u ON u.id = s.user_id
SET s.is_demo = 1
WHERE s.admission_number LIKE 'DEMO-%'
   OR u.email LIKE '%@demo.caspa';

UPDATE classes c
LEFT JOIN users u ON u.id = c.class_teacher_id
SET c.is_demo = 1
WHERE u.email LIKE '%@demo.caspa'
   OR EXISTS (
       SELECT 1
       FROM students s
       LEFT JOIN users su ON su.id = s.user_id
       WHERE s.class_id = c.id
         AND (s.is_demo = 1 OR s.admission_number LIKE 'DEMO-%' OR su.email LIKE '%@demo.caspa')
   );
