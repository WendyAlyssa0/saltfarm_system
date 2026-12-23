-- =====================================================================
-- Module A: Account & Role Model
-- Salt Farm Marketplace Transformation
--
-- What this migration does (all additive — nothing existing is dropped):
--   1. Adds a normalized `roles` table (Panel 2 #6 — "add a database
--      table for role types"). The existing `users.role` ENUM column is
--      left completely untouched so every existing query/page keeps
--      working exactly as before. A trigger keeps `users.role_id` in
--      sync automatically whenever `users.role` is written, so old
--      INSERT/UPDATE code needs zero changes.
--   2. Adds seller verification columns to `users` (Panel 2 #3/#4 —
--      admin/superadmin verifies or adds farmer accounts).
--   3. Splits the name field into first/middle/last (Panel 2 #7),
--      while keeping `users.name` as the single source of truth for
--      every existing page that reads it — first/middle/last are
--      populated alongside it, backfilled from the current `name` for
--      existing rows.
--
-- Safe to re-run: every statement is guarded (IF NOT EXISTS / dynamic
-- column checks), matching the pattern used in the project's existing
-- fix_saltfarm_migration() procedure.
-- =====================================================================

USE saltfarm_system;

SET FOREIGN_KEY_CHECKS = 0;

DROP PROCEDURE IF EXISTS module_a_accounts_roles_migration;

DELIMITER //

CREATE PROCEDURE module_a_accounts_roles_migration()
BEGIN

    -- -----------------------------------------------------------------
    -- 1. ROLES TABLE (normalized reference table)
    -- -----------------------------------------------------------------
    CREATE TABLE IF NOT EXISTS roles (
        role_id INT AUTO_INCREMENT PRIMARY KEY,
        role_key VARCHAR(20) NOT NULL UNIQUE,
        role_name VARCHAR(50) NOT NULL,
        description VARCHAR(255) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    );

    INSERT IGNORE INTO roles (role_key, role_name, description) VALUES
        ('superadmin', 'Super Admin', 'Full system control. Can add farmers directly and manage admins.'),
        ('admin',      'Admin',       'Manages users, farms, orders, and seller verification.'),
        ('user',       'User',       'Regular account. Can buy, and can sell once verified as a seller.');

    -- users.role_id — additive FK column, kept in sync via trigger below
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'users'
        AND COLUMN_NAME = 'role_id'
    ) THEN
        ALTER TABLE users
        ADD COLUMN role_id INT NULL AFTER role;
    END IF;

    UPDATE users u
    INNER JOIN roles r ON r.role_key = u.role
    SET u.role_id = r.role_id
    WHERE u.role_id IS NULL;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE()
        AND TABLE_NAME = 'users'
        AND CONSTRAINT_NAME = 'fk_users_role_id'
    ) THEN
        ALTER TABLE users
        ADD CONSTRAINT fk_users_role_id
        FOREIGN KEY (role_id) REFERENCES roles(role_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'users'
        AND INDEX_NAME = 'idx_users_role_id'
    ) THEN
        ALTER TABLE users
        ADD KEY idx_users_role_id (role_id);
    END IF;


    -- -----------------------------------------------------------------
    -- 2. SELLER VERIFICATION COLUMNS
    -- -----------------------------------------------------------------
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'users'
        AND COLUMN_NAME = 'seller_status'
    ) THEN
        ALTER TABLE users
        ADD COLUMN seller_status ENUM('none','pending','approved','rejected') NOT NULL DEFAULT 'none' AFTER role_id;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'users'
        AND COLUMN_NAME = 'seller_status_reason'
    ) THEN
        ALTER TABLE users
        ADD COLUMN seller_status_reason VARCHAR(255) NULL AFTER seller_status;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'users'
        AND COLUMN_NAME = 'seller_status_updated_at'
    ) THEN
        ALTER TABLE users
        ADD COLUMN seller_status_updated_at TIMESTAMP NULL AFTER seller_status_reason;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'users'
        AND COLUMN_NAME = 'seller_reviewed_by'
    ) THEN
        ALTER TABLE users
        ADD COLUMN seller_reviewed_by INT NULL AFTER seller_status_updated_at;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE()
        AND TABLE_NAME = 'users'
        AND CONSTRAINT_NAME = 'fk_users_seller_reviewed_by'
    ) THEN
        ALTER TABLE users
        ADD CONSTRAINT fk_users_seller_reviewed_by
        FOREIGN KEY (seller_reviewed_by) REFERENCES users(user_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE;
    END IF;

    -- Any account that already owns a farm is, by definition, an
    -- existing seller — grandfather them in as approved so nobody who
    -- already sells gets locked out when this migration runs.
    UPDATE users u
    INNER JOIN farms f ON f.farmer_id = u.user_id
    SET u.seller_status = 'approved',
        u.seller_status_updated_at = NOW()
    WHERE u.seller_status = 'none';


    -- -----------------------------------------------------------------
    -- 3. NAME SPLIT (first / middle / last), `name` stays authoritative
    -- -----------------------------------------------------------------
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'users'
        AND COLUMN_NAME = 'first_name'
    ) THEN
        ALTER TABLE users
        ADD COLUMN first_name VARCHAR(60) NULL AFTER name;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'users'
        AND COLUMN_NAME = 'middle_name'
    ) THEN
        ALTER TABLE users
        ADD COLUMN middle_name VARCHAR(60) NULL AFTER first_name;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'users'
        AND COLUMN_NAME = 'last_name'
    ) THEN
        ALTER TABLE users
        ADD COLUMN last_name VARCHAR(60) NULL AFTER middle_name;
    END IF;

    -- Best-effort backfill for existing rows: first token = first_name,
    -- last token = last_name, anything in between = middle_name.
    UPDATE users
    SET
        first_name = TRIM(SUBSTRING_INDEX(name, ' ', 1)),
        last_name = CASE
            WHEN LOCATE(' ', name) = 0 THEN NULL
            ELSE TRIM(SUBSTRING_INDEX(name, ' ', -1))
        END,
        middle_name = CASE
            WHEN LOCATE(' ', name) = 0 THEN NULL
            WHEN SUBSTRING_INDEX(name, ' ', 1) = SUBSTRING_INDEX(name, ' ', -1) THEN NULL
            ELSE NULLIF(TRIM(
                SUBSTRING(
                    name,
                    LENGTH(SUBSTRING_INDEX(name, ' ', 1)) + 2,
                    GREATEST(LENGTH(name) - LENGTH(SUBSTRING_INDEX(name, ' ', 1)) - LENGTH(SUBSTRING_INDEX(name, ' ', -1)) - 2, 0)
                )
            ), '')
        END
    WHERE first_name IS NULL;

