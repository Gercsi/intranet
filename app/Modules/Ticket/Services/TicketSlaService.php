<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Services;

use Intranet\Core\Database\Connection;
use Intranet\Modules\Ticket\Repositories\TicketEventRepository;

final class TicketSlaService
{
    public function __construct(private readonly Connection $connection,private readonly BusinessCalendarService $calendars,private readonly TicketEventRepository $events)
    {
    }

    public function createSnapshot(int $ticketId,int $destinationOrgId,int $categoryId,int $priorityId,?int $forcedPolicyId=null,string $createdAt='now'): ?array
    {
        $sql='SELECT sp.*,st.response_minutes,st.resolution_minutes FROM ticket_sla_policies sp INNER JOIN ticket_sla_targets st ON st.policy_id=sp.id AND st.priority_id=:priority WHERE sp.is_active=1 AND (sp.destination_organizational_unit_id IS NULL OR sp.destination_organizational_unit_id=:destination) AND (sp.category_id IS NULL OR sp.category_id=:category)';
        $params=['priority'=>$priorityId,'destination'=>$destinationOrgId,'category'=>$categoryId];
        if($forcedPolicyId!==null){$sql.=' AND sp.id=:forced';$params['forced']=$forcedPolicyId;}
        $q=$this->connection->pdo()->prepare($sql.' ORDER BY sp.priority_order,(sp.category_id IS NOT NULL) DESC,(sp.destination_organizational_unit_id IS NOT NULL) DESC LIMIT 1');$q->execute($params);$policy=$q->fetch();if(!is_array($policy)){return null;}
        $start=$createdAt==='now'?gmdate('Y-m-d H:i:s'):$createdAt;$response=$this->calendars->addMinutes((int)$policy['business_calendar_id'],$start,(int)$policy['response_minutes']);$resolution=$this->calendars->addMinutes((int)$policy['business_calendar_id'],$start,(int)$policy['resolution_minutes']);
        $q=$this->connection->pdo()->prepare('INSERT INTO ticket_sla_instances(ticket_id,policy_id,business_calendar_id,response_target_minutes,resolution_target_minutes,response_due_at,resolution_due_at,created_at) VALUES (:ticket,:policy,:calendar,:response_target,:resolution_target,:response_due,:resolution_due,UTC_TIMESTAMP(6))');
        $q->execute(['ticket'=>$ticketId,'policy'=>$policy['id'],'calendar'=>$policy['business_calendar_id'],'response_target'=>$policy['response_minutes'],'resolution_target'=>$policy['resolution_minutes'],'response_due'=>$response,'resolution_due'=>$resolution]);
        return ['policy_id'=>(int)$policy['id'],'response_due_at'=>$response,'resolution_due_at'=>$resolution];
    }

    public function firstResponse(int $ticketId): void { $q=$this->connection->pdo()->prepare('UPDATE ticket_sla_instances SET first_response_at=COALESCE(first_response_at,UTC_TIMESTAMP(6)) WHERE ticket_id=:ticket');$q->execute(['ticket'=>$ticketId]); }
    public function resolved(int $ticketId): void { $q=$this->connection->pdo()->prepare('UPDATE ticket_sla_instances SET resolved_at=COALESCE(resolved_at,UTC_TIMESTAMP(6)) WHERE ticket_id=:ticket');$q->execute(['ticket'=>$ticketId]); }

    /** @param array<string,mixed> $reason */
    public function pause(int $ticketId,array $reason): void
    {
        $response=(bool)$reason['pauses_response_sla'];$resolution=(bool)$reason['pauses_resolution_sla'];if(!$response&&!$resolution){return;}
        $q=$this->connection->pdo()->prepare('INSERT INTO ticket_sla_pause_periods(ticket_id,waiting_reason_id,pauses_response_sla,pauses_resolution_sla,started_at) VALUES (:ticket,:reason,:response,:resolution,UTC_TIMESTAMP(6))');$q->execute(['ticket'=>$ticketId,'reason'=>$reason['id'],'response'=>$response?1:0,'resolution'=>$resolution?1:0]);
        $q=$this->connection->pdo()->prepare('UPDATE ticket_sla_instances SET response_paused_at=IF(:response=1,UTC_TIMESTAMP(6),response_paused_at),resolution_paused_at=IF(:resolution=1,UTC_TIMESTAMP(6),resolution_paused_at),paused_at=UTC_TIMESTAMP(6) WHERE ticket_id=:ticket');$q->execute(['response'=>$response?1:0,'resolution'=>$resolution?1:0,'ticket'=>$ticketId]);
    }

