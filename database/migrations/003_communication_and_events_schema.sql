-- +migrate Up
CREATE TABLE news_categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(80) NOT NULL,
    name_hu VARCHAR(190) NOT NULL,
    name_en VARCHAR(190) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT uq_news_categories_code UNIQUE (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE news (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id BIGINT UNSIGNED NOT NULL,
    author_user_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    summary TEXT NOT NULL,
    body LONGTEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'draft',
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    is_company_wide TINYINT(1) NOT NULL DEFAULT 0,
    requires_acknowledgement TINYINT(1) NOT NULL DEFAULT 0,
    publish_at DATETIME(6) NULL,
    expires_at DATETIME(6) NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    archived_at DATETIME(6) NULL,
    CONSTRAINT fk_news_category FOREIGN KEY (category_id) REFERENCES news_categories(id),
    CONSTRAINT fk_news_author FOREIGN KEY (author_user_id) REFERENCES users(id),
    CONSTRAINT chk_news_status CHECK (status IN ('draft','scheduled','published','archived')),
    INDEX idx_news_feed (status, publish_at, expires_at, is_featured),
    FULLTEXT INDEX ftx_news_content (title, summary, body)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE news_target_organizational_units (
    news_id BIGINT UNSIGNED NOT NULL,
    organizational_unit_id BIGINT UNSIGNED NOT NULL,
    include_descendants TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (news_id, organizational_unit_id),
    CONSTRAINT fk_news_target_org_news FOREIGN KEY (news_id) REFERENCES news(id) ON DELETE CASCADE,
    CONSTRAINT fk_news_target_org_unit FOREIGN KEY (organizational_unit_id) REFERENCES organizational_units(id) ON DELETE CASCADE,
    INDEX idx_news_target_org_lookup (organizational_unit_id, news_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE news_target_groups (
    news_id BIGINT UNSIGNED NOT NULL,
    group_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (news_id, group_id),
    CONSTRAINT fk_news_target_group_news FOREIGN KEY (news_id) REFERENCES news(id) ON DELETE CASCADE,
    CONSTRAINT fk_news_target_group_group FOREIGN KEY (group_id) REFERENCES user_groups(id) ON DELETE CASCADE,
    INDEX idx_news_target_group_lookup (group_id, news_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE news_target_roles (
    news_id BIGINT UNSIGNED NOT NULL,
    role_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (news_id, role_id),
    CONSTRAINT fk_news_target_role_news FOREIGN KEY (news_id) REFERENCES news(id) ON DELETE CASCADE,
    CONSTRAINT fk_news_target_role_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    INDEX idx_news_target_role_lookup (role_id, news_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE news_target_users (
    news_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (news_id, user_id),
    CONSTRAINT fk_news_target_user_news FOREIGN KEY (news_id) REFERENCES news(id) ON DELETE CASCADE,
    CONSTRAINT fk_news_target_user_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_news_target_user_lookup (user_id, news_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE news_reads (
    news_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    first_read_at DATETIME(6) NOT NULL,
    last_read_at DATETIME(6) NOT NULL,
    read_count INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (news_id, user_id),
    CONSTRAINT fk_news_reads_news FOREIGN KEY (news_id) REFERENCES news(id) ON DELETE CASCADE,
    CONSTRAINT fk_news_reads_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_news_reads_user (user_id, last_read_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE news_acknowledgements (
    news_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    acknowledged_at DATETIME(6) NOT NULL,
    PRIMARY KEY (news_id, user_id),
    CONSTRAINT fk_news_ack_news FOREIGN KEY (news_id) REFERENCES news(id) ON DELETE CASCADE,
    CONSTRAINT fk_news_ack_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_news_ack_user (user_id, acknowledged_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE news_files (
    news_id BIGINT UNSIGNED NOT NULL,
    file_id BIGINT UNSIGNED NOT NULL,
    purpose VARCHAR(20) NOT NULL DEFAULT 'attachment',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (news_id, file_id),
    CONSTRAINT fk_news_files_news FOREIGN KEY (news_id) REFERENCES news(id) ON DELETE CASCADE,
    CONSTRAINT fk_news_files_file FOREIGN KEY (file_id) REFERENCES stored_files(id),
    CONSTRAINT chk_news_files_purpose CHECK (purpose IN ('featured','attachment'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_organizational_unit_id BIGINT UNSIGNED NOT NULL,
    organizer_user_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    description LONGTEXT NOT NULL,
    location VARCHAR(255) NULL,
    starts_at DATETIME(6) NOT NULL,
    ends_at DATETIME(6) NOT NULL,
    registration_deadline DATETIME(6) NULL,
    max_attendees INT UNSIGNED NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'draft',
    is_company_wide TINYINT(1) NOT NULL DEFAULT 0,
    registration_enabled TINYINT(1) NOT NULL DEFAULT 0,
    waitlist_enabled TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    archived_at DATETIME(6) NULL,
    CONSTRAINT fk_events_owner_org FOREIGN KEY (owner_organizational_unit_id) REFERENCES organizational_units(id),
    CONSTRAINT fk_events_organizer FOREIGN KEY (organizer_user_id) REFERENCES users(id),
    CONSTRAINT chk_events_status CHECK (status IN ('draft','scheduled','published','cancelled','completed','archived')),
    CONSTRAINT chk_events_dates CHECK (ends_at > starts_at),
    INDEX idx_events_calendar (status, starts_at, ends_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE event_managers (
    event_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    delegated_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (event_id, user_id),
    CONSTRAINT fk_event_managers_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    CONSTRAINT fk_event_managers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_event_managers_delegator FOREIGN KEY (delegated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE event_target_organizational_units (
    event_id BIGINT UNSIGNED NOT NULL,
    organizational_unit_id BIGINT UNSIGNED NOT NULL,
    include_descendants TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (event_id, organizational_unit_id),
    CONSTRAINT fk_event_target_org_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    CONSTRAINT fk_event_target_org_unit FOREIGN KEY (organizational_unit_id) REFERENCES organizational_units(id) ON DELETE CASCADE,
    INDEX idx_event_target_org_lookup (organizational_unit_id, event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE event_target_groups (
    event_id BIGINT UNSIGNED NOT NULL,
    group_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (event_id, group_id),
    CONSTRAINT fk_event_target_group_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    CONSTRAINT fk_event_target_group_group FOREIGN KEY (group_id) REFERENCES user_groups(id) ON DELETE CASCADE,
    INDEX idx_event_target_group_lookup (group_id, event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE event_target_users (
    event_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (event_id, user_id),
    CONSTRAINT fk_event_target_user_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    CONSTRAINT fk_event_target_user_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_event_target_user_lookup (user_id, event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE event_target_roles (
    event_id BIGINT UNSIGNED NOT NULL,
    role_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (event_id, role_id),
    CONSTRAINT fk_event_target_role_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    CONSTRAINT fk_event_target_role_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    INDEX idx_event_target_role_lookup (role_id, event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE event_registrations (
    event_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL,
    queue_position INT UNSIGNED NULL,
    registered_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    PRIMARY KEY (event_id, user_id),
    CONSTRAINT fk_event_reg_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    CONSTRAINT fk_event_reg_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT chk_event_reg_status CHECK (status IN ('registered','waitlisted','cancelled','attended','no_show')),
    CONSTRAINT uq_event_queue UNIQUE (event_id, queue_position),
    INDEX idx_event_reg_status (event_id, status, registered_at),
    INDEX idx_event_reg_user (user_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE event_files (
    event_id BIGINT UNSIGNED NOT NULL,
    file_id BIGINT UNSIGNED NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (event_id, file_id),
    CONSTRAINT fk_event_files_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    CONSTRAINT fk_event_files_file FOREIGN KEY (file_id) REFERENCES stored_files(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- +migrate Down
DROP TABLE event_files;
DROP TABLE event_registrations;
DROP TABLE event_target_roles;
DROP TABLE event_target_users;
DROP TABLE event_target_groups;
DROP TABLE event_target_organizational_units;
DROP TABLE event_managers;
DROP TABLE events;
DROP TABLE news_files;
DROP TABLE news_acknowledgements;
DROP TABLE news_reads;
DROP TABLE news_target_users;
DROP TABLE news_target_roles;
DROP TABLE news_target_groups;
DROP TABLE news_target_organizational_units;
DROP TABLE news;
DROP TABLE news_categories;
