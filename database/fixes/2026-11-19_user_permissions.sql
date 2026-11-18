-- ============================================================================
-- Extra permissions granted to a user by the president (admin)
-- e.g. 'payments' = a staff member may use the treasurer's payment pages
-- while the treasurer is absent. Switching it off deletes the row.
--
-- Adds ONE new table. Nothing existing is changed. Safe to run again.
-- ============================================================================

CREATE TABLE IF NOT EXISTS user_permissions (
    user_id     INT          NOT NULL,              -- user_table.id of the staff member
    permission  VARCHAR(30)  NOT NULL,              -- e.g. 'payments'
    granted_by  INT          NULL,                  -- user_table.id of the president
    granted_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, permission)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
