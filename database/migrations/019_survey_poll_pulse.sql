-- +migrate Up
ALTER TABLE surveys MODIFY type ENUM('survey','quiz','poll','pulse') NOT NULL DEFAULT 'survey';
ALTER TABLE surveys
    ADD COLUMN show_results_after_submit TINYINT(1) NOT NULL DEFAULT 0 AFTER multiple_submissions_allowed,
    ADD COLUMN recurrence_key VARCHAR(120) NULL AFTER show_results_after_submit,
    ADD INDEX idx_surveys_pulse_trend(type,recurrence_key,status);

-- +migrate Down
ALTER TABLE surveys DROP INDEX idx_surveys_pulse_trend, DROP COLUMN recurrence_key, DROP COLUMN show_results_after_submit;
UPDATE surveys SET type='survey' WHERE type IN ('poll','pulse');
ALTER TABLE surveys MODIFY type ENUM('survey','quiz') NOT NULL DEFAULT 'survey';
