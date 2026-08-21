-- +migrate Up
INSERT INTO roles(code,name,description,is_system,is_active,created_at,updated_at)
VALUES ('ticket_analytics_global','Ticket Analytics Global','Globális Ticket Analytics riport-hozzáférés üzleti ticketmódosítási jog nélkül',1,1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),is_system=1,is_active=1;

INSERT IGNORE INTO role_permissions(role_id,permission_id,created_at)
SELECT r.id,p.id,UTC_TIMESTAMP(6) FROM roles r INNER JOIN permissions p
WHERE r.code='ticket_analytics_global' AND p.code='ticket.analytics.view_global';

-- +migrate Down
DELETE ura FROM user_role_assignments ura INNER JOIN roles r ON r.id=ura.role_id WHERE r.code='ticket_analytics_global';
DELETE rp FROM role_permissions rp INNER JOIN roles r ON r.id=rp.role_id WHERE r.code='ticket_analytics_global';
DELETE FROM roles WHERE code='ticket_analytics_global';
