-- +migrate Up
ALTER TABLE ticket_priorities
    ADD COLUMN name_hu VARCHAR(120) NULL AFTER translation_key,
    ADD COLUMN name_en VARCHAR(120) NULL AFTER name_hu,
    ADD COLUMN color VARCHAR(20) NOT NULL DEFAULT 'secondary' AFTER sort_order;

ALTER TABLE ticket_statuses
    ADD COLUMN name_hu VARCHAR(120) NULL AFTER translation_key,
    ADD COLUMN name_en VARCHAR(120) NULL AFTER name_hu,
    ADD COLUMN color VARCHAR(20) NOT NULL DEFAULT 'secondary' AFTER sort_order;

ALTER TABLE ticket_waiting_reasons
    ADD COLUMN pauses_response_sla TINYINT(1) NOT NULL DEFAULT 0 AFTER pauses_sla,
    ADD COLUMN pauses_resolution_sla TINYINT(1) NOT NULL DEFAULT 0 AFTER pauses_response_sla;

UPDATE ticket_waiting_reasons
SET pauses_response_sla = pauses_sla, pauses_resolution_sla = pauses_sla;

ALTER TABLE ticket_workflow_transitions
    ADD COLUMN agent_allowed TINYINT(1) NOT NULL DEFAULT 1 AFTER requester_allowed,
    ADD COLUMN sla_behavior VARCHAR(30) NOT NULL DEFAULT 'continue' AFTER agent_allowed;

ALTER TABLE ticket_form_fields
    ADD COLUMN default_value TEXT NULL AFTER sort_order,
    ADD COLUMN view_permission_code VARCHAR(150) NULL AFTER default_value,
    ADD CONSTRAINT fk_ticket_form_field_view_permission FOREIGN KEY (view_permission_code) REFERENCES permissions(code);

