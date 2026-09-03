-- +migrate Up
ALTER TABLE training_enrollments MODIFY status ENUM('not_started','in_progress','exam_available','pending_grading','failed','completed','overdue','expired','cancelled') NOT NULL DEFAULT 'not_started';
-- +migrate Down
UPDATE training_enrollments SET status='expired' WHERE status='overdue';
ALTER TABLE training_enrollments MODIFY status ENUM('not_started','in_progress','exam_available','pending_grading','failed','completed','expired','cancelled') NOT NULL DEFAULT 'not_started';
