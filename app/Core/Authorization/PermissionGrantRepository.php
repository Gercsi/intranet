<?php

declare(strict_types=1);

namespace Intranet\Core\Authorization;

use Intranet\Core\Database\Connection;

final class PermissionGrantRepository implements PermissionGrantRepositoryInterface
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function userHasPermission(int $userId, string $permission, ?int $organizationalUnitId): bool
    {
        $sql = 'SELECT 1 FROM user_role_assignments ura '
            . 'INNER JOIN roles r ON r.id = ura.role_id AND r.is_active = 1 '
            . 'INNER JOIN role_permissions rp ON rp.role_id = ura.role_id '
            . 'INNER JOIN permissions p ON p.id = rp.permission_id '
            . 'WHERE ura.user_id = :user_id AND p.code = :permission '
            . 'AND (ura.valid_from IS NULL OR ura.valid_from <= UTC_TIMESTAMP(6)) '
            . 'AND (ura.valid_until IS NULL OR ura.valid_until > UTC_TIMESTAMP(6)) '
            . "AND (ura.scope_type = 'global'";
        $parameters = ['user_id' => $userId, 'permission' => $permission];
        if ($organizationalUnitId !== null) {
            $sql .= " OR (ura.scope_type = 'organizational_unit' AND EXISTS ("
                . 'SELECT 1 FROM organizational_unit_closure ouc '
                . 'WHERE ouc.ancestor_id = ura.scope_organizational_unit_id AND ouc.descendant_id = :org_id))';
            $parameters['org_id'] = $organizationalUnitId;
        }
        $sql .= ') LIMIT 1';
        $query = $this->connection->pdo()->prepare($sql);
        $query->execute($parameters);
        return $query->fetchColumn() !== false;
    }

    public function userHasAnyPermission(int $userId, string $permission): bool
    {
        $query = $this->connection->pdo()->prepare(
            'SELECT 1 FROM user_role_assignments ura INNER JOIN roles r ON r.id = ura.role_id AND r.is_active = 1 INNER JOIN role_permissions rp ON rp.role_id = ura.role_id '
            . 'INNER JOIN permissions p ON p.id = rp.permission_id WHERE ura.user_id = :user AND p.code = :permission '
            . 'AND (ura.valid_from IS NULL OR ura.valid_from <= UTC_TIMESTAMP(6)) '
            . 'AND (ura.valid_until IS NULL OR ura.valid_until > UTC_TIMESTAMP(6)) LIMIT 1',
        );
        $query->execute(['user' => $userId, 'permission' => $permission]);
        return $query->fetchColumn() !== false;
    }
}
