-- +migrate Up
CREATE TABLE surveys (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_organizational_unit_id BIGINT UNSIGNED NULL,
    creator_user_id BIGINT UNSIGNED NOT NULL,
    type ENUM('survey','quiz') NOT NULL DEFAULT 'survey',
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    locale VARCHAR(10) NOT NULL DEFAULT 'hu',
    status ENUM('draft','open','closed','archived') NOT NULL DEFAULT 'draft',
    discoverability ENUM('listed','linked_only') NOT NULL DEFAULT 'listed',
    anonymous_allowed TINYINT(1) NOT NULL DEFAULT 0,
    multiple_submissions_allowed TINYINT(1) NOT NULL DEFAULT 0,
    is_company_wide TINYINT(1) NOT NULL DEFAULT 0,
    include_descendants TINYINT(1) NOT NULL DEFAULT 0,
    open_at DATETIME(6) NULL,
    close_at DATETIME(6) NULL,
    completion_message TEXT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    created_at DATETIME(6) NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    CONSTRAINT fk_surveys_owner_org FOREIGN KEY(owner_organizational_unit_id) REFERENCES organizational_units(id),
    CONSTRAINT fk_surveys_creator FOREIGN KEY(creator_user_id) REFERENCES users(id),
    INDEX idx_surveys_hub(status,discoverability,open_at,close_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE survey_questions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    survey_id BIGINT UNSIGNED NOT NULL,
    question_text TEXT NOT NULL,
    help_text TEXT NULL,
    question_type ENUM('single_choice','multiple_choice','short_text','long_text','number','rating_5','rating_10','yes_no','date') NOT NULL,
    is_required TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    options_json JSON NULL,
    correct_answer_json JSON NULL,
    points DECIMAL(8,2) NOT NULL DEFAULT 0,
    CONSTRAINT fk_survey_questions_survey FOREIGN KEY(survey_id) REFERENCES surveys(id) ON DELETE CASCADE,
    INDEX idx_survey_questions_order(survey_id,sort_order,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE survey_target_organizational_units (
    survey_id BIGINT UNSIGNED NOT NULL, organizational_unit_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(survey_id,organizational_unit_id),
    CONSTRAINT fk_sto_survey FOREIGN KEY(survey_id) REFERENCES surveys(id) ON DELETE CASCADE,
    CONSTRAINT fk_sto_org FOREIGN KEY(organizational_unit_id) REFERENCES organizational_units(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE survey_target_groups (
    survey_id BIGINT UNSIGNED NOT NULL, group_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(survey_id,group_id),
    CONSTRAINT fk_stg_survey FOREIGN KEY(survey_id) REFERENCES surveys(id) ON DELETE CASCADE,
    CONSTRAINT fk_stg_group FOREIGN KEY(group_id) REFERENCES user_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE survey_target_roles (
    survey_id BIGINT UNSIGNED NOT NULL, role_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(survey_id,role_id),
    CONSTRAINT fk_str_survey FOREIGN KEY(survey_id) REFERENCES surveys(id) ON DELETE CASCADE,
    CONSTRAINT fk_str_role FOREIGN KEY(role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE survey_target_users (
    survey_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(survey_id,user_id),
    CONSTRAINT fk_stu_survey FOREIGN KEY(survey_id) REFERENCES surveys(id) ON DELETE CASCADE,
    CONSTRAINT fk_stu_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE survey_responses (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    survey_id BIGINT UNSIGNED NOT NULL,
    respondent_user_id BIGINT UNSIGNED NULL,
    respondent_hash CHAR(64) NULL,
    is_anonymous TINYINT(1) NOT NULL DEFAULT 0,
    score DECIMAL(10,2) NULL,
    max_score DECIMAL(10,2) NULL,
    percentage DECIMAL(5,2) NULL,
    submitted_at DATETIME(6) NOT NULL,
    CONSTRAINT fk_survey_responses_survey FOREIGN KEY(survey_id) REFERENCES surveys(id) ON DELETE CASCADE,
    CONSTRAINT fk_survey_responses_user FOREIGN KEY(respondent_user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_survey_response_user(survey_id,respondent_user_id),
    INDEX idx_survey_response_hash(survey_id,respondent_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE survey_answers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    response_id BIGINT UNSIGNED NOT NULL,
    question_id BIGINT UNSIGNED NOT NULL,
    answer_json JSON NOT NULL,
    is_correct TINYINT(1) NULL,
    points_awarded DECIMAL(8,2) NULL,
    CONSTRAINT fk_survey_answers_response FOREIGN KEY(response_id) REFERENCES survey_responses(id) ON DELETE CASCADE,
    CONSTRAINT fk_survey_answers_question FOREIGN KEY(question_id) REFERENCES survey_questions(id) ON DELETE CASCADE,
    UNIQUE KEY uq_survey_answer(response_id,question_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE news_surveys (
    news_id BIGINT UNSIGNED NOT NULL, survey_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(news_id,survey_id),
    CONSTRAINT fk_news_surveys_news FOREIGN KEY(news_id) REFERENCES news(id) ON DELETE CASCADE,
    CONSTRAINT fk_news_surveys_survey FOREIGN KEY(survey_id) REFERENCES surveys(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions(code,module,description,created_at) VALUES
('survey.view','survey','Célzott kérdőívek kitöltése',UTC_TIMESTAMP(6)),
('survey.create','survey','Kérdőív létrehozása',UTC_TIMESTAMP(6)),
('survey.edit','survey','Kérdőív szerkesztése',UTC_TIMESTAMP(6)),
('survey.publish','survey','Kérdőív megnyitása',UTC_TIMESTAMP(6)),
('survey.close','survey','Kérdőív lezárása',UTC_TIMESTAMP(6)),
('survey.archive','survey','Kérdőív archiválása',UTC_TIMESTAMP(6)),
('survey.manage_audience','survey','Kérdőív célzás kezelése',UTC_TIMESTAMP(6)),
('survey.manage_questions','survey','Kérdőív kérdéseinek kezelése',UTC_TIMESTAMP(6)),
('survey.view_results','survey','Kérdőív eredmények megtekintése',UTC_TIMESTAMP(6)),
('survey.link_news','survey','Kérdőív hírhez kapcsolása',UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE module=VALUES(module),description=VALUES(description);
INSERT INTO roles(code,name,description,is_system,is_active,created_at,updated_at)
VALUES('survey_manager','Survey Manager','Kérdőívek és quiz-ek scoped kezelése',1,1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),is_system=1,is_active=1;
INSERT IGNORE INTO role_permissions(role_id,permission_id,created_at)
SELECT r.id,p.id,UTC_TIMESTAMP(6) FROM roles r INNER JOIN permissions p
WHERE (r.code='survey_manager' AND p.code LIKE 'survey.%')
   OR (r.code='intranet_user' AND p.code='survey.view')
   OR (r.code IN ('communication_editor','communication_publisher') AND p.code='survey.link_news');

-- +migrate Down
DELETE rp FROM role_permissions rp INNER JOIN permissions p ON p.id=rp.permission_id WHERE p.code LIKE 'survey.%';
DELETE ura FROM user_role_assignments ura INNER JOIN roles r ON r.id=ura.role_id WHERE r.code='survey_manager';
DELETE FROM roles WHERE code='survey_manager';
DELETE FROM permissions WHERE code LIKE 'survey.%';
DROP TABLE news_surveys;
DROP TABLE survey_answers;
DROP TABLE survey_responses;
DROP TABLE survey_target_users;
DROP TABLE survey_target_roles;
DROP TABLE survey_target_groups;
DROP TABLE survey_target_organizational_units;
DROP TABLE survey_questions;
DROP TABLE surveys;