END//

DELIMITER ;

CALL module_a_accounts_roles_migration();

DROP PROCEDURE IF EXISTS module_a_accounts_roles_migration;

-- ---------------------------------------------------------------------
-- Keep users.role_id automatically in sync with users.role.
-- This means every existing page/query that only ever writes the
-- `role` ENUM column (register, admin promote/demote, etc.) continues
-- to work completely unchanged, and role_id normalizes silently.
-- ---------------------------------------------------------------------
DROP TRIGGER IF EXISTS before_users_insert_sync_role_id;
DROP TRIGGER IF EXISTS before_users_update_sync_role_id;

DELIMITER //

CREATE TRIGGER before_users_insert_sync_role_id
BEFORE INSERT ON users
FOR EACH ROW
BEGIN
    DECLARE resolved_role_id INT;

    SELECT role_id INTO resolved_role_id
    FROM roles
    WHERE role_key = NEW.role
    LIMIT 1;

    SET NEW.role_id = resolved_role_id;
END//

CREATE TRIGGER before_users_update_sync_role_id
BEFORE UPDATE ON users
FOR EACH ROW
BEGIN
    DECLARE resolved_role_id INT;

    IF NEW.role <> OLD.role OR NEW.role_id IS NULL THEN
        SELECT role_id INTO resolved_role_id
        FROM roles
        WHERE role_key = NEW.role
        LIMIT 1;

        SET NEW.role_id = resolved_role_id;
    END IF;
END//

DELIMITER ;

SET FOREIGN_KEY_CHECKS = 1;
