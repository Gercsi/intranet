<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Repositories;

use Intranet\Core\Database\Connection;

final class TicketAccessRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function isQueueAgent(int $userId, ?int $queueId): bool
    {
        if ($queueId === null) { return false; }
        $q=$this->connection->pdo()->prepare('SELECT 1 FROM ticket_queue_agents WHERE queue_id=:queue AND user_id=:user LIMIT 1');$q->execute(['queue'=>$queueId,'user'=>$userId]);return $q->fetchColumn()!==false;
    }

    public function canQueueAgentViewRestricted(int $userId, ?int $queueId): bool
    {
        if ($queueId === null) { return false; }
        $q=$this->connection->pdo()->prepare('SELECT 1 FROM ticket_queue_agents WHERE queue_id=:queue AND user_id=:user AND (can_view_restricted=1 OR is_manager=1) LIMIT 1');$q->execute(['queue'=>$queueId,'user'=>$userId]);return $q->fetchColumn()!==false;
    }

    public function hasExplicitAccess(int $userId, int $ticketId): bool
    {
        $q=$this->connection->pdo()->prepare('SELECT 1 FROM ticket_explicit_access WHERE ticket_id=:ticket AND user_id=:user LIMIT 1');$q->execute(['ticket'=>$ticketId,'user'=>$userId]);return $q->fetchColumn()!==false;
    }

    public function isWatcher(int $userId, int $ticketId): bool
    {
        $q=$this->connection->pdo()->prepare('SELECT 1 FROM ticket_watchers WHERE ticket_id=:ticket AND user_id=:user LIMIT 1');$q->execute(['ticket'=>$ticketId,'user'=>$userId]);return $q->fetchColumn()!==false;
    }
}
