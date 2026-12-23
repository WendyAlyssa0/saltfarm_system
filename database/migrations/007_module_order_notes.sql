-- =====================================================================
-- Module: Order Notes (optional buyer note shown on the Order Review
-- page and saved with the order for the seller to see)
-- =====================================================================

ALTER TABLE orders
    ADD COLUMN order_notes VARCHAR(500) NULL AFTER delivery_fee;
