<?php

declare(strict_types=1);

namespace Intranet\Core\Database;

use PDO;
use RuntimeException;

final class AdminSeeder
{
    /** @var array<string, array{0: string, 1: string}> */
    private const PERMISSIONS = [
        'system.admin' => ['system', 'Rendszerbeállítások kezelése'],
        'user.manage' => ['identity', 'Felhasználók kezelése'],
        'role.manage' => ['identity', 'Szerepkörök és permissionök kezelése'],
        'org.manage' => ['identity', 'Szervezeti struktúra kezelése'],
        'audit.view' => ['audit', 'Auditnapló megtekintése'],
        'identity.user.view' => ['identity', 'Felhasználók megtekintése'],
        'identity.user.create' => ['identity', 'Helyi felhasználó létrehozása'],
        'identity.user.edit' => ['identity', 'Felhasználó adatainak módosítása'],
        'identity.user.disable' => ['identity', 'Felhasználó deaktiválása és reaktiválása'],
        'identity.user.unlock' => ['identity', 'Felhasználói zárolás feloldása'],
        'identity.user.reset_password' => ['identity', 'Helyi jelszó visszaállítása'],
        'identity.session.view' => ['identity', 'Aktív sessionök megtekintése'],
        'identity.session.revoke' => ['identity', 'Sessionök visszavonása'],
        'organization.view' => ['organization', 'Szervezeti struktúra megtekintése'],
        'organization.create' => ['organization', 'Szervezeti egység létrehozása'],
        'organization.edit' => ['organization', 'Szervezeti egység módosítása'],
        'organization.disable' => ['organization', 'Szervezeti egység deaktiválása'],
        'organization.manage_memberships' => ['organization', 'Szervezeti tagságok kezelése'],
        'group.view' => ['group', 'Csoportok megtekintése'],
        'group.create' => ['group', 'Csoport létrehozása'],
        'group.edit' => ['group', 'Csoport módosítása'],
        'group.manage_members' => ['group', 'Csoporttagságok kezelése'],
        'rbac.role.view' => ['rbac', 'Szerepkörök megtekintése'],
        'rbac.role.create' => ['rbac', 'Szerepkör létrehozása'],
        'rbac.role.edit' => ['rbac', 'Szerepkör módosítása'],
        'rbac.role.assign' => ['rbac', 'Scoped szerepkör-hozzárendelések kezelése'],
        'rbac.permission.view' => ['rbac', 'Permission-katalógus megtekintése'],
        'rbac.permission.assign' => ['rbac', 'Permissionök szerepkörhöz rendelése'],
        'ticket.create' => ['ticket', 'Ticket létrehozása'],
        'ticket.view_own' => ['ticket', 'Saját ticketek megtekintése'],
        'ticket.view_department' => ['ticket', 'Részleg ticketjeinek megtekintése'],
        'ticket.assign' => ['ticket', 'Ticket hozzárendelése'],
        'ticket.manage' => ['ticket', 'Ticket kezelése'],
        'ticket.reopen_resolved' => ['ticket', 'Megoldott ticket újranyitása'],
        'ticket.reopen_closed' => ['ticket', 'Lezárt ticket emelt szintű újranyitása'],
        'ticket.admin' => ['ticket', 'Ticket konfiguráció kezelése'],
        'ticket.manage_categories' => ['ticket', 'Ticket-katalógus kezelése'],
        'ticket.manage_workflow' => ['ticket', 'Ticket workflow kezelése'],
        'ticket.manage_routing' => ['ticket', 'Ticket routing kezelése'],
        'ticket.manage_sla' => ['ticket', 'Ticket SLA kezelése'],
        'ticket.manage_queues' => ['ticket', 'Ticket queue-k kezelése'],
        'news.view' => ['news', 'Célzott hírek megtekintése'],
        'news.create' => ['news', 'Hír létrehozása'],
        'news.edit' => ['news', 'Hír szerkesztése'],
        'news.edit_own' => ['news', 'Saját hír szerkesztése'],
        'news.submit_for_approval' => ['news', 'Hír jóváhagyásra küldése'],
        'news.approve' => ['news', 'Hír jóváhagyása vagy elutasítása'],
        'news.publish' => ['news', 'Hír publikálása'],
        'news.archive' => ['news', 'Hír archiválása'],
        'news.manage_categories' => ['news', 'Hírkategóriák kezelése'],
        'news.view_reports' => ['news', 'Hírriportok megtekintése'],
        'news.publish_public' => ['news', 'Nyilvános hír publikálása'],
        'survey.view' => ['survey', 'Célzott kérdőívek kitöltése'],
        'survey.create' => ['survey', 'Kérdőív létrehozása'],
        'survey.edit' => ['survey', 'Kérdőív szerkesztése'],
        'survey.publish' => ['survey', 'Kérdőív megnyitása'],
        'survey.close' => ['survey', 'Kérdőív lezárása'],
        'survey.archive' => ['survey', 'Kérdőív archiválása'],
        'survey.manage_audience' => ['survey', 'Kérdőív célzás kezelése'],
        'survey.manage_questions' => ['survey', 'Kérdések kezelése'],
        'survey.view_results' => ['survey', 'Kérdőív eredmények megtekintése'],
        'survey.link_news' => ['survey', 'Kérdőív hírhez kapcsolása'],
        'event.create' => ['event', 'Esemény létrehozása'],
        'event.edit' => ['event', 'Esemény szerkesztése'],
        'event.view' => ['event', 'Célzott események megtekintése'],
        'event.edit_own' => ['event', 'Saját esemény szerkesztése'],
        'event.submit_for_approval' => ['event', 'Esemény jóváhagyásra küldése'],
        'event.approve' => ['event', 'Esemény jóváhagyása vagy elutasítása'],
        'event.publish' => ['event', 'Esemény publikálása'],
        'event.cancel' => ['event', 'Esemény lemondása'],
        'event.archive' => ['event', 'Esemény archiválása'],
        'event.manage_categories' => ['event', 'Eseménykategóriák kezelése'],
        'event.manage_targets' => ['event', 'Esemény célzásának kezelése'],
        'event.manage_registrations' => ['event', 'Eseményregisztrációk kezelése'],
        'event.manage_waitlist' => ['event', 'Várólista kezelése'],
        'event.manage_attendance' => ['event', 'Részvétel kezelése'],
        'event.manage_delegates' => ['event', 'Delegált Event Managerek kezelése'],
        'event.manage_recurrence' => ['event', 'Ismétlődő események kezelése'],
        'event.view_reports' => ['event', 'Eseményriportok megtekintése'],
        'event.manage_department' => ['event', 'Részleg eseményeinek kezelése'],
    ];

