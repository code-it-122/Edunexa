-- ============================================================
-- Migration 012: Certificate through_date (additive)
-- ============================================================

ALTER TABLE certificates
    ADD COLUMN IF NOT EXISTS through_date DATE NULL AFTER issue_date;
