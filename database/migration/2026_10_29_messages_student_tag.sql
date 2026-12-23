-- ============================================================
-- CASPA School OS – Parent Batch 2 migration
-- Adds an OPTIONAL "which child is this about" tag to messages.
--
--   * Adds ONE nullable column (messages.student_id) + index + foreign key.
--   * Does not modify, move or delete any existing row (existing rows get NULL).
--   * Run ONCE. Running it twice fails with "Duplicate column name" (harmless).
--
-- Run in phpMyAdmin (SQL tab, database `edunexa` selected) or:
--   mysql -u root edunexa < database/migrations/2026_10_29_messages_student_tag.sql
-- ============================================================

USE edunexa;

ALTER TABLE messages
    ADD COLUMN student_id INT UNSIGNED NULL AFTER receiver_id,
    ADD KEY idx_msg_student (student_id),
    ADD CONSTRAINT fk_msg_student FOREIGN KEY (student_id)
        REFERENCES students(id) ON DELETE SET NULL;