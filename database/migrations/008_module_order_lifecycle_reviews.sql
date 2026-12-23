-- =====================================================================
-- Module: Full Order Lifecycle + Reviews
-- =====================================================================
-- Expands order_status with the granular stages requested (existing
-- values 'scheduled', 'on_hold', 'cancelled', 'rejected' are kept for
-- backward compatibility with existing rows/behavior):
--
--   pending -> confirmed -> preparing -> ready_for_pickup
--     -> out_for_delivery -> delivered -> completed
--   (on_hold / cancelled / rejected remain as side states)
--
-- 'completed' now specifically means "buyer confirmed receipt" (was
-- previously set directly by the seller's old mark_delivered action —
-- that action now sets 'delivered' instead, and the buyer's own
-- "Order Received" action is what sets 'completed').
--
-- Rider support: schema-ready only, per instructions not to fake a
-- full rider account/dashboard system that doesn't exist yet.
-- assigned_rider_name is a plain text field a seller can fill in
-- manually today; a future rider_id FK + rider role can be added
-- later without touching this column.
-- =====================================================================

ALTER TABLE orders
    MODIFY order_status ENUM(
        'pending', 'confirmed', 'scheduled', 'preparing', 'ready_for_pickup',
        'out_for_delivery', 'delivered', 'completed',
        'on_hold', 'cancelled', 'rejected'
    ) NOT NULL DEFAULT 'pending';

ALTER TABLE orders
    ADD COLUMN assigned_rider_name VARCHAR(150) NULL AFTER order_notes,
    ADD COLUMN buyer_received_at TIMESTAMP NULL AFTER assigned_rider_name;

CREATE TABLE product_reviews (
    review_id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    farm_id INT NOT NULL,
    buyer_id INT NOT NULL,
    rating TINYINT NOT NULL,
    comment TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_review_order FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
    CONSTRAINT fk_review_farm FOREIGN KEY (farm_id) REFERENCES farms(farm_id) ON DELETE CASCADE,
    CONSTRAINT fk_review_buyer FOREIGN KEY (buyer_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT uniq_review_per_order UNIQUE (order_id)
);

CREATE INDEX idx_reviews_farm ON product_reviews(farm_id);

-- Records every SMS attempt (sent or not — see includes/sms_notify.php).
-- Lets you see exactly what would have been texted before a real SMS
-- gateway is ever configured.
CREATE TABLE sms_log (
    sms_log_id INT AUTO_INCREMENT PRIMARY KEY,
    to_number VARCHAR(30) NOT NULL,
    message VARCHAR(500) NOT NULL,
    status ENUM('sent', 'failed', 'not_configured') NOT NULL DEFAULT 'not_configured',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

