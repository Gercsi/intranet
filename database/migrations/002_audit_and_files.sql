-- +migrate Up
CREATE TABLE stored_files (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    storage_disk VARCHAR(30) NOT NULL DEFAULT 'private',
    storage_path VARCHAR(500) NOT NULL,
    random_name VARCHAR(190) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    mime_type VARCHAR(150) NOT NULL,
    extension VARCHAR(20) NULL,
    size_bytes BIGINT UNSIGNED NOT NULL,
    sha256 CHAR(64) NOT NULL,
    uploaded_by BIGINT UNSIGNED NOT NULL,
    scan_status VARCHAR(20) NOT NULL DEFAULT 'pending',
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    deleted_at DATETIME(6) NULL,
    CONSTRAINT uq_stored_files_path UNIQUE (storage_disk, storage_path, random_name),
    CONSTRAINT fk_stored_files_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id),
    CONSTRAINT chk_stored_files_scan CHECK (scan_status IN ('pending','clean','infected','failed','not_configured')),
    INDEX idx_stored_files_hash (sha256),
    INDEX idx_stored_files_uploader (uploaded_by, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id CHAR(36) NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    event_type VARCHAR(120) NOT NULL,
    entity_type VARCHAR(100) NULL,
    entity_id VARCHAR(100) NULL,
    old_values JSON NULL,
    new_values JSON NULL,
    metadata JSON NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(500) NULL,
    occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_audit_event_time (event_type, occurred_at),
    INDEX idx_audit_actor_time (actor_user_id, occurred_at),
    INDEX idx_audit_entity (entity_type, entity_id, occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- +migrate Down
DROP TABLE audit_logs;
DROP TABLE stored_files;
