-- +migrate Up
ALTER TABLE news
    ADD COLUMN comments_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER requires_acknowledgement,
    ADD COLUMN reactions_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER comments_enabled;
ALTER TABLE news_files DROP CONSTRAINT chk_news_files_purpose;
ALTER TABLE news_files ADD CONSTRAINT chk_news_files_purpose CHECK (purpose IN ('featured','attachment','video'));

CREATE TABLE news_comments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    news_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    body TEXT NOT NULL,
    status ENUM('visible','hidden','deleted') NOT NULL DEFAULT 'visible',
    moderated_by BIGINT UNSIGNED NULL,
    moderated_at DATETIME(6) NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_news_comment_news FOREIGN KEY(news_id) REFERENCES news(id) ON DELETE CASCADE,
    CONSTRAINT fk_news_comment_user FOREIGN KEY(user_id) REFERENCES users(id),
    CONSTRAINT fk_news_comment_moderator FOREIGN KEY(moderated_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_news_comment_thread(news_id,status,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reaction_types (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL,
    display_icon VARCHAR(32) NOT NULL,
    label VARCHAR(100) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    CONSTRAINT uq_reaction_type_code UNIQUE(code),
    INDEX idx_reaction_type_active(is_active,sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO reaction_types(code,display_icon,label,sort_order) VALUES
('like','👍','Tetszik',10),('love','❤️','Szeretem',20),('applause','👏','Gratulálok',30),
('celebrate','🎉','Ünneplés',40),('insightful','💡','Hasznos',50),('smile','🙂','Örülök',60);

CREATE TABLE news_reactions (
    news_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    reaction_type_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    PRIMARY KEY(news_id,user_id),
    CONSTRAINT fk_news_reaction_news FOREIGN KEY(news_id) REFERENCES news(id) ON DELETE CASCADE,
    CONSTRAINT fk_news_reaction_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_news_reaction_type FOREIGN KEY(reaction_type_id) REFERENCES reaction_types(id),
    INDEX idx_news_reaction_count(news_id,reaction_type_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO system_settings(setting_key,setting_value,is_sensitive) VALUES
('news.comments.default','false',0),
('news.reactions.default','false',0),
('media.video.max_bytes','104857600',0)
ON DUPLICATE KEY UPDATE setting_key=VALUES(setting_key);

INSERT INTO permissions(code,module,description,created_at) VALUES
('news.comment','news','Hír kommentelése',UTC_TIMESTAMP(6)),
('news.moderate_comments','news','Hírkommentek moderálása',UTC_TIMESTAMP(6)),
('news.react','news','Reakció adása hírre',UTC_TIMESTAMP(6)),
('news.manage_reactions','news','Reakciótípusok kezelése',UTC_TIMESTAMP(6)),
('media.manage','media','Média limitek kezelése',UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE module=VALUES(module),description=VALUES(description);
INSERT IGNORE INTO role_permissions(role_id,permission_id,created_at)
SELECT r.id,p.id,UTC_TIMESTAMP(6) FROM roles r INNER JOIN permissions p
WHERE r.code='intranet_user' AND p.code IN ('news.comment','news.react')
OR r.code IN ('communication_editor','communication_publisher') AND p.code='news.moderate_comments'
OR r.code='communication_publisher' AND p.code='news.manage_reactions'
OR r.code='system_admin' AND p.code='media.manage';

-- +migrate Down
DELETE rp FROM role_permissions rp INNER JOIN permissions p ON p.id=rp.permission_id WHERE p.code IN ('news.comment','news.moderate_comments','news.react','news.manage_reactions','media.manage');
DELETE FROM permissions WHERE code IN ('news.comment','news.moderate_comments','news.react','news.manage_reactions','media.manage');
DELETE FROM system_settings WHERE setting_key IN ('news.comments.default','news.reactions.default','media.video.max_bytes');
DROP TABLE news_reactions;
DROP TABLE reaction_types;
DROP TABLE news_comments;
ALTER TABLE news_files DROP CONSTRAINT chk_news_files_purpose;
ALTER TABLE news_files ADD CONSTRAINT chk_news_files_purpose CHECK (purpose IN ('featured','attachment'));
ALTER TABLE news DROP COLUMN reactions_enabled, DROP COLUMN comments_enabled;
