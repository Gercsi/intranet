<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Repositories;

use Intranet\Core\Database\Connection;

final class NotificationRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }
    /** @return list<array<string,mixed>> */
    public function forUser(int $userId): array { $q=$this->connection->pdo()->prepare("SELECT n.*,nr.seen_at,nr.read_at,IF(n.source_type='ticket',CAST(n.source_id AS UNSIGNED),NULL) ticket_id,IF(n.source_type='event',CAST(n.source_id AS UNSIGNED),NULL) event_id FROM notification_recipients nr INNER JOIN notifications n ON n.id=nr.notification_id WHERE nr.user_id=:user ORDER BY n.created_at DESC LIMIT 100");$q->execute(['user'=>$userId]);return$q->fetchAll(); }
    public function unreadCount(int $userId): int { $q=$this->connection->pdo()->prepare('SELECT COUNT(*) FROM notification_recipients WHERE user_id=:user AND read_at IS NULL');$q->execute(['user'=>$userId]);return(int)$q->fetchColumn(); }
    public function markRead(int $notificationId,int $userId): void { $q=$this->connection->pdo()->prepare('UPDATE notification_recipients SET seen_at=COALESCE(seen_at,UTC_TIMESTAMP(6)),read_at=UTC_TIMESTAMP(6) WHERE notification_id=:notification AND user_id=:user');$q->execute(['notification'=>$notificationId,'user'=>$userId]); }
}
