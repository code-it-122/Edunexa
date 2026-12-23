-- ============================================================
-- Migration 010: Demo Extra Flag (Non-destructive)
-- Keeps all existing student rows; flags the 14 extra demo rows
-- in Grade 8 A (+9) and Grade 9 A (+5) so per-class canonical
-- demo count is exactly 5 per active class (65 total across 13 classes).
-- ============================================================

ALTER TABLE students
    ADD COLUMN IF NOT EXISTS is_demo_extra TINYINT(1) NOT NULL DEFAULT 0 AFTER is_demo;
