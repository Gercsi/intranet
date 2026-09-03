-- +migrate Up
ALTER TABLE qualifications ADD COLUMN owner_organizational_unit_id BIGINT UNSIGNED NULL AFTER description, ADD KEY idx_qualification_owner(owner_organizational_unit_id), ADD CONSTRAINT fk_qualification_owner FOREIGN KEY(owner_organizational_unit_id) REFERENCES organizational_units(id) ON DELETE SET NULL;
-- +migrate Down
ALTER TABLE qualifications DROP FOREIGN KEY fk_qualification_owner, DROP KEY idx_qualification_owner, DROP COLUMN owner_organizational_unit_id;
