<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Services;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Database\Connection;
use Intranet\Modules\Ticket\Repositories\TicketEventRepository;
use Intranet\Modules\Ticket\Repositories\TicketRepository;

final class TicketMaintenanceService
{
    public function __construct(private readonly Connection $connection,private readonly TicketRepository $tickets,private readonly BusinessCalendarService $calendars,private readonly TicketSlaService $sla,private readonly TicketEventRepository $events,private readonly AuditLogger $audit)
    {
    }
    /** @return array{sla_events:int,auto_closed:int} */
    public function run(): array { return['sla_events'=>$this->sla->monitor(),'auto_closed'=>$this->autoCloseResolved()]; }
    private function autoCloseResolved(): int
    {
        $rows=$this->connection->pdo()->query("SELECT t.id,t.resolved_at,w.auto_close_resolved_business_days,COALESCE(si.business_calendar_id,(SELECT id FROM business_calendars WHERE is_default=1 ORDER BY id LIMIT 1)) calendar_id FROM tickets t INNER JOIN ticket_statuses ts ON ts.id=t.status_id INNER JOIN ticket_workflows w ON w.id=t.workflow_id LEFT JOIN ticket_sla_instances si ON si.ticket_id=t.id WHERE ts.code='resolved' AND t.resolved_at IS NOT NULL AND w.auto_close_resolved_business_days IS NOT NULL")->fetchAll();$closed=0;$closedStatus=(int)$this->connection->pdo()->query("SELECT id FROM ticket_statuses WHERE code='closed'")->fetchColumn();
        foreach($rows as $row){if($row['calendar_id']===null){continue;}$deadline=$this->calendars->addMinutes((int)$row['calendar_id'],(string)$row['resolved_at'],(int)$row['auto_close_resolved_business_days']*480);if(strtotime($deadline.' UTC')>time()){continue;}$this->connection->transaction(function()use($row,$closedStatus):void{$id=(int)$row['id'];$this->tickets->updateFields($id,['status_id'=>$closedStatus,'closed_at'=>gmdate('Y-m-d H:i:s')]);$this->tickets->history($id,null,'ticket_auto_closed','status',['code'=>'resolved'],['code'=>'closed']);$this->events->outbox('ticket.closed',$id,['automatic'=>true]);$this->audit->record('ticket.auto_closed',null,'ticket',(string)$id,newValues:['status'=>'closed']);});$closed++;}return$closed;
    }
}
