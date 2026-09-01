<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Repositories;

use Intranet\Core\Database\Connection;
use Intranet\Modules\News\DTO\NewsInput;
use Intranet\Modules\News\Entities\News;
use PDO;
use RuntimeException;

final class NewsRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function create(NewsInput $input, int $authorUserId, string $slug): int
    {
        $query = $this->connection->pdo()->prepare(
            "INSERT INTO news (category_id, owner_organizational_unit_id, author_user_id, slug, locale, title, summary, body, status, approval_status, is_featured, is_company_wide, is_public, show_author_public, requires_acknowledgement, comments_enabled, reactions_enabled, publish_at, expires_at, translation_group_id, created_at, updated_at) "
            . "VALUES (:category, :owner_org, :author, :slug, :locale, :title, :summary, :body, 'draft', 'not_submitted', :featured, :company_wide, :public, :show_author_public, :ack, :comments, :reactions, :publish_at, :expires_at, :translation_group, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))",
        );
        $query->execute($this->inputParameters($input) + ['author' => $authorUserId, 'slug' => $slug]);
        return (int) $this->connection->pdo()->lastInsertId();
    }

    public function update(int $id, NewsInput $input, int $expectedVersion): void
    {
        $query = $this->connection->pdo()->prepare(
            'UPDATE news SET category_id = :category, owner_organizational_unit_id = :owner_org, locale = :locale, title = :title, '
            . 'summary = :summary, body = :body, is_featured = :featured, is_company_wide = :company_wide, is_public = :public, show_author_public = :show_author_public, '
            . 'requires_acknowledgement = :ack, comments_enabled = :comments, reactions_enabled = :reactions, publish_at = :publish_at, expires_at = :expires_at, '
            . 'translation_group_id = :translation_group, version = version + 1, updated_at = UTC_TIMESTAMP(6) '
            . 'WHERE id = :id AND version = :version',
        );
        $query->execute($this->inputParameters($input) + ['id' => $id, 'version' => $expectedVersion]);
        if ($query->rowCount() !== 1) {
            throw new RuntimeException('The news item was modified by another request.');
        }
    }

    public function find(int $id): ?News
    {
        $query = $this->connection->pdo()->prepare($this->selectSql() . ' WHERE n.id = :id LIMIT 1');
        $query->execute(['id' => $id]);
        $row = $query->fetch();
        return is_array($row) ? News::fromRow($row) : null;
    }

    public function findVisible(int $id, int $userId): ?News
    {
        $query = $this->connection->pdo()->prepare(
            $this->selectSql()
            . " WHERE n.id = :id AND n.status = 'published' AND n.published_at <= UTC_TIMESTAMP(6)"
            . ' AND (n.is_company_wide = 1 OR EXISTS (SELECT 1 FROM news_recipients nr WHERE nr.news_id = n.id AND nr.user_id = :user_id))'
            . ' AND (n.expires_at IS NULL OR n.expires_at > UTC_TIMESTAMP(6)) LIMIT 1',
        );
        $query->execute(['id' => $id, 'user_id' => $userId]);
        $row = $query->fetch();
        return is_array($row) ? News::fromRow($row) : null;
    }

    public function findPublic(int $id): ?News
    {
        $query = $this->connection->pdo()->prepare($this->selectSql() . " WHERE n.id=:id AND n.is_public=1 AND n.is_company_wide=1 AND n.status='published' AND n.published_at<=UTC_TIMESTAMP(6) AND (n.expires_at IS NULL OR n.expires_at>UTC_TIMESTAMP(6)) AND NOT EXISTS(SELECT 1 FROM news_target_organizational_units x WHERE x.news_id=n.id) AND NOT EXISTS(SELECT 1 FROM news_target_groups x WHERE x.news_id=n.id) AND NOT EXISTS(SELECT 1 FROM news_target_roles x WHERE x.news_id=n.id) AND NOT EXISTS(SELECT 1 FROM news_target_users x WHERE x.news_id=n.id) LIMIT 1");
        $query->execute(['id'=>$id]);
        $row=$query->fetch();
        return is_array($row) ? News::fromRow($row) : null;
    }

    /** @return list<array<string,mixed>> */
    public function publicFeed(int $limit=20): array
    {
        $sql=$this->selectSql() . " WHERE n.is_public=1 AND n.is_company_wide=1 AND n.status='published' AND n.published_at<=UTC_TIMESTAMP(6) AND (n.expires_at IS NULL OR n.expires_at>UTC_TIMESTAMP(6)) AND NOT EXISTS(SELECT 1 FROM news_target_organizational_units x WHERE x.news_id=n.id) AND NOT EXISTS(SELECT 1 FROM news_target_groups x WHERE x.news_id=n.id) AND NOT EXISTS(SELECT 1 FROM news_target_roles x WHERE x.news_id=n.id) AND NOT EXISTS(SELECT 1 FROM news_target_users x WHERE x.news_id=n.id) ORDER BY n.is_featured DESC,n.published_at DESC,n.id DESC LIMIT ".max(1,min($limit,100));
        return $this->connection->pdo()->query($sql)->fetchAll();
    }

    /** @param array<string, mixed> $filters @return list<array<string, mixed>> */
    public function adminList(array $filters, ?int $userId = null, int $limit = 100): array
    {
        $sql = $this->selectSql() . ' WHERE 1 = 1';
        $parameters = [];
        if ($userId !== null) {
            $scope = static fn (string $assignment): string => "({$assignment}.scope_type = 'global' OR ({$assignment}.scope_type = 'organizational_unit' AND n.owner_organizational_unit_id IS NOT NULL AND EXISTS (SELECT 1 FROM organizational_unit_closure visibility_closure WHERE visibility_closure.ancestor_id = {$assignment}.scope_organizational_unit_id AND visibility_closure.descendant_id = n.owner_organizational_unit_id)))";
            $valid = static fn (string $assignment): string => "({$assignment}.valid_from IS NULL OR {$assignment}.valid_from <= UTC_TIMESTAMP(6)) AND ({$assignment}.valid_until IS NULL OR {$assignment}.valid_until > UTC_TIMESTAMP(6))";
            $sql .= ' AND ((n.author_user_id = :admin_user_own AND EXISTS ('
                . 'SELECT 1 FROM user_role_assignments own_ura INNER JOIN role_permissions own_rp ON own_rp.role_id = own_ura.role_id '
                . 'INNER JOIN permissions own_p ON own_p.id = own_rp.permission_id '
                . "WHERE own_ura.user_id = :admin_user_own_permission AND own_p.code = 'news.edit_own' AND " . $valid('own_ura') . ' AND ' . $scope('own_ura')
                . ')) OR EXISTS ('
                . 'SELECT 1 FROM user_role_assignments manage_ura INNER JOIN role_permissions manage_rp ON manage_rp.role_id = manage_ura.role_id '
                . 'INNER JOIN permissions manage_p ON manage_p.id = manage_rp.permission_id '
                . "WHERE manage_ura.user_id = :admin_user_manage AND manage_p.code IN ('news.edit','news.approve','news.publish','news.archive','news.view_reports') AND " . $valid('manage_ura') . ' AND ' . $scope('manage_ura')
                . '))';
            $parameters['admin_user_own'] = $userId;
            $parameters['admin_user_own_permission'] = $userId;
            $parameters['admin_user_manage'] = $userId;
        }
        $map = ['status' => 'n.status', 'approval_status' => 'n.approval_status', 'locale' => 'n.locale', 'category_id' => 'n.category_id', 'author_user_id' => 'n.author_user_id'];
        foreach ($map as $filter => $column) {
            if (($filters[$filter] ?? '') !== '') {
                $sql .= " AND {$column} = :{$filter}";
                $parameters[$filter] = $filters[$filter];
            }
        }
        if (!empty($filters['not_expired'])) {
            $sql .= ' AND (n.expires_at IS NULL OR n.expires_at > UTC_TIMESTAMP(6))';
        }
        if (($filters['query'] ?? '') !== '') {
            $sql .= ' AND (n.title LIKE :search OR n.summary LIKE :search)';
            $parameters['search'] = '%' . str_replace(['%', '_'], ['\\%', '\\_'], (string) $filters['query']) . '%';
        }
        if (($filters['publish_from'] ?? '') !== '') {
            $sql .= ' AND n.publish_at >= :publish_from';
            $parameters['publish_from'] = $filters['publish_from'];
        }
        if (($filters['publish_to'] ?? '') !== '') {
            $sql .= ' AND n.publish_at < DATE_ADD(:publish_to, INTERVAL 1 DAY)';
            $parameters['publish_to'] = $filters['publish_to'];
        }
        if (($filters['target_type'] ?? '') !== '') {
            $sql .= match ($filters['target_type']) {
                'company' => ' AND n.is_company_wide = 1',
                'organizational_unit' => ' AND EXISTS (SELECT 1 FROM news_target_organizational_units nto WHERE nto.news_id = n.id)',
                'group' => ' AND EXISTS (SELECT 1 FROM news_target_groups ntg WHERE ntg.news_id = n.id)',
                'role' => ' AND EXISTS (SELECT 1 FROM news_target_roles ntr WHERE ntr.news_id = n.id)',
                'user' => ' AND EXISTS (SELECT 1 FROM news_target_users ntu WHERE ntu.news_id = n.id)',
                default => '',
            };
        }
        $sql .= ' ORDER BY n.is_featured DESC, COALESCE(n.publish_at, n.created_at) DESC, n.id DESC LIMIT ' . max(1, min($limit, 250));
        $query = $this->connection->pdo()->prepare($sql);
        $query->execute($parameters);
        return $query->fetchAll();
    }

    /** @param array<string, mixed> $filters @return list<array<string, mixed>> */
    public function feedForUser(int $userId, array $filters = [], int $limit = 30): array
    {
        $sql = $this->selectSql()
            . " WHERE n.status = 'published' AND n.published_at <= UTC_TIMESTAMP(6)"
            . ' AND (n.is_company_wide = 1 OR EXISTS (SELECT 1 FROM news_recipients nr WHERE nr.news_id = n.id AND nr.user_id = :user_id))'
            . ' AND (n.expires_at IS NULL OR n.expires_at > UTC_TIMESTAMP(6))';
        $parameters = ['user_id' => $userId];
        if (($filters['category_id'] ?? '') !== '') {
            $sql .= ' AND n.category_id = :category_id';
            $parameters['category_id'] = $filters['category_id'];
        }
        if (($filters['locale'] ?? '') !== '') {
            $sql .= ' AND n.locale = :locale';
            $parameters['locale'] = $filters['locale'];
        }
        if (($filters['query'] ?? '') !== '') {
            $sql .= ' AND (n.title LIKE :search OR n.summary LIKE :search)';
            $parameters['search'] = '%' . str_replace(['%', '_'], ['\\%', '\\_'], (string) $filters['query']) . '%';
        }
        $sql .= ' ORDER BY n.is_featured DESC, n.published_at DESC, n.id DESC LIMIT ' . max(1, min($limit, 100));
        $query = $this->connection->pdo()->prepare($sql);
        $query->execute($parameters);
        return $query->fetchAll();
    }

    /** @return list<News> */
    public function dueForPublication(int $limit = 100): array
    {
        $query = $this->connection->pdo()->query(
            $this->selectSql() . " WHERE n.status = 'scheduled' AND n.publish_at <= UTC_TIMESTAMP(6) ORDER BY n.publish_at ASC LIMIT " . max(1, min($limit, 500)),
        );
        return array_map(static fn (array $row): News => News::fromRow($row), $query->fetchAll());
    }

    /** @param array<string, mixed> $fields */
    public function transition(int $id, array $fields): void
    {
        $allowed = ['status','approval_status','submitted_by_user_id','submitted_at','approved_by_user_id','approved_at','rejected_by_user_id','rejected_at','rejection_reason','published_by_user_id','published_at','publication_scope_organizational_unit_id','archived_at'];
        $sets = [];
        $parameters = ['id' => $id];
        foreach ($fields as $field => $value) {
            if (!in_array($field, $allowed, true)) { throw new RuntimeException("Unsupported news transition field: {$field}"); }
            $sets[] = "{$field} = :{$field}";
            $parameters[$field] = $value;
        }
        $sets[] = 'version = version + 1';
        $sets[] = 'updated_at = UTC_TIMESTAMP(6)';
        $query = $this->connection->pdo()->prepare('UPDATE news SET ' . implode(', ', $sets) . ' WHERE id = :id');
        $query->execute($parameters);
    }

    public function recordApprovalAction(int $newsId, int $actorUserId, string $action, ?string $reason = null): void
    {
        $query = $this->connection->pdo()->prepare(
            'INSERT INTO news_approval_actions (news_id, actor_user_id, action, reason, created_at) VALUES (:news, :actor, :action, :reason, UTC_TIMESTAMP(6))',
        );
        $query->execute(['news' => $newsId, 'actor' => $actorUserId, 'action' => $action, 'reason' => $reason]);
    }

    /** @return array<string, mixed> */
    private function inputParameters(NewsInput $input): array
    {
        return [
            'category' => $input->categoryId, 'owner_org' => $input->ownerOrganizationalUnitId,
            'locale' => $input->locale, 'title' => $input->title, 'summary' => $input->summary,
            'body' => $input->body, 'featured' => $input->featured ? 1 : 0,
            'company_wide' => $input->audience->companyWide ? 1 : 0, 'ack' => $input->requiresAcknowledgement ? 1 : 0,
            'public' => $input->public ? 1 : 0, 'show_author_public' => $input->showAuthorPublic ? 1 : 0,
            'comments' => $input->commentsEnabled ? 1 : 0, 'reactions' => $input->reactionsEnabled ? 1 : 0,
            'publish_at' => $input->publishAt, 'expires_at' => $input->expiresAt, 'translation_group' => $input->translationGroupId,
        ];
    }

    private function selectSql(): string
    {
        return "SELECT n.*, nc.name_hu AS category_name, nc.name_en AS category_name_en, u.display_name AS author_name, "
            . "(SELECT nf.file_id FROM news_files nf WHERE nf.news_id = n.id AND nf.purpose = 'featured' LIMIT 1) AS featured_file_id, "
            . "(SELECT nf.file_id FROM news_files nf WHERE nf.news_id = n.id AND nf.purpose = 'featured' AND nf.is_public=1 LIMIT 1) AS public_featured_file_id "
            . 'FROM news n INNER JOIN news_categories nc ON nc.id = n.category_id INNER JOIN users u ON u.id = n.author_user_id';
    }
}
