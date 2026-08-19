-- +migrate Up
ALTER TABLE organizational_units
    ADD COLUMN description TEXT NULL AFTER type,
    ADD COLUMN manager_user_id BIGINT UNSIGNED NULL AFTER description,
    ADD CONSTRAINT fk_org_units_manager FOREIGN KEY (manager_user_id) REFERENCES users(id) ON DELETE SET NULL,
    ADD INDEX idx_org_units_manager (manager_user_id);

ALTER TABLE users
    ADD COLUMN source VARCHAR(30) NOT NULL DEFAULT 'LOCAL' AFTER timezone,
    ADD COLUMN source_reference VARCHAR(190) NULL AFTER source,
    ADD CONSTRAINT chk_users_source CHECK (source IN ('LOCAL','ENTRA','HR_SYNC')),
    ADD UNIQUE INDEX uq_users_source_reference (source, source_reference);

ALTER TABLE user_groups ADD COLUMN disabled_at DATETIME(6) NULL AFTER is_active;
ALTER TABLE roles
    ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER is_system,
    ADD COLUMN disabled_at DATETIME(6) NULL AFTER is_active;
ALTER TABLE user_sessions
    ADD COLUMN revoked_at DATETIME(6) NULL AFTER expires_at,
    ADD INDEX idx_sessions_active (user_id, revoked_at, expires_at);

INSERT INTO permissions (code, module, description, created_at) VALUES
('identity.user.view','identity','Felhasználók megtekintése',UTC_TIMESTAMP(6)),
('identity.user.create','identity','Helyi felhasználó létrehozása',UTC_TIMESTAMP(6)),
('identity.user.edit','identity','Felhasználó adatainak módosítása',UTC_TIMESTAMP(6)),
('identity.user.disable','identity','Felhasználó deaktiválása és reaktiválása',UTC_TIMESTAMP(6)),
('identity.user.unlock','identity','Felhasználói zárolás feloldása',UTC_TIMESTAMP(6)),
('identity.user.reset_password','identity','Helyi jelszó visszaállítása',UTC_TIMESTAMP(6)),
('identity.session.view','identity','Aktív sessionök megtekintése',UTC_TIMESTAMP(6)),
('identity.session.revoke','identity','Sessionök visszavonása',UTC_TIMESTAMP(6)),
('organization.view','organization','Szervezeti struktúra megtekintése',UTC_TIMESTAMP(6)),
('organization.create','organization','Szervezeti egység létrehozása',UTC_TIMESTAMP(6)),
('organization.edit','organization','Szervezeti egység és hierarchia módosítása',UTC_TIMESTAMP(6)),
('organization.disable','organization','Szervezeti egység deaktiválása',UTC_TIMESTAMP(6)),
('organization.manage_memberships','organization','Szervezeti tagságok kezelése',UTC_TIMESTAMP(6)),
('group.view','group','Csoportok megtekintése',UTC_TIMESTAMP(6)),
('group.create','group','Csoport létrehozása',UTC_TIMESTAMP(6)),
('group.edit','group','Csoport módosítása és deaktiválása',UTC_TIMESTAMP(6)),
('group.manage_members','group','Csoporttagságok kezelése',UTC_TIMESTAMP(6)),
('rbac.role.view','rbac','Szerepkörök megtekintése',UTC_TIMESTAMP(6)),
('rbac.role.create','rbac','Szerepkör létrehozása',UTC_TIMESTAMP(6)),
('rbac.role.edit','rbac','Szerepkör és permission-hozzárendelések kezelése',UTC_TIMESTAMP(6)),
('rbac.role.assign','rbac','Scoped szerepkör-hozzárendelések kezelése',UTC_TIMESTAMP(6)),
('rbac.permission.view','rbac','Permission-katalógus megtekintése',UTC_TIMESTAMP(6)),
('rbac.permission.assign','rbac','Permissionök szerepkörhöz rendelése',UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE module=VALUES(module), description=VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id, created_at)
SELECT r.id,p.id,UTC_TIMESTAMP(6) FROM roles r CROSS JOIN permissions p
WHERE r.code='system_admin' AND p.code LIKE 'identity.%';
INSERT IGNORE INTO role_permissions (role_id, permission_id, created_at)
SELECT r.id,p.id,UTC_TIMESTAMP(6) FROM roles r CROSS JOIN permissions p
WHERE r.code='system_admin' AND (p.code LIKE 'organization.%' OR p.code LIKE 'group.%' OR p.code LIKE 'rbac.%');

-- +migrate Down
DELETE rp FROM role_permissions rp INNER JOIN permissions p ON p.id=rp.permission_id
WHERE p.code LIKE 'identity.%' OR p.code LIKE 'organization.%' OR p.code LIKE 'group.%' OR p.code LIKE 'rbac.%';
DELETE FROM permissions
WHERE code LIKE 'identity.%' OR code LIKE 'organization.%' OR code LIKE 'group.%' OR code LIKE 'rbac.%';
ALTER TABLE user_sessions DROP INDEX idx_sessions_active, DROP COLUMN revoked_at;
ALTER TABLE roles DROP COLUMN disabled_at, DROP COLUMN is_active;
ALTER TABLE user_groups DROP COLUMN disabled_at;
ALTER TABLE users DROP INDEX uq_users_source_reference, DROP CONSTRAINT chk_users_source, DROP COLUMN source_reference, DROP COLUMN source;
ALTER TABLE organizational_units DROP FOREIGN KEY fk_org_units_manager, DROP INDEX idx_org_units_manager, DROP COLUMN manager_user_id, DROP COLUMN description;