CREATE TABLE ticket_queues (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    organizational_unit_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(80) NOT NULL,
    name_hu VARCHAR(190) NOT NULL,
    name_en VARCHAR(190) NOT NULL,
    description TEXT NULL,
    is_restricted_capable TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT uq_ticket_queue_code UNIQUE (code),
    CONSTRAINT fk_ticket_queue_org FOREIGN KEY (organizational_unit_id) REFERENCES organizational_units(id),
    INDEX idx_ticket_queue_org_active (organizational_unit_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_queue_agents (
    queue_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    can_view_restricted TINYINT(1) NOT NULL DEFAULT 0,
    is_manager TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (queue_id, user_id),
    CONSTRAINT fk_ticket_queue_agent_queue FOREIGN KEY (queue_id) REFERENCES ticket_queues(id) ON DELETE CASCADE,
    CONSTRAINT fk_ticket_queue_agent_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_ticket_queue_agent_user (user_id, queue_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE ticket_categories
    ADD COLUMN sort_order INT UNSIGNED NOT NULL DEFAULT 0 AFTER description,
    ADD COLUMN default_workflow_id BIGINT UNSIGNED NULL AFTER sort_order,
    ADD CONSTRAINT fk_ticket_category_workflow FOREIGN KEY (default_workflow_id) REFERENCES ticket_workflows(id),
    ADD INDEX idx_ticket_category_sort (owner_organizational_unit_id, is_active, sort_order);

ALTER TABLE ticket_routing_rules
    ADD COLUMN requested_destination_organizational_unit_id BIGINT UNSIGNED NULL AFTER source_organizational_unit_id,
    ADD COLUMN priority_id BIGINT UNSIGNED NULL AFTER subcategory_id,
    ADD COLUMN queue_id BIGINT UNSIGNED NULL AFTER destination_organizational_unit_id,
    ADD COLUMN default_priority_id BIGINT UNSIGNED NULL AFTER default_assignee_user_id,
    ADD COLUMN sla_policy_id BIGINT UNSIGNED NULL AFTER default_priority_id,
    ADD CONSTRAINT fk_ticket_route_requested_destination FOREIGN KEY (requested_destination_organizational_unit_id) REFERENCES organizational_units(id),
    ADD CONSTRAINT fk_ticket_route_priority FOREIGN KEY (priority_id) REFERENCES ticket_priorities(id),
    ADD CONSTRAINT fk_ticket_route_queue FOREIGN KEY (queue_id) REFERENCES ticket_queues(id),
    ADD CONSTRAINT fk_ticket_route_default_priority FOREIGN KEY (default_priority_id) REFERENCES ticket_priorities(id),
    ADD CONSTRAINT fk_ticket_route_sla_policy FOREIGN KEY (sla_policy_id) REFERENCES ticket_sla_policies(id),
    ADD INDEX idx_ticket_route_extended_match (is_active, requested_destination_organizational_unit_id, category_id, subcategory_id, priority_id, priority_order);

ALTER TABLE tickets
    ADD COLUMN queue_id BIGINT UNSIGNED NULL AFTER destination_organizational_unit_id,
    ADD COLUMN visibility VARCHAR(20) NOT NULL DEFAULT 'normal' AFTER queue_id,
    ADD COLUMN cancelled_at DATETIME(6) NULL AFTER closed_at,
    ADD COLUMN cancelled_by_user_id BIGINT UNSIGNED NULL AFTER cancelled_at,
    ADD CONSTRAINT fk_tickets_queue FOREIGN KEY (queue_id) REFERENCES ticket_queues(id),
    ADD CONSTRAINT fk_tickets_cancelled_by FOREIGN KEY (cancelled_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    ADD CONSTRAINT chk_tickets_visibility CHECK (visibility IN ('normal','restricted')),
    ADD INDEX idx_tickets_queue_status (queue_id, status_id, priority_id, updated_at),
    ADD INDEX idx_tickets_visibility (visibility, destination_organizational_unit_id, assignee_user_id),
    ADD INDEX idx_tickets_auto_close (status_id, resolved_at);

CREATE TABLE ticket_explicit_access (
    ticket_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    granted_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (ticket_id, user_id),
    CONSTRAINT fk_ticket_access_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
    CONSTRAINT fk_ticket_access_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_ticket_access_granter FOREIGN KEY (granted_by) REFERENCES users(id),
    INDEX idx_ticket_access_user (user_id, ticket_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE ticket_sla_instances
    ADD COLUMN business_calendar_id BIGINT UNSIGNED NULL AFTER policy_id,
    ADD COLUMN response_target_minutes INT UNSIGNED NOT NULL DEFAULT 0 AFTER business_calendar_id,
    ADD COLUMN resolution_target_minutes INT UNSIGNED NOT NULL DEFAULT 0 AFTER response_target_minutes,
    ADD COLUMN response_paused_at DATETIME(6) NULL AFTER paused_at,
    ADD COLUMN resolution_paused_at DATETIME(6) NULL AFTER response_paused_at,
    ADD COLUMN response_pause_seconds BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER accumulated_pause_seconds,
    ADD COLUMN resolution_pause_seconds BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER response_pause_seconds,
    ADD COLUMN response_warning_emitted_at DATETIME(6) NULL AFTER resolution_breached_at,
    ADD COLUMN resolution_warning_emitted_at DATETIME(6) NULL AFTER response_warning_emitted_at,
    ADD CONSTRAINT fk_sla_instance_calendar FOREIGN KEY (business_calendar_id) REFERENCES business_calendars(id);

CREATE TABLE ticket_sla_pause_periods (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id BIGINT UNSIGNED NOT NULL,
    waiting_reason_id BIGINT UNSIGNED NOT NULL,
    pauses_response_sla TINYINT(1) NOT NULL,
    pauses_resolution_sla TINYINT(1) NOT NULL,
    started_at DATETIME(6) NOT NULL,
    ended_at DATETIME(6) NULL,
    CONSTRAINT fk_ticket_pause_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
    CONSTRAINT fk_ticket_pause_reason FOREIGN KEY (waiting_reason_id) REFERENCES ticket_waiting_reasons(id),
    INDEX idx_ticket_pause_open (ticket_id, ended_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE ticket_sla_policies
    ADD COLUMN warning_percent TINYINT UNSIGNED NOT NULL DEFAULT 80 AFTER priority_order;

INSERT INTO permissions (code, module, description, created_at) VALUES
    ('ticket.create', 'ticket', 'Ticket létrehozása', UTC_TIMESTAMP(6)),
    ('ticket.view_own', 'ticket', 'Saját igénylői ticket megtekintése', UTC_TIMESTAMP(6)),
    ('ticket.view_created', 'ticket', 'Saját létrehozású ticket megtekintése', UTC_TIMESTAMP(6)),
    ('ticket.view_department', 'ticket', 'Szervezeti queue ticketjeinek megtekintése', UTC_TIMESTAMP(6)),
    ('ticket.view_assigned', 'ticket', 'Hozzárendelt ticket megtekintése', UTC_TIMESTAMP(6)),
    ('ticket.view_restricted', 'ticket', 'Érzékeny ticket megtekintése policy szerint', UTC_TIMESTAMP(6)),
    ('ticket.comment', 'ticket', 'Publikus ticket komment írása', UTC_TIMESTAMP(6)),
    ('ticket.internal_note', 'ticket', 'Belső ticket megjegyzés írása és olvasása', UTC_TIMESTAMP(6)),
    ('ticket.assign', 'ticket', 'Ticket hozzárendelése', UTC_TIMESTAMP(6)),
    ('ticket.reassign', 'ticket', 'Ticket újra-hozzárendelése', UTC_TIMESTAMP(6)),
    ('ticket.change_status', 'ticket', 'Ticket státuszváltás', UTC_TIMESTAMP(6)),
    ('ticket.change_priority', 'ticket', 'Ticket prioritásváltás', UTC_TIMESTAMP(6)),
    ('ticket.resolve', 'ticket', 'Ticket megoldása', UTC_TIMESTAMP(6)),
    ('ticket.close', 'ticket', 'Ticket lezárása', UTC_TIMESTAMP(6)),
    ('ticket.reopen', 'ticket', 'Megoldott ticket újranyitása', UTC_TIMESTAMP(6)),
    ('ticket.reopen_closed', 'ticket', 'Lezárt ticket emelt szintű újranyitása', UTC_TIMESTAMP(6)),
    ('ticket.cancel', 'ticket', 'Saját ticket visszavonása', UTC_TIMESTAMP(6)),
    ('ticket.manage_watchers', 'ticket', 'Ticket követők kezelése', UTC_TIMESTAMP(6)),
    ('ticket.manage_relations', 'ticket', 'Ticket kapcsolatok kezelése', UTC_TIMESTAMP(6)),
    ('ticket.manage_categories', 'ticket', 'Ticket kategóriák és sablonok kezelése', UTC_TIMESTAMP(6)),
    ('ticket.manage_workflow', 'ticket', 'Ticket workflow kezelése', UTC_TIMESTAMP(6)),
    ('ticket.manage_routing', 'ticket', 'Ticket routing kezelése', UTC_TIMESTAMP(6)),
    ('ticket.manage_sla', 'ticket', 'Ticket SLA és naptár kezelése', UTC_TIMESTAMP(6)),
    ('ticket.manage_queues', 'ticket', 'Ticket queue és ügyintéző konfiguráció', UTC_TIMESTAMP(6)),
    ('ticket.view_reports', 'ticket', 'Ticket riportok megtekintése', UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE module = VALUES(module), description = VALUES(description);

INSERT INTO roles (code, name, description, is_system, created_at, updated_at) VALUES
    ('ticket_requester', 'Ticket Requester', 'Ticketek létrehozása és saját igények követése', 1, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6)),
    ('ticket_agent', 'Ticket Agent', 'Szervezeti queue ügyintézője', 1, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6)),
    ('ticket_manager', 'Ticket Manager', 'Szervezeti queue vezetője, érzékeny ticket policyval', 1, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6)),
    ('ticket_configuration_manager', 'Ticket Configuration Manager', 'Ticketing konfiguráció kezelése üzleti tartalom-hozzáférés nélkül', 1, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), is_system = 1;

INSERT IGNORE INTO role_permissions (role_id, permission_id, created_at)
SELECT r.id, p.id, UTC_TIMESTAMP(6) FROM roles r INNER JOIN permissions p
WHERE (r.code = 'ticket_requester' AND p.code IN ('ticket.create','ticket.view_own','ticket.view_created','ticket.comment','ticket.cancel','ticket.reopen','ticket.manage_watchers'))
   OR (r.code = 'ticket_agent' AND p.code IN ('ticket.view_department','ticket.view_assigned','ticket.comment','ticket.internal_note','ticket.assign','ticket.reassign','ticket.change_status','ticket.change_priority','ticket.resolve','ticket.reopen','ticket.manage_watchers','ticket.manage_relations'))
   OR (r.code = 'ticket_manager' AND p.code IN ('ticket.view_department','ticket.view_assigned','ticket.view_restricted','ticket.comment','ticket.internal_note','ticket.assign','ticket.reassign','ticket.change_status','ticket.change_priority','ticket.resolve','ticket.close','ticket.reopen','ticket.reopen_closed','ticket.manage_watchers','ticket.manage_relations','ticket.view_reports'))
   OR (r.code = 'ticket_configuration_manager' AND p.code IN ('ticket.manage_categories','ticket.manage_workflow','ticket.manage_routing','ticket.manage_sla','ticket.manage_queues'));

INSERT IGNORE INTO user_role_assignments (user_id, role_id, scope_type, scope_organizational_unit_id, created_by, created_at)
SELECT u.id, r.id, 'global', NULL, NULL, UTC_TIMESTAMP(6)
FROM users u CROSS JOIN roles r
WHERE u.status = 'active' AND r.code = 'ticket_requester';

INSERT IGNORE INTO role_permissions (role_id, permission_id, created_at)
SELECT r.id, p.id, UTC_TIMESTAMP(6) FROM roles r INNER JOIN permissions p
WHERE r.code = 'system_admin' AND p.code IN ('ticket.manage_categories','ticket.manage_workflow','ticket.manage_routing','ticket.manage_sla','ticket.manage_queues');

INSERT INTO ticket_priorities (code, translation_key, name_hu, name_en, sort_order, color, is_active) VALUES
    ('low', 'ticket.priority.low', 'Alacsony', 'Low', 10, 'secondary', 1),
    ('normal', 'ticket.priority.normal', 'Normál', 'Normal', 20, 'primary', 1),
    ('high', 'ticket.priority.high', 'Magas', 'High', 30, 'warning', 1),
    ('critical', 'ticket.priority.critical', 'Kritikus', 'Critical', 40, 'danger', 1)
ON DUPLICATE KEY UPDATE translation_key = VALUES(translation_key), name_hu = VALUES(name_hu), name_en = VALUES(name_en), color = VALUES(color), is_active = 1;

INSERT INTO ticket_statuses (code, translation_key, name_hu, name_en, category, sort_order, color, is_system, is_active) VALUES
    ('open', 'ticket.status.open', 'Nyitott', 'Open', 'open', 10, 'info', 1, 1),
    ('assigned', 'ticket.status.assigned', 'Hozzárendelt', 'Assigned', 'active', 20, 'primary', 1, 1),
    ('in_progress', 'ticket.status.in_progress', 'Folyamatban', 'In progress', 'active', 30, 'primary', 1, 1),
    ('waiting', 'ticket.status.waiting', 'Várakozik', 'Waiting', 'waiting', 40, 'warning', 1, 1),
    ('resolved', 'ticket.status.resolved', 'Megoldott', 'Resolved', 'resolved', 50, 'success', 1, 1),
    ('closed', 'ticket.status.closed', 'Lezárt', 'Closed', 'closed', 60, 'secondary', 1, 1)
ON DUPLICATE KEY UPDATE translation_key = VALUES(translation_key), name_hu = VALUES(name_hu), name_en = VALUES(name_en), category = VALUES(category), color = VALUES(color), is_active = 1;

INSERT INTO ticket_workflows (code, name, auto_close_resolved_business_days, is_default, is_active, created_at, updated_at)
VALUES ('default', 'Alapértelmezett workflow', 5, 1, 1, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE name = VALUES(name), is_default = 1, is_active = 1;

UPDATE ticket_priorities SET
    name_hu = CASE code WHEN 'low' THEN 'Alacsony' WHEN 'normal' THEN 'Normál' WHEN 'high' THEN 'Magas' WHEN 'critical' THEN 'Kritikus' ELSE code END,
    name_en = CASE code WHEN 'low' THEN 'Low' WHEN 'normal' THEN 'Normal' WHEN 'high' THEN 'High' WHEN 'critical' THEN 'Critical' ELSE code END,
    color = CASE code WHEN 'low' THEN 'secondary' WHEN 'normal' THEN 'primary' WHEN 'high' THEN 'warning' WHEN 'critical' THEN 'danger' ELSE 'secondary' END;

UPDATE ticket_statuses SET
    name_hu = CASE code WHEN 'open' THEN 'Nyitott' WHEN 'assigned' THEN 'Hozzárendelt' WHEN 'in_progress' THEN 'Folyamatban' WHEN 'waiting' THEN 'Várakozik' WHEN 'resolved' THEN 'Megoldott' WHEN 'closed' THEN 'Lezárt' ELSE code END,
    name_en = CASE code WHEN 'open' THEN 'Open' WHEN 'assigned' THEN 'Assigned' WHEN 'in_progress' THEN 'In progress' WHEN 'waiting' THEN 'Waiting' WHEN 'resolved' THEN 'Resolved' WHEN 'closed' THEN 'Closed' ELSE code END,
    color = CASE code WHEN 'open' THEN 'info' WHEN 'assigned' THEN 'primary' WHEN 'in_progress' THEN 'primary' WHEN 'waiting' THEN 'warning' WHEN 'resolved' THEN 'success' WHEN 'closed' THEN 'secondary' ELSE 'secondary' END;

INSERT INTO ticket_statuses (code, translation_key, name_hu, name_en, category, sort_order, color, is_system, is_active)
VALUES ('cancelled', 'ticket.status.cancelled', 'Visszavont', 'Cancelled', 'closed', 70, 'dark', 1, 1)
ON DUPLICATE KEY UPDATE name_hu = VALUES(name_hu), name_en = VALUES(name_en), color = VALUES(color), is_active = 1;

INSERT INTO ticket_waiting_reasons (code, name_hu, name_en, pauses_sla, pauses_response_sla, pauses_resolution_sla, is_active) VALUES
    ('requester_response', 'Igénylő válaszára vár', 'Waiting for requester', 1, 1, 1, 1),
    ('external_provider', 'Külső szolgáltatóra vár', 'Waiting for external provider', 0, 0, 1, 1),
    ('parts', 'Alkatrészre vár', 'Waiting for parts', 0, 0, 1, 1),
    ('management_approval', 'Vezetői jóváhagyásra vár', 'Waiting for management approval', 1, 1, 1, 1),
    ('other_unit', 'Másik szervezeti egységre vár', 'Waiting for another organizational unit', 0, 0, 0, 1)
ON DUPLICATE KEY UPDATE name_hu = VALUES(name_hu), name_en = VALUES(name_en), pauses_response_sla = VALUES(pauses_response_sla), pauses_resolution_sla = VALUES(pauses_resolution_sla), is_active = 1;

INSERT INTO business_calendars (code, name, timezone, weekly_schedule, is_default)
VALUES ('hu_standard', 'Magyar általános munkarend', 'Europe/Budapest', '{"1":["08:00","16:00"],"2":["08:00","16:00"],"3":["08:00","16:00"],"4":["08:00","16:00"],"5":["08:00","16:00"]}', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), timezone = VALUES(timezone), weekly_schedule = VALUES(weekly_schedule);

INSERT INTO ticket_workflow_transitions (workflow_id, from_status_id, to_status_id, permission_code, requires_comment, requester_allowed, agent_allowed, sla_behavior, is_active)
SELECT w.id, fs.id, ts.id, x.permission_code, x.requires_comment, x.requester_allowed, x.agent_allowed, x.sla_behavior, 1
FROM ticket_workflows w
INNER JOIN (
    SELECT 'open' from_code, 'assigned' to_code, 'ticket.assign' permission_code, 0 requires_comment, 0 requester_allowed, 1 agent_allowed, 'continue' sla_behavior
    UNION ALL SELECT 'assigned','in_progress','ticket.change_status',0,0,1,'continue'
    UNION ALL SELECT 'in_progress','waiting','ticket.change_status',1,0,1,'pause_by_reason'
    UNION ALL SELECT 'waiting','in_progress','ticket.change_status',0,0,1,'resume'
    UNION ALL SELECT 'in_progress','resolved','ticket.resolve',1,0,1,'complete_resolution'
    UNION ALL SELECT 'resolved','closed','ticket.close',0,0,1,'stop'
    UNION ALL SELECT 'resolved','in_progress','ticket.reopen',1,1,1,'restart'
    UNION ALL SELECT 'closed','open','ticket.reopen_closed',1,0,1,'restart'
) x
INNER JOIN ticket_statuses fs ON fs.code = x.from_code
INNER JOIN ticket_statuses ts ON ts.code = x.to_code
WHERE w.code = 'default'
ON DUPLICATE KEY UPDATE permission_code = VALUES(permission_code), requires_comment = VALUES(requires_comment), requester_allowed = VALUES(requester_allowed), agent_allowed = VALUES(agent_allowed), sla_behavior = VALUES(sla_behavior), is_active = 1;

INSERT IGNORE INTO ticket_workflow_transitions (workflow_id, from_status_id, to_status_id, permission_code, requires_comment, requester_allowed, agent_allowed, sla_behavior, is_active)
SELECT w.id, fs.id, ts.id, x.permission_code, x.requires_comment, x.requester_allowed, x.agent_allowed, x.sla_behavior, 1
FROM ticket_workflows w
INNER JOIN (
    SELECT 'open' from_code, 'cancelled' to_code, 'ticket.cancel' permission_code, 1 requires_comment, 1 requester_allowed, 0 agent_allowed, 'stop' sla_behavior
    UNION ALL SELECT 'assigned','cancelled','ticket.cancel',1,1,0,'stop'
    UNION ALL SELECT 'in_progress','cancelled','ticket.cancel',1,1,0,'stop'
    UNION ALL SELECT 'waiting','cancelled','ticket.cancel',1,1,0,'stop'
    UNION ALL SELECT 'closed','open','ticket.reopen_closed',1,0,1,'restart'
) x
INNER JOIN ticket_statuses fs ON fs.code = x.from_code
INNER JOIN ticket_statuses ts ON ts.code = x.to_code
WHERE w.code = 'default';

-- +migrate Down
DELETE FROM ticket_workflow_transitions WHERE to_status_id IN (SELECT id FROM ticket_statuses WHERE code = 'cancelled');
DELETE FROM ticket_workflow_transitions WHERE permission_code IN ('ticket.view_created','ticket.view_assigned','ticket.view_restricted','ticket.comment','ticket.internal_note','ticket.reassign','ticket.change_status','ticket.change_priority','ticket.resolve','ticket.close','ticket.reopen','ticket.cancel','ticket.manage_watchers','ticket.manage_relations','ticket.manage_categories','ticket.manage_workflow','ticket.manage_routing','ticket.manage_sla','ticket.manage_queues','ticket.view_reports');
DELETE FROM ticket_statuses WHERE code = 'cancelled';
DELETE FROM business_calendars WHERE code = 'hu_standard';
DELETE FROM ticket_waiting_reasons WHERE code IN ('requester_response','external_provider','parts','management_approval','other_unit');
DELETE ura FROM user_role_assignments ura INNER JOIN roles r ON r.id = ura.role_id WHERE r.code IN ('ticket_requester','ticket_agent','ticket_manager','ticket_configuration_manager');
DELETE rp FROM role_permissions rp INNER JOIN roles r ON r.id = rp.role_id WHERE r.code IN ('ticket_requester','ticket_agent','ticket_manager','ticket_configuration_manager');
DELETE FROM roles WHERE code IN ('ticket_requester','ticket_agent','ticket_manager','ticket_configuration_manager');
DELETE rp FROM role_permissions rp INNER JOIN permissions p ON p.id = rp.permission_id WHERE p.code IN ('ticket.view_created','ticket.view_assigned','ticket.view_restricted','ticket.comment','ticket.internal_note','ticket.reassign','ticket.change_status','ticket.change_priority','ticket.resolve','ticket.close','ticket.reopen','ticket.cancel','ticket.manage_watchers','ticket.manage_relations','ticket.manage_categories','ticket.manage_workflow','ticket.manage_routing','ticket.manage_sla','ticket.manage_queues','ticket.view_reports');
DELETE FROM permissions WHERE code IN ('ticket.view_created','ticket.view_assigned','ticket.view_restricted','ticket.comment','ticket.internal_note','ticket.reassign','ticket.change_status','ticket.change_priority','ticket.resolve','ticket.close','ticket.reopen','ticket.cancel','ticket.manage_watchers','ticket.manage_relations','ticket.manage_categories','ticket.manage_workflow','ticket.manage_routing','ticket.manage_sla','ticket.manage_queues','ticket.view_reports');
DROP TABLE ticket_sla_pause_periods;
ALTER TABLE ticket_sla_instances DROP FOREIGN KEY fk_sla_instance_calendar, DROP COLUMN resolution_warning_emitted_at, DROP COLUMN response_warning_emitted_at, DROP COLUMN resolution_pause_seconds, DROP COLUMN response_pause_seconds, DROP COLUMN resolution_paused_at, DROP COLUMN response_paused_at, DROP COLUMN resolution_target_minutes, DROP COLUMN response_target_minutes, DROP COLUMN business_calendar_id;
ALTER TABLE ticket_sla_policies DROP COLUMN warning_percent;
DROP TABLE ticket_explicit_access;
ALTER TABLE tickets DROP FOREIGN KEY fk_tickets_status;
ALTER TABLE tickets DROP FOREIGN KEY fk_tickets_cancelled_by, DROP FOREIGN KEY fk_tickets_queue, DROP INDEX idx_tickets_auto_close, DROP INDEX idx_tickets_visibility, DROP INDEX idx_tickets_queue_status, DROP CONSTRAINT chk_tickets_visibility, DROP COLUMN cancelled_by_user_id, DROP COLUMN cancelled_at, DROP COLUMN visibility, DROP COLUMN queue_id;
ALTER TABLE tickets ADD CONSTRAINT fk_tickets_status FOREIGN KEY (status_id) REFERENCES ticket_statuses(id);
ALTER TABLE ticket_routing_rules DROP FOREIGN KEY fk_ticket_route_sla_policy, DROP FOREIGN KEY fk_ticket_route_default_priority, DROP FOREIGN KEY fk_ticket_route_queue, DROP FOREIGN KEY fk_ticket_route_priority, DROP FOREIGN KEY fk_ticket_route_requested_destination, DROP INDEX idx_ticket_route_extended_match, DROP COLUMN sla_policy_id, DROP COLUMN default_priority_id, DROP COLUMN queue_id, DROP COLUMN priority_id, DROP COLUMN requested_destination_organizational_unit_id;
ALTER TABLE ticket_categories DROP FOREIGN KEY fk_ticket_category_workflow, DROP INDEX idx_ticket_category_sort, DROP COLUMN default_workflow_id, DROP COLUMN sort_order;
DROP TABLE ticket_queue_agents;
DROP TABLE ticket_queues;
ALTER TABLE ticket_form_fields DROP FOREIGN KEY fk_ticket_form_field_view_permission, DROP COLUMN view_permission_code, DROP COLUMN default_value;
ALTER TABLE ticket_workflow_transitions DROP COLUMN sla_behavior, DROP COLUMN agent_allowed;
ALTER TABLE ticket_waiting_reasons DROP COLUMN pauses_resolution_sla, DROP COLUMN pauses_response_sla;
ALTER TABLE ticket_statuses DROP COLUMN color, DROP COLUMN name_en, DROP COLUMN name_hu;
ALTER TABLE ticket_priorities DROP COLUMN color, DROP COLUMN name_en, DROP COLUMN name_hu;