    public function __construct(private readonly Connection $connection)
    {
    }

    public function run(string $username, string $email, string $displayName, string $password): int
    {
        $username = mb_strtolower(trim($username));
        $email = mb_strtolower(trim($email));
        $displayName = trim($displayName);
        if ($username === '' || $displayName === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Valid SEED_ADMIN_USERNAME, SEED_ADMIN_EMAIL and SEED_ADMIN_DISPLAY_NAME are required.');
        }
        if (!$this->strongPassword($password)) {
            throw new RuntimeException('SEED_ADMIN_PASSWORD must be at least 14 characters and contain upper, lower, numeric and special characters.');
        }

        return $this->connection->transaction(function (PDO $pdo) use ($username, $email, $displayName, $password): int {
            $this->seedFoundation($pdo);
            $exists = $pdo->prepare('SELECT id FROM users WHERE username = :username OR email = :email LIMIT 1');
            $exists->execute(['username' => $username, 'email' => $email]);
            if ($exists->fetchColumn() !== false) {
                throw new RuntimeException('The seed admin username or email already exists; no credential was changed.');
            }

            $user = $pdo->prepare(
                "INSERT INTO users (username, email, display_name, locale, timezone, status, created_at, updated_at) "
                . "VALUES (:username, :email, :display_name, 'hu', 'Europe/Budapest', 'active', UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))",
            );
            $user->execute(['username' => $username, 'email' => $email, 'display_name' => $displayName]);
            $userId = (int) $pdo->lastInsertId();

            $credential = $pdo->prepare(
                'INSERT INTO local_credentials (user_id, password_hash, must_change_password, password_changed_at) '
                . 'VALUES (:user_id, :password_hash, 1, UTC_TIMESTAMP(6))',
            );
            $credential->execute(['user_id' => $userId, 'password_hash' => password_hash($password, PASSWORD_ARGON2ID)]);
            $identity = $pdo->prepare(
                "INSERT INTO authentication_identities (user_id, provider, provider_subject, created_at) "
                . "VALUES (:user_id, 'local', :subject, UTC_TIMESTAMP(6))",
            );
            $identity->execute(['user_id' => $userId, 'subject' => $username]);

            $roleId = (int) $pdo->query("SELECT id FROM roles WHERE code = 'system_admin'")->fetchColumn();
            $assignment = $pdo->prepare(
                "INSERT INTO user_role_assignments (user_id, role_id, scope_type, scope_organizational_unit_id, created_by, created_at) "
                . "VALUES (:user_id, :role_id, 'global', NULL, :creator, UTC_TIMESTAMP(6))",
            );
            $assignment->execute(['user_id' => $userId, 'role_id' => $roleId, 'creator' => $userId]);

            $userRoleId = $pdo->query("SELECT id FROM roles WHERE code = 'intranet_user'")->fetchColumn();
            if ($userRoleId !== false) {
                $reader = $pdo->prepare(
                    "INSERT IGNORE INTO user_role_assignments (user_id, role_id, scope_type, scope_organizational_unit_id, created_by, created_at) "
                    . "VALUES (:user_id, :role_id, 'global', NULL, :creator, UTC_TIMESTAMP(6))",
                );
                $reader->execute(['user_id' => $userId, 'role_id' => $userRoleId, 'creator' => $userId]);
            }

            $audit = $pdo->prepare(
                "INSERT INTO audit_logs (actor_user_id, event_type, entity_type, entity_id, metadata, occurred_at) "
                . "VALUES (:actor, 'seed.admin_created', 'user', :entity_id, :metadata, UTC_TIMESTAMP(6))",
            );
            $audit->execute(['actor' => $userId, 'entity_id' => (string) $userId, 'metadata' => '{"source":"development_seeder"}']);
            return $userId;
        });
    }

