-- +migrate Up
CREATE TABLE newsletters (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_organizational_unit_id BIGINT UNSIGNED NULL,
    creator_user_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    locale VARCHAR(10) NOT NULL DEFAULT 'hu',
    mode ENUM('manual','automatic') NOT NULL DEFAULT 'manual',
    digest_mode ENUM('uniform','personalized') NOT NULL DEFAULT 'uniform',
    selection_strategy ENUM('manual','latest','most_read','popular','mixed') NOT NULL DEFAULT 'manual',
    top_n SMALLINT UNSIGNED NOT NULL DEFAULT 5,
    ranking_weights JSON NOT NULL,
    blocks JSON NOT NULL,
    design_settings JSON NOT NULL,
    status ENUM('draft','active','inactive','archived') NOT NULL DEFAULT 'draft',
    is_company_wide TINYINT(1) NOT NULL DEFAULT 0,
    include_descendants TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_newsletter_owner FOREIGN KEY(owner_organizational_unit_id) REFERENCES organizational_units(id),
    CONSTRAINT fk_newsletter_creator FOREIGN KEY(creator_user_id) REFERENCES users(id),
    CONSTRAINT chk_newsletter_top_n CHECK(top_n BETWEEN 1 AND 50),
    INDEX idx_newsletter_status(status,mode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE newsletter_items (
    newsletter_id BIGINT UNSIGNED NOT NULL,
    news_id BIGINT UNSIGNED NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    is_hidden TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY(newsletter_id,news_id),
    CONSTRAINT fk_newsletter_item_newsletter FOREIGN KEY(newsletter_id) REFERENCES newsletters(id) ON DELETE CASCADE,
    CONSTRAINT fk_newsletter_item_news FOREIGN KEY(news_id) REFERENCES news(id) ON DELETE CASCADE,
    INDEX idx_newsletter_item_order(newsletter_id,sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE newsletter_target_organizational_units (
    newsletter_id BIGINT UNSIGNED NOT NULL, organizational_unit_id BIGINT UNSIGNED NOT NULL, include_descendants TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY(newsletter_id,organizational_unit_id),
    CONSTRAINT fk_nlto_newsletter FOREIGN KEY(newsletter_id) REFERENCES newsletters(id) ON DELETE CASCADE,
    CONSTRAINT fk_nlto_org FOREIGN KEY(organizational_unit_id) REFERENCES organizational_units(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE newsletter_target_groups (
    newsletter_id BIGINT UNSIGNED NOT NULL, group_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(newsletter_id,group_id),
    CONSTRAINT fk_nltg_newsletter FOREIGN KEY(newsletter_id) REFERENCES newsletters(id) ON DELETE CASCADE,
    CONSTRAINT fk_nltg_group FOREIGN KEY(group_id) REFERENCES user_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE newsletter_target_roles (
    newsletter_id BIGINT UNSIGNED NOT NULL, role_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(newsletter_id,role_id),
    CONSTRAINT fk_nltr_newsletter FOREIGN KEY(newsletter_id) REFERENCES newsletters(id) ON DELETE CASCADE,
    CONSTRAINT fk_nltr_role FOREIGN KEY(role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE newsletter_target_users (
    newsletter_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(newsletter_id,user_id),
    CONSTRAINT fk_nltu_newsletter FOREIGN KEY(newsletter_id) REFERENCES newsletters(id) ON DELETE CASCADE,
    CONSTRAINT fk_nltu_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE newsletter_schedules (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    newsletter_id BIGINT UNSIGNED NOT NULL,
    frequency ENUM('weekly','monthly') NOT NULL,
    weekday TINYINT UNSIGNED NULL,
    month_day TINYINT UNSIGNED NULL,
    send_time TIME NOT NULL,
    timezone VARCHAR(64) NOT NULL DEFAULT 'Europe/Budapest',
    next_run_at DATETIME(6) NOT NULL,
    last_run_at DATETIME(6) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT fk_newsletter_schedule FOREIGN KEY(newsletter_id) REFERENCES newsletters(id) ON DELETE CASCADE,
    CONSTRAINT chk_newsletter_weekday CHECK(weekday IS NULL OR weekday BETWEEN 1 AND 7),
    CONSTRAINT chk_newsletter_month_day CHECK(month_day IS NULL OR month_day BETWEEN 1 AND 28),
    INDEX idx_newsletter_schedule_due(is_active,next_run_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE newsletter_runs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    newsletter_id BIGINT UNSIGNED NOT NULL,
    schedule_id BIGINT UNSIGNED NULL,
    started_by_user_id BIGINT UNSIGNED NULL,
    trigger_type ENUM('manual','schedule','test') NOT NULL,
    audience_snapshot JSON NOT NULL,
    recipient_count INT UNSIGNED NOT NULL DEFAULT 0,
    variant_count INT UNSIGNED NOT NULL DEFAULT 0,
    queued_count INT UNSIGNED NOT NULL DEFAULT 0,
    sent_count INT UNSIGNED NOT NULL DEFAULT 0,
    failed_count INT UNSIGNED NOT NULL DEFAULT 0,
    skipped_count INT UNSIGNED NOT NULL DEFAULT 0,
    started_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    finished_at DATETIME(6) NULL,
    CONSTRAINT fk_newsletter_run_newsletter FOREIGN KEY(newsletter_id) REFERENCES newsletters(id),
    CONSTRAINT fk_newsletter_run_schedule FOREIGN KEY(schedule_id) REFERENCES newsletter_schedules(id) ON DELETE SET NULL,
    CONSTRAINT fk_newsletter_run_actor FOREIGN KEY(started_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_newsletter_run_time(newsletter_id,started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE newsletter_deliveries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    run_id BIGINT UNSIGNED NOT NULL,
    recipient_user_id BIGINT UNSIGNED NOT NULL,
    mail_queue_id BIGINT UNSIGNED NULL,
    variant_signature CHAR(64) NOT NULL,
    status ENUM('queued','sent','failed','skipped') NOT NULL,
    skipped_reason VARCHAR(255) NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    sent_at DATETIME(6) NULL,
    CONSTRAINT uq_newsletter_delivery UNIQUE(run_id,recipient_user_id),
    CONSTRAINT fk_newsletter_delivery_run FOREIGN KEY(run_id) REFERENCES newsletter_runs(id) ON DELETE CASCADE,
    CONSTRAINT fk_newsletter_delivery_user FOREIGN KEY(recipient_user_id) REFERENCES users(id),
    CONSTRAINT fk_newsletter_delivery_mail FOREIGN KEY(mail_queue_id) REFERENCES mail_queue(id) ON DELETE SET NULL,
    INDEX idx_newsletter_delivery_status(run_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions(code,module,description,created_at) VALUES
('newsletter.view','newsletter','Hírlevelek megtekintése',UTC_TIMESTAMP(6)),
('newsletter.create','newsletter','Hírlevél létrehozása',UTC_TIMESTAMP(6)),
('newsletter.edit','newsletter','Hírlevél szerkesztése',UTC_TIMESTAMP(6)),
('newsletter.send','newsletter','Hírlevél küldése és próbaküldése',UTC_TIMESTAMP(6)),
('newsletter.schedule','newsletter','Automatikus hírlevél ütemezése',UTC_TIMESTAMP(6)),
('newsletter.view_audit','newsletter','Hírlevél kézbesítési audit megtekintése',UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE module=VALUES(module),description=VALUES(description);
INSERT IGNORE INTO role_permissions(role_id,permission_id,created_at)
SELECT r.id,p.id,UTC_TIMESTAMP(6) FROM roles r INNER JOIN permissions p
WHERE r.code IN ('communication_editor','communication_publisher') AND p.code IN ('newsletter.view','newsletter.create','newsletter.edit')
OR r.code='communication_publisher' AND p.code IN ('newsletter.send','newsletter.schedule','newsletter.view_audit');

-- +migrate Down
DELETE rp FROM role_permissions rp INNER JOIN permissions p ON p.id=rp.permission_id WHERE p.code LIKE 'newsletter.%';
DELETE FROM permissions WHERE code LIKE 'newsletter.%';
DROP TABLE newsletter_deliveries;
DROP TABLE newsletter_runs;
DROP TABLE newsletter_schedules;
DROP TABLE newsletter_target_users;
DROP TABLE newsletter_target_roles;
DROP TABLE newsletter_target_groups;
DROP TABLE newsletter_target_organizational_units;
DROP TABLE newsletter_items;
DROP TABLE newsletters;
