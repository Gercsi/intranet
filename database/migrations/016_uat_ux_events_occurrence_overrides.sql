-- +migrate Up
ALTER TABLE event_occurrences
    ADD COLUMN registration_enabled_override TINYINT(1) NULL AFTER capacity_override,
    ADD COLUMN registration_open_at_override DATETIME(6) NULL AFTER registration_enabled_override,
    ADD COLUMN registration_deadline_override DATETIME(6) NULL AFTER registration_open_at_override,
    ADD COLUMN waitlist_enabled_override TINYINT(1) NULL AFTER registration_deadline_override;

-- +migrate Down
ALTER TABLE event_occurrences
    DROP COLUMN waitlist_enabled_override,
    DROP COLUMN registration_deadline_override,
    DROP COLUMN registration_open_at_override,
    DROP COLUMN registration_enabled_override;
