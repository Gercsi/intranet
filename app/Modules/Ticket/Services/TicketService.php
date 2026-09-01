<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Services;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Database\Connection;
use Intranet\Modules\Ticket\DTO\TicketInput;
use Intranet\Modules\Ticket\Entities\Ticket;
use Intranet\Modules\Ticket\Exceptions\TicketAccessDenied;
use Intranet\Modules\Ticket\Exceptions\TicketValidationException;
use Intranet\Modules\Ticket\Policies\TicketPolicy;
use Intranet\Modules\Ticket\Repositories\TicketConfigRepository;
use Intranet\Modules\Ticket\Repositories\TicketEventRepository;
use Intranet\Modules\Ticket\Repositories\TicketRepository;
use RuntimeException;

final class TicketService
{
    public function __construct(
        private readonly Connection $connection,private readonly TicketRepository $tickets,private readonly TicketConfigRepository $config,
        private readonly DynamicFieldService $fields,private readonly TicketSlaService $sla,private readonly TicketPolicy $policy,
        private readonly TicketEventRepository $events,private readonly AuditLogger $audit,private readonly AuthContext $auth,
    ) {
    }

    /** @param array<string,mixed> $auditContext */
    public function create(TicketInput $input,array $auditContext=[]): int
    {
        $actor=$this->actor();$errors=[];
        if(!$this->policy->canCreate($input->requesterUserId,$input->requesterOrganizationalUnitId)){throw new TicketAccessDenied('ticket.create denied');}
        if(mb_strlen(trim($input->title))<5||mb_strlen($input->title)>255){$errors['title'][]='A cím 5–255 karakter legyen.';}
        if(mb_strlen(trim($input->description))<10){$errors['description'][]='A leírás legalább 10 karakter legyen.';}
        if(!in_array($input->visibility,['normal','restricted'],true)){$errors['visibility'][]='Érvénytelen láthatóság.';}
        if(!$this->requesterMembership($input->requesterUserId,$input->requesterOrganizationalUnitId)){$errors['requester_organizational_unit_id'][]='Az igénylő nem tagja a kiválasztott szervezeti egységnek.';}
        $category=$this->config->category($input->categoryId);
        if($category===null||(int)$category['is_active']!==1){$errors['category_id'][]='Érvénytelen kategória.';}
        if($input->subcategoryId!==null&&!$this->config->subcategoryBelongsTo($input->subcategoryId,$input->categoryId)){$errors['subcategory_id'][]='A kiválasztott alkategória nem tartozik a megadott kategóriához.';}
        if($errors!==[]){throw new TicketValidationException($errors);}
        $validated=$this->fields->validate($input->categoryId,$input->subcategoryId,$input->fieldValues);
        $route=$this->config->routing($input->categoryId,$input->subcategoryId,$input->requesterOrganizationalUnitId,$input->requestedDestinationOrganizationalUnitId,$input->priorityId);
        $destination=(int)($route['destination_organizational_unit_id']??$category['owner_organizational_unit_id']);
        $queue=isset($route['queue_id'])?(int)$route['queue_id']:$this->defaultQueue($destination);
        if($input->visibility==='restricted'&&!$this->queueSupportsRestricted($queue)){throw new TicketValidationException(['visibility'=>['A kiválasztott szolgáltatás queue-ja nem kezel érzékeny ticketet.']]);}
        $priority=(int)($route['default_priority_id']??$input->priorityId??$this->idByCode('ticket_priorities','normal'));
        $assignee=isset($route['default_assignee_user_id'])?(int)$route['default_assignee_user_id']:null;
        if($assignee!==null&&!$this->isQueueAgent($queue,$assignee)){$assignee=null;}
        $status=$this->idByCode('ticket_statuses',$assignee===null?'open':'assigned');
        $workflow=(int)($category['default_workflow_id']??$this->defaultWorkflow());
        return $this->connection->transaction(function()use($input,$actor,$auditContext,$validated,$route,$destination,$queue,$priority,$assignee,$status,$workflow):int{
            $correlation=$this->events->correlationId();
            $publicId=$this->tickets->nextPublicId($destination);
            $id=$this->tickets->create(['public_id'=>$publicId,'title'=>trim($input->title),'description'=>trim($input->description),'creator'=>$actor,'requester'=>$input->requesterUserId,'requester_org'=>$input->requesterOrganizationalUnitId,'destination_org'=>$destination,'queue'=>$queue,'assignee'=>$assignee,'category'=>$input->categoryId,'subcategory'=>$input->subcategoryId,'priority'=>$priority,'status'=>$status,'workflow'=>$workflow,'template'=>$validated['template_id'],'visibility'=>$input->visibility,'due_at'=>null]);
            $this->fields->store($id,$validated['fields'],$validated['values']);
            $snapshot=$this->sla->createSnapshot($id,$destination,$input->categoryId,$priority,isset($route['sla_policy_id'])?(int)$route['sla_policy_id']:null);
            if($snapshot!==null){$this->tickets->updateFields($id,['due_at'=>$snapshot['resolution_due_at']]);}
            $this->tickets->history($id,$actor,'ticket_created',new:['public_id'=>$publicId,'queue_id'=>$queue,'assignee_user_id'=>$assignee]);
            $this->events->outbox('ticket.created',$id,['public_id'=>$publicId,'requester_user_id'=>$input->requesterUserId,'queue_id'=>$queue,'actor_user_id'=>$actor],$correlation);
            if($assignee!==null){$this->events->outbox('ticket.assigned',$id,['assignee_user_id'=>$assignee,'actor_user_id'=>$actor],$correlation);}
            $this->audit->record('ticket.created',$actor,'ticket',(string)$id,newValues:['public_id'=>$publicId,'visibility'=>$input->visibility,'destination_org'=>$destination],metadata:$auditContext);
            return$id;
        });
    }

