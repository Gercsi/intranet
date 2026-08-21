-- +migrate Up
-- Existing active employees receive the explicit self-service baseline roles.
-- This does not add any business permissions to the system_admin role itself.
INSERT IGNORE INTO user_role_assignments
    (user_id, role_id, scope_type, scope_organizational_unit_id, created_by, created_at)
SELECT u.id, r.id, 'global', NULL, NULL, UTC_TIMESTAMP(6)
FROM users u
CROSS JOIN roles r
WHERE u.status = 'active'
  AND r.code IN ('intranet_user', 'ticket_requester')
  AND r.is_active = 1;

-- Repair publication snapshots created before a user existed. Runtime visibility
-- also treats company-wide content as universal, so this is report consistency only.
INSERT IGNORE INTO news_recipients (news_id, user_id, targeting_reasons, targeted_at)
SELECT n.id, u.id, JSON_ARRAY('company'), UTC_TIMESTAMP(6)
FROM news n
CROSS JOIN users u
WHERE n.is_company_wide = 1
  AND n.status = 'published'
  AND u.status = 'active';

-- +migrate Down
-- Data provisioning is intentionally not removed automatically: removing employee
-- access on rollback would be destructive and could erase deliberate assignments.
SELECT 1;
