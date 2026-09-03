-- +migrate Up
CREATE TABLE booking_resource_audiences (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    resource_id BIGINT UNSIGNED NOT NULL,
    audience_type ENUM('company','organization','group','role','user') NOT NULL,
    target_id BIGINT UNSIGNED NULL,
    include_descendants TINYINT(1) NOT NULL DEFAULT 0,
    KEY idx_booking_audience_resource(resource_id,audience_type,target_id),
    CONSTRAINT fk_booking_audience_resource FOREIGN KEY(resource_id) REFERENCES booking_resources(id) ON DELETE CASCADE,
    CONSTRAINT chk_booking_audience_target CHECK((audience_type='company' AND target_id IS NULL) OR (audience_type<>'company' AND target_id IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE booking_custom_fields (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    resource_id BIGINT UNSIGNED NOT NULL,
    field_key VARCHAR(100) NOT NULL,
    label VARCHAR(190) NOT NULL,
    field_type ENUM('text','textarea','number','select','checkbox','date') NOT NULL,
    help_text VARCHAR(500) NULL,
    options_json JSON NULL,
    validation_json JSON NULL,
    is_required TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_booking_custom_field(resource_id,field_key),
    CONSTRAINT fk_booking_custom_field_resource FOREIGN KEY(resource_id) REFERENCES booking_resources(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE booking_custom_values (
    booking_id BIGINT UNSIGNED NOT NULL,
    field_id BIGINT UNSIGNED NOT NULL,
    value_json JSON NOT NULL,
    PRIMARY KEY(booking_id,field_id),
    CONSTRAINT fk_booking_custom_value_booking FOREIGN KEY(booking_id) REFERENCES resource_bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_booking_custom_value_field FOREIGN KEY(field_id) REFERENCES booking_custom_fields(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE booking_waitlist (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    resource_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    requested_starts_at DATETIME(6) NOT NULL,
    requested_ends_at DATETIME(6) NOT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    status ENUM('waiting','notified','withdrawn','expired') NOT NULL DEFAULT 'waiting',
    notified_at DATETIME(6) NULL,
    expires_at DATETIME(6) NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_booking_waitlist(resource_id,user_id,requested_starts_at,requested_ends_at),
    KEY idx_booking_waitlist_slot(resource_id,status,requested_starts_at,requested_ends_at),
    CONSTRAINT fk_booking_waitlist_resource FOREIGN KEY(resource_id) REFERENCES booking_resources(id) ON DELETE CASCADE,
    CONSTRAINT fk_booking_waitlist_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT chk_booking_waitlist_dates CHECK(requested_ends_at>requested_starts_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- +migrate Down
DROP TABLE booking_waitlist;
DROP TABLE booking_custom_values;
DROP TABLE booking_custom_fields;
DROP TABLE booking_resource_audiences;