    /** @param array<string,mixed> $auditContext */
    public function comment(int $ticketId,string $body,bool $internal,array $auditContext=[]): int
    {
        $actor=$this->actor();$ticket=$this->requireTicket($ticketId);
        if($internal?!$this->policy->canInternalNote($ticket):!$this->policy->canComment($ticket)){throw new TicketAccessDenied('ticket.comment denied');}
        $body=trim($body);if($body===''||mb_strlen($body)>20000){throw new TicketValidationException(['comment'=>['A komment kötelező, legfeljebb 20 000 karakter.']]);}
        return$this->connection->transaction(function()use($ticket,$actor,$body,$internal,$auditContext):int{
            $id=$this->tickets->addComment($ticket->id,$actor,$internal?'internal':'public',$body);
            if(!$internal&&$actor!==$ticket->requesterUserId){$this->sla->firstResponse($ticket->id);}
            $event=$internal?'ticket.internal_note_added':'ticket.public_comment_added';$this->events->outbox($event,$ticket->id,['comment_id'=>$id,'actor_user_id'=>$actor,'comment'=>$internal?'':$body]);
            $this->audit->record($event,$actor,'ticket',(string)$ticket->id,newValues:['comment_id'=>$id],metadata:$auditContext);
            return$id;
        });
    }

    /** @param array<string,mixed> $auditContext */
    public function assign(int $ticketId,int $assigneeUserId,array $auditContext=[]): void
    {
        $actor=$this->actor();$ticket=$this->requireTicket($ticketId);$reassign=$ticket->assigneeUserId!==null;
        if(!$this->policy->canAssign($ticket,$reassign)){throw new TicketAccessDenied('ticket.assign denied');}
        if(!$this->isQueueAgent($ticket->queueId,$assigneeUserId)){throw new TicketValidationException(['assignee_user_id'=>['A felelős nem aktív ügyintézője ennek a queue-nak.']]);}
        $this->connection->transaction(function()use($ticket,$actor,$assigneeUserId,$reassign,$auditContext):void{
            $fields=['assignee_user_id'=>$assigneeUserId];if($ticket->statusCode==='open'){$fields['status_id']=$this->idByCode('ticket_statuses','assigned');}
            $this->tickets->updateFields($ticket->id,$fields,$ticket->version);$event=$reassign?'ticket_reassigned':'ticket_assigned';
            $this->tickets->history($ticket->id,$actor,$event,'assignee_user_id',['id'=>$ticket->assigneeUserId],['id'=>$assigneeUserId]);
            $this->events->outbox($reassign?'ticket.reassigned':'ticket.assigned',$ticket->id,['old_assignee_user_id'=>$ticket->assigneeUserId,'assignee_user_id'=>$assigneeUserId]);
            $this->audit->record($reassign?'ticket.reassigned':'ticket.assigned',$actor,'ticket',(string)$ticket->id,oldValues:['assignee_user_id'=>$ticket->assigneeUserId],newValues:['assignee_user_id'=>$assigneeUserId],metadata:$auditContext);
        });
    }

