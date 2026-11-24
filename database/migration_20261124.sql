-- ===========================================================================
-- SkipLyne - migration: menu-item stock, service shifts, QR settings,
--                      cashless payments and actual pickup time
-- Date: 2026-11-24
--
-- Run once against the application database:
--     mysql -u root -p skipline_db < database/migration_20261124.sql
--
-- Existing orders, users, menu items and categories are preserved. Stock from
-- the most recent daily_inventory row is copied onto each menu item before the
-- retired daily_inventory table is dropped.
-- ===========================================================================

USE skipline_db;

SET NAMES utf8mb4;

-- 1. Merge inventory into menu items -----------------------------------------
ALTER TABLE menu_items
    ADD COLUMN stock_total          INT UNSIGNED NOT NULL DEFAULT 0 AFTER display_order,
    ADD COLUMN stock_remaining      INT UNSIGNED NOT NULL DEFAULT 0 AFTER stock_total,
    ADD COLUMN low_stock_threshold  INT UNSIGNED NOT NULL DEFAULT 5 AFTER stock_remaining;

UPDATE menu_items mi
INNER JOIN daily_inventory di
    ON di.id = (
        SELECT newest.id
        FROM daily_inventory newest
        WHERE newest.menu_item_id = mi.id
        ORDER BY newest.inventory_date DESC, newest.id DESC
        LIMIT 1
    )
SET mi.stock_total         = di.stock_total,
    mi.stock_remaining     = di.stock_remaining,
    mi.low_stock_threshold = di.low_stock_threshold;

-- Items that were never stocked stay at zero; admins can set limits from the
-- Menu items screen from now on.

-- 2. Service shifts (replaces the "Sold out today" flag) ---------------------
CREATE TABLE IF NOT EXISTS service_shifts (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    shift_date   DATE NOT NULL,
    started_at   DATETIME NULL DEFAULT NULL,
    ended_at     DATETIME NULL DEFAULT NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_service_shift_date (shift_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. App settings (admin-uploaded cashless QR) -------------------------------
CREATE TABLE IF NOT EXISTS app_settings (
    setting_key    VARCHAR(64) NOT NULL,
    setting_value  TEXT NULL DEFAULT NULL,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Orders: payment method + pickup time recorded at handover --------------
ALTER TABLE orders
    MODIFY COLUMN pickup_time DATETIME NULL DEFAULT NULL,
    ADD COLUMN payment_method ENUM('cash', 'cashless') NOT NULL DEFAULT 'cash' AFTER notes;

-- 5. Retire the old daily inventory table -----------------------------------
DROP TABLE IF EXISTS daily_inventory;
