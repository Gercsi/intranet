<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Repositories;

use Intranet\Core\Database\Connection;

final class NewsReadRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function recordRead(int $newsId, int $userId): void
    {
        $query = $this->connection->pdo()->prepare(
            'INSERT INTO news_reads (news_id, user_id, first_read_at, last_read_at, read_count) '
            . 'VALUES (:news, :user, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6), 1) '
            . 'ON DUPLICATE KEY UPDATE last_read_at = UTC_TIMESTAMP(6), read_count = read_count + 1',
        );
        $query->execute(['news' => $newsId, 'user' => $userId]);
    }

    public function acknowledge(int $newsId, int $userId): void
    {
        $query = $this->connection->pdo()->prepare(
            'INSERT INTO news_acknowledgements (news_id, user_id, acknowledged_at) VALUES (:news, :user, UTC_TIMESTAMP(6)) '
            . 'ON DUPLICATE KEY UPDATE acknowledged_at = acknowledged_at',
        );
        $query->execute(['news' => $newsId, 'user' => $userId]);
    }

    public function hasAcknowledged(int $newsId, int $userId): bool
    {
        $query = $this->connection->pdo()->prepare('SELECT 1 FROM news_acknowledgements WHERE news_id = :news AND user_id = :user');
        $query->execute(['news' => $newsId, 'user' => $userId]);
        return $query->fetchColumn() !== false;
    }
}
