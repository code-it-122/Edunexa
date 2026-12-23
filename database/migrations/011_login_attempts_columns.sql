-- ============================================================
-- Migration 011: Extend existing login_attempts table (additive)
-- Adds email, attempt_time, success columns needed by email+IP throttle.
-- ============================================================

ALTER TABLE login_attempts
    ADD COLUMN IF NOT EXISTS email        VARCHAR(190) NULL AFTER user_id,
    ADD COLUMN IF NOT EXISTS attempt_time DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER ip_address,
    ADD COLUMN IF NOT EXISTS success      TINYINT(1)   NOT NULL DEFAULT 0 AFTER attempt_time;