    private function seedFoundation(PDO $pdo): void
    {
        $permission = $pdo->prepare(
            'INSERT INTO permissions (code, module, description, created_at) VALUES (:code, :module, :description, UTC_TIMESTAMP(6)) '
            . 'ON DUPLICATE KEY UPDATE module = VALUES(module), description = VALUES(description)',
        );
        foreach (self::PERMISSIONS as $code => [$module, $description]) {
            $permission->execute(compact('code', 'module', 'description'));
        }

        $pdo->exec(
            "INSERT INTO roles (code, name, description, is_system, created_at, updated_at) "
            . "VALUES ('system_admin', 'System Admin', 'Rendszeradminisztráció üzleti tartalom automatikus hozzáférése nélkül', 1, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6)) "
            . "ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), is_system = 1",
        );
        $pdo->exec(
            "INSERT IGNORE INTO role_permissions (role_id, permission_id, created_at) "
            . "SELECT r.id, p.id, UTC_TIMESTAMP(6) FROM roles r CROSS JOIN permissions p "
            . "WHERE r.code = 'system_admin' AND (p.code IN ('system.admin','user.manage','role.manage','org.manage','audit.view') "
            . "OR p.code LIKE 'identity.%' OR p.code LIKE 'organization.%' OR p.code LIKE 'group.%' OR p.code LIKE 'rbac.%' "
            . "OR p.code IN ('event.manage_categories','ticket.manage_categories','ticket.manage_workflow','ticket.manage_routing','ticket.manage_sla','ticket.manage_queues'))",
        );

        $priorities = [
            ['low', 'ticket.priority.low', 10], ['normal', 'ticket.priority.normal', 20],
            ['high', 'ticket.priority.high', 30], ['critical', 'ticket.priority.critical', 40],
        ];
        $statement = $pdo->prepare(
            'INSERT INTO ticket_priorities (code, translation_key, sort_order, is_active) VALUES (:code, :translation, :sort, 1) '
            . 'ON DUPLICATE KEY UPDATE translation_key = VALUES(translation_key), sort_order = VALUES(sort_order)',
        );
        foreach ($priorities as [$code, $translation, $sort]) {
            $statement->execute(compact('code', 'translation', 'sort'));
        }

        $statuses = [
            ['open', 'ticket.status.open', 'open', 10], ['assigned', 'ticket.status.assigned', 'active', 20],
            ['in_progress', 'ticket.status.in_progress', 'active', 30], ['waiting', 'ticket.status.waiting', 'waiting', 40],
            ['resolved', 'ticket.status.resolved', 'resolved', 50], ['closed', 'ticket.status.closed', 'closed', 60],
        ];
        $statement = $pdo->prepare(
            'INSERT INTO ticket_statuses (code, translation_key, category, sort_order, is_system, is_active) '
            . 'VALUES (:code, :translation, :category, :sort, 1, 1) '
            . 'ON DUPLICATE KEY UPDATE translation_key = VALUES(translation_key), category = VALUES(category), sort_order = VALUES(sort_order)',
        );
        foreach ($statuses as [$code, $translation, $category, $sort]) {
            $statement->execute(compact('code', 'translation', 'category', 'sort'));
        }
        $pdo->exec(
            "INSERT INTO ticket_workflows (code, name, auto_close_resolved_business_days, is_default, is_active, created_at, updated_at) "
            . "VALUES ('default', 'Default workflow', 5, 1, 1, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6)) "
            . "ON DUPLICATE KEY UPDATE auto_close_resolved_business_days = VALUES(auto_close_resolved_business_days)",
        );
        $this->seedTransitions($pdo);
    }

