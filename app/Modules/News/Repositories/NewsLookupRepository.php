<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Repositories;

use Intranet\Core\Database\Connection;

final class NewsLookupRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return array<string, list<array<string, mixed>>> */
    public function formOptions(): array
    {
        $pdo = $this->connection->pdo();
        return [
            'organizationalUnits' => $pdo->query("SELECT id, code, name, type FROM organizational_units WHERE is_active = 1 AND deleted_at IS NULL ORDER BY name")->fetchAll(),
            'groups' => $pdo->query("SELECT id, code, name FROM user_groups WHERE is_active = 1 ORDER BY name")->fetchAll(),
            'roles' => $pdo->query('SELECT id, code, name FROM roles ORDER BY name')->fetchAll(),
            'users' => $pdo->query("SELECT id, username, display_name FROM users WHERE status = 'active' ORDER BY display_name")->fetchAll(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function authors(): array
    {
        return $this->connection->pdo()->query('SELECT DISTINCT u.id, u.display_name FROM users u INNER JOIN news n ON n.author_user_id = u.id ORDER BY u.display_name')->fetchAll();
    }
}
