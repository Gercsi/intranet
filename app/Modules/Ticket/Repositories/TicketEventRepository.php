<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Repositories;

use Intranet\Core\Database\Connection;

final class TicketEventRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @param array<string,mixed> $payload */
    public function outbox(string $eventType,int $ticketId,array $payload=[],?string $correlationId=null): void
    {
        $eventId=$this->uuid();$correlationId??=$eventId;
        $q=$this->connection->pdo()->prepare('INSERT INTO outbox_events(event_id,event_type,aggregate_type,aggregate_id,payload,occurred_at,available_at) VALUES (:event_id,:event_type,\'ticket\',:aggregate_id,:payload,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))');
        $q->execute(['event_id'=>$eventId,'event_type'=>$eventType,'aggregate_id'=>(string)$ticketId,'payload'=>json_encode($payload+['ticket_id'=>$ticketId,'correlation_id'=>$correlationId],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
        $this->inAppNotification($eventType,$ticketId,$payload);
    }

    public function correlationId(): string { return $this->uuid(); }

    /** @param array<string,mixed> $payload */
    private function inAppNotification(string $eventType,int $ticketId,array $payload): void
    {
        $q=$this->connection->pdo()->prepare("INSERT INTO notifications(type,source_type,source_id,translation_key,translation_parameters,priority,created_at) SELECT :type,'ticket',CAST(t.id AS CHAR),:translation,:parameters,IF(tp.code='critical','critical','normal'),UTC_TIMESTAMP(6) FROM tickets t INNER JOIN ticket_priorities tp ON tp.id=t.priority_id WHERE t.id=:ticket");
        $q->execute(['type'=>$eventType,'translation'=>$eventType,'parameters'=>json_encode($payload+['ticket_id'=>$ticketId],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'ticket'=>$ticketId]);if($q->rowCount()!==1){return;}$notification=(int)$this->connection->pdo()->lastInsertId();
        $recipients=$this->connection->pdo()->prepare('INSERT IGNORE INTO notification_recipients(notification_id,user_id,created_at) SELECT :notification,recipient.user_id,UTC_TIMESTAMP(6) FROM (SELECT requester_user_id user_id FROM tickets WHERE id=:ticket_requester UNION SELECT creator_user_id FROM tickets WHERE id=:ticket_creator UNION SELECT assignee_user_id FROM tickets WHERE id=:ticket_assignee AND assignee_user_id IS NOT NULL UNION SELECT w.user_id FROM ticket_watchers w INNER JOIN tickets t ON t.id=w.ticket_id WHERE w.ticket_id=:ticket_watch AND (w.user_id IN (t.requester_user_id,t.creator_user_id,t.assignee_user_id) OR EXISTS (SELECT 1 FROM ticket_explicit_access ea WHERE ea.ticket_id=t.id AND ea.user_id=w.user_id) OR EXISTS (SELECT 1 FROM ticket_queue_agents qa WHERE qa.queue_id=t.queue_id AND qa.user_id=w.user_id AND (t.visibility=\'normal\' OR qa.can_view_restricted=1 OR qa.is_manager=1)))) recipient');
        $recipients->execute(['notification'=>$notification,'ticket_requester'=>$ticketId,'ticket_creator'=>$ticketId,'ticket_assignee'=>$ticketId,'ticket_watch'=>$ticketId]);
    }

    private function uuid(): string { $b=random_bytes(16);$b[6]=chr((ord($b[6])&0x0f)|0x40);$b[8]=chr((ord($b[8])&0x3f)|0x80);$h=bin2hex($b);return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20); }
}
