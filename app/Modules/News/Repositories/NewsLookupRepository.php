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
            'organizationalUnits' => $pdo->query("SELECT ou.id,ou.code,ou.name,ou.type,GROUP_CONCAT(ancestor.name ORDER BY closure.depth DESC SEPARATOR ' / ') path FROM organizational_units ou LEFT JOIN organizational_unit_closure closure ON closure.descendant_id=ou.id LEFT JOIN organizational_units ancestor ON ancestor.id=closure.ancestor_id WHERE ou.is_active=1 AND ou.deleted_at IS NULL GROUP BY ou.id,ou.code,ou.name,ou.type ORDER BY path,ou.name")->fetchAll(),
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
