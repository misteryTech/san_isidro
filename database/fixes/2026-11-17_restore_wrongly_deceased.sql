-- ============================================================================
-- Restore members wrongly marked "Deceased"
--
-- Bug (fixed in president/transaction/php/deceased_transaction.php):
-- processing a death-benefit claim set the member to Deceased even when the
-- claim was REJECTED, which also locked them out of their account.
--
-- Only that handler ever sets status = 'Deceased' (the president's controls
-- only set Active/Inactive), so a Deceased member with NO approved claim can
-- only have been caused by this bug.
--
-- HOW TO RUN (phpMyAdmin > your database > SQL tab):
--   0. Back up user_table first (phpMyAdmin > user_table > Export).
--   1. Run STEP 1 alone and check every name on the list is really alive.
--   2. Run STEP 2 alone. "Rows affected" should equal the STEP 1 row count.
-- ============================================================================


-- STEP 1: PREVIEW - who will be restored (changes nothing)
SELECT u.id, u.osca_id, u.first_name, u.last_name, u.status,
       (SELECT GROUP_CONCAT(d.status) FROM deceased_benefit_applications d
         WHERE d.osca_id = u.osca_id) AS claim_statuses
FROM user_table u
WHERE u.status = 'Deceased'
  AND NOT EXISTS (SELECT 1 FROM deceased_benefit_applications d
                  WHERE d.osca_id = u.osca_id AND d.status = 'Approved');


-- STEP 2: RESTORE - set them back to Active
-- (Their status before the claim isn't recorded anywhere; if someone was
--  Inactive before, set them Inactive again from the president's Staff page.)
UPDATE user_table u
SET u.status = 'Active'
WHERE u.status = 'Deceased'
  AND NOT EXISTS (SELECT 1 FROM deceased_benefit_applications d
                  WHERE d.osca_id = u.osca_id AND d.status = 'Approved');
