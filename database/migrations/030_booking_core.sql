-- +migrate Up
CREATE TABLE booking_resource_types (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(80) NOT NULL,
    name VARCHAR(190) NOT NULL,
    icon VARCHAR(80) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    UNIQUE KEY uq_booking_resource_type_code(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE booking_resources (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    resource_type_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    description TEXT NULL,
    location VARCHAR(255) NULL,
    owner_organizational_unit_id BIGINT UNSIGNED NOT NULL,
    contact_user_id BIGINT UNSIGNED NULL,
    image_url VARCHAR(1000) NULL,
    timezone VARCHAR(64) NOT NULL DEFAULT 'Europe/Budapest',
    capacity_mode ENUM('exclusive','capacity','quantity') NOT NULL DEFAULT 'exclusive',
    capacity INT UNSIGNED NOT NULL DEFAULT 1,
    slot_length_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    minimum_duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    maximum_duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 120,
    minimum_advance_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    maximum_advance_days SMALLINT UNSIGNED NOT NULL DEFAULT 90,
    buffer_before_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    buffer_after_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    approval_required TINYINT(1) NOT NULL DEFAULT 0,
    approver_user_id BIGINT UNSIGNED NULL,
    approver_role_id BIGINT UNSIGNED NULL,
    waitlist_enabled TINYINT(1) NOT NULL DEFAULT 0,
    reminder_offsets_json JSON NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    KEY idx_booking_resource_catalog(is_active,resource_type_id,owner_organizational_unit_id),
    CONSTRAINT fk_booking_resource_type FOREIGN KEY(resource_type_id) REFERENCES booking_resource_types(id),
    CONSTRAINT fk_booking_resource_owner FOREIGN KEY(owner_organizational_unit_id) REFERENCES organizational_units(id),
    CONSTRAINT fk_booking_resource_contact FOREIGN KEY(contact_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_booking_resource_approver FOREIGN KEY(approver_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_booking_resource_approver_role FOREIGN KEY(approver_role_id) REFERENCES roles(id) ON DELETE SET NULL,
    CONSTRAINT fk_booking_resource_creator FOREIGN KEY(created_by) REFERENCES users(id),
    CONSTRAINT chk_booking_resource_capacity CHECK(capacity>=1),
    CONSTRAINT chk_booking_resource_duration CHECK(slot_length_minutes>=5 AND minimum_duration_minutes>=5 AND maximum_duration_minutes>=minimum_duration_minutes)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE booking_availability_rules (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    resource_id BIGINT UNSIGNED NOT NULL,
    weekday TINYINT UNSIGNED NOT NULL,
    starts_at TIME NOT NULL,
    ends_at TIME NOT NULL,
    effective_from DATE NULL,
    effective_until DATE NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    KEY idx_booking_availability(resource_id,weekday,is_active,effective_from,effective_until),
    CONSTRAINT fk_booking_availability_resource FOREIGN KEY(resource_id) REFERENCES booking_resources(id) ON DELETE CASCADE,
    CONSTRAINT chk_booking_availability_weekday CHECK(weekday BETWEEN 1 AND 7),
    CONSTRAINT chk_booking_availability_time CHECK(ends_at>starts_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE booking_availability_overrides (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    resource_id BIGINT UNSIGNED NOT NULL,
    override_date DATE NOT NULL,
    starts_at TIME NULL,
    ends_at TIME NULL,
    override_type ENUM('closed','extra_open','blocked','maintenance','leave','holiday') NOT NULL,
    reason VARCHAR(500) NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_booking_override(resource_id,override_date,override_type),
    CONSTRAINT fk_booking_override_resource FOREIGN KEY(resource_id) REFERENCES booking_resources(id) ON DELETE CASCADE,
    CONSTRAINT fk_booking_override_creator FOREIGN KEY(created_by) REFERENCES users(id),
    CONSTRAINT chk_booking_override_times CHECK((starts_at IS NULL AND ends_at IS NULL) OR (starts_at IS NOT NULL AND ends_at IS NOT NULL AND ends_at>starts_at))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE booking_recurrence_series (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    resource_id BIGINT UNSIGNED NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    recurrence_type ENUM('weekly','biweekly','monthly') NOT NULL,
    occurrence_count SMALLINT UNSIGNED NULL,
    recurrence_until DATE NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_booking_series_resource FOREIGN KEY(resource_id) REFERENCES booking_resources(id) ON DELETE CASCADE,
    CONSTRAINT fk_booking_series_creator FOREIGN KEY(created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE resource_bookings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    public_id CHAR(36) NOT NULL,
    resource_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    recurrence_series_id BIGINT UNSIGNED NULL,
    starts_at DATETIME(6) NOT NULL,
    ends_at DATETIME(6) NOT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    participant_count INT UNSIGNED NOT NULL DEFAULT 1,
    title VARCHAR(255) NOT NULL,
    notes TEXT NULL,
    status ENUM('pending','confirmed','rejected','cancelled','completed','no_show') NOT NULL,
    approved_by BIGINT UNSIGNED NULL,
    approved_at DATETIME(6) NULL,
    rejected_by BIGINT UNSIGNED NULL,
    rejected_at DATETIME(6) NULL,
    rejection_reason VARCHAR(1000) NULL,
    cancelled_by BIGINT UNSIGNED NULL,
    cancelled_at DATETIME(6) NULL,
    cancellation_reason VARCHAR(1000) NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_resource_booking_public(public_id),
    KEY idx_resource_booking_conflict(resource_id,status,starts_at,ends_at),
    KEY idx_resource_booking_user(user_id,status,starts_at),
    KEY idx_resource_booking_series(recurrence_series_id,starts_at),
    CONSTRAINT fk_resource_booking_resource FOREIGN KEY(resource_id) REFERENCES booking_resources(id),
    CONSTRAINT fk_resource_booking_user FOREIGN KEY(user_id) REFERENCES users(id),
    CONSTRAINT fk_resource_booking_series FOREIGN KEY(recurrence_series_id) REFERENCES booking_recurrence_series(id) ON DELETE SET NULL,
    CONSTRAINT fk_resource_booking_approver FOREIGN KEY(approved_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_resource_booking_rejector FOREIGN KEY(rejected_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_resource_booking_canceller FOREIGN KEY(cancelled_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_resource_booking_creator FOREIGN KEY(created_by) REFERENCES users(id),
    CONSTRAINT chk_resource_booking_dates CHECK(ends_at>starts_at),
    CONSTRAINT chk_resource_booking_quantity CHECK(quantity>=1 AND participant_count>=1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO booking_resource_types(code,name,icon,sort_order) VALUES
('room','Helyiség','door-open',10),('service','Szolgáltatás','calendar-check',20),('person','Személy / konzultáció','person',30),('equipment','Eszköz','tools',40),('vehicle','Jármű','car-front',50),('parking','Parkoló','p-circle',60),('other','Egyéb','grid',90)
ON DUPLICATE KEY UPDATE name=VALUES(name),icon=VALUES(icon),sort_order=VALUES(sort_order);

INSERT INTO permissions(code,module,description,created_at) VALUES
('booking.view','booking','Foglalható erőforrások és saját foglalások megtekintése',UTC_TIMESTAMP(6)),
('booking.create','booking','Saját foglalás létrehozása',UTC_TIMESTAMP(6)),
('booking.cancel_own','booking','Saját foglalás lemondása',UTC_TIMESTAMP(6)),
('booking.manage','booking','Foglalások jóváhagyása és kezelése scope-ban',UTC_TIMESTAMP(6)),
('booking.manage_resources','booking','Foglalható erőforrások kezelése scope-ban',UTC_TIMESTAMP(6)),
('booking.manage_calendar','booking','Időablakok, kivételek és ismétlődő foglalások kezelése',UTC_TIMESTAMP(6)),
('booking.view_all','booking','Foglalások megtekintése scope-ban',UTC_TIMESTAMP(6)),
('booking.view_reports','booking','Foglalási riportok megtekintése scope-ban',UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE module=VALUES(module),description=VALUES(description);

INSERT INTO roles(code,name,description,is_system,is_active,created_at,updated_at) VALUES
('booking_administrator','Booking Administrator','Teljes scoped foglalás-adminisztráció',1,1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)),
('booking_manager','Booking Manager','Scoped erőforrás- és foglaláskezelés',1,1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)),
('booking_auditor','Booking Auditor','Read-only foglalási riport',1,1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),is_system=1,is_active=1;

INSERT IGNORE INTO role_permissions(role_id,permission_id,created_at)
SELECT r.id,p.id,UTC_TIMESTAMP(6) FROM roles r CROSS JOIN permissions p WHERE
(r.code='intranet_user' AND p.code IN('booking.view','booking.create','booking.cancel_own')) OR
(r.code='booking_administrator' AND p.code LIKE 'booking.%') OR
(r.code='booking_manager' AND p.code IN('booking.view','booking.create','booking.cancel_own','booking.manage','booking.manage_resources','booking.manage_calendar','booking.view_all','booking.view_reports')) OR
(r.code='booking_auditor' AND p.code IN('booking.view','booking.view_all','booking.view_reports'));

-- +migrate Down
DELETE rp FROM role_permissions rp INNER JOIN permissions p ON p.id=rp.permission_id WHERE p.code LIKE 'booking.%';
DELETE ura FROM user_role_assignments ura INNER JOIN roles r ON r.id=ura.role_id WHERE r.code IN('booking_administrator','booking_manager','booking_auditor');
DELETE FROM roles WHERE code IN('booking_administrator','booking_manager','booking_auditor');
DELETE FROM permissions WHERE code LIKE 'booking.%';
DROP TABLE resource_bookings;
DROP TABLE booking_recurrence_series;
DROP TABLE booking_availability_overrides;
DROP TABLE booking_availability_rules;
DROP TABLE booking_resources;
DROP TABLE booking_resource_types;
