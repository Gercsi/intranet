-- +migrate Up
ALTER TABLE news
    ADD COLUMN is_public TINYINT(1) NOT NULL DEFAULT 0 AFTER is_company_wide,
    ADD COLUMN show_author_public TINYINT(1) NOT NULL DEFAULT 1 AFTER is_public,
    ADD INDEX idx_news_public_feed (is_public, is_company_wide, status, published_at, expires_at);

ALTER TABLE news_files
    ADD COLUMN is_public TINYINT(1) NOT NULL DEFAULT 0 AFTER purpose,
    ADD INDEX idx_news_files_public (news_id, is_public);

INSERT INTO permissions(code,module,description,created_at) VALUES
('news.publish_public','news','Hír nyilvános, bejelentkezés nélküli publikálása',UTC_TIMESTAMP(6)),
('ticket.manage_categories','ticket','Ticket-katalógus kezelése',UTC_TIMESTAMP(6)),
('ticket.manage_workflow','ticket','Ticket workflow kezelése',UTC_TIMESTAMP(6)),
('ticket.manage_routing','ticket','Ticket routing kezelése',UTC_TIMESTAMP(6)),
('ticket.manage_sla','ticket','Ticket SLA kezelése',UTC_TIMESTAMP(6)),
('ticket.manage_queues','ticket','Ticket queue-k kezelése',UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE module=VALUES(module),description=VALUES(description);

INSERT IGNORE INTO role_permissions(role_id,permission_id,created_at)
SELECT r.id,p.id,UTC_TIMESTAMP(6) FROM roles r INNER JOIN permissions p
WHERE (r.code='communication_publisher' AND p.code='news.publish_public')
   OR (r.code='system_admin' AND p.code IN ('ticket.manage_categories','ticket.manage_workflow','ticket.manage_routing','ticket.manage_sla','ticket.manage_queues'));

-- +migrate Down
DELETE rp FROM role_permissions rp INNER JOIN permissions p ON p.id=rp.permission_id WHERE p.code='news.publish_public';
DELETE FROM permissions WHERE code='news.publish_public';
ALTER TABLE news_files DROP INDEX idx_news_files_public, DROP COLUMN is_public;
ALTER TABLE news DROP INDEX idx_news_public_feed, DROP COLUMN show_author_public, DROP COLUMN is_public;
