-- =====================================================================
-- Module: Rider Feature Removal (OPTIONAL cleanup)
-- =====================================================================
-- The rider feature (migration 009) was reverted — the app has gone
-- back to a simple Seller -> Buyer delivery workflow, and no code
-- anywhere references assigned_rider_id, assigned_rider_name,
-- rider_availability, the 'picked_up' order status, or the 'rider'
-- role entry anymore.
--
-- Running this is OPTIONAL. Leaving these columns/values in place is
-- completely harmless (they're just unused) — this script only exists
-- for a fully clean schema if you want one. If any user account still
-- has role = 'rider' and you run this, that account keeps its row but
-- loses the ability to log in anywhere meaningful (rider_login.php no
-- longer exists) — nothing is deleted from the users table itself.
--
-- Do NOT run this if you're unsure — the app works identically either
-- way.
-- =====================================================================

ALTER TABLE orders
    DROP FOREIGN KEY fk_orders_rider;

ALTER TABLE orders
    DROP COLUMN assigned_rider_id,
    DROP COLUMN assigned_rider_name;

ALTER TABLE users
    DROP COLUMN rider_availability;

-- Before running this next part: check first whether any order is
-- still sitting in 'picked_up' status —
--   SELECT order_id FROM orders WHERE order_status = 'picked_up';
-- If any come back, update them to 'out_for_delivery' (or whatever
-- fits) before running the ALTER below, since removing an enum value
-- that's still in use will silently blank out those rows' status.
ALTER TABLE orders
    MODIFY order_status ENUM(
        'pending', 'confirmed', 'scheduled', 'preparing', 'ready_for_pickup',
        'out_for_delivery', 'delivered', 'completed',
        'on_hold', 'cancelled', 'rejected'
    ) NOT NULL DEFAULT 'pending';

DELETE FROM roles WHERE role_key = 'rider';
