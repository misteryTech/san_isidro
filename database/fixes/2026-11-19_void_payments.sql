-- ============================================================================
-- Void payments
--
-- Adds a 'voided' status and who / when / why to every payment table.
-- Voided payments are kept (never deleted) and stop counting everywhere.
-- Existing statuses and defaults are unchanged. Safe to run again.
-- (All four tables were empty when this was written.)
--
-- Run once in phpMyAdmin > your database > SQL tab.
-- ============================================================================

-- Mortuary contributions (walk-in + cashless)
ALTER TABLE payments
    MODIFY payment_status ENUM('pending','completed','failed','voided') NULL DEFAULT 'pending',
    ADD COLUMN IF NOT EXISTS voided_at   DATETIME     NULL,
    ADD COLUMN IF NOT EXISTS voided_by   VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS void_reason VARCHAR(255) NULL;

-- Membership fees
ALTER TABLE membership_fees
    MODIFY status ENUM('pending','paid','voided') NULL DEFAULT 'pending',
    ADD COLUMN IF NOT EXISTS voided_at   DATETIME     NULL,
    ADD COLUMN IF NOT EXISTS voided_by   VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS void_reason VARCHAR(255) NULL;

ALTER TABLE monthly_dues
    MODIFY status ENUM('pending','paid','voided') NULL DEFAULT 'pending',
    ADD COLUMN IF NOT EXISTS voided_at   DATETIME     NULL,
    ADD COLUMN IF NOT EXISTS voided_by   VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS void_reason VARCHAR(255) NULL;

ALTER TABLE regional_fees
    MODIFY status ENUM('pending','paid','voided') NULL DEFAULT 'pending',
    ADD COLUMN IF NOT EXISTS voided_at   DATETIME     NULL,
    ADD COLUMN IF NOT EXISTS voided_by   VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS void_reason VARCHAR(255) NULL;
