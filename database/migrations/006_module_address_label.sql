-- =====================================================================
-- Module: Address label + landmark (supports the redesigned
-- Add/Edit Address form — "Label As: Home/Work" and optional
-- "Additional Address Details/Landmark" field)
-- =====================================================================

ALTER TABLE user_addresses
    ADD COLUMN label VARCHAR(20) NOT NULL DEFAULT 'Home' AFTER recipient_name,
    ADD COLUMN landmark VARCHAR(255) NULL AFTER house_street;
