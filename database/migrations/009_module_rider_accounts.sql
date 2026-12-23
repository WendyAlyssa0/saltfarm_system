-- =====================================================================
-- Module: Rider Accounts + Delivery Assignment
-- =====================================================================
-- Adds a real 'rider' role (reuses the existing users table + role
-- system — same pattern as admin/superadmin, just another role value)
-- and a real FK-based rider assignment on orders, replacing the
-- free-text assigned_rider_name placeholder from the previous module.
--
-- 'picked_up' is inserted into the order lifecycle between
-- 'ready_for_pickup' and 'out_for_delivery' to match the three
-- distinct rider actions (Picked Up / Out for Delivery / Delivered).
-- =====================================================================

ALTER TABLE orders
    MODIFY order_status ENUM(
        'pending', 'confirmed', 'scheduled', 'preparing', 'ready_for_pickup',
        'picked_up', 'out_for_delivery', 'delivered', 'completed',
        'on_hold', 'cancelled', 'rejected'
    ) NOT NULL DEFAULT 'pending';

ALTER TABLE orders
    ADD COLUMN assigned_rider_id INT NULL AFTER assigned_rider_name,
    ADD CONSTRAINT fk_orders_rider FOREIGN KEY (assigned_rider_id) REFERENCES users(user_id) ON DELETE SET NULL;

-- Simple on/off availability a rider can toggle from their dashboard.
-- NULL for every non-rider account.
ALTER TABLE users
    ADD COLUMN rider_availability ENUM('available', 'unavailable') NULL AFTER role;

-- Register 'rider' as a known role (same lookup table used for
-- user/admin/superadmin — see database/migrations/002).
INSERT IGNORE INTO roles (role_key, role_name, description) VALUES
    ('rider', 'Rider', 'Delivery rider. Views assigned deliveries and updates delivery status.');
