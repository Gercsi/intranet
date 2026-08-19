<?php

declare(strict_types=1);

namespace Intranet\Core\Authorization;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Database\Connection;
use RuntimeException;

final class RoleAssignmentService
{
    public function __construct(private readonly Connection $connection, private readonly AuditLogger $audit)
    {
    }

    public function assign(string $username, string $roleCode, string $scope): void
    {
        $pdo = $this->connection->pdo();
        $userQuery = $pdo->prepare("SELECT id FROM users WHERE username = :username AND status = 'active'");
        $userQuery->execute(['username' => mb_strtolower(trim($username))]);
        $userId = $userQuery->fetchColumn();
        $roleQuery = $pdo->prepare('SELECT id FROM roles WHERE code = :code AND is_active = 1');
        $roleQuery->execute(['code' => trim($roleCode)]);
        $roleId = $roleQuery->fetchColumn();
        if ($userId === false || $roleId === false) { throw new RuntimeException('Active user or role not found.'); }
        $scopeType = 'global'; $orgId = null;
        if (mb_strtolower($scope) !== 'global') {
            $orgQuery = $pdo->prepare("SELECT id FROM organizational_units WHERE code = :code AND is_active = 1 AND deleted_at IS NULL");
            $orgQuery->execute(['code' => $scope]);
            $orgId = $orgQuery->fetchColumn();
            if ($orgId === false) { throw new RuntimeException('Organizational unit not found.'); }
            $scopeType = 'organizational_unit';
        }
        $query = $pdo->prepare(
            'INSERT IGNORE INTO user_role_assignments (user_id, role_id, scope_type, scope_organizational_unit_id, created_by, created_at) '
            . 'VALUES (:user, :role, :scope_type, :org, NULL, UTC_TIMESTAMP(6))',
        );
        $query->execute(['user' => $userId, 'role' => $roleId, 'scope_type' => $scopeType, 'org' => $orgId]);
        $this->audit->record('rbac.role_assigned_by_cli', null, 'user', (string) $userId, newValues: ['role' => $roleCode, 'scope' => $scope]);
    }
}