    public function resume(int $ticketId): void
    {
        $q=$this->connection->pdo()->prepare('SELECT * FROM ticket_sla_instances WHERE ticket_id=:ticket FOR UPDATE');$q->execute(['ticket'=>$ticketId]);$sla=$q->fetch();if(!is_array($sla)){return;}$now=time();$rsec=$sla['response_paused_at']===null?0:max(0,$now-strtotime((string)$sla['response_paused_at'].' UTC'));$xsec=$sla['resolution_paused_at']===null?0:max(0,$now-strtotime((string)$sla['resolution_paused_at'].' UTC'));
        $q=$this->connection->pdo()->prepare('UPDATE ticket_sla_instances SET response_due_at=DATE_ADD(response_due_at,INTERVAL :rsec SECOND),resolution_due_at=DATE_ADD(resolution_due_at,INTERVAL :xsec SECOND),response_pause_seconds=response_pause_seconds+:rsec2,resolution_pause_seconds=resolution_pause_seconds+:xsec2,accumulated_pause_seconds=accumulated_pause_seconds+GREATEST(:rsec3,:xsec3),response_paused_at=NULL,resolution_paused_at=NULL,paused_at=NULL WHERE ticket_id=:ticket');$q->execute(['rsec'=>$rsec,'xsec'=>$xsec,'rsec2'=>$rsec,'xsec2'=>$xsec,'rsec3'=>$rsec,'xsec3'=>$xsec,'ticket'=>$ticketId]);
        $q=$this->connection->pdo()->prepare('UPDATE ticket_sla_pause_periods SET ended_at=UTC_TIMESTAMP(6) WHERE ticket_id=:ticket AND ended_at IS NULL');$q->execute(['ticket'=>$ticketId]);
    }

    public function monitor(int $limit=250): int
    {
        $rows=$this->connection->pdo()->query('SELECT si.*,sp.warning_percent FROM ticket_sla_instances si INNER JOIN ticket_sla_policies sp ON sp.id=si.policy_id INNER JOIN tickets t ON t.id=si.ticket_id INNER JOIN ticket_statuses ts ON ts.id=t.status_id WHERE ts.code NOT IN (\'closed\',\'cancelled\') ORDER BY LEAST(si.response_due_at,si.resolution_due_at) LIMIT '.max(1,min($limit,1000)))->fetchAll();$events=0;$now=time();
        foreach($rows as $row){$ticket=(int)$row['ticket_id'];
            if($row['first_response_at']===null&&$row['response_paused_at']===null){$events+=$this->checkDeadline($ticket,$row,'response',$now);}
            if($row['resolved_at']===null&&$row['resolution_paused_at']===null){$events+=$this->checkDeadline($ticket,$row,'resolution',$now);}
        }return$events;
    }

    /** @param array<string,mixed> $row */
    private function checkDeadline(int $ticket,array $row,string $kind,int $now): int
    {
        $due=strtotime((string)$row[$kind.'_due_at'].' UTC');$target=(int)$row[$kind.'_target_minutes']*60;$warning=$due-(int)round($target*(100-(int)$row['warning_percent'])/100);$warningColumn=$kind.'_warning_emitted_at';$breachColumn=$kind.'_breached_at';
        if($now>=$due&&$row[$breachColumn]===null){$this->mark($ticket,$breachColumn);$this->mark($ticket,$warningColumn);$this->events->outbox('ticket.sla_'.$kind.'_breached',$ticket,['sla'=>$kind]);return 1;}
        if($now>=$warning&&$row[$warningColumn]===null){$this->mark($ticket,$warningColumn);$this->events->outbox('ticket.sla_'.$kind.'_warning',$ticket,['sla'=>$kind]);return 1;}
        return 0;
    }
    private function mark(int $ticket,string $column): void { if(!in_array($column,['response_warning_emitted_at','resolution_warning_emitted_at','response_breached_at','resolution_breached_at'],true)){return;}$q=$this->connection->pdo()->prepare("UPDATE ticket_sla_instances SET {$column}=UTC_TIMESTAMP(6) WHERE ticket_id=:ticket AND {$column} IS NULL");$q->execute(['ticket'=>$ticket]); }
}
