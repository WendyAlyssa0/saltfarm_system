-- =====================================================================
-- Module D: Ordering, Units, Delivery, Notifications
-- Salt Farm Marketplace Transformation
--
--   1. farms.description — shown to buyers before they place an order
--      (Panel 2 #10)
--   2. orders.order_status gains 'on_hold' so sellers can pause an
--      order and tell the buyer why (Panel 2 #11 / #12)
--
-- Safe to re-run: guarded the same way as prior migrations.
-- =====================================================================

USE saltfarm_system;

SET FOREIGN_KEY_CHECKS = 0;

DROP PROCEDURE IF EXISTS module_d_ordering_migration;

DELIMITER //

CREATE PROCEDURE module_d_ordering_migration()
BEGIN

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'farms'
        AND COLUMN_NAME = 'description'
    ) THEN
        ALTER TABLE farms
        ADD COLUMN description TEXT NULL AFTER farm_name;
    END IF;

    ALTER TABLE orders
    MODIFY order_status ENUM('pending','confirmed','scheduled','on_hold','completed','cancelled','rejected') NOT NULL DEFAULT 'pending';

END//

DELIMITER ;

CALL module_d_ordering_migration();

DROP PROCEDURE IF EXISTS module_d_ordering_migration;

SET FOREIGN_KEY_CHECKS = 1;
