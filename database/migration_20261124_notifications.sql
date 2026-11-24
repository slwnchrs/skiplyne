-- ===========================================================================
-- SkipLyne - migration: notification inbox
-- Date: 2026-11-24 (second change set)
--
-- Run once against the application database:
--     mysql -u root -p skipline_db < database/migration_20261124_notifications.sql
--
-- Adds the notifications table used by the header bell and the /notifications
-- page. No existing data is modified.
-- ===========================================================================

USE skipline_db;

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS notifications (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NOT NULL,
    type        VARCHAR(32) NOT NULL DEFAULT 'update',
    title       VARCHAR(150) NOT NULL,
    message     VARCHAR(500) NULL DEFAULT NULL,
    is_read     TINYINT(1) NOT NULL DEFAULT 0,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notifications_user (user_id, created_at),
    CONSTRAINT fk_notifications_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE notifications
    ADD COLUMN is_read TINYINT(1) NOT NULL DEFAULT 0 AFTER message,
    ADD INDEX idx_notifications_user_read (user_id, is_read, created_at);
