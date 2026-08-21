-- +migrate Up
INSERT INTO permissions (code,module,description,created_at) VALUES
('ticket.analytics.view_own_scope','ticket','Ticket analytics megtekintése a saját engedélyezett scope-ban',UTC_TIMESTAMP(6)),
('ticket.analytics.view_org','ticket','Ticket analytics megtekintése a kijelölt szervezeti egységben',UTC_TIMESTAMP(6)),
('ticket.analytics.view_descendants','ticket','Ticket analytics megtekintése a szervezeti leszármazottakkal együtt',UTC_TIMESTAMP(6)),
('ticket.analytics.view_global','ticket','Globális ticket analytics megtekintése',UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE module=VALUES(module),description=VALUES(description);

INSERT IGNORE INTO role_permissions(role_id,permission_id,created_at)
SELECT r.id,p.id,UTC_TIMESTAMP(6) FROM roles r CROSS JOIN permissions p
WHERE (r.code='ticket_agent' AND p.code='ticket.analytics.view_own_scope')
   OR (r.code='ticket_manager' AND p.code IN ('ticket.analytics.view_own_scope','ticket.analytics.view_org','ticket.analytics.view_descendants'));

ALTER TABLE tickets
    ADD INDEX IF NOT EXISTS idx_tickets_analytics_org_created (destination_organizational_unit_id,created_at,status_id),
    ADD INDEX IF NOT EXISTS idx_tickets_analytics_dates (created_at,resolved_at,closed_at),
    ADD INDEX IF NOT EXISTS idx_tickets_analytics_dimensions (queue_id,category_id,priority_id,assignee_user_id);
ALTER TABLE ticket_history
    ADD INDEX IF NOT EXISTS idx_ticket_history_analytics (event_type,occurred_at,ticket_id);
ALTER TABLE ticket_sla_instances
    ADD INDEX IF NOT EXISTS idx_ticket_sla_analytics_response (first_response_at,response_breached_at,response_due_at),
    ADD INDEX IF NOT EXISTS idx_ticket_sla_analytics_resolution (resolved_at,resolution_breached_at,resolution_due_at);

-- +migrate Down
ALTER TABLE ticket_sla_instances DROP INDEX idx_ticket_sla_analytics_resolution,DROP INDEX idx_ticket_sla_analytics_response;
ALTER TABLE ticket_history DROP INDEX idx_ticket_history_analytics;
ALTER TABLE tickets DROP INDEX idx_tickets_analytics_dimensions,DROP INDEX idx_tickets_analytics_dates,DROP INDEX idx_tickets_analytics_org_created;
DELETE rp FROM role_permissions rp INNER JOIN permissions p ON p.id=rp.permission_id WHERE p.code LIKE 'ticket.analytics.%';
DELETE FROM permissions WHERE code LIKE 'ticket.analytics.%';