    private function seedTransitions(PDO $pdo): void
    {
        $transitions = [
            ['open', 'assigned', 'ticket.assign', 0, 0], ['assigned', 'in_progress', 'ticket.manage', 0, 0],
            ['in_progress', 'waiting', 'ticket.manage', 1, 0], ['waiting', 'in_progress', 'ticket.manage', 0, 0],
            ['in_progress', 'resolved', 'ticket.manage', 1, 0], ['resolved', 'closed', 'ticket.manage', 0, 0],
            ['resolved', 'in_progress', 'ticket.reopen_resolved', 1, 1], ['closed', 'open', 'ticket.reopen_closed', 1, 0],
        ];
        $statement = $pdo->prepare(
            'INSERT IGNORE INTO ticket_workflow_transitions '
            . '(workflow_id, from_status_id, to_status_id, permission_code, requires_comment, requester_allowed, is_active) '
            . 'SELECT w.id, fs.id, ts.id, :permission, :requires_comment, :requester_allowed, 1 '
            . 'FROM ticket_workflows w, ticket_statuses fs, ticket_statuses ts '
            . "WHERE w.code = 'default' AND fs.code = :from_status AND ts.code = :to_status",
        );
        foreach ($transitions as [$from, $to, $permission, $requiresComment, $requesterAllowed]) {
            $statement->execute([
                'permission' => $permission, 'requires_comment' => $requiresComment,
                'requester_allowed' => $requesterAllowed, 'from_status' => $from, 'to_status' => $to,
            ]);
        }
    }

    private function strongPassword(string $password): bool
    {
        return mb_strlen($password) >= 14
            && preg_match('/[a-z]/', $password) === 1
            && preg_match('/[A-Z]/', $password) === 1
            && preg_match('/\d/', $password) === 1
            && preg_match('/[^A-Za-z0-9]/', $password) === 1;
    }
}
