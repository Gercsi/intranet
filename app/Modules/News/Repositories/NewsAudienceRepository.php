<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Repositories;

use Intranet\Core\Database\Connection;
use Intranet\Modules\News\DTO\NewsAudience;
use PDO;

final class NewsAudienceRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function replace(int $newsId, NewsAudience $audience): void
    {
        $pdo = $this->connection->pdo();
        foreach (['news_target_organizational_units','news_target_groups','news_target_roles','news_target_users'] as $table) {
            $delete = $pdo->prepare("DELETE FROM {$table} WHERE news_id = :news_id");
            $delete->execute(['news_id' => $newsId]);
        }
        $this->insertIds('news_target_groups', 'group_id', $newsId, $audience->groupIds);
        $this->insertIds('news_target_roles', 'role_id', $newsId, $audience->roleIds);
        $this->insertIds('news_target_users', 'user_id', $newsId, $audience->userIds);
        $query = $pdo->prepare('INSERT INTO news_target_organizational_units (news_id, organizational_unit_id, include_descendants) VALUES (:news, :org, :descendants)');
        foreach (array_unique($audience->organizationalUnitIds) as $id) {
            $query->execute(['news' => $newsId, 'org' => $id, 'descendants' => $audience->includeOrganizationalDescendants ? 1 : 0]);
        }
    }

    public function get(int $newsId, bool $companyWide): NewsAudience
    {
        return new NewsAudience(
            $companyWide,
            $this->ids('news_target_organizational_units', 'organizational_unit_id', $newsId),
            $this->hasDescendants($newsId),
            $this->ids('news_target_groups', 'group_id', $newsId),
            $this->ids('news_target_roles', 'role_id', $newsId),
            $this->ids('news_target_users', 'user_id', $newsId),
        );
    }

    public function materializeRecipients(int $newsId, bool $companyWide, ?int $restrictToOrganizationalUnitId = null): int
    {
        $recipients = [];
        if ($companyWide) {
            $this->mergeRecipients($recipients, 'SELECT id AS user_id FROM users WHERE status = \'active\'', [], 'company');
        }
        $this->mergeRecipients($recipients,
            'SELECT DISTINCT uou.user_id FROM news_target_organizational_units nto '
            . 'INNER JOIN user_organizational_units uou ON (uou.organizational_unit_id = nto.organizational_unit_id '
            . 'OR (nto.include_descendants = 1 AND EXISTS (SELECT 1 FROM organizational_unit_closure c WHERE c.ancestor_id = nto.organizational_unit_id AND c.descendant_id = uou.organizational_unit_id))) '
            . 'INNER JOIN users u ON u.id = uou.user_id AND u.status = \'active\' WHERE nto.news_id = :news '
            . 'AND (uou.valid_from IS NULL OR uou.valid_from <= UTC_TIMESTAMP(6)) AND (uou.valid_until IS NULL OR uou.valid_until > UTC_TIMESTAMP(6))', ['news' => $newsId], 'organizational_unit');
        $this->mergeRecipients($recipients,
            'SELECT DISTINCT ugm.user_id FROM news_target_groups ntg INNER JOIN user_group_members ugm ON ugm.group_id = ntg.group_id '
            . 'INNER JOIN users u ON u.id = ugm.user_id AND u.status = \'active\' WHERE ntg.news_id = :news', ['news' => $newsId], 'group');
        $this->mergeRecipients($recipients,
            'SELECT DISTINCT ura.user_id FROM news_target_roles ntr INNER JOIN user_role_assignments ura ON ura.role_id = ntr.role_id '
            . 'INNER JOIN users u ON u.id = ura.user_id AND u.status = \'active\' '
            . 'WHERE ntr.news_id = :news AND (ura.valid_from IS NULL OR ura.valid_from <= UTC_TIMESTAMP(6)) AND (ura.valid_until IS NULL OR ura.valid_until > UTC_TIMESTAMP(6))',
            ['news' => $newsId], 'role');
        $this->mergeRecipients($recipients,
            'SELECT ntu.user_id FROM news_target_users ntu INNER JOIN users u ON u.id = ntu.user_id AND u.status = \'active\' WHERE ntu.news_id = :news',
            ['news' => $newsId], 'user');

        if ($restrictToOrganizationalUnitId !== null) {
            foreach (array_keys($recipients) as $recipientUserId) {
                if (!$this->allUsersWithin([(int) $recipientUserId], $restrictToOrganizationalUnitId)) {
                    unset($recipients[$recipientUserId]);
                }
            }
        }

        $delete = $this->connection->pdo()->prepare('DELETE FROM news_recipients WHERE news_id = :news');
        $delete->execute(['news' => $newsId]);
        $insert = $this->connection->pdo()->prepare(
            'INSERT INTO news_recipients (news_id, user_id, targeting_reasons, targeted_at) VALUES (:news, :user, :reasons, UTC_TIMESTAMP(6))',
        );
        foreach ($recipients as $userId => $reasons) {
            $insert->execute(['news' => $newsId, 'user' => $userId, 'reasons' => json_encode(array_keys($reasons), JSON_THROW_ON_ERROR)]);
        }
        return count($recipients);
    }

    public function isRestrictedToOrganizationalUnit(NewsAudience $audience, int $ownerOrganizationalUnitId): bool
    {
        if ($audience->companyWide) { return false; }
        $pdo = $this->connection->pdo();
        foreach ($audience->organizationalUnitIds as $targetOrgId) {
            $query = $pdo->prepare('SELECT 1 FROM organizational_unit_closure WHERE ancestor_id = :owner AND descendant_id = :target');
            $query->execute(['owner' => $ownerOrganizationalUnitId, 'target' => $targetOrgId]);
            if ($query->fetchColumn() === false) { return false; }
        }
        if (!$this->allUsersWithin($audience->userIds, $ownerOrganizationalUnitId)) { return false; }
        foreach ($audience->groupIds as $groupId) {
            $query = $pdo->prepare(
                'SELECT ugm.user_id FROM user_group_members ugm INNER JOIN users u ON u.id = ugm.user_id AND u.status = \'active\' '
                . 'WHERE ugm.group_id = :target AND NOT EXISTS (' . $this->activeMembershipSql('ugm.user_id') . ') LIMIT 1',
            );
            $query->execute(['target' => $groupId, 'owner' => $ownerOrganizationalUnitId]);
            if ($query->fetchColumn() !== false) { return false; }
        }
        foreach ($audience->roleIds as $roleId) {
            $query = $pdo->prepare(
                'SELECT ura.user_id FROM user_role_assignments ura INNER JOIN users u ON u.id = ura.user_id AND u.status = \'active\' '
                . 'WHERE ura.role_id = :target AND (ura.valid_from IS NULL OR ura.valid_from <= UTC_TIMESTAMP(6)) '
                . 'AND (ura.valid_until IS NULL OR ura.valid_until > UTC_TIMESTAMP(6)) '
                . 'AND NOT EXISTS (' . $this->activeMembershipSql('ura.user_id') . ') LIMIT 1',
            );
            $query->execute(['target' => $roleId, 'owner' => $ownerOrganizationalUnitId]);
            if ($query->fetchColumn() !== false) { return false; }
        }
        return true;
    }

    /** @return list<int> */
    private function ids(string $table, string $column, int $newsId): array
    {
        $query = $this->connection->pdo()->prepare("SELECT {$column} FROM {$table} WHERE news_id = :news ORDER BY {$column}");
        $query->execute(['news' => $newsId]);
        return array_map('intval', $query->fetchAll(PDO::FETCH_COLUMN));
    }

    private function hasDescendants(int $newsId): bool
    {
        $query = $this->connection->pdo()->prepare('SELECT MAX(include_descendants) FROM news_target_organizational_units WHERE news_id = :news');
        $query->execute(['news' => $newsId]);
        return (bool) $query->fetchColumn();
    }

    /** @param list<int> $ids */
    private function insertIds(string $table, string $column, int $newsId, array $ids): void
    {
        $query = $this->connection->pdo()->prepare("INSERT INTO {$table} (news_id, {$column}) VALUES (:news, :target)");
        foreach (array_unique($ids) as $id) { $query->execute(['news' => $newsId, 'target' => $id]); }
    }

    /** @param array<int, array<string, true>> $recipients @param array<string, mixed> $parameters */
    private function mergeRecipients(array &$recipients, string $sql, array $parameters, string $reason): void
    {
        $query = $this->connection->pdo()->prepare($sql);
        $query->execute($parameters);
        foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $userId) {
            $recipients[(int) $userId][$reason] = true;
        }
    }

    /** @param list<int> $userIds */
    private function allUsersWithin(array $userIds, int $ownerOrganizationalUnitId): bool
    {
        $query = $this->connection->pdo()->prepare('SELECT 1 FROM users u WHERE u.id = :user AND u.status = \'active\' AND NOT EXISTS (' . $this->activeMembershipSql('u.id') . ')');
        foreach ($userIds as $userId) {
            $query->execute(['user' => $userId, 'owner' => $ownerOrganizationalUnitId]);
            if ($query->fetchColumn() !== false) { return false; }
        }
        return true;
    }

    private function activeMembershipSql(string $userExpression): string
    {
        return 'SELECT 1 FROM user_organizational_units scope_uou INNER JOIN organizational_unit_closure scope_c '
            . 'ON scope_c.descendant_id = scope_uou.organizational_unit_id AND scope_c.ancestor_id = :owner '
            . "WHERE scope_uou.user_id = {$userExpression} AND (scope_uou.valid_from IS NULL OR scope_uou.valid_from <= UTC_TIMESTAMP(6)) "
            . 'AND (scope_uou.valid_until IS NULL OR scope_uou.valid_until > UTC_TIMESTAMP(6))';
    }
}
