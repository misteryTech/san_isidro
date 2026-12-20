-- ============================================================================
-- Payment logs: who confirmed a cashless payment, and when
--
-- Only adds two empty columns; existing payments are unchanged.
-- The pages work before and after this script. Safe to run again.
--
-- Run once in phpMyAdmin > your database > SQL tab.
-- ============================================================================

ALTER TABLE payments
    ADD COLUMN IF NOT EXISTS confirmed_at DATETIME     NULL,
    ADD COLUMN IF NOT EXISTS confirmed_by VARCHAR(255) NULL;
