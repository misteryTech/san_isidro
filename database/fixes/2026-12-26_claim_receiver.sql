-- ============================================================================
-- Who actually received a released death benefit
--
-- When the treasurer releases the money they now record the person who
-- claimed it: the claimant named on the filed application, or someone else
-- (with an authorization letter). Their ID and an optional photo are kept,
-- and the Claim Logs flag releases made to someone other than the filing.
--
-- Only adds empty columns to disbursements; existing rows are unchanged.
-- Until this is run, Release works the old way (no receiver details).
-- Safe to run again.
--
-- Run once in phpMyAdmin > your database > SQL tab.
-- ============================================================================

ALTER TABLE disbursements
    ADD COLUMN IF NOT EXISTS claimed_by_name         VARCHAR(150) NULL,
    ADD COLUMN IF NOT EXISTS claimed_by_relationship VARCHAR(50)  NULL,
    ADD COLUMN IF NOT EXISTS claimed_by_contact      VARCHAR(20)  NULL,
    ADD COLUMN IF NOT EXISTS claimed_by_id_type      VARCHAR(50)  NULL,
    ADD COLUMN IF NOT EXISTS claimed_by_id_no        VARCHAR(50)  NULL,
    ADD COLUMN IF NOT EXISTS claimed_as_filed        TINYINT(1)   NULL,   -- 1 = the filed claimant, 0 = someone else
    ADD COLUMN IF NOT EXISTS claim_proof             VARCHAR(255) NULL,   -- JSON list of files in assets/uploads/claims
    ADD COLUMN IF NOT EXISTS claim_note              VARCHAR(255) NULL;
