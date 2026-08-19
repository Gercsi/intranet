<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Repositories;

use Intranet\Core\Database\Connection;

final class NewsCategoryRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return list<array<string, mixed>> */
    public function all(bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM news_categories' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order, name_hu';
        return $this->connection->pdo()->query($sql)->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $query = $this->connection->pdo()->prepare('SELECT * FROM news_categories WHERE id = :id');
        $query->execute(['id' => $id]);
        $row = $query->fetch();
        return is_array($row) ? $row : null;
    }

    public function create(string $nameHu, string $nameEn, string $slug, int $sortOrder, bool $active): int
    {
        $query = $this->connection->pdo()->prepare(
            'INSERT INTO news_categories (code, slug, name_hu, name_en, sort_order, is_active, created_at, updated_at) '
            . 'VALUES (:code, :slug, :hu, :en, :sort, :active, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))',
        );
        $query->execute(['code' => str_replace('-', '_', $slug), 'slug' => $slug, 'hu' => $nameHu, 'en' => $nameEn, 'sort' => $sortOrder, 'active' => $active ? 1 : 0]);
        return (int) $this->connection->pdo()->lastInsertId();
    }

    public function update(int $id, string $nameHu, string $nameEn, string $slug, int $sortOrder, bool $active): void
    {
        $query = $this->connection->pdo()->prepare(
            'UPDATE news_categories SET slug = :slug, name_hu = :hu, name_en = :en, sort_order = :sort, is_active = :active, updated_at = UTC_TIMESTAMP(6) WHERE id = :id',
        );
        $query->execute(['id' => $id, 'slug' => $slug, 'hu' => $nameHu, 'en' => $nameEn, 'sort' => $sortOrder, 'active' => $active ? 1 : 0]);
    }
}