    /** @param array<string,mixed> $auditContext */
    public function changePriority(int $ticketId,int $priorityId,array $auditContext=[]): void
    {
        $actor=$this->actor();$ticket=$this->requireTicket($ticketId);if(!$this->policy->canChangePriority($ticket)){throw new TicketAccessDenied('ticket.change_priority denied');}if(!$this->activeId('ticket_priorities',$priorityId)){throw new TicketValidationException(['priority_id'=>['Érvénytelen prioritás.']]);}
        $this->connection->transaction(function()use($ticket,$actor,$priorityId,$auditContext):void{$this->tickets->updateFields($ticket->id,['priority_id'=>$priorityId],$ticket->version);$this->tickets->history($ticket->id,$actor,'priority_changed','priority_id',['id'=>$ticket->priorityId],['id'=>$priorityId]);$this->audit->record('ticket.priority_changed',$actor,'ticket',(string)$ticket->id,oldValues:['priority_id'=>$ticket->priorityId],newValues:['priority_id'=>$priorityId],metadata:$auditContext);});
    }

    /** @param array<string,mixed> $auditContext */
    public function transition(int $ticketId,int $toStatusId,?int $waitingReasonId,?string $comment,array $auditContext=[]): void
    {
        $actor=$this->actor();$ticket=$this->requireTicket($ticketId);$transition=$this->config->transition($ticket->workflowId,$ticket->statusId,$toStatusId);if($transition===null){throw new TicketValidationException(['status'=>['Nem engedélyezett státuszátmenet.']]);}
        $requester=$this->policy->isRequester($ticket);$allowed=$requester?((bool)$transition['requester_allowed']&&$this->policy->canRequesterTransition($ticket,(string)$transition['permission_code'])):$this->policy->canActAsAgent($ticket,(string)$transition['permission_code']);
        if(!$allowed){throw new TicketAccessDenied('ticket transition denied');}
        $comment=trim((string)$comment);if((bool)$transition['requires_comment']&&$comment===''){throw new TicketValidationException(['comment'=>['Ehhez a státuszváltáshoz komment szükséges.']]);}
        $reason=null;if((string)$transition['to_code']==='waiting'){$reason=$this->waitingReason($waitingReasonId);if($reason===null){throw new TicketValidationException(['waiting_reason_id'=>['Várakozási ok szükséges.']]);}}
        $this->connection->transaction(function()use($ticket,$actor,$transition,$toStatusId,$reason,$comment,$auditContext):void{
            $correlation=$this->events->correlationId();
            $to=(string)$transition['to_code'];$fields=['status_id'=>$toStatusId,'waiting_reason_id'=>$to==='waiting'?(int)$reason['id']:null];
            if($to==='resolved'){$fields['resolved_at']=gmdate('Y-m-d H:i:s');}
            if($to==='closed'){$fields['closed_at']=gmdate('Y-m-d H:i:s');}
            if(in_array($to,['open','in_progress'],true)){$fields['resolved_at']=null;$fields['closed_at']=null;}
            $this->tickets->updateFields($ticket->id,$fields,$ticket->version);
            if($ticket->statusCode==='waiting'&&$to!=='waiting'){$this->sla->resume($ticket->id);}if($to==='waiting'){$this->sla->pause($ticket->id,$reason);}if($to==='resolved'){$this->sla->resolved($ticket->id);}
            $this->tickets->history($ticket->id,$actor,$to==='in_progress'&&in_array($ticket->statusCode,['resolved','closed'],true)?'ticket_reopened':'status_changed','status',['id'=>$ticket->statusId,'code'=>$ticket->statusCode,'name'=>$ticket->statusName],['id'=>$toStatusId,'code'=>$to,'name'=>$transition['to_name'],'waiting_reason_id'=>$reason['id']??null]);
            if($comment!==''){$this->tickets->addComment($ticket->id,$actor,'public',$comment);}
            $event=match($to){'waiting'=>'ticket.status_changed','resolved'=>'ticket.resolved','closed'=>'ticket.closed','in_progress'=>in_array($ticket->statusCode,['resolved','closed'],true)?'ticket.reopened':'ticket.status_changed',default=>'ticket.status_changed'};$this->events->outbox($event,$ticket->id,['from'=>$ticket->statusCode,'to'=>$to,'comment'=>$comment,'actor_user_id'=>$actor],$correlation);
            $this->audit->record('ticket.status_changed',$actor,'ticket',(string)$ticket->id,oldValues:['status'=>$ticket->statusCode],newValues:['status'=>$to,'waiting_reason_id'=>$reason['id']??null],metadata:$auditContext);
        });
    }

