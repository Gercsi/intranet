-- +migrate Up
CREATE TABLE galleries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_organizational_unit_id BIGINT UNSIGNED NULL,
    creator_user_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    status ENUM('draft','scheduled','published','archived') NOT NULL DEFAULT 'draft',
    is_company_wide TINYINT(1) NOT NULL DEFAULT 0,
    include_descendants TINYINT(1) NOT NULL DEFAULT 0,
    cover_image_id BIGINT UNSIGNED NULL,
    publish_at DATETIME(6) NULL,
    expires_at DATETIME(6) NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    archived_at DATETIME(6) NULL,
    CONSTRAINT fk_gallery_owner FOREIGN KEY(owner_organizational_unit_id) REFERENCES organizational_units(id),
    CONSTRAINT fk_gallery_creator FOREIGN KEY(creator_user_id) REFERENCES users(id),
    INDEX idx_gallery_feed(status,publish_at,expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE gallery_images (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gallery_id BIGINT UNSIGNED NOT NULL,
    file_id BIGINT UNSIGNED NOT NULL,
    thumbnail_file_id BIGINT UNSIGNED NULL,
    caption VARCHAR(500) NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT uq_gallery_image_file UNIQUE(gallery_id,file_id),
    CONSTRAINT fk_gallery_image_gallery FOREIGN KEY(gallery_id) REFERENCES galleries(id) ON DELETE CASCADE,
    CONSTRAINT fk_gallery_image_file FOREIGN KEY(file_id) REFERENCES stored_files(id),
    CONSTRAINT fk_gallery_image_thumb FOREIGN KEY(thumbnail_file_id) REFERENCES stored_files(id) ON DELETE SET NULL,
    INDEX idx_gallery_image_order(gallery_id,sort_order,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE galleries ADD CONSTRAINT fk_gallery_cover FOREIGN KEY(cover_image_id) REFERENCES gallery_images(id) ON DELETE SET NULL;

CREATE TABLE gallery_target_organizational_units (
    gallery_id BIGINT UNSIGNED NOT NULL, organizational_unit_id BIGINT UNSIGNED NOT NULL, include_descendants TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY(gallery_id,organizational_unit_id),
    CONSTRAINT fk_gto_gallery FOREIGN KEY(gallery_id) REFERENCES galleries(id) ON DELETE CASCADE,
    CONSTRAINT fk_gto_org FOREIGN KEY(organizational_unit_id) REFERENCES organizational_units(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE gallery_target_groups (
    gallery_id BIGINT UNSIGNED NOT NULL, group_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(gallery_id,group_id),
    CONSTRAINT fk_gtg_gallery FOREIGN KEY(gallery_id) REFERENCES galleries(id) ON DELETE CASCADE,
    CONSTRAINT fk_gtg_group FOREIGN KEY(group_id) REFERENCES user_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE gallery_target_roles (
    gallery_id BIGINT UNSIGNED NOT NULL, role_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(gallery_id,role_id),
    CONSTRAINT fk_gtr_gallery FOREIGN KEY(gallery_id) REFERENCES galleries(id) ON DELETE CASCADE,
    CONSTRAINT fk_gtr_role FOREIGN KEY(role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE gallery_target_users (
    gallery_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(gallery_id,user_id),
    CONSTRAINT fk_gtu_gallery FOREIGN KEY(gallery_id) REFERENCES galleries(id) ON DELETE CASCADE,
    CONSTRAINT fk_gtu_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions(code,module,description,created_at) VALUES
('gallery.view','gallery','Célzott galériák megtekintése',UTC_TIMESTAMP(6)),
('gallery.create','gallery','Galéria létrehozása',UTC_TIMESTAMP(6)),
('gallery.edit','gallery','Galéria szerkesztése',UTC_TIMESTAMP(6)),
('gallery.publish','gallery','Galéria publikálása',UTC_TIMESTAMP(6)),
('gallery.archive','gallery','Galéria archiválása',UTC_TIMESTAMP(6)),
('gallery.manage','gallery','Galéria képek és célzás kezelése',UTC_TIMESTAMP(6)),
('gallery.view_reports','gallery','Galéria riportok megtekintése',UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE module=VALUES(module),description=VALUES(description);
INSERT IGNORE INTO role_permissions(role_id,permission_id,created_at)
SELECT r.id,p.id,UTC_TIMESTAMP(6) FROM roles r INNER JOIN permissions p
WHERE r.code='intranet_user' AND p.code='gallery.view'
OR r.code IN ('communication_editor','communication_publisher') AND p.code IN ('gallery.create','gallery.edit','gallery.manage')
OR r.code='communication_publisher' AND p.code IN ('gallery.publish','gallery.archive','gallery.view_reports');

-- +migrate Down
DELETE rp FROM role_permissions rp INNER JOIN permissions p ON p.id=rp.permission_id WHERE p.code LIKE 'gallery.%';
DELETE FROM permissions WHERE code LIKE 'gallery.%';
DROP TABLE gallery_target_users;
DROP TABLE gallery_target_roles;
DROP TABLE gallery_target_groups;
DROP TABLE gallery_target_organizational_units;
ALTER TABLE galleries DROP FOREIGN KEY fk_gallery_cover;
DROP TABLE gallery_images;
DROP TABLE galleries;
