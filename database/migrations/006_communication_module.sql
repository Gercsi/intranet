-- +migrate Up
ALTER TABLE news_categories
    ADD COLUMN slug VARCHAR(120) NULL AFTER code,
    ADD COLUMN sort_order INT UNSIGNED NOT NULL DEFAULT 0 AFTER name_en;

UPDATE news_categories SET slug = LOWER(REPLACE(code, '_', '-')) WHERE slug IS NULL;

ALTER TABLE news_categories
    MODIFY COLUMN slug VARCHAR(120) NOT NULL,
    ADD CONSTRAINT uq_news_categories_slug UNIQUE (slug),
    ADD INDEX idx_news_categories_active_sort (is_active, sort_order, name_hu);

ALTER TABLE news
    ADD COLUMN owner_organizational_unit_id BIGINT UNSIGNED NULL AFTER category_id,
    ADD COLUMN slug VARCHAR(280) NULL AFTER author_user_id,
    ADD COLUMN locale VARCHAR(10) NOT NULL DEFAULT 'hu' AFTER slug,
    ADD COLUMN approval_status VARCHAR(30) NOT NULL DEFAULT 'not_submitted' AFTER status,
    ADD COLUMN submitted_by_user_id BIGINT UNSIGNED NULL AFTER approval_status,
    ADD COLUMN submitted_at DATETIME(6) NULL AFTER submitted_by_user_id,
    ADD COLUMN approved_by_user_id BIGINT UNSIGNED NULL AFTER submitted_at,
    ADD COLUMN approved_at DATETIME(6) NULL AFTER approved_by_user_id,
    ADD COLUMN rejected_by_user_id BIGINT UNSIGNED NULL AFTER approved_at,
    ADD COLUMN rejected_at DATETIME(6) NULL AFTER rejected_by_user_id,
    ADD COLUMN rejection_reason TEXT NULL AFTER rejected_at,
    ADD COLUMN published_by_user_id BIGINT UNSIGNED NULL AFTER rejection_reason,
    ADD COLUMN published_at DATETIME(6) NULL AFTER publish_at,
    ADD COLUMN translation_group_id CHAR(36) NULL AFTER expires_at,
    ADD COLUMN version INT UNSIGNED NOT NULL DEFAULT 1 AFTER updated_at,
    ADD CONSTRAINT fk_news_owner_org FOREIGN KEY (owner_organizational_unit_id) REFERENCES organizational_units(id),
    ADD CONSTRAINT fk_news_submitter FOREIGN KEY (submitted_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_news_approver FOREIGN KEY (approved_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_news_rejector FOREIGN KEY (rejected_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_news_publisher FOREIGN KEY (published_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    ADD CONSTRAINT chk_news_locale CHECK (locale IN ('hu','en')),
    ADD CONSTRAINT chk_news_approval_status CHECK (approval_status IN ('not_submitted','pending_approval','approved','rejected','not_required')),
    ADD CONSTRAINT uq_news_slug UNIQUE (slug),
    ADD INDEX idx_news_admin_filters (approval_status, locale, category_id, author_user_id),
    ADD INDEX idx_news_owner_status (owner_organizational_unit_id, status, approval_status),
    ADD INDEX idx_news_translation_group (translation_group_id);

UPDATE news
SET slug = CONCAT('news-', id),
    approval_status = CASE WHEN status IN ('scheduled','published') THEN 'not_required' ELSE 'not_submitted' END,
    published_at = CASE WHEN status = 'published' THEN COALESCE(publish_at, created_at) ELSE NULL END
WHERE slug IS NULL;

ALTER TABLE news MODIFY COLUMN slug VARCHAR(280) NOT NULL;

CREATE TABLE news_approval_actions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    news_id BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(30) NOT NULL,
    reason TEXT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_news_approval_action_news FOREIGN KEY (news_id) REFERENCES news(id) ON DELETE CASCADE,
    CONSTRAINT fk_news_approval_action_actor FOREIGN KEY (actor_user_id) REFERENCES users(id),
    CONSTRAINT chk_news_approval_action CHECK (action IN ('submitted','approved','rejected','direct_published','scheduled','archived')),
    INDEX idx_news_approval_timeline (news_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE news_recipients (
    news_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    targeting_reasons JSON NOT NULL,
    targeted_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (news_id, user_id),
    CONSTRAINT fk_news_recipients_news FOREIGN KEY (news_id) REFERENCES news(id) ON DELETE CASCADE,
    CONSTRAINT fk_news_recipients_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_news_recipients_user (user_id, targeted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (code, module, description, created_at) VALUES
    ('news.view', 'news', 'Célzott hírek megtekintése', UTC_TIMESTAMP(6)),
    ('news.create', 'news', 'Hír létrehozása', UTC_TIMESTAMP(6)),
    ('news.edit', 'news', 'Hírek szerkesztése scope szerint', UTC_TIMESTAMP(6)),
    ('news.edit_own', 'news', 'Saját hírek szerkesztése scope szerint', UTC_TIMESTAMP(6)),
    ('news.submit_for_approval', 'news', 'Hír jóváhagyásra küldése', UTC_TIMESTAMP(6)),
    ('news.approve', 'news', 'Hír jóváhagyása vagy elutasítása', UTC_TIMESTAMP(6)),
    ('news.publish', 'news', 'Hír közvetlen publikálása', UTC_TIMESTAMP(6)),
    ('news.archive', 'news', 'Hír archiválása', UTC_TIMESTAMP(6)),
    ('news.manage_categories', 'news', 'Hírkategóriák kezelése', UTC_TIMESTAMP(6)),
    ('news.view_reports', 'news', 'Hírriportok megtekintése', UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE module = VALUES(module), description = VALUES(description);

INSERT INTO roles (code, name, description, is_system, created_at, updated_at) VALUES
    ('intranet_user', 'Intranet User', 'Célzott intranet tartalmak olvasása', 1, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6)),
    ('communication_editor', 'Communication Editor', 'Hírek készítése és jóváhagyásra küldése', 1, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6)),
    ('communication_publisher', 'Communication Publisher', 'Hírek közvetlen publikálása és archiválása', 1, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6)),
    ('communication_approver', 'Communication Approver', 'Hírek jóváhagyása vagy elutasítása', 1, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6)),
    ('communication_category_manager', 'Communication Category Manager', 'Hírkategóriák kezelése', 1, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), is_system = 1;

INSERT IGNORE INTO role_permissions (role_id, permission_id, created_at)
SELECT r.id, p.id, UTC_TIMESTAMP(6) FROM roles r INNER JOIN permissions p
WHERE (r.code = 'intranet_user' AND p.code = 'news.view')
   OR (r.code = 'communication_editor' AND p.code IN ('news.view','news.create','news.edit_own','news.submit_for_approval'))
   OR (r.code = 'communication_publisher' AND p.code IN ('news.view','news.create','news.edit','news.edit_own','news.submit_for_approval','news.publish','news.archive','news.view_reports'))
   OR (r.code = 'communication_approver' AND p.code IN ('news.view','news.approve','news.view_reports'))
   OR (r.code = 'communication_category_manager' AND p.code IN ('news.view','news.manage_categories'));

INSERT IGNORE INTO user_role_assignments (user_id, role_id, scope_type, scope_organizational_unit_id, created_by, created_at)
SELECT u.id, r.id, 'global', NULL, NULL, UTC_TIMESTAMP(6)
FROM users u CROSS JOIN roles r
WHERE u.status = 'active' AND r.code = 'intranet_user';

-- +migrate Down
DELETE ura FROM user_role_assignments ura INNER JOIN roles r ON r.id = ura.role_id
WHERE r.code IN ('intranet_user','communication_editor','communication_publisher','communication_approver','communication_category_manager');
DELETE rp FROM role_permissions rp INNER JOIN roles r ON r.id = rp.role_id
WHERE r.code IN ('intranet_user','communication_editor','communication_publisher','communication_approver','communication_category_manager');
DELETE FROM roles WHERE code IN ('intranet_user','communication_editor','communication_publisher','communication_approver','communication_category_manager');
DELETE FROM permissions WHERE code IN ('news.view','news.create','news.edit','news.edit_own','news.submit_for_approval','news.approve','news.publish','news.archive','news.manage_categories','news.view_reports');
DROP TABLE news_recipients;
DROP TABLE news_approval_actions;
ALTER TABLE news
    DROP FOREIGN KEY fk_news_publisher,
    DROP FOREIGN KEY fk_news_rejector,
    DROP FOREIGN KEY fk_news_approver,
    DROP FOREIGN KEY fk_news_submitter,
    DROP FOREIGN KEY fk_news_owner_org,
    DROP INDEX idx_news_translation_group,
    DROP INDEX idx_news_owner_status,
    DROP INDEX idx_news_admin_filters,
    DROP INDEX uq_news_slug,
    DROP CONSTRAINT chk_news_approval_status,
    DROP CONSTRAINT chk_news_locale,
    DROP COLUMN version,
    DROP COLUMN translation_group_id,
    DROP COLUMN published_at,
    DROP COLUMN published_by_user_id,
    DROP COLUMN rejection_reason,
    DROP COLUMN rejected_at,
    DROP COLUMN rejected_by_user_id,
    DROP COLUMN approved_at,
    DROP COLUMN approved_by_user_id,
    DROP COLUMN submitted_at,
    DROP COLUMN submitted_by_user_id,
    DROP COLUMN approval_status,
    DROP COLUMN locale,
    DROP COLUMN slug,
    DROP COLUMN owner_organizational_unit_id;
ALTER TABLE news_categories
    DROP INDEX idx_news_categories_active_sort,
    DROP INDEX uq_news_categories_slug,
    DROP COLUMN sort_order,
    DROP COLUMN slug;
