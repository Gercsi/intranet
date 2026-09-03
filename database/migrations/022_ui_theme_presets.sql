-- +migrate Up
INSERT INTO system_settings(setting_key,setting_value,is_sensitive) VALUES
('ui.theme.active','"ace"',0)
ON DUPLICATE KEY UPDATE setting_key=VALUES(setting_key);

INSERT INTO permissions(code,module,description,created_at) VALUES
('theme.manage','system','Globális megjelenési téma kezelése',UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE module=VALUES(module),description=VALUES(description);

INSERT IGNORE INTO role_permissions(role_id,permission_id,created_at)
SELECT r.id,p.id,UTC_TIMESTAMP(6) FROM roles r INNER JOIN permissions p
WHERE r.code='system_admin' AND p.code='theme.manage';

-- +migrate Down
DELETE rp FROM role_permissions rp INNER JOIN permissions p ON p.id=rp.permission_id WHERE p.code='theme.manage';
DELETE FROM permissions WHERE code='theme.manage';
DELETE FROM system_settings WHERE setting_key='ui.theme.active';
