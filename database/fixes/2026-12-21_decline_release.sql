-- ============================================================================
-- Decline a payment release request: who, when and why
--
-- Only adds three empty columns; existing requests are unchanged.
-- Until this is run the Decline button is switched off; everything else works.
-- Safe to run again.
--
-- Run once in phpMyAdmin > your database > SQL tab.
-- ============================================================================

ALTER TABLE payment_release_requests
    ADD COLUMN IF NOT EXISTS declined_at    DATETIME     NULL,
    ADD COLUMN IF NOT EXISTS declined_by    VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS decline_reason VARCHAR(255) NULL;
