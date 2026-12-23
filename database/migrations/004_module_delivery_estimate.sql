-- =====================================================================
-- Module: Delivery Distance Estimate (Panel comment: "Set a delivery
-- fee" + checkout delivery-time estimate)
-- =====================================================================
-- Adds:
--   - farms.farm_lat / farms.farm_lng   : cached geocoded coordinates
--     for the farm's location text, so we don't re-geocode on every
--     checkout page load. Populated best-effort when a farm is
--     created/edited (see user/farm/create_farm.php, edit_farm.php).
--   - orders.delivery_address           : free-text address the buyer
--     typed at checkout (only used when fulfillment_type = 'delivery')
--   - orders.delivery_lat / delivery_lng : geocoded coordinates for
--     that address, cached at order time
--   - orders.distance_km                : computed distance between
--     farm and delivery address at the time the order was placed
--   - orders.delivery_fee               : fee computed from distance_km
-- =====================================================================

ALTER TABLE farms
    ADD COLUMN farm_lat DECIMAL(10, 7) NULL AFTER location,
    ADD COLUMN farm_lng DECIMAL(10, 7) NULL AFTER farm_lat;

ALTER TABLE orders
    ADD COLUMN delivery_address VARCHAR(255) NULL AFTER fulfillment_type,
    ADD COLUMN delivery_lat DECIMAL(10, 7) NULL AFTER delivery_address,
    ADD COLUMN delivery_lng DECIMAL(10, 7) NULL AFTER delivery_lat,
    ADD COLUMN distance_km DECIMAL(8, 2) NULL AFTER delivery_lng,
    ADD COLUMN delivery_fee DECIMAL(10, 2) NOT NULL DEFAULT 0 AFTER distance_km;
