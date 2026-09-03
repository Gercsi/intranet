-- +migrate Up
CREATE TABLE booking_notification_deliveries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id BIGINT UNSIGNED NOT NULL,
    recipient_user_id BIGINT UNSIGNED NOT NULL,
    notification_type VARCHAR(80) NOT NULL,
    offset_minutes INT NOT NULL DEFAULT 0,
    delivered_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_booking_notification(booking_id,recipient_user_id,notification_type,offset_minutes),
    CONSTRAINT fk_booking_notification_booking FOREIGN KEY(booking_id) REFERENCES resource_bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_booking_notification_user FOREIGN KEY(recipient_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- +migrate Down
DROP TABLE booking_notification_deliveries;
