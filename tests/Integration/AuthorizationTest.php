<?php

declare(strict_types=1);

namespace Tests\Integration;

use Intranet\Core\Authorization\PermissionGrantRepository;
use Intranet\Core\Database\AdminSeeder;
use Tests\Support\DatabaseTestCase;

final class AuthorizationTest extends DatabaseTestCase
{
    public function testSystemAdminDoesNotReceiveBusinessPermissions(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $userId = (new AdminSeeder(self::$connection))->run('rbac_' . $suffix, 'rbac_' . $suffix . '@example.test', 'RBAC Test', 'Secure-Test!Pass9-' . $suffix);
        $repository = new PermissionGrantRepository(self::$connection);
        self::assertTrue($repository->userHasPermission($userId, 'system.admin', null));
        self::assertFalse($repository->userHasPermission($userId, 'ticket.view_department', null));
    }

    public function testOrganizationalScopeIncludesDescendantsButNotUnrelatedUnits(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $userId = (new AdminSeeder(self::$connection))->run('scope_' . $suffix, 'scope_' . $suffix . '@example.test', 'Scope Test', 'Secure-Test!Pass9-' . $suffix);
        $pdo = self::$connection->pdo();
        $org = $pdo->prepare("INSERT INTO organizational_units (parent_id, code, name, type) VALUES (:parent, :code, :name, :type)");
        $org->execute(['parent' => null, 'code' => 'ROOT_' . $suffix, 'name' => 'Root', 'type' => 'division']);
        $root = (int) $pdo->lastInsertId();
        $org->execute(['parent' => $root, 'code' => 'CHILD_' . $suffix, 'name' => 'Child', 'type' => 'department']);
        $child = (int) $pdo->lastInsertId();
        $org->execute(['parent' => null, 'code' => 'OTHER_' . $suffix, 'name' => 'Other', 'type' => 'department']);
        $other = (int) $pdo->lastInsertId();
        $closure = $pdo->prepare('INSERT INTO organizational_unit_closure (ancestor_id, descendant_id, depth) VALUES (:ancestor, :descendant, :depth)');
        foreach ([[$root, $root, 0], [$child, $child, 0], [$other, $other, 0], [$root, $child, 1]] as [$ancestor, $descendant, $depth]) {
            $closure->execute(compact('ancestor', 'descendant', 'depth'));
        }
        $pdo->exec("INSERT INTO roles (code, name, is_system, created_at, updated_at) VALUES ('agent_{$suffix}', 'Agent', 0, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))");
        $roleId = (int) $pdo->lastInsertId();
        $permissionId = (int) $pdo->query("SELECT id FROM permissions WHERE code = 'ticket.manage'")->fetchColumn();
        $grant = $pdo->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (:role, :permission)');
        $grant->execute(['role' => $roleId, 'permission' => $permissionId]);
        $assignment = $pdo->prepare("INSERT INTO user_role_assignments (user_id, role_id, scope_type, scope_organizational_unit_id) VALUES (:user, :role, 'organizational_unit', :org)");
        $assignment->execute(['user' => $userId, 'role' => $roleId, 'org' => $root]);

        $repository = new PermissionGrantRepository(self::$connection);
        self::assertTrue($repository->userHasPermission($userId, 'ticket.manage', $child));
        self::assertFalse($repository->userHasPermission($userId, 'ticket.manage', $other));
    }
}
