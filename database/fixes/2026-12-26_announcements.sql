-- ============================================================================
-- Announcements / posts shown on the dashboards
--
-- Adds one new, empty table. Nothing existing is changed.
-- Until this is run, the Announcements page shows a setup notice and the
-- dashboards simply show no posts. Safe to run again.
--
-- Run once in phpMyAdmin > your database > SQL tab.
-- ============================================================================

CREATE TABLE IF NOT EXISTS announcements (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title        VARCHAR(150) NOT NULL,
    body         TEXT         NOT NULL,
    attachment   VARCHAR(100) NULL,          -- stored file name in assets/uploads/announcements
    audience     VARCHAR(10)  NOT NULL DEFAULT 'all',        -- all | members | staff
    status       VARCHAR(10)  NOT NULL DEFAULT 'published',  -- published | hidden
    is_pinned    TINYINT(1)   NOT NULL DEFAULT 0,
    show_from    DATE         NULL,          -- empty = right away
    show_until   DATE         NULL,          -- empty = no end date
    created_by   VARCHAR(255) NOT NULL,
    created_at   DATETIME     NOT NULL,
    updated_by   VARCHAR(255) NULL,
    updated_at   DATETIME     NULL,
    PRIMARY KEY (id),
    KEY idx_announcements_live (status, show_from, show_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