    /** @param array<string,mixed> $auditContext */
    public function cancel(int $ticketId,string $reason,array $auditContext=[]): void
    {
        $actor=$this->actor();$ticket=$this->requireTicket($ticketId);if(!$this->policy->canCancel($ticket)){throw new TicketAccessDenied('ticket.cancel denied');}$reason=trim($reason);if($reason===''){throw new TicketValidationException(['reason'=>['A visszavonás indoklása kötelező.']]);}
        $this->connection->transaction(function()use($ticket,$actor,$reason,$auditContext):void{$status=$this->idByCode('ticket_statuses','cancelled');$this->tickets->updateFields($ticket->id,['status_id'=>$status,'cancelled_at'=>gmdate('Y-m-d H:i:s'),'cancelled_by_user_id'=>$actor,'waiting_reason_id'=>null],$ticket->version);if($ticket->statusCode==='waiting'){$this->sla->resume($ticket->id);}$this->tickets->addComment($ticket->id,$actor,'public',$reason);$this->tickets->history($ticket->id,$actor,'ticket_cancelled','status',['code'=>$ticket->statusCode],['code'=>'cancelled']);$this->events->outbox('ticket.cancelled',$ticket->id);$this->audit->record('ticket.cancelled',$actor,'ticket',(string)$ticket->id,oldValues:['status'=>$ticket->statusCode],newValues:['status'=>'cancelled'],metadata:$auditContext);});
    }

    /** @param array<string,mixed> $auditContext */
    public function addWatcher(int $ticketId,int $userId,bool $outsideScopeConfirmed=false,array $auditContext=[]): void
    {
        $actor=$this->actor();$ticket=$this->requireTicket($ticketId);if(!$this->policy->canManageWatchers($ticket)){throw new TicketAccessDenied('ticket.manage_watchers denied');}
        $scope=$this->tickets->watcherScope($ticketId,$userId);if(($scope['status']??null)!=='active'){throw new TicketValidationException(['user_id'=>['Csak aktív felhasználó adható hozzá követőként.']]);}
        $outside=!(bool)($scope['inside_scope']??false);
        if($outside){if($ticket->visibility==='restricted'){throw new TicketAccessDenied('Restricted ticket outside watcher denied.');}if(!$this->policy->canShareWatcherOutsideScope($ticket)){throw new TicketAccessDenied('Outside-scope watcher denied.');}if(!$outsideScopeConfirmed){throw new TicketValidationException(['outside_scope_confirmation'=>['A kiválasztott felhasználó nem tartozik sem az igénylő, sem a megoldó szervezeti egységhez. A megosztást külön meg kell erősíteni.']]);}}
        if(!$this->tickets->addWatcher($ticketId,$userId)){throw new TicketValidationException(['user_id'=>['A felhasználó már követi ezt a ticketet.']]);}
        $this->tickets->history($ticketId,$actor,'watcher_added','watcher',new:['user_id'=>$userId,'outside_scope'=>$outside]);
        $metadata=$auditContext+['added_watcher_user_id'=>$userId,'requester_organization_id'=>$ticket->requesterOrganizationalUnitId,'resolver_organization_id'=>$ticket->destinationOrganizationalUnitId,'outside_scope'=>$outside,'timestamp'=>gmdate('c')];
        $this->audit->record($outside?'ticket.watcher_added_outside_scope':'ticket.watcher_added',$actor,'ticket',(string)$ticketId,newValues:['user_id'=>$userId],metadata:$metadata);
    }
    public function removeWatcher(int $ticketId,int $userId): void { $actor=$this->actor();$ticket=$this->requireTicket($ticketId);if(!$this->policy->canManageWatchers($ticket)){throw new TicketAccessDenied('ticket.manage_watchers denied');}$this->tickets->removeWatcher($ticketId,$userId);$this->tickets->history($ticketId,$actor,'watcher_removed','watcher',['user_id'=>$userId]);$this->audit->record('ticket.watcher_removed',$actor,'ticket',(string)$ticketId,oldValues:['user_id'=>$userId]); }

