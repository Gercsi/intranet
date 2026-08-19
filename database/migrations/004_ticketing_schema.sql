-- +migrate Up
CREATE TABLE ticket_priorities (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(30) NOT NULL,
    translation_key VARCHAR(120) NOT NULL,
    sort_order INT UNSIGNED NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT uq_ticket_priorities_code UNIQUE (code),
    CONSTRAINT uq_ticket_priorities_order UNIQUE (sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_statuses (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL,
    translation_key VARCHAR(120) NOT NULL,
    category VARCHAR(20) NOT NULL,
    sort_order INT UNSIGNED NOT NULL,
    is_system TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT uq_ticket_statuses_code UNIQUE (code),
    CONSTRAINT chk_ticket_status_category CHECK (category IN ('open','active','waiting','resolved','closed'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_organizational_unit_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(80) NOT NULL,
    name_hu VARCHAR(190) NOT NULL,
    name_en VARCHAR(190) NOT NULL,
    description TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT uq_ticket_category_owner_code UNIQUE (owner_organizational_unit_id, code),
    CONSTRAINT fk_ticket_category_owner FOREIGN KEY (owner_organizational_unit_id) REFERENCES organizational_units(id),
    INDEX idx_ticket_category_active (owner_organizational_unit_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_subcategories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(80) NOT NULL,
    name_hu VARCHAR(190) NOT NULL,
    name_en VARCHAR(190) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT uq_ticket_subcategory_code UNIQUE (category_id, code),
    CONSTRAINT fk_ticket_subcategory_category FOREIGN KEY (category_id) REFERENCES ticket_categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_waiting_reasons (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(80) NOT NULL,
    name_hu VARCHAR(190) NOT NULL,
    name_en VARCHAR(190) NOT NULL,
    pauses_sla TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT uq_ticket_waiting_reasons_code UNIQUE (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_workflows (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(80) NOT NULL,
    name VARCHAR(190) NOT NULL,
    auto_close_resolved_business_days INT UNSIGNED NULL DEFAULT 5,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT uq_ticket_workflows_code UNIQUE (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_workflow_transitions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    workflow_id BIGINT UNSIGNED NOT NULL,
    from_status_id BIGINT UNSIGNED NOT NULL,
    to_status_id BIGINT UNSIGNED NOT NULL,
    permission_code VARCHAR(150) NOT NULL,
    requires_comment TINYINT(1) NOT NULL DEFAULT 0,
    requester_allowed TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT uq_ticket_transition UNIQUE (workflow_id, from_status_id, to_status_id),
    CONSTRAINT fk_ticket_transition_workflow FOREIGN KEY (workflow_id) REFERENCES ticket_workflows(id) ON DELETE CASCADE,
    CONSTRAINT fk_ticket_transition_from FOREIGN KEY (from_status_id) REFERENCES ticket_statuses(id),
    CONSTRAINT fk_ticket_transition_to FOREIGN KEY (to_status_id) REFERENCES ticket_statuses(id),
    CONSTRAINT fk_ticket_transition_permission FOREIGN KEY (permission_code) REFERENCES permissions(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_form_templates (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id BIGINT UNSIGNED NOT NULL,
    subcategory_id BIGINT UNSIGNED NULL,
    subcategory_key BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(subcategory_id, 0)) STORED,
    version INT UNSIGNED NOT NULL,
    name VARCHAR(190) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 0,
    published_at DATETIME(6) NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT uq_ticket_form_version UNIQUE (category_id, subcategory_key, version),
    CONSTRAINT fk_ticket_form_category FOREIGN KEY (category_id) REFERENCES ticket_categories(id),
    CONSTRAINT fk_ticket_form_subcategory FOREIGN KEY (subcategory_id) REFERENCES ticket_subcategories(id),
    CONSTRAINT fk_ticket_form_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_form_fields (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    template_id BIGINT UNSIGNED NOT NULL,
    field_key VARCHAR(100) NOT NULL,
    field_type VARCHAR(30) NOT NULL,
    label_hu VARCHAR(190) NOT NULL,
    label_en VARCHAR(190) NOT NULL,
    help_text_hu TEXT NULL,
    help_text_en TEXT NULL,
    is_required TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    validation_rules JSON NULL,
    CONSTRAINT uq_ticket_form_field_key UNIQUE (template_id, field_key),
    CONSTRAINT fk_ticket_form_field_template FOREIGN KEY (template_id) REFERENCES ticket_form_templates(id) ON DELETE CASCADE,
    CONSTRAINT chk_ticket_form_field_type CHECK (field_type IN ('text','textarea','number','date','datetime','checkbox','single_select','multi_select','user','organizational_unit')),
    INDEX idx_ticket_form_field_order (template_id, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_field_options (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    field_id BIGINT UNSIGNED NOT NULL,
    option_key VARCHAR(100) NOT NULL,
    label_hu VARCHAR(190) NOT NULL,
    label_en VARCHAR(190) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT uq_ticket_field_option UNIQUE (field_id, option_key),
    CONSTRAINT fk_ticket_field_option_field FOREIGN KEY (field_id) REFERENCES ticket_form_fields(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_sequences (
    organizational_unit_id BIGINT UNSIGNED NOT NULL,
    sequence_year SMALLINT UNSIGNED NOT NULL,
    last_value BIGINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    PRIMARY KEY (organizational_unit_id, sequence_year),
    CONSTRAINT fk_ticket_sequence_org FOREIGN KEY (organizational_unit_id) REFERENCES organizational_units(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tickets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    public_id VARCHAR(40) NOT NULL,
    title VARCHAR(255) NOT NULL,
    description LONGTEXT NOT NULL,
    creator_user_id BIGINT UNSIGNED NOT NULL,
    requester_user_id BIGINT UNSIGNED NOT NULL,
    requester_organizational_unit_id BIGINT UNSIGNED NOT NULL,
    destination_organizational_unit_id BIGINT UNSIGNED NOT NULL,
    assignee_user_id BIGINT UNSIGNED NULL,
    category_id BIGINT UNSIGNED NOT NULL,
    subcategory_id BIGINT UNSIGNED NULL,
    priority_id BIGINT UNSIGNED NOT NULL,
    status_id BIGINT UNSIGNED NOT NULL,
    workflow_id BIGINT UNSIGNED NOT NULL,
    form_template_id BIGINT UNSIGNED NULL,
    waiting_reason_id BIGINT UNSIGNED NULL,
    due_at DATETIME(6) NULL,
    resolved_at DATETIME(6) NULL,
    closed_at DATETIME(6) NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    version INT UNSIGNED NOT NULL DEFAULT 1,
    CONSTRAINT uq_tickets_public_id UNIQUE (public_id),
    CONSTRAINT fk_tickets_creator FOREIGN KEY (creator_user_id) REFERENCES users(id),
    CONSTRAINT fk_tickets_requester FOREIGN KEY (requester_user_id) REFERENCES users(id),
    CONSTRAINT fk_tickets_requester_org FOREIGN KEY (requester_organizational_unit_id) REFERENCES organizational_units(id),
    CONSTRAINT fk_tickets_destination_org FOREIGN KEY (destination_organizational_unit_id) REFERENCES organizational_units(id),
    CONSTRAINT fk_tickets_assignee FOREIGN KEY (assignee_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_tickets_category FOREIGN KEY (category_id) REFERENCES ticket_categories(id),
    CONSTRAINT fk_tickets_subcategory FOREIGN KEY (subcategory_id) REFERENCES ticket_subcategories(id),
    CONSTRAINT fk_tickets_priority FOREIGN KEY (priority_id) REFERENCES ticket_priorities(id),
    CONSTRAINT fk_tickets_status FOREIGN KEY (status_id) REFERENCES ticket_statuses(id),
    CONSTRAINT fk_tickets_workflow FOREIGN KEY (workflow_id) REFERENCES ticket_workflows(id),
    CONSTRAINT fk_tickets_form_template FOREIGN KEY (form_template_id) REFERENCES ticket_form_templates(id),
    CONSTRAINT fk_tickets_waiting_reason FOREIGN KEY (waiting_reason_id) REFERENCES ticket_waiting_reasons(id),
    INDEX idx_tickets_destination_queue (destination_organizational_unit_id, status_id, priority_id, created_at),
    INDEX idx_tickets_assignee_queue (assignee_user_id, status_id, due_at),
    INDEX idx_tickets_creator (creator_user_id, created_at),
    INDEX idx_tickets_requester (requester_user_id, created_at),
    FULLTEXT INDEX ftx_tickets_content (title, description)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_field_values (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id BIGINT UNSIGNED NOT NULL,
    field_id BIGINT UNSIGNED NOT NULL,
    value_text LONGTEXT NULL,
    value_number DECIMAL(20,6) NULL,
    value_date DATE NULL,
    value_datetime DATETIME(6) NULL,
    value_boolean TINYINT(1) NULL,
    value_user_id BIGINT UNSIGNED NULL,
    value_organizational_unit_id BIGINT UNSIGNED NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT uq_ticket_field_value UNIQUE (ticket_id, field_id),
    CONSTRAINT fk_ticket_field_value_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
    CONSTRAINT fk_ticket_field_value_field FOREIGN KEY (field_id) REFERENCES ticket_form_fields(id),
    CONSTRAINT fk_ticket_field_value_user FOREIGN KEY (value_user_id) REFERENCES users(id),
    CONSTRAINT fk_ticket_field_value_org FOREIGN KEY (value_organizational_unit_id) REFERENCES organizational_units(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_field_value_options (
    ticket_field_value_id BIGINT UNSIGNED NOT NULL,
    option_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (ticket_field_value_id, option_id),
    CONSTRAINT fk_ticket_value_option_value FOREIGN KEY (ticket_field_value_id) REFERENCES ticket_field_values(id) ON DELETE CASCADE,
    CONSTRAINT fk_ticket_value_option_option FOREIGN KEY (option_id) REFERENCES ticket_field_options(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_comments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id BIGINT UNSIGNED NOT NULL,
    author_user_id BIGINT UNSIGNED NOT NULL,
    visibility VARCHAR(20) NOT NULL,
    body LONGTEXT NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NULL,
    deleted_at DATETIME(6) NULL,
    CONSTRAINT fk_ticket_comments_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
    CONSTRAINT fk_ticket_comments_author FOREIGN KEY (author_user_id) REFERENCES users(id),
    CONSTRAINT chk_ticket_comments_visibility CHECK (visibility IN ('public','internal')),
    INDEX idx_ticket_comments_timeline (ticket_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_files (
    ticket_id BIGINT UNSIGNED NOT NULL,
    file_id BIGINT UNSIGNED NOT NULL,
    comment_id BIGINT UNSIGNED NULL,
    uploaded_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (ticket_id, file_id),
    CONSTRAINT fk_ticket_files_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
    CONSTRAINT fk_ticket_files_file FOREIGN KEY (file_id) REFERENCES stored_files(id),
    CONSTRAINT fk_ticket_files_comment FOREIGN KEY (comment_id) REFERENCES ticket_comments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_watchers (
    ticket_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (ticket_id, user_id),
    CONSTRAINT fk_ticket_watchers_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
    CONSTRAINT fk_ticket_watchers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_ticket_watchers_user (user_id, ticket_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    event_type VARCHAR(80) NOT NULL,
    field_name VARCHAR(100) NULL,
    old_value JSON NULL,
    new_value JSON NULL,
    occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_ticket_history_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
    CONSTRAINT fk_ticket_history_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_ticket_history_timeline (ticket_id, occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_relations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_ticket_id BIGINT UNSIGNED NOT NULL,
    target_ticket_id BIGINT UNSIGNED NOT NULL,
    relation_type VARCHAR(30) NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT uq_ticket_relation UNIQUE (source_ticket_id, target_ticket_id, relation_type),
    CONSTRAINT fk_ticket_relation_source FOREIGN KEY (source_ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
    CONSTRAINT fk_ticket_relation_target FOREIGN KEY (target_ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
    CONSTRAINT fk_ticket_relation_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT chk_ticket_relation_self CHECK (source_ticket_id <> target_ticket_id),
    CONSTRAINT chk_ticket_relation_type CHECK (relation_type IN ('related_to','blocks','parent','duplicate')),
    INDEX idx_ticket_relation_target (target_ticket_id, relation_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_routing_rules (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    priority_order INT UNSIGNED NOT NULL,
    source_organizational_unit_id BIGINT UNSIGNED NULL,
    category_id BIGINT UNSIGNED NULL,
    subcategory_id BIGINT UNSIGNED NULL,
    destination_organizational_unit_id BIGINT UNSIGNED NOT NULL,
    default_assignee_user_id BIGINT UNSIGNED NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT uq_ticket_routing_order UNIQUE (priority_order),
    CONSTRAINT fk_ticket_route_source_org FOREIGN KEY (source_organizational_unit_id) REFERENCES organizational_units(id),
    CONSTRAINT fk_ticket_route_category FOREIGN KEY (category_id) REFERENCES ticket_categories(id),
    CONSTRAINT fk_ticket_route_subcategory FOREIGN KEY (subcategory_id) REFERENCES ticket_subcategories(id),
    CONSTRAINT fk_ticket_route_destination FOREIGN KEY (destination_organizational_unit_id) REFERENCES organizational_units(id),
    CONSTRAINT fk_ticket_route_assignee FOREIGN KEY (default_assignee_user_id) REFERENCES users(id),
    INDEX idx_ticket_route_match (is_active, category_id, subcategory_id, priority_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE business_calendars (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(80) NOT NULL,
    name VARCHAR(190) NOT NULL,
    timezone VARCHAR(64) NOT NULL,
    weekly_schedule JSON NOT NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    CONSTRAINT uq_business_calendars_code UNIQUE (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE business_calendar_holidays (
    calendar_id BIGINT UNSIGNED NOT NULL,
    holiday_date DATE NOT NULL,
    name VARCHAR(190) NOT NULL,
    is_working_day TINYINT(1) NOT NULL DEFAULT 0,
    working_hours JSON NULL,
    PRIMARY KEY (calendar_id, holiday_date),
    CONSTRAINT fk_business_holiday_calendar FOREIGN KEY (calendar_id) REFERENCES business_calendars(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_sla_policies (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    destination_organizational_unit_id BIGINT UNSIGNED NULL,
    category_id BIGINT UNSIGNED NULL,
    business_calendar_id BIGINT UNSIGNED NOT NULL,
    priority_order INT UNSIGNED NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT uq_sla_policy_order UNIQUE (priority_order),
    CONSTRAINT fk_sla_policy_destination FOREIGN KEY (destination_organizational_unit_id) REFERENCES organizational_units(id),
    CONSTRAINT fk_sla_policy_category FOREIGN KEY (category_id) REFERENCES ticket_categories(id),
    CONSTRAINT fk_sla_policy_calendar FOREIGN KEY (business_calendar_id) REFERENCES business_calendars(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_sla_targets (
    policy_id BIGINT UNSIGNED NOT NULL,
    priority_id BIGINT UNSIGNED NOT NULL,
    response_minutes INT UNSIGNED NOT NULL,
    resolution_minutes INT UNSIGNED NOT NULL,
    PRIMARY KEY (policy_id, priority_id),
    CONSTRAINT fk_sla_target_policy FOREIGN KEY (policy_id) REFERENCES ticket_sla_policies(id) ON DELETE CASCADE,
    CONSTRAINT fk_sla_target_priority FOREIGN KEY (priority_id) REFERENCES ticket_priorities(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_sla_instances (
    ticket_id BIGINT UNSIGNED PRIMARY KEY,
    policy_id BIGINT UNSIGNED NOT NULL,
    response_due_at DATETIME(6) NOT NULL,
    resolution_due_at DATETIME(6) NOT NULL,
    first_response_at DATETIME(6) NULL,
    resolved_at DATETIME(6) NULL,
    paused_at DATETIME(6) NULL,
    accumulated_pause_seconds BIGINT UNSIGNED NOT NULL DEFAULT 0,
    response_breached_at DATETIME(6) NULL,
    resolution_breached_at DATETIME(6) NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_sla_instance_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
    CONSTRAINT fk_sla_instance_policy FOREIGN KEY (policy_id) REFERENCES ticket_sla_policies(id),
    INDEX idx_sla_response_due (first_response_at, response_due_at),
    INDEX idx_sla_resolution_due (resolved_at, resolution_due_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- +migrate Down
DROP TABLE ticket_sla_instances;
DROP TABLE ticket_sla_targets;
DROP TABLE ticket_sla_policies;
DROP TABLE business_calendar_holidays;
DROP TABLE business_calendars;
DROP TABLE ticket_routing_rules;
DROP TABLE ticket_relations;
DROP TABLE ticket_history;
DROP TABLE ticket_watchers;
DROP TABLE ticket_files;
DROP TABLE ticket_comments;
DROP TABLE ticket_field_value_options;
DROP TABLE ticket_field_values;
DROP TABLE tickets;
DROP TABLE ticket_sequences;
DROP TABLE ticket_field_options;
DROP TABLE ticket_form_fields;
DROP TABLE ticket_form_templates;
DROP TABLE ticket_workflow_transitions;
DROP TABLE ticket_workflows;
DROP TABLE ticket_waiting_reasons;
DROP TABLE ticket_subcategories;
DROP TABLE ticket_categories;
DROP TABLE ticket_statuses;
DROP TABLE ticket_priorities;
