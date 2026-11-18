-- ============================================================================
-- Password reset requests (Forgot password -> approved by staff / president)
--
-- Adds ONE new table. Nothing existing is changed.
-- Run once in phpMyAdmin > your database > SQL tab.
-- Safe to run again (IF NOT EXISTS).
-- ============================================================================

CREATE TABLE IF NOT EXISTS password_reset_requests (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id       INT          NOT NULL,                -- user_table.id of the member
    osca_id       VARCHAR(50)  NOT NULL,
    status        VARCHAR(10)  NOT NULL DEFAULT 'Pending',  -- Pending / Approved / Rejected
    requested_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    request_ip    VARCHAR(45)  NULL,                    -- to limit repeated requests
    handled_by    INT          NULL,                    -- user_table.id of staff / president
    handled_at    DATETIME     NULL,
    remarks       VARCHAR(255) NULL,                    -- reason when rejected
    PRIMARY KEY (id),
    KEY idx_status (status, requested_at),
    KEY idx_user (user_id, status),
    KEY idx_ip (request_ip, requested_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
