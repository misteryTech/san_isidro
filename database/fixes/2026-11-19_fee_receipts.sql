-- ============================================================================
-- Membership fee receipts
--
-- The three fee tables were EMPTY (0 rows) when this was written. The code
-- works before and after this script, and the script is safe to run again.
--
-- 1. monthly_dues.month was YEAR(4), but the pages treat it as a date
--    (month name, YEAR(month)) -> store the paid month as a DATE (YYYY-MM-01).
--    Rows saved before this script only have a year: they become January 1
--    of that year (the month was never stored).
-- 2. regional_fees.receipt_no was INT -> text, like the other two tables
--    (receipt numbers such as "OR-0012").
-- 3. Every fee gets paid_at (date/time paid) and recorded_by (who took it,
--    e.g. "Tess Treasurer (Treasurer)") for the receipt.
--
-- Run once in phpMyAdmin > your database > SQL tab.
-- ============================================================================

-- 1. monthly_dues.month: YEAR -> DATE (via text, so existing years convert)
ALTER TABLE monthly_dues MODIFY month VARCHAR(10) NULL;
UPDATE monthly_dues SET month = CONCAT(month, '-01-01') WHERE month REGEXP '^[0-9]{4}$';
ALTER TABLE monthly_dues MODIFY month DATE NULL;

-- 2. regional receipt numbers as text
ALTER TABLE regional_fees MODIFY receipt_no VARCHAR(255) NULL;

-- 3. when paid / who recorded it
ALTER TABLE membership_fees
    ADD COLUMN IF NOT EXISTS paid_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ADD COLUMN IF NOT EXISTS recorded_by VARCHAR(255) NULL;
ALTER TABLE monthly_dues
    ADD COLUMN IF NOT EXISTS paid_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ADD COLUMN IF NOT EXISTS recorded_by VARCHAR(255) NULL;
ALTER TABLE regional_fees
    ADD COLUMN IF NOT EXISTS paid_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ADD COLUMN IF NOT EXISTS recorded_by VARCHAR(255) NULL;
