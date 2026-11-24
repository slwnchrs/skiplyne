-- ===========================================================================
-- SkipLyne - School Canteen Pre-Ordering System
-- MySQL schema (canteen_db)
--
-- Run with:  mysql -u root -p < database/schema.sql
--
-- The script is idempotent (CREATE TABLE IF NOT EXISTS) so it can be re-run
-- safely against an existing installation without dropping live data.
-- ===========================================================================

CREATE DATABASE IF NOT EXISTS canteen_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE canteen_db;

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- Users and roles
-- ---------------------------------------------------------------------------
-- One table holds every actor in the system. `role` drives authorisation:
--   student | teacher  -> ordering and order history
--   staff              -> kitchen queue / order state transitions
--   admin              -> menu, categories, inventory and reporting
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name      VARCHAR(120) NOT NULL,
    email          VARCHAR(190) NOT NULL,
    password_hash  VARCHAR(255) NOT NULL,
    role           ENUM('student', 'teacher', 'staff', 'admin') NOT NULL DEFAULT 'student',
    is_active      TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at  DATETIME NULL DEFAULT NULL,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role),
    KEY idx_users_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Menu taxonomy
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS categories (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name           VARCHAR(80) NOT NULL,
    slug           VARCHAR(100) NOT NULL,
    description    VARCHAR(255) NULL DEFAULT NULL,
    display_order  INT UNSIGNED NOT NULL DEFAULT 0,
    is_active      TINYINT(1) NOT NULL DEFAULT 1,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categories_slug (slug),
    KEY idx_categories_active_order (is_active, display_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS menu_items (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id    INT UNSIGNED NULL DEFAULT NULL,
    name           VARCHAR(150) NOT NULL,
    slug           VARCHAR(180) NOT NULL,
    description    TEXT NULL DEFAULT NULL,
    price          DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    image_path     VARCHAR(255) NULL DEFAULT NULL,
    is_active      TINYINT(1) NOT NULL DEFAULT 1,
    display_order  INT UNSIGNED NOT NULL DEFAULT 0,
    -- Stock was merged in from the retired daily_inventory screen.
    stock_total          INT UNSIGNED NOT NULL DEFAULT 0,
    stock_remaining      INT UNSIGNED NOT NULL DEFAULT 0,
    low_stock_threshold  INT UNSIGNED NOT NULL DEFAULT 5,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_menu_items_slug (slug),
    KEY idx_menu_items_category (category_id),
    KEY idx_menu_items_active_order (is_active, display_order),
    CONSTRAINT fk_menu_items_category
        FOREIGN KEY (category_id) REFERENCES categories (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Service shifts & app settings
-- ---------------------------------------------------------------------------
-- A shift is the admin's recorded start/end of service for one calendar day.
-- These timestamps feed the admin sales graph; "sold out today" is no longer a
-- standalone flag. app_settings holds the admin-uploaded cashless QR image.
-- ---------------------------------------------------------------------------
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

CREATE TABLE IF NOT EXISTS app_settings (
    setting_key    VARCHAR(64) NOT NULL,
    setting_value  TEXT NULL DEFAULT NULL,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Notification inbox
-- ---------------------------------------------------------------------------
-- Updates accumulate here until the owner opens /notifications; viewing the
-- page wipes the list. Notifications are per user, so an account never sees
-- another account's order activity.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS notifications (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NOT NULL,
    type        VARCHAR(32) NOT NULL DEFAULT 'update',
    title       VARCHAR(150) NOT NULL,
    message     VARCHAR(500) NULL DEFAULT NULL,
    is_read     TINYINT(1) NOT NULL DEFAULT 0,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notifications_user_read (user_id, is_read, created_at),
    CONSTRAINT fk_notifications_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Orders
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS orders (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_number   VARCHAR(24) NOT NULL,
    user_id        INT UNSIGNED NOT NULL,
    -- Filled in only when the customer actually collects the order and staff
    -- prints the invoice; NULL while the order is still in the kitchen.
    pickup_time    DATETIME NULL DEFAULT NULL,
    payment_method ENUM('cash', 'cashless') NOT NULL DEFAULT 'cash',
    status         ENUM('pending', 'preparing', 'ready_for_pickup', 'completed', 'cancelled')
                   NOT NULL DEFAULT 'pending',
    item_count     INT UNSIGNED NOT NULL DEFAULT 0,
    subtotal       DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    total_amount   DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    notes          VARCHAR(500) NULL DEFAULT NULL,
    placed_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_orders_number (order_number),
    KEY idx_orders_user (user_id),
    KEY idx_orders_status_placed (status, placed_at),
    KEY idx_orders_pickup (pickup_time),
    CONSTRAINT fk_orders_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Order line items
-- ---------------------------------------------------------------------------
-- Item name and price are snapshotted at purchase time. Renaming an item or
-- changing its price must never rewrite historical receipts.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS order_items (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id           BIGINT UNSIGNED NOT NULL,
    menu_item_id       INT UNSIGNED NULL DEFAULT NULL,
    item_name          VARCHAR(150) NOT NULL,
    quantity           INT UNSIGNED NOT NULL DEFAULT 1,
    price_at_purchase  DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    line_total         DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    PRIMARY KEY (id),
    KEY idx_order_items_order (order_id),
    KEY idx_order_items_menu_item (menu_item_id),
    CONSTRAINT fk_order_items_order
        FOREIGN KEY (order_id) REFERENCES orders (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_order_items_menu_item
        FOREIGN KEY (menu_item_id) REFERENCES menu_items (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