    public function addRelation(int $sourceId,int $targetId,string $type): void { $actor=$this->actor();$source=$this->requireTicket($sourceId);$target=$this->requireTicket($targetId);if(!$this->policy->canManageRelations($source)||!$this->policy->canView($target)){throw new TicketAccessDenied('ticket.manage_relations denied');}if(!in_array($type,['related_to','blocks','parent','duplicate'],true)||$sourceId===$targetId){throw new TicketValidationException(['relation'=>['Érvénytelen ticketkapcsolat.']]);}$id=$this->tickets->addRelation($sourceId,$targetId,$type,$actor);$this->tickets->history($sourceId,$actor,'relation_added','relation',new:['id'=>$id,'target_ticket_id'=>$targetId,'type'=>$type]);$this->audit->record('ticket.relation_added',$actor,'ticket',(string)$sourceId,newValues:['relation_id'=>$id,'target_ticket_id'=>$targetId,'type'=>$type]); }
    public function removeRelation(int $ticketId,int $relationId): void { $actor=$this->actor();$ticket=$this->requireTicket($ticketId);if(!$this->policy->canManageRelations($ticket)){throw new TicketAccessDenied('ticket.manage_relations denied');}$relation=$this->tickets->relation($relationId);if($relation===null||((int)$relation['source_ticket_id']!==$ticketId&&(int)$relation['target_ticket_id']!==$ticketId)){throw new TicketAccessDenied('Relation IDOR denied');}$this->tickets->removeRelation($relationId);$this->tickets->history($ticketId,$actor,'relation_removed','relation',['id'=>$relationId]);$this->audit->record('ticket.relation_removed',$actor,'ticket',(string)$ticketId,oldValues:['relation_id'=>$relationId]); }

    private function actor(): int { return$this->auth->id()??throw new TicketAccessDenied('Authentication required.'); }
    private function requireTicket(int $id): Ticket { return$this->tickets->find($id)??throw new RuntimeException('Ticket not found.'); }
    private function requesterMembership(int $user,int $org): bool { $q=$this->connection->pdo()->prepare('SELECT 1 FROM user_organizational_units WHERE user_id=:user AND organizational_unit_id=:org AND (valid_from IS NULL OR valid_from<=UTC_TIMESTAMP(6)) AND (valid_until IS NULL OR valid_until>UTC_TIMESTAMP(6)) LIMIT 1');$q->execute(compact('user','org'));return$q->fetchColumn()!==false; }
    private function defaultQueue(int $org): ?int { $q=$this->connection->pdo()->prepare('SELECT id FROM ticket_queues WHERE organizational_unit_id=:org AND is_active=1 ORDER BY id LIMIT 1');$q->execute(['org'=>$org]);$id=$q->fetchColumn();return$id===false?null:(int)$id; }
    private function defaultWorkflow(): int { $id=$this->connection->pdo()->query('SELECT id FROM ticket_workflows WHERE is_default=1 AND is_active=1 ORDER BY id LIMIT 1')->fetchColumn();return$id===false?throw new RuntimeException('Default workflow missing.'):(int)$id; }
    private function idByCode(string $table,string $code): int { if(!in_array($table,['ticket_priorities','ticket_statuses'],true)){throw new RuntimeException('Invalid lookup table.');}$q=$this->connection->pdo()->prepare("SELECT id FROM {$table} WHERE code=:code AND is_active=1 LIMIT 1");$q->execute(['code'=>$code]);$id=$q->fetchColumn();return$id===false?throw new RuntimeException('Ticket lookup missing: '.$code):(int)$id; }
    private function activeId(string $table,int $id): bool { if(!in_array($table,['ticket_priorities','ticket_statuses'],true)){return false;}$q=$this->connection->pdo()->prepare("SELECT 1 FROM {$table} WHERE id=:id AND is_active=1");$q->execute(['id'=>$id]);return$q->fetchColumn()!==false; }
    private function isQueueAgent(?int $queue,int $user): bool { if($queue===null){return false;}$q=$this->connection->pdo()->prepare('SELECT 1 FROM ticket_queue_agents qa INNER JOIN users u ON u.id=qa.user_id WHERE qa.queue_id=:queue AND qa.user_id=:user AND u.status=\'active\'');$q->execute(compact('queue','user'));return$q->fetchColumn()!==false; }
    private function queueSupportsRestricted(?int $queue): bool { if($queue===null){return false;}$q=$this->connection->pdo()->prepare('SELECT 1 FROM ticket_queues WHERE id=:queue AND is_active=1 AND is_restricted_capable=1');$q->execute(['queue'=>$queue]);return$q->fetchColumn()!==false; }
    /** @return array<string,mixed>|null */
    private function waitingReason(?int $id): ?array { if($id===null){return null;}$q=$this->connection->pdo()->prepare('SELECT * FROM ticket_waiting_reasons WHERE id=:id AND is_active=1');$q->execute(['id'=>$id]);$r=$q->fetch();return is_array($r)?$r:null; }
}
