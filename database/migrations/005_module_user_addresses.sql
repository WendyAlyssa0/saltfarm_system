-- =====================================================================
-- Module: User Delivery Addresses (address book, Shopee-style)
-- =====================================================================
-- One user can have multiple saved addresses; exactly one is flagged
-- is_default at a time. Checkout uses the default address automatically
-- instead of asking the buyer to type an address every time.
-- =====================================================================

CREATE TABLE user_addresses (
    address_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    recipient_name VARCHAR(150) NULL,
    mobile_number VARCHAR(30) NULL,
    house_street VARCHAR(255) NULL,
    barangay VARCHAR(100) NULL,
    city_municipality VARCHAR(100) NULL,
    province VARCHAR(100) NULL,
    zip_code VARCHAR(15) NULL,
    full_address VARCHAR(500) NOT NULL,
    address_lat DECIMAL(10, 7) NULL,
    address_lng DECIMAL(10, 7) NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_user_addresses_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

CREATE INDEX idx_user_addresses_user ON user_addresses(user_id);
