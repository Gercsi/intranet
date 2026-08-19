-- +migrate Up
CREATE TABLE event_categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(80) NOT NULL,
    name_hu VARCHAR(190) NOT NULL,
    name_en VARCHAR(190) NOT NULL,
    description TEXT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT uq_event_categories_code UNIQUE (code),
    INDEX idx_event_categories_active_sort (is_active,sort_order,name_hu)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO event_categories(code,name_hu,name_en,description,sort_order,is_active)
VALUES ('general','Általános','General','Migrált események alapértelmezett kategóriája',999,1);

ALTER TABLE events DROP CONSTRAINT chk_events_status;
ALTER TABLE events
    ADD COLUMN public_id VARCHAR(40) NULL AFTER id,
    ADD COLUMN category_id BIGINT UNSIGNED NULL AFTER public_id,
    ADD COLUMN summary TEXT NULL AFTER title,
    ADD COLUMN language VARCHAR(10) NOT NULL DEFAULT 'hu' AFTER summary,
    ADD COLUMN online_meeting_url VARCHAR(1000) NULL AFTER location,
    ADD COLUMN registration_open_at DATETIME(6) NULL AFTER registration_enabled,
    ADD COLUMN registration_company_wide TINYINT(1) NOT NULL DEFAULT 0 AFTER registration_open_at,
    ADD COLUMN publish_at DATETIME(6) NULL AFTER status,
    ADD COLUMN submitted_by BIGINT UNSIGNED NULL AFTER publish_at,
    ADD COLUMN submitted_at DATETIME(6) NULL AFTER submitted_by,
    ADD COLUMN approved_by BIGINT UNSIGNED NULL AFTER submitted_at,
    ADD COLUMN approved_at DATETIME(6) NULL AFTER approved_by,
    ADD COLUMN rejected_by BIGINT UNSIGNED NULL AFTER approved_at,
    ADD COLUMN rejected_at DATETIME(6) NULL AFTER rejected_by,
    ADD COLUMN rejection_reason TEXT NULL AFTER rejected_at,
    ADD COLUMN published_by BIGINT UNSIGNED NULL AFTER rejection_reason,
    ADD COLUMN published_at DATETIME(6) NULL AFTER published_by,
    ADD COLUMN cancelled_by BIGINT UNSIGNED NULL AFTER published_at,
    ADD COLUMN cancelled_at DATETIME(6) NULL AFTER cancelled_by,
    ADD COLUMN cancellation_reason TEXT NULL AFTER cancelled_at,
    ADD COLUMN recurrence_type VARCHAR(20) NOT NULL DEFAULT 'none' AFTER waitlist_enabled,
    ADD COLUMN recurrence_until DATE NULL AFTER recurrence_type,
    ADD COLUMN reminder_24h TINYINT(1) NOT NULL DEFAULT 0 AFTER recurrence_until,
    ADD COLUMN reminder_1h TINYINT(1) NOT NULL DEFAULT 0 AFTER reminder_24h,
    ADD COLUMN version INT UNSIGNED NOT NULL DEFAULT 1 AFTER reminder_1h,
    ADD CONSTRAINT fk_events_category FOREIGN KEY (category_id) REFERENCES event_categories(id),
    ADD CONSTRAINT fk_events_submitted_by FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_events_approved_by FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_events_rejected_by FOREIGN KEY (rejected_by) REFERENCES users(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_events_published_by FOREIGN KEY (published_by) REFERENCES users(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_events_cancelled_by FOREIGN KEY (cancelled_by) REFERENCES users(id) ON DELETE SET NULL;

UPDATE events SET public_id=CONCAT('EVT-',LPAD(id,8,'0')),summary=title,category_id=(SELECT id FROM event_categories WHERE code='general');
ALTER TABLE events MODIFY public_id VARCHAR(40) NOT NULL, MODIFY category_id BIGINT UNSIGNED NOT NULL, MODIFY summary TEXT NOT NULL;
ALTER TABLE events
    ADD CONSTRAINT uq_events_public_id UNIQUE (public_id),
    ADD CONSTRAINT chk_events_status CHECK (status IN ('draft','pending_approval','scheduled','published','rejected','cancelled','completed','archived')),
    ADD CONSTRAINT chk_events_language CHECK (language IN ('hu','en')),
    ADD CONSTRAINT chk_events_recurrence CHECK (recurrence_type IN ('none','daily','weekly','biweekly','monthly')),
    ADD INDEX idx_events_owner_status_start (owner_organizational_unit_id,status,starts_at),
    ADD INDEX idx_events_organizer_start (organizer_user_id,starts_at),
    ADD INDEX idx_events_publication (status,publish_at,published_at);

CREATE TABLE event_occurrences (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_id BIGINT UNSIGNED NOT NULL,
    sequence_no INT UNSIGNED NOT NULL,
    starts_at DATETIME(6) NOT NULL,
    ends_at DATETIME(6) NOT NULL,
    location_override VARCHAR(255) NULL,
    online_meeting_url_override VARCHAR(1000) NULL,
    capacity_override INT UNSIGNED NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'scheduled',
    cancellation_reason TEXT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT uq_event_occurrence_sequence UNIQUE (event_id,sequence_no),
    CONSTRAINT uq_event_occurrence_start UNIQUE (event_id,starts_at),
    CONSTRAINT fk_event_occurrence_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    CONSTRAINT chk_event_occurrence_dates CHECK (ends_at>starts_at),
    CONSTRAINT chk_event_occurrence_status CHECK (status IN ('scheduled','cancelled','completed')),
    INDEX idx_event_occurrence_calendar (starts_at,ends_at,status),
    INDEX idx_event_occurrence_event_status (event_id,status,starts_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO event_occurrences(event_id,sequence_no,starts_at,ends_at,status)
SELECT id,1,starts_at,ends_at,IF(status='cancelled','cancelled',IF(status='completed','completed','scheduled')) FROM events;

ALTER TABLE event_registrations DROP PRIMARY KEY, DROP INDEX uq_event_queue, DROP CONSTRAINT chk_event_reg_status;
ALTER TABLE event_registrations
    ADD COLUMN id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT FIRST,
    ADD COLUMN occurrence_id BIGINT UNSIGNED NULL AFTER event_id,
    ADD COLUMN waitlisted_at DATETIME(6) NULL AFTER registered_at,
    ADD COLUMN promoted_at DATETIME(6) NULL AFTER waitlisted_at,
    ADD COLUMN cancelled_at DATETIME(6) NULL AFTER promoted_at,
    ADD COLUMN attendance_status VARCHAR(20) NOT NULL DEFAULT 'unknown' AFTER cancelled_at,
    ADD COLUMN attendance_recorded_at DATETIME(6) NULL AFTER attendance_status,
    ADD COLUMN attendance_recorded_by BIGINT UNSIGNED NULL AFTER attendance_recorded_at,
    ADD COLUMN managed_by BIGINT UNSIGNED NULL AFTER attendance_recorded_by,
    ADD PRIMARY KEY (id),
    ADD CONSTRAINT fk_event_reg_occurrence FOREIGN KEY (occurrence_id) REFERENCES event_occurrences(id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_event_reg_attendance_actor FOREIGN KEY (attendance_recorded_by) REFERENCES users(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_event_reg_manager FOREIGN KEY (managed_by) REFERENCES users(id) ON DELETE SET NULL;
UPDATE event_registrations r INNER JOIN event_occurrences o ON o.event_id=r.event_id AND o.sequence_no=1 SET r.occurrence_id=o.id,r.attendance_status=IF(r.status='attended','attended',IF(r.status='no_show','no_show','unknown')),r.status=IF(r.status IN ('attended','no_show'),'registered',r.status),r.waitlisted_at=IF(r.status='waitlisted',r.registered_at,NULL),r.cancelled_at=IF(r.status='cancelled',r.updated_at,NULL);
ALTER TABLE event_registrations MODIFY occurrence_id BIGINT UNSIGNED NOT NULL;
ALTER TABLE event_registrations
    ADD CONSTRAINT uq_event_occurrence_user UNIQUE (occurrence_id,user_id),
    ADD CONSTRAINT uq_event_occurrence_queue UNIQUE (occurrence_id,queue_position),
    ADD CONSTRAINT chk_event_reg_status CHECK (status IN ('registered','waitlisted','cancelled')),
    ADD CONSTRAINT chk_event_attendance CHECK (attendance_status IN ('unknown','attended','no_show')),
    ADD INDEX idx_event_reg_occurrence_status (occurrence_id,status,registered_at),
    ADD INDEX idx_event_reg_waitlist (occurrence_id,status,queue_position),
    ADD INDEX idx_event_reg_user_status (user_id,status,occurrence_id);

CREATE TABLE event_registration_eligible_organizational_units (
    event_id BIGINT UNSIGNED NOT NULL, organizational_unit_id BIGINT UNSIGNED NOT NULL, include_descendants TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY(event_id,organizational_unit_id), FOREIGN KEY(event_id) REFERENCES events(id) ON DELETE CASCADE, FOREIGN KEY(organizational_unit_id) REFERENCES organizational_units(id) ON DELETE CASCADE,
    INDEX idx_event_eligible_org(organizational_unit_id,event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE event_registration_eligible_groups (event_id BIGINT UNSIGNED NOT NULL,group_id BIGINT UNSIGNED NOT NULL,PRIMARY KEY(event_id,group_id),FOREIGN KEY(event_id) REFERENCES events(id) ON DELETE CASCADE,FOREIGN KEY(group_id) REFERENCES user_groups(id) ON DELETE CASCADE,INDEX idx_event_eligible_group(group_id,event_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE event_registration_eligible_roles (event_id BIGINT UNSIGNED NOT NULL,role_id BIGINT UNSIGNED NOT NULL,PRIMARY KEY(event_id,role_id),FOREIGN KEY(event_id) REFERENCES events(id) ON DELETE CASCADE,FOREIGN KEY(role_id) REFERENCES roles(id) ON DELETE CASCADE,INDEX idx_event_eligible_role(role_id,event_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE event_registration_eligible_users (event_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,PRIMARY KEY(event_id,user_id),FOREIGN KEY(event_id) REFERENCES events(id) ON DELETE CASCADE,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,INDEX idx_event_eligible_user(user_id,event_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE event_audience_recipients (
    event_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,audience_type VARCHAR(20) NOT NULL,targeting_reasons JSON NOT NULL,targeted_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY(event_id,user_id,audience_type),FOREIGN KEY(event_id) REFERENCES events(id) ON DELETE CASCADE,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT chk_event_audience_type CHECK(audience_type IN ('visibility','registration')),INDEX idx_event_audience_user(user_id,audience_type,event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE event_reminder_dispatches (
    occurrence_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,offset_minutes INT UNSIGNED NOT NULL,dispatched_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY(occurrence_id,user_id,offset_minutes),FOREIGN KEY(occurrence_id) REFERENCES event_occurrences(id) ON DELETE CASCADE,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE event_files ADD COLUMN purpose VARCHAR(20) NOT NULL DEFAULT 'attachment' AFTER file_id, ADD CONSTRAINT chk_event_files_purpose CHECK(purpose IN ('featured','attachment'));

INSERT INTO permissions(code,module,description,created_at) VALUES
('event.view','event','Célzott események megtekintése',UTC_TIMESTAMP(6)),('event.create','event','Esemény létrehozása',UTC_TIMESTAMP(6)),('event.edit','event','Esemény szerkesztése scope-ban',UTC_TIMESTAMP(6)),('event.edit_own','event','Saját esemény szerkesztése',UTC_TIMESTAMP(6)),('event.submit_for_approval','event','Esemény jóváhagyásra küldése',UTC_TIMESTAMP(6)),('event.approve','event','Esemény jóváhagyása vagy elutasítása',UTC_TIMESTAMP(6)),('event.publish','event','Esemény publikálása',UTC_TIMESTAMP(6)),('event.cancel','event','Esemény lemondása',UTC_TIMESTAMP(6)),('event.archive','event','Esemény archiválása',UTC_TIMESTAMP(6)),('event.manage_categories','event','Eseménykategóriák kezelése',UTC_TIMESTAMP(6)),('event.manage_targets','event','Esemény célzásának kezelése',UTC_TIMESTAMP(6)),('event.manage_registrations','event','Eseményregisztrációk kezelése',UTC_TIMESTAMP(6)),('event.manage_waitlist','event','Várólista kezelése',UTC_TIMESTAMP(6)),('event.manage_attendance','event','Részvétel kezelése',UTC_TIMESTAMP(6)),('event.manage_delegates','event','Delegált event managerek kezelése',UTC_TIMESTAMP(6)),('event.manage_recurrence','event','Ismétlődő események kezelése',UTC_TIMESTAMP(6)),('event.view_reports','event','Eseményriportok megtekintése',UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE module=VALUES(module),description=VALUES(description);

INSERT INTO roles(code,name,description,is_system,is_active,created_at,updated_at) VALUES
('event_editor','Event Editor','Scope-on belüli eseménykészítő',1,1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)),
('event_manager','Event Manager','Scope-on belüli esemény- és résztvevőkezelő',1,1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)),
('event_administrator','Event Administrator','Globális Events üzleti adminisztrátor',1,1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),is_system=1,is_active=1;
INSERT IGNORE INTO role_permissions(role_id,permission_id,created_at) SELECT r.id,p.id,UTC_TIMESTAMP(6) FROM roles r CROSS JOIN permissions p WHERE (r.code='event_editor' AND p.code IN ('event.view','event.create','event.edit_own','event.submit_for_approval','event.manage_targets','event.manage_recurrence')) OR (r.code='event_manager' AND p.code IN ('event.view','event.create','event.edit','event.edit_own','event.submit_for_approval','event.publish','event.cancel','event.archive','event.manage_targets','event.manage_registrations','event.manage_waitlist','event.manage_attendance','event.manage_delegates','event.manage_recurrence','event.view_reports')) OR (r.code='event_administrator' AND p.code LIKE 'event.%');
INSERT IGNORE INTO role_permissions(role_id,permission_id,created_at) SELECT r.id,p.id,UTC_TIMESTAMP(6) FROM roles r CROSS JOIN permissions p WHERE r.code='intranet_user' AND p.code='event.view';
INSERT IGNORE INTO role_permissions(role_id,permission_id,created_at) SELECT r.id,p.id,UTC_TIMESTAMP(6) FROM roles r CROSS JOIN permissions p WHERE r.code='system_admin' AND p.code='event.manage_categories';

-- +migrate Down
DELETE ura FROM user_role_assignments ura INNER JOIN roles r ON r.id=ura.role_id WHERE r.code IN ('event_editor','event_manager','event_administrator');
DELETE rp FROM role_permissions rp INNER JOIN permissions p ON p.id=rp.permission_id WHERE p.code LIKE 'event.%';
DELETE FROM roles WHERE code IN ('event_editor','event_manager','event_administrator');
DELETE FROM permissions WHERE code LIKE 'event.%' AND code NOT IN ('event.create','event.edit','event.manage_department');
ALTER TABLE event_files DROP CONSTRAINT chk_event_files_purpose,DROP COLUMN purpose;
DROP TABLE event_reminder_dispatches;
DROP TABLE event_audience_recipients;
DROP TABLE event_registration_eligible_users;
DROP TABLE event_registration_eligible_roles;
DROP TABLE event_registration_eligible_groups;
DROP TABLE event_registration_eligible_organizational_units;
DELETE r1 FROM event_registrations r1 INNER JOIN event_registrations r2 ON r1.event_id=r2.event_id AND r1.user_id=r2.user_id AND r1.id>r2.id;
ALTER TABLE event_registrations DROP CONSTRAINT fk_event_reg_occurrence,DROP CONSTRAINT fk_event_reg_attendance_actor,DROP CONSTRAINT fk_event_reg_manager,DROP CONSTRAINT uq_event_occurrence_user,DROP CONSTRAINT uq_event_occurrence_queue,DROP CONSTRAINT chk_event_reg_status,DROP CONSTRAINT chk_event_attendance,DROP INDEX idx_event_reg_occurrence_status,DROP INDEX idx_event_reg_waitlist,DROP INDEX idx_event_reg_user_status;
ALTER TABLE event_registrations DROP PRIMARY KEY,DROP COLUMN id,DROP COLUMN occurrence_id,DROP COLUMN waitlisted_at,DROP COLUMN promoted_at,DROP COLUMN cancelled_at,DROP COLUMN attendance_status,DROP COLUMN attendance_recorded_at,DROP COLUMN attendance_recorded_by,DROP COLUMN managed_by,ADD PRIMARY KEY(event_id,user_id),ADD CONSTRAINT uq_event_queue UNIQUE(event_id,queue_position),ADD CONSTRAINT chk_event_reg_status CHECK(status IN ('registered','waitlisted','cancelled','attended','no_show'));
DROP TABLE event_occurrences;
ALTER TABLE events ADD INDEX IF NOT EXISTS idx_events_owner_fk(owner_organizational_unit_id),ADD INDEX IF NOT EXISTS idx_events_organizer_fk(organizer_user_id),DROP CONSTRAINT uq_events_public_id,DROP CONSTRAINT chk_events_status,DROP CONSTRAINT chk_events_language,DROP CONSTRAINT chk_events_recurrence,DROP FOREIGN KEY fk_events_category,DROP FOREIGN KEY fk_events_submitted_by,DROP FOREIGN KEY fk_events_approved_by,DROP FOREIGN KEY fk_events_rejected_by,DROP FOREIGN KEY fk_events_published_by,DROP FOREIGN KEY fk_events_cancelled_by,DROP INDEX idx_events_owner_status_start,DROP INDEX idx_events_organizer_start,DROP INDEX idx_events_publication;
UPDATE events SET status='draft' WHERE status IN ('pending_approval','rejected');
ALTER TABLE events DROP COLUMN public_id,DROP COLUMN category_id,DROP COLUMN summary,DROP COLUMN language,DROP COLUMN online_meeting_url,DROP COLUMN registration_open_at,DROP COLUMN registration_company_wide,DROP COLUMN publish_at,DROP COLUMN submitted_by,DROP COLUMN submitted_at,DROP COLUMN approved_by,DROP COLUMN approved_at,DROP COLUMN rejected_by,DROP COLUMN rejected_at,DROP COLUMN rejection_reason,DROP COLUMN published_by,DROP COLUMN published_at,DROP COLUMN cancelled_by,DROP COLUMN cancelled_at,DROP COLUMN cancellation_reason,DROP COLUMN recurrence_type,DROP COLUMN recurrence_until,DROP COLUMN reminder_24h,DROP COLUMN reminder_1h,DROP COLUMN version,ADD CONSTRAINT chk_events_status CHECK(status IN ('draft','scheduled','published','cancelled','completed','archived'));
DROP TABLE event_categories;
