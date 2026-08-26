<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Repositories;

use Intranet\Core\Database\Connection;
use Intranet\Modules\Ticket\Entities\Ticket;
use PDO;
use RuntimeException;

final class TicketRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        $query=$this->connection->pdo()->prepare(
            'INSERT INTO tickets (public_id,title,description,creator_user_id,requester_user_id,requester_organizational_unit_id,destination_organizational_unit_id,queue_id,assignee_user_id,category_id,subcategory_id,priority_id,status_id,workflow_id,form_template_id,visibility,due_at,created_at,updated_at) '
            . 'VALUES (:public_id,:title,:description,:creator,:requester,:requester_org,:destination_org,:queue,:assignee,:category,:subcategory,:priority,:status,:workflow,:template,:visibility,:due_at,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))'
        );
        $query->execute($data);
        return (int)$this->connection->pdo()->lastInsertId();
    }

    public function nextPublicId(int $organizationalUnitId): string
    {
        $pdo=$this->connection->pdo();
        $year=(int)gmdate('Y');
        $q=$pdo->prepare('INSERT INTO ticket_sequences (organizational_unit_id,sequence_year,last_value,updated_at) VALUES (:org,:year,1,UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE last_value=last_value+1,updated_at=UTC_TIMESTAMP(6)');
        $q->execute(['org'=>$organizationalUnitId,'year'=>$year]);
        $q=$pdo->prepare('SELECT ts.last_value,COALESCE(NULLIF(ou.ticket_prefix,\'\'),\'TKT\') prefix FROM ticket_sequences ts INNER JOIN organizational_units ou ON ou.id=ts.organizational_unit_id WHERE ts.organizational_unit_id=:org AND ts.sequence_year=:year FOR UPDATE');
        $q->execute(['org'=>$organizationalUnitId,'year'=>$year]);
        $row=$q->fetch() ?: throw new RuntimeException('Ticket sequence unavailable.');
        return strtoupper((string)$row['prefix']).'-'.$year.'-'.str_pad((string)$row['last_value'],6,'0',STR_PAD_LEFT);
    }

    public function find(int $id): ?Ticket
    {
        $q=$this->connection->pdo()->prepare($this->selectSql().' WHERE t.id=:id LIMIT 1');$q->execute(['id'=>$id]);$row=$q->fetch();return is_array($row)?Ticket::fromRow($row):null;
    }

    public function findByPublicId(string $publicId): ?Ticket
    {
        $q=$this->connection->pdo()->prepare($this->selectSql().' WHERE t.public_id=:public LIMIT 1');$q->execute(['public'=>$publicId]);$row=$q->fetch();return is_array($row)?Ticket::fromRow($row):null;
    }

    /** @param array<string, mixed> $filters @return list<array<string, mixed>> */
    public function listForUser(int $userId, string $view, array $filters, int $limit=100): array
    {
        $sql=$this->selectSql().' WHERE '.$this->visibilitySql($userId);
        $params=[];
        $uid=(int)$userId;
        $sql.=match($view){
            'requester'=>' AND t.requester_user_id='.$uid,
            'created'=>' AND t.creator_user_id='.$uid,
            'watched'=>' AND EXISTS (SELECT 1 FROM ticket_watchers vw WHERE vw.ticket_id=t.id AND vw.user_id='.$uid.')',
            'assigned'=>' AND t.assignee_user_id='.$uid,
            'queue'=>' AND EXISTS (SELECT 1 FROM ticket_queue_agents vq WHERE vq.queue_id=t.queue_id AND vq.user_id='.$uid.')',
            'unassigned'=>' AND t.assignee_user_id IS NULL AND EXISTS (SELECT 1 FROM ticket_queue_agents vu WHERE vu.queue_id=t.queue_id AND vu.user_id='.$uid.')',
            'waiting'=>" AND ts.code='waiting'",
            'breached'=>' AND EXISTS (SELECT 1 FROM ticket_sla_instances vsi WHERE vsi.ticket_id=t.id AND (vsi.response_breached_at IS NOT NULL OR vsi.resolution_breached_at IS NOT NULL))',
            'critical'=>" AND tp.code='critical'",
            default=>'',
        };
        $map=['status_id'=>'t.status_id','priority_id'=>'t.priority_id','category_id'=>'t.category_id','subcategory_id'=>'t.subcategory_id','requester_user_id'=>'t.requester_user_id','destination_organizational_unit_id'=>'t.destination_organizational_unit_id','assignee_user_id'=>'t.assignee_user_id'];
        foreach($map as $key=>$column){if(($filters[$key]??'')!==''){$sql.=" AND {$column}=:{$key}";$params[$key]=(int)$filters[$key];}}
        if(($filters['public_id']??'')!==''){$sql.=' AND t.public_id LIKE :public_id';$params['public_id']='%'.$this->escapeLike((string)$filters['public_id']).'%';}
        if(($filters['query']??'')!==''){$sql.=' AND (t.title LIKE :search OR t.description LIKE :search)';$params['search']='%'.$this->escapeLike((string)$filters['query']).'%';}
        if(($filters['created_from']??'')!==''){$sql.=' AND t.created_at>=:created_from';$params['created_from']=$filters['created_from'];}
        if(($filters['created_to']??'')!==''){$sql.=' AND t.created_at<DATE_ADD(:created_to,INTERVAL 1 DAY)';$params['created_to']=$filters['created_to'];}
        if(($filters['sla']??'')==='breached'){$sql.=' AND EXISTS (SELECT 1 FROM ticket_sla_instances sf WHERE sf.ticket_id=t.id AND (sf.response_breached_at IS NOT NULL OR sf.resolution_breached_at IS NOT NULL))';}
        if(($filters['sla']??'')==='warning'){$sql.=' AND EXISTS (SELECT 1 FROM ticket_sla_instances sf WHERE sf.ticket_id=t.id AND (sf.response_warning_emitted_at IS NOT NULL OR sf.resolution_warning_emitted_at IS NOT NULL))';}
        $sql.=' ORDER BY t.updated_at DESC,t.id DESC LIMIT '.max(1,min($limit,250));
        $q=$this->connection->pdo()->prepare($sql);$q->execute($params);return $q->fetchAll();
    }

    /** @param array<string,mixed> $fields */
    public function updateFields(int $id,array $fields,?int $expectedVersion=null): void
    {
        $allowed=['assignee_user_id','queue_id','destination_organizational_unit_id','priority_id','status_id','waiting_reason_id','due_at','resolved_at','closed_at','cancelled_at','cancelled_by_user_id'];
        $sets=[];$params=['id'=>$id];
        foreach($fields as $key=>$value){if(!in_array($key,$allowed,true)){throw new RuntimeException('Unsupported ticket field.');}$sets[]=$key.'=:'.$key;$params[$key]=$value;}
        $sets[]='version=version+1';$sets[]='updated_at=UTC_TIMESTAMP(6)';
        $sql='UPDATE tickets SET '.implode(',',$sets).' WHERE id=:id';
        if($expectedVersion!==null){$sql.=' AND version=:version';$params['version']=$expectedVersion;}
        $q=$this->connection->pdo()->prepare($sql);$q->execute($params);
        if($expectedVersion!==null&&$q->rowCount()!==1){throw new RuntimeException('Ticket was changed by another request.');}
    }

    /** @param array<string,mixed> $old @param array<string,mixed> $new */
    public function history(int $ticketId,?int $actor,string $event,?string $field=null,array $old=[],array $new=[]): void
    {
        $q=$this->connection->pdo()->prepare('INSERT INTO ticket_history (ticket_id,actor_user_id,event_type,field_name,old_value,new_value,occurred_at) VALUES (:ticket,:actor,:event,:field,:old,:new,UTC_TIMESTAMP(6))');
        $q->execute(['ticket'=>$ticketId,'actor'=>$actor,'event'=>$event,'field'=>$field,'old'=>$old===[]?null:json_encode($old,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'new'=>$new===[]?null:json_encode($new,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
    }

    /** @return list<array<string,mixed>> */
    public function timeline(int $ticketId,bool $includeInternal): array
    {
        $history=$this->connection->pdo()->prepare("SELECT h.id,'history' item_type,h.event_type,h.field_name,h.old_value,h.new_value,h.occurred_at,h.actor_user_id,u.display_name actor_name,NULL body,NULL visibility FROM ticket_history h LEFT JOIN users u ON u.id=h.actor_user_id WHERE h.ticket_id=:ticket");$history->execute(['ticket'=>$ticketId]);$items=$history->fetchAll();
        $sql="SELECT c.id,'comment' item_type,IF(c.visibility='internal','internal_note','public_comment') event_type,NULL field_name,NULL old_value,NULL new_value,c.created_at occurred_at,c.author_user_id actor_user_id,u.display_name actor_name,c.body,c.visibility FROM ticket_comments c INNER JOIN users u ON u.id=c.author_user_id WHERE c.ticket_id=:ticket AND c.deleted_at IS NULL".($includeInternal?'':" AND c.visibility='public'");
        $comments=$this->connection->pdo()->prepare($sql);$comments->execute(['ticket'=>$ticketId]);$items=array_merge($items,$comments->fetchAll());
        usort($items,static fn(array $a,array $b):int=>strcmp((string)$a['occurred_at'],(string)$b['occurred_at']));return $items;
    }

    public function addComment(int $ticketId,int $actor,string $visibility,string $body): int
    {
        $q=$this->connection->pdo()->prepare('INSERT INTO ticket_comments (ticket_id,author_user_id,visibility,body,created_at) VALUES (:ticket,:actor,:visibility,:body,UTC_TIMESTAMP(6))');$q->execute(['ticket'=>$ticketId,'actor'=>$actor,'visibility'=>$visibility,'body'=>$body]);return(int)$this->connection->pdo()->lastInsertId();
    }

    public function addWatcher(int $ticketId,int $userId): bool { $q=$this->connection->pdo()->prepare('INSERT IGNORE INTO ticket_watchers(ticket_id,user_id,created_at) VALUES (:ticket,:user,UTC_TIMESTAMP(6))');$q->execute(['ticket'=>$ticketId,'user'=>$userId]);return$q->rowCount()===1; }
    public function removeWatcher(int $ticketId,int $userId): void { $q=$this->connection->pdo()->prepare('DELETE FROM ticket_watchers WHERE ticket_id=:ticket AND user_id=:user');$q->execute(['ticket'=>$ticketId,'user'=>$userId]); }
    /** @return list<array<string,mixed>> */
    public function watchers(int $ticketId): array { $q=$this->connection->pdo()->prepare('SELECT u.id,u.display_name,u.email FROM ticket_watchers w INNER JOIN users u ON u.id=w.user_id WHERE w.ticket_id=:ticket ORDER BY u.display_name');$q->execute(['ticket'=>$ticketId]);return$q->fetchAll(); }

    /** @return list<array<string,mixed>> */
    public function watcherCandidates(int $ticketId): array
    {
        $sql="SELECT u.id,u.display_name,u.email,EXISTS(SELECT 1 FROM user_organizational_units m INNER JOIN organizational_unit_closure c ON c.descendant_id=m.organizational_unit_id INNER JOIN tickets wt ON wt.id=:ticket_scope WHERE m.user_id=u.id AND c.ancestor_id IN (wt.requester_organizational_unit_id,wt.destination_organizational_unit_id) AND (m.valid_from IS NULL OR m.valid_from<=UTC_TIMESTAMP(6)) AND (m.valid_until IS NULL OR m.valid_until>UTC_TIMESTAMP(6))) inside_scope,EXISTS(SELECT 1 FROM ticket_watchers w WHERE w.ticket_id=:ticket_watch AND w.user_id=u.id) already_watching FROM users u WHERE u.status='active' ORDER BY u.display_name";
        $q=$this->connection->pdo()->prepare($sql);$q->execute(['ticket_scope'=>$ticketId,'ticket_watch'=>$ticketId]);return$q->fetchAll();
    }

    /** @return array<string,mixed> */
    public function watcherScope(int $ticketId,int $userId): array
    {
        $sql="SELECT u.status,EXISTS(SELECT 1 FROM user_organizational_units m INNER JOIN organizational_unit_closure c ON c.descendant_id=m.organizational_unit_id INNER JOIN tickets wt ON wt.id=:ticket_scope WHERE m.user_id=u.id AND c.ancestor_id IN (wt.requester_organizational_unit_id,wt.destination_organizational_unit_id) AND (m.valid_from IS NULL OR m.valid_from<=UTC_TIMESTAMP(6)) AND (m.valid_until IS NULL OR m.valid_until>UTC_TIMESTAMP(6))) inside_scope FROM users u WHERE u.id=:user";
        $q=$this->connection->pdo()->prepare($sql);$q->execute(['ticket_scope'=>$ticketId,'user'=>$userId]);$row=$q->fetch();return is_array($row)?$row:[];
    }

    /** @return list<array<string,mixed>> */
    public function assignmentHistory(int $ticketId): array
    {
        $sql="SELECT h.occurred_at,actor.display_name actor_name,old_user.display_name old_assignee_name,new_user.display_name new_assignee_name FROM ticket_history h LEFT JOIN users actor ON actor.id=h.actor_user_id LEFT JOIN users old_user ON old_user.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(h.old_value,'$.id')) AS UNSIGNED) LEFT JOIN users new_user ON new_user.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(h.new_value,'$.id')) AS UNSIGNED) WHERE h.ticket_id=:ticket AND h.event_type IN ('ticket_assigned','ticket_reassigned') ORDER BY h.occurred_at,h.id";
        $q=$this->connection->pdo()->prepare($sql);$q->execute(['ticket'=>$ticketId]);return$q->fetchAll();
    }

    public function addRelation(int $source,int $target,string $type,int $actor): int { $q=$this->connection->pdo()->prepare('INSERT INTO ticket_relations(source_ticket_id,target_ticket_id,relation_type,created_by,created_at) VALUES (:source,:target,:type,:actor,UTC_TIMESTAMP(6))');$q->execute(compact('source','target','type','actor'));return(int)$this->connection->pdo()->lastInsertId(); }
    public function removeRelation(int $id): void { $q=$this->connection->pdo()->prepare('DELETE FROM ticket_relations WHERE id=:id');$q->execute(['id'=>$id]); }
    /** @return array<string,mixed>|null */
    public function relation(int $id): ?array { $q=$this->connection->pdo()->prepare('SELECT * FROM ticket_relations WHERE id=:id');$q->execute(['id'=>$id]);$r=$q->fetch();return is_array($r)?$r:null; }
    /** @return list<array<string,mixed>> */
    public function relations(int $ticketId): array { $q=$this->connection->pdo()->prepare('SELECT r.*,s.public_id source_public_id,s.title source_title,t.public_id target_public_id,t.title target_title FROM ticket_relations r INNER JOIN tickets s ON s.id=r.source_ticket_id INNER JOIN tickets t ON t.id=r.target_ticket_id WHERE r.source_ticket_id=:source_ticket OR r.target_ticket_id=:target_ticket ORDER BY r.created_at');$q->execute(['source_ticket'=>$ticketId,'target_ticket'=>$ticketId]);return$q->fetchAll(); }

    /** @return list<array<string,mixed>> */
    public function fieldValues(int $ticketId): array { $q=$this->connection->pdo()->prepare('SELECT fv.*,f.field_key,f.field_type,f.label_hu,f.label_en,f.view_permission_code FROM ticket_field_values fv INNER JOIN ticket_form_fields f ON f.id=fv.field_id WHERE fv.ticket_id=:ticket ORDER BY f.sort_order,f.id');$q->execute(['ticket'=>$ticketId]);return$q->fetchAll(); }
    /** @return array<string,mixed>|null */
    public function sla(int $ticketId): ?array { $q=$this->connection->pdo()->prepare('SELECT si.*,sp.name policy_name,bc.name calendar_name FROM ticket_sla_instances si INNER JOIN ticket_sla_policies sp ON sp.id=si.policy_id LEFT JOIN business_calendars bc ON bc.id=si.business_calendar_id WHERE si.ticket_id=:ticket');$q->execute(['ticket'=>$ticketId]);$r=$q->fetch();return is_array($r)?$r:null; }

    /** @return array<string,int|float> */
    public function reportSummary(int $userId): array
    {
        $sql="SELECT COUNT(*) total,SUM(ts.code NOT IN ('resolved','closed','cancelled')) active,SUM(ts.code='waiting') waiting,SUM(tp.code='critical') critical,SUM(si.response_breached_at IS NOT NULL) response_breached,SUM(si.resolution_breached_at IS NOT NULL) resolution_breached,AVG(TIMESTAMPDIFF(MINUTE,t.created_at,t.resolved_at)) average_resolution_minutes FROM tickets t INNER JOIN ticket_statuses ts ON ts.id=t.status_id INNER JOIN ticket_priorities tp ON tp.id=t.priority_id LEFT JOIN ticket_sla_instances si ON si.ticket_id=t.id WHERE ".$this->reportVisibilitySql($userId);
        $row=$this->connection->pdo()->query($sql)->fetch()?:[];return['total'=>(int)($row['total']??0),'active'=>(int)($row['active']??0),'waiting'=>(int)($row['waiting']??0),'critical'=>(int)($row['critical']??0),'response_breached'=>(int)($row['response_breached']??0),'resolution_breached'=>(int)($row['resolution_breached']??0),'average_resolution_minutes'=>round((float)($row['average_resolution_minutes']??0),1)];
    }

    /** @return list<array<string,mixed>> */
    public function reportByStatus(int $userId): array { return$this->connection->pdo()->query('SELECT ts.code,COALESCE(ts.name_hu,ts.code) name,ts.color,COUNT(*) total FROM tickets t INNER JOIN ticket_statuses ts ON ts.id=t.status_id WHERE '.$this->reportVisibilitySql($userId).' GROUP BY ts.id,ts.code,ts.name_hu,ts.color,ts.sort_order ORDER BY ts.sort_order')->fetchAll(); }

    private function selectSql(): string
    {
        return 'SELECT t.*,ts.code status_code,COALESCE(ts.name_hu,ts.code) status_name,ts.color status_color,tp.code priority_code,COALESCE(tp.name_hu,tp.code) priority_name,tp.color priority_color,tc.name_hu category_name,COALESCE(sc.name_hu,\'\') subcategory_name,requester.display_name requester_name,creator.display_name creator_name,COALESCE(assignee.display_name,\'\') assignee_name,dest.name destination_name,COALESCE(q.name_hu,\'\') queue_name FROM tickets t INNER JOIN ticket_statuses ts ON ts.id=t.status_id INNER JOIN ticket_priorities tp ON tp.id=t.priority_id INNER JOIN ticket_categories tc ON tc.id=t.category_id LEFT JOIN ticket_subcategories sc ON sc.id=t.subcategory_id INNER JOIN users requester ON requester.id=t.requester_user_id INNER JOIN users creator ON creator.id=t.creator_user_id LEFT JOIN users assignee ON assignee.id=t.assignee_user_id INNER JOIN organizational_units dest ON dest.id=t.destination_organizational_unit_id LEFT JOIN ticket_queues q ON q.id=t.queue_id';
    }

    private function visibilitySql(int $userId): string
    {
        $u=(int)$userId;
        $perm=fn(string $code):string=>"EXISTS (SELECT 1 FROM user_role_assignments va INNER JOIN role_permissions vrp ON vrp.role_id=va.role_id INNER JOIN permissions vp ON vp.id=vrp.permission_id WHERE va.user_id={$u} AND vp.code='{$code}' AND (va.valid_from IS NULL OR va.valid_from<=UTC_TIMESTAMP(6)) AND (va.valid_until IS NULL OR va.valid_until>UTC_TIMESTAMP(6)) AND (va.scope_type='global' OR (va.scope_type='organizational_unit' AND EXISTS (SELECT 1 FROM organizational_unit_closure voc WHERE voc.ancestor_id=va.scope_organizational_unit_id AND voc.descendant_id=t.destination_organizational_unit_id))))";
        return '((t.requester_user_id='.$u.' AND '.$perm('ticket.view_own').') OR (t.creator_user_id='.$u.' AND '.$perm('ticket.view_created').') OR (t.assignee_user_id='.$u.' AND '.$perm('ticket.view_assigned').') OR (t.visibility=\'normal\' AND EXISTS (SELECT 1 FROM ticket_watchers vww WHERE vww.ticket_id=t.id AND vww.user_id='.$u.') AND '.$perm('ticket.view_own').') OR (EXISTS (SELECT 1 FROM ticket_explicit_access vea WHERE vea.ticket_id=t.id AND vea.user_id='.$u.') AND '.$perm('ticket.view_restricted').') OR (EXISTS (SELECT 1 FROM ticket_queue_agents vqa WHERE vqa.queue_id=t.queue_id AND vqa.user_id='.$u.') AND '.$perm('ticket.view_department').' AND (t.visibility=\'normal\' OR ('.$perm('ticket.view_restricted').' AND EXISTS (SELECT 1 FROM ticket_queue_agents vqr WHERE vqr.queue_id=t.queue_id AND vqr.user_id='.$u.' AND (vqr.can_view_restricted=1 OR vqr.is_manager=1))))))';
    }

    private function reportVisibilitySql(int $userId): string
    {
        $u=(int)$userId;$permission="EXISTS (SELECT 1 FROM user_role_assignments rva INNER JOIN role_permissions rrp ON rrp.role_id=rva.role_id INNER JOIN permissions rp ON rp.id=rrp.permission_id WHERE rva.user_id={$u} AND rp.code='ticket.view_reports' AND (rva.valid_from IS NULL OR rva.valid_from<=UTC_TIMESTAMP(6)) AND (rva.valid_until IS NULL OR rva.valid_until>UTC_TIMESTAMP(6)) AND (rva.scope_type='global' OR (rva.scope_type='organizational_unit' AND EXISTS (SELECT 1 FROM organizational_unit_closure roc WHERE roc.ancestor_id=rva.scope_organizational_unit_id AND roc.descendant_id=t.destination_organizational_unit_id))))";$restricted="EXISTS (SELECT 1 FROM user_role_assignments xva INNER JOIN role_permissions xrp ON xrp.role_id=xva.role_id INNER JOIN permissions xp ON xp.id=xrp.permission_id WHERE xva.user_id={$u} AND xp.code='ticket.view_restricted' AND (xva.scope_type='global' OR (xva.scope_type='organizational_unit' AND EXISTS (SELECT 1 FROM organizational_unit_closure xoc WHERE xoc.ancestor_id=xva.scope_organizational_unit_id AND xoc.descendant_id=t.destination_organizational_unit_id))))";
        return $permission." AND EXISTS (SELECT 1 FROM ticket_queue_agents rqa WHERE rqa.queue_id=t.queue_id AND rqa.user_id={$u}) AND (t.visibility='normal' OR (".$restricted." AND EXISTS (SELECT 1 FROM ticket_queue_agents rqr WHERE rqr.queue_id=t.queue_id AND rqr.user_id={$u} AND (rqr.can_view_restricted=1 OR rqr.is_manager=1))))";
    }

    private function escapeLike(string $value): string { return str_replace(['\\','%','_'],['\\\\','\\%','\\_'],$value); }
}
