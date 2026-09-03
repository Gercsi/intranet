-- +migrate Up
ALTER TABLE training_questions ADD COLUMN owner_organizational_unit_id BIGINT UNSIGNED NULL AFTER id, ADD KEY idx_training_question_owner(owner_organizational_unit_id), ADD CONSTRAINT fk_training_question_owner FOREIGN KEY(owner_organizational_unit_id) REFERENCES organizational_units(id) ON DELETE SET NULL;
CREATE TABLE training_reminder_deliveries(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,certificate_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,threshold_days INT UNSIGNED NOT NULL,delivered_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),UNIQUE KEY uq_training_reminder(certificate_id,user_id,threshold_days),CONSTRAINT fk_training_reminder_certificate FOREIGN KEY(certificate_id) REFERENCES training_certificates(id) ON DELETE CASCADE,CONSTRAINT fk_training_reminder_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- +migrate Down
DROP TABLE training_reminder_deliveries;
ALTER TABLE training_questions DROP FOREIGN KEY fk_training_question_owner, DROP KEY idx_training_question_owner, DROP COLUMN owner_organizational_unit_id;
