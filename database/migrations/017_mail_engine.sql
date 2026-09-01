-- +migrate Up
CREATE TABLE message_templates (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    flow_name VARCHAR(120) NOT NULL,
    trigger_event VARCHAR(120) NOT NULL,
    channel ENUM('email') NOT NULL DEFAULT 'email',
    locale VARCHAR(10) NOT NULL DEFAULT 'hu',
    subject_template VARCHAR(255) NOT NULL,
    html_template LONGTEXT NOT NULL,
    text_template LONGTEXT NOT NULL,
    description TEXT NULL,
    allowed_variables JSON NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT uq_message_template_flow UNIQUE (flow_name, channel, locale),
    CONSTRAINT fk_message_template_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_message_template_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_message_template_trigger (trigger_event, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mail_flow_settings (
    flow_name VARCHAR(120) PRIMARY KEY,
    trigger_event VARCHAR(120) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    delivery_mode ENUM('immediate','digest') NOT NULL DEFAULT 'immediate',
    digest_interval_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 15,
    recipient_rules JSON NOT NULL,
    transition_rules JSON NULL,
    is_mandatory TINYINT(1) NOT NULL DEFAULT 1,
    updated_by BIGINT UNSIGNED NULL,
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_mail_flow_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_mail_digest_interval CHECK (digest_interval_minutes IN (5,10,15,30,60)),
    INDEX idx_mail_flow_trigger (trigger_event, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mail_queue (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    idempotency_key CHAR(64) NOT NULL,
    source_event_id CHAR(36) NULL,
    correlation_id CHAR(36) NULL,
    flow_name VARCHAR(120) NOT NULL,
    template_id BIGINT UNSIGNED NULL,
    recipient_user_id BIGINT UNSIGNED NULL,
    recipient_email VARCHAR(254) NOT NULL,
    recipient_name VARCHAR(190) NULL,
    locale VARCHAR(10) NOT NULL DEFAULT 'hu',
    subject VARCHAR(255) NOT NULL,
    body_html LONGTEXT NOT NULL,
    body_text LONGTEXT NOT NULL,
    business_type VARCHAR(80) NULL,
    business_id VARCHAR(100) NULL,
    status ENUM('pending','processing','sent','failed','retry') NOT NULL DEFAULT 'pending',
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    scheduled_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    processing_started_at DATETIME(6) NULL,
    sent_at DATETIME(6) NULL,
    attempt_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    max_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 5,
    last_error VARCHAR(1000) NULL,
    next_retry_at DATETIME(6) NULL,
    CONSTRAINT uq_mail_queue_idempotency UNIQUE (idempotency_key),
    CONSTRAINT fk_mail_queue_template FOREIGN KEY (template_id) REFERENCES message_templates(id) ON DELETE SET NULL,
    CONSTRAINT fk_mail_queue_recipient FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_mail_queue_process (status, scheduled_at, next_retry_at, id),
    INDEX idx_mail_queue_source (source_event_id, recipient_user_id),
    INDEX idx_mail_queue_business (business_type, business_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mail_delivery_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    mail_queue_id BIGINT UNSIGNED NOT NULL,
    attempted_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    outcome ENUM('sent','failed','retry') NOT NULL,
    smtp_response_code VARCHAR(20) NULL,
    error_message VARCHAR(1000) NULL,
    duration_ms INT UNSIGNED NULL,
    CONSTRAINT fk_mail_delivery_queue FOREIGN KEY (mail_queue_id) REFERENCES mail_queue(id) ON DELETE CASCADE,
    INDEX idx_mail_delivery_time (attempted_at),
    INDEX idx_mail_delivery_outcome (outcome, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE smtp_health (
    id TINYINT UNSIGNED PRIMARY KEY,
    last_success_at DATETIME(6) NULL,
    last_error_at DATETIME(6) NULL,
    last_error VARCHAR(1000) NULL,
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT chk_smtp_health_singleton CHECK (id = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO smtp_health(id) VALUES(1);

INSERT INTO permissions(code,module,description,created_at) VALUES
('mail.manage','mail','E-mail folyamatok és sablonok kezelése',UTC_TIMESTAMP(6)),
('mail.view_delivery','mail','E-mail kézbesítési napló megtekintése',UTC_TIMESTAMP(6)),
('mail.test','mail','SMTP kapcsolat és tesztlevél ellenőrzése',UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE module=VALUES(module),description=VALUES(description);
INSERT IGNORE INTO role_permissions(role_id,permission_id,created_at)
SELECT r.id,p.id,UTC_TIMESTAMP(6) FROM roles r INNER JOIN permissions p
WHERE r.code='system_admin' AND p.code IN ('mail.manage','mail.view_delivery','mail.test');

INSERT INTO mail_flow_settings(flow_name,trigger_event,recipient_rules) VALUES
('ticket.created','ticket.created',JSON_OBJECT('requester',true,'assignee',true,'queue_agents',true,'watchers',false)),
('ticket.updated','ticket.updated',JSON_OBJECT('requester',true,'assignee',true,'queue_agents',true,'watchers',true)),
('ticket.assigned','ticket.assigned',JSON_OBJECT('requester',false,'assignee',true,'queue_agents',false,'watchers',false)),
('ticket.status_changed','ticket.status_changed',JSON_OBJECT('requester',true,'assignee',true,'queue_agents',false,'watchers',true)),
('ticket.public_comment_added','ticket.public_comment_added',JSON_OBJECT('requester',true,'assignee',true,'queue_agents',true,'watchers',true)),
('ticket.resolved','ticket.resolved',JSON_OBJECT('requester',true,'assignee',true,'queue_agents',false,'watchers',true)),
('ticket.closed','ticket.closed',JSON_OBJECT('requester',true,'assignee',false,'queue_agents',false,'watchers',false)),
('ticket.reopened','ticket.reopened',JSON_OBJECT('requester',true,'assignee',true,'queue_agents',true,'watchers',true)),
('ticket.cancelled','ticket.cancelled',JSON_OBJECT('requester',true,'assignee',true,'queue_agents',false,'watchers',true));

INSERT INTO message_templates(flow_name,trigger_event,locale,subject_template,html_template,text_template,description,allowed_variables) VALUES
('ticket.created','ticket.created','hu','Új ticket érkezett – {ticket_id}','<p>Kedves {resolver_name}!</p><p>{requester_name} új ticketet nyitott.</p><p><strong>{ticket_id} – {ticket_title}</strong></p><p>Prioritás: {ticket_priority}</p><p><a href="{ticket_url}">Ticket megnyitása</a></p>','Kedves {resolver_name}!\n\n{requester_name} új ticketet nyitott.\n{ticket_id} – {ticket_title}\nPrioritás: {ticket_priority}\n{ticket_url}','Alapértelmezett ticket létrehozási értesítés',JSON_ARRAY('resolver_name','requester_name','ticket_id','ticket_title','ticket_priority','ticket_url','created_at')),
('ticket.updated','ticket.updated','hu','A ticket frissült – {ticket_id}','<p>Kedves {user_name}!</p><p>A(z) <strong>{ticket_id} – {ticket_title}</strong> ticket frissült.</p><p>Státusz: {ticket_status}</p><p>{comment}</p><p><a href="{ticket_url}">Ticket megnyitása</a></p>','Kedves {user_name}!\n\nA(z) {ticket_id} – {ticket_title} ticket frissült.\nStátusz: {ticket_status}\n{comment}\n{ticket_url}','Konszolidált ticket változás értesítés',JSON_ARRAY('user_name','ticket_id','ticket_title','ticket_status','comment','ticket_url','created_at')),
('newsletter.delivery','newsletter.ready','hu','{newsletter_title}','<p>{newsletter_content}</p>','{newsletter_title}\n\n{newsletter_text}','Hírlevél kézbesítési sablon',JSON_ARRAY('newsletter_title','newsletter_content','newsletter_text','user_name','created_at'));

-- +migrate Down
DELETE rp FROM role_permissions rp INNER JOIN permissions p ON p.id=rp.permission_id WHERE p.code LIKE 'mail.%';
DELETE FROM permissions WHERE code LIKE 'mail.%';
DROP TABLE smtp_health;
DROP TABLE mail_delivery_logs;
DROP TABLE mail_queue;
DROP TABLE mail_flow_settings;
DROP TABLE message_templates;
