-- =====================================================================
-- Module: Notification Type Separation
-- =====================================================================
-- A single user account can be BOTH a buyer and a seller (via the
-- Buying/Selling view switch), so notifications need to be tagged
-- with which context they belong to — otherwise a seller's "New
-- order received" and that same person's own "Your order is out for
-- delivery" (as a buyer) end up mixed in one inbox with no way to
-- tell them apart.
--
-- Riders and admins get their own type too, for the same reason
-- (keeps this one table usable by every role instead of splitting
-- into separate tables).
-- =====================================================================

ALTER TABLE notifications
    ADD COLUMN notification_type ENUM('buyer', 'seller', 'rider', 'admin') NOT NULL DEFAULT 'buyer' AFTER user_id;

CREATE INDEX idx_notifications_user_type ON notifications(user_id, notification_type, is_read);
