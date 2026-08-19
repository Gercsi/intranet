<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Repositories;

use Intranet\Core\Database\Connection;

final class NewsReportRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return array<string, int|float> */
    public function summary(int $newsId): array
    {
        $query = $this->connection->pdo()->prepare(
            'SELECT COUNT(*) AS targeted, COUNT(nr2.user_id) AS readers, COUNT(na.user_id) AS acknowledged '
            . 'FROM news_recipients recipients '
            . 'LEFT JOIN news_reads nr2 ON nr2.news_id = recipients.news_id AND nr2.user_id = recipients.user_id '
            . 'LEFT JOIN news_acknowledgements na ON na.news_id = recipients.news_id AND na.user_id = recipients.user_id '
            . 'WHERE recipients.news_id = :news',
        );
        $query->execute(['news' => $newsId]);
        $row = $query->fetch() ?: ['targeted' => 0, 'readers' => 0, 'acknowledged' => 0];
        $targeted = (int) $row['targeted'];
        $readers = (int) $row['readers'];
        $acknowledged = (int) $row['acknowledged'];
        return [
            'targeted' => $targeted, 'readers' => $readers, 'acknowledged' => $acknowledged,
            'read_rate' => $targeted === 0 ? 0.0 : round($readers * 100 / $targeted, 1),
            'acknowledgement_rate' => $targeted === 0 ? 0.0 : round($acknowledged * 100 / $targeted, 1),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function recipients(int $newsId, string $filter = 'all'): array
    {
        $sql = 'SELECT u.id, u.display_name, u.email, nr.targeting_reasons, read_event.first_read_at, read_event.last_read_at, ack.acknowledged_at '
            . 'FROM news_recipients nr INNER JOIN users u ON u.id = nr.user_id '
            . 'LEFT JOIN news_reads read_event ON read_event.news_id = nr.news_id AND read_event.user_id = nr.user_id '
            . 'LEFT JOIN news_acknowledgements ack ON ack.news_id = nr.news_id AND ack.user_id = nr.user_id '
            . 'WHERE nr.news_id = :news';
        $sql .= match ($filter) {
            'read' => ' AND read_event.user_id IS NOT NULL',
            'unread' => ' AND read_event.user_id IS NULL',
            'acknowledged' => ' AND ack.user_id IS NOT NULL',
            'unacknowledged' => ' AND ack.user_id IS NULL',
            default => '',
        };
        $sql .= ' ORDER BY u.display_name';
        $query = $this->connection->pdo()->prepare($sql);
        $query->execute(['news' => $newsId]);
        return $query->fetchAll();
    }
}
