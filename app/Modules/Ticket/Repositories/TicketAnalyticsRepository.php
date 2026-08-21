<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Repositories;

use Intranet\Core\Database\Connection;
use PDO;

final class TicketAnalyticsRepository
{
    public function __construct(private readonly Connection $connection) {}

    /** @return list<array{id:int,name:string,depth:int}> */
    public function accessibleOrganizations(int $userId,bool $global,bool $descendants): array
    {
        $p=$this->connection->pdo();
        if($global){return array_map(static fn(array $r):array=>['id'=>(int)$r['id'],'name'=>(string)$r['name'],'depth'=>0],$p->query("SELECT id,name FROM organizational_units WHERE is_active=1 AND deleted_at IS NULL ORDER BY name")->fetchAll());}
        $sql="SELECT DISTINCT pm.code,a.scope_organizational_unit_id,COALESCE(a.scope_organizational_unit_id,(SELECT m.organizational_unit_id FROM user_organizational_units m WHERE m.user_id=a.user_id AND m.is_primary=1 LIMIT 1)) root_org FROM user_role_assignments a INNER JOIN role_permissions rp ON rp.role_id=a.role_id INNER JOIN permissions pm ON pm.id=rp.permission_id AND pm.code LIKE 'ticket.analytics.%' WHERE a.user_id=:user AND (a.valid_from IS NULL OR a.valid_from<=UTC_TIMESTAMP(6)) AND (a.valid_until IS NULL OR a.valid_until>UTC_TIMESTAMP(6))";
        $q=$p->prepare($sql);$q->execute(['user'=>$userId]);$organizations=[];
        foreach($q->fetchAll()as$row){$root=(int)($row['root_org']??0);if($root<1)continue;$includeDescendants=$descendants&&$row['code']==='ticket.analytics.view_descendants';$orgQuery=$p->prepare("SELECT ou.id,ou.name,".($includeDescendants?'c.depth':'0')." depth FROM organizational_units ou ".($includeDescendants?'INNER JOIN organizational_unit_closure c ON c.descendant_id=ou.id AND c.ancestor_id=:root':'')." WHERE ou.is_active=1 AND ou.deleted_at IS NULL ".($includeDescendants?'':'AND ou.id=:root')." ORDER BY depth,ou.name");$orgQuery->execute(['root'=>$root]);foreach($orgQuery->fetchAll()as$org)$organizations[(int)$org['id']]=['id'=>(int)$org['id'],'name'=>(string)$org['name'],'depth'=>(int)$org['depth']];}
        usort($organizations,static fn(array$a,array$b):int=>$a['depth']<=>$b['depth']?:strcmp($a['name'],$b['name']));return array_values($organizations);
    }

    /** @param list<int> $allowed @return list<int> */
    public function selectedScope(int $organizationId,array $allowed,bool $includeDescendants): array
    {
        if(!$includeDescendants)return[$organizationId];$safe=array_values(array_filter(array_map('intval',$allowed),static fn(int$x):bool=>$x>0));if($safe===[])return[];$q=$this->connection->pdo()->prepare('SELECT descendant_id FROM organizational_unit_closure WHERE ancestor_id=:root AND descendant_id IN ('.implode(',',$safe).') ORDER BY depth');$q->execute(['root'=>$organizationId]);return array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @param array<string,mixed> $filters @param list<int> $scopeOrgs @return array<string,mixed> */
    public function dashboard(array $filters,array $scopeOrgs,bool $global): array
    {
        $from=(string)$filters['from'].' 00:00:00';$to=(string)$filters['to'].' 23:59:59';
        $dimensions=$this->dimensions($filters,$scopeOrgs,$global);
        $period=$dimensions.' AND t.created_at BETWEEN :from AND :to';
        $until=$dimensions.' AND t.created_at<=:scope_to';
        $p=$this->connection->pdo();
        $sql="SELECT
            SUM(ts.category NOT IN ('resolved','closed') AND ts.code<>'cancelled') open_count,
            SUM(t.created_at BETWEEN :from AND :to) new_count,
            SUM(t.closed_at BETWEEN :from2 AND :to2) closed_count,
            SUM(t.resolved_at BETWEEN :from3 AND :to3 OR t.closed_at BETWEEN :from4 AND :to4) solved_count,
            SUM(t.created_at<=:to5 AND (t.closed_at IS NULL OR t.closed_at>:to6) AND (t.cancelled_at IS NULL OR t.cancelled_at>:to7) AND (t.resolved_at IS NULL OR t.resolved_at>:to8)) backlog_count,
            AVG(CASE WHEN si.first_response_at BETWEEN :from5 AND :to9 THEN TIMESTAMPDIFF(MINUTE,t.created_at,si.first_response_at) END) avg_first_response,
            AVG(CASE WHEN t.resolved_at BETWEEN :from6 AND :to10 THEN TIMESTAMPDIFF(MINUTE,t.created_at,t.resolved_at) END) avg_resolution,
            100*SUM(si.first_response_at BETWEEN :from7 AND :to11 AND si.response_breached_at IS NULL)/NULLIF(SUM(si.first_response_at BETWEEN :from8 AND :to12 OR si.response_breached_at BETWEEN :from9 AND :to13),0) response_compliance,
            100*SUM(t.resolved_at BETWEEN :from10 AND :to14 AND si.resolution_breached_at IS NULL)/NULLIF(SUM(t.resolved_at BETWEEN :from11 AND :to15 OR si.resolution_breached_at BETWEEN :from12 AND :to16),0) resolution_compliance,
            SUM(si.response_breached_at BETWEEN :from13 AND :to17 OR si.resolution_breached_at BETWEEN :from14 AND :to18) breached_count,
            SUM(ts.category NOT IN ('resolved','closed') AND ts.code<>'cancelled' AND si.resolution_breached_at IS NULL AND si.resolution_due_at BETWEEN UTC_TIMESTAMP(6) AND DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 24 HOUR)) upcoming_breach,
            AVG(CASE WHEN ts.category NOT IN ('resolved','closed') AND ts.code<>'cancelled' THEN TIMESTAMPDIFF(HOUR,t.created_at,UTC_TIMESTAMP(6)) END) avg_age_hours,
            MAX(CASE WHEN ts.category NOT IN ('resolved','closed') AND ts.code<>'cancelled' THEN TIMESTAMPDIFF(HOUR,t.created_at,UTC_TIMESTAMP(6)) END) oldest_open_hours,
            SUM(ts.category NOT IN ('resolved','closed') AND ts.code<>'cancelled' AND t.assignee_user_id IS NULL) unassigned_count
            FROM tickets t INNER JOIN ticket_statuses ts ON ts.id=t.status_id LEFT JOIN ticket_sla_instances si ON si.ticket_id=t.id WHERE {$until}";
        $params=['scope_to'=>$to];foreach(range(1,14)as$i)$params['from'.($i===1?'':$i)]=$from;foreach(range(1,18)as$i)$params['to'.($i===1?'':$i)]=$to;$q=$p->prepare($sql);$q->execute($params);$kpi=$q->fetch()?:[];
        $kpi['median_first_response']=$this->median("TIMESTAMPDIFF(MINUTE,t.created_at,si.first_response_at)",$period." AND si.first_response_at IS NOT NULL",$from,$to,true);
        $kpi['median_resolution']=$this->median("TIMESTAMPDIFF(MINUTE,t.created_at,t.resolved_at)",$period." AND t.resolved_at IS NOT NULL",$from,$to,false);
        $reopen=$this->scalar("SELECT COUNT(*) FROM ticket_history h INNER JOIN tickets t ON t.id=h.ticket_id INNER JOIN ticket_statuses ts ON ts.id=t.status_id WHERE {$dimensions} AND h.event_type='ticket_reopened' AND h.occurred_at BETWEEN :from AND :to",$from,$to);
        $solved=max(0,(int)($kpi['solved_count']??0));$kpi['reopen_rate']=$solved>0?100*$reopen/$solved:0;
        $kpi['waiting_minutes']=$this->waitingAverage($dimensions,$from,$to);
        $kpi['assignment_changes']=$this->averageHistory($dimensions,'ticket_reassigned',$from,$to);
        $kpi['first_contact_resolution']=null;
        $kpi['oldest_open']=$this->first("SELECT t.public_id,t.title,t.created_at FROM tickets t INNER JOIN ticket_statuses ts ON ts.id=t.status_id WHERE {$dimensions} AND ts.category NOT IN ('resolved','closed') AND ts.code<>'cancelled' ORDER BY t.created_at LIMIT 1",[]);

        $charts=['volume'=>$this->volume($dimensions,$from,$to),'status'=>$this->grouped('ts.name_hu',$dimensions,$from,$to,'INNER JOIN ticket_statuses ts ON ts.id=t.status_id'),'priority'=>$this->grouped('tp.name_hu',$dimensions,$from,$to,'INNER JOIN ticket_priorities tp ON tp.id=t.priority_id'),'category'=>$this->grouped('tc.name_hu',$dimensions,$from,$to,'INNER JOIN ticket_categories tc ON tc.id=t.category_id',10),'queue'=>$this->grouped("COALESCE(q.name_hu,'Nincs queue')",$dimensions,$from,$to,'LEFT JOIN ticket_queues q ON q.id=t.queue_id',10),'organization'=>$this->grouped('ou.name',$dimensions,$from,$to,'INNER JOIN organizational_units ou ON ou.id=t.destination_organizational_unit_id',15),'sla'=>$this->slaTrend($dimensions,$from,$to)];
        return ['kpi'=>$this->normalize($kpi),'charts'=>$charts];
    }

    /** @param array<string,mixed> $f @param list<int> $orgs */
    private function dimensions(array $f,array $orgs,bool $global): string
    {
        $parts=['1=1'];if(!$global){$safe=array_values(array_filter(array_map('intval',$orgs),static fn(int $x):bool=>$x>0));$parts[]=$safe===[]?'1=0':'t.destination_organizational_unit_id IN ('.implode(',',$safe).')';}
        foreach(['organization_id'=>'destination_organizational_unit_id','queue_id'=>'queue_id','category_id'=>'category_id','subcategory_id'=>'subcategory_id','priority_id'=>'priority_id','status_id'=>'status_id','assignee_user_id'=>'assignee_user_id']as$key=>$column){$id=(int)($f[$key]??0);if($id>0)$parts[]="t.{$column}={$id}";}
        return implode(' AND ',$parts);
    }

    private function scalar(string $sql,string $from,string $to): float { $q=$this->connection->pdo()->prepare($sql);$q->execute(compact('from','to'));return(float)$q->fetchColumn(); }
    /** @param array<string,mixed> $params @return array<string,mixed>|null */private function first(string $sql,array $params):?array{$q=$this->connection->pdo()->prepare($sql);$q->execute($params);$r=$q->fetch();return is_array($r)?$r:null;}
    private function median(string $expression,string $where,string $from,string $to,bool $sla): float
    {
        $join=$sla?' LEFT JOIN ticket_sla_instances si ON si.ticket_id=t.id':'';$sql="WITH ranked AS (SELECT {$expression} value_minutes,ROW_NUMBER() OVER(ORDER BY {$expression}) rn,COUNT(*) OVER() cnt FROM tickets t{$join} WHERE {$where}) SELECT AVG(value_minutes) FROM ranked WHERE rn IN (FLOOR((cnt+1)/2),FLOOR((cnt+2)/2))";return$this->scalar($sql,$from,$to);
    }
    private function waitingAverage(string $dimensions,string $from,string $to): float
    {
        $sql="WITH changes AS (SELECT h.ticket_id,h.occurred_at,JSON_UNQUOTE(JSON_EXTRACT(h.new_value,'$.code')) code,LEAD(h.occurred_at) OVER(PARTITION BY h.ticket_id ORDER BY h.occurred_at,h.id) next_at FROM ticket_history h INNER JOIN tickets t ON t.id=h.ticket_id WHERE {$dimensions} AND h.event_type IN ('status_changed','ticket_reopened') AND h.occurred_at<=:to) SELECT AVG(TIMESTAMPDIFF(MINUTE,occurred_at,COALESCE(next_at,:to2))) FROM changes WHERE code='waiting' AND occurred_at>=:from";$q=$this->connection->pdo()->prepare($sql);$q->execute(['from'=>$from,'to'=>$to,'to2'=>$to]);return(float)$q->fetchColumn();
    }
    private function averageHistory(string $dimensions,string $event,string $from,string $to): float
    {
        $q=$this->connection->pdo()->prepare("SELECT AVG(changes) FROM (SELECT t.id,COUNT(h.id) changes FROM tickets t LEFT JOIN ticket_history h ON h.ticket_id=t.id AND h.event_type=:event WHERE {$dimensions} AND t.created_at BETWEEN :from AND :to GROUP BY t.id) x");$q->execute(compact('event','from','to'));return(float)$q->fetchColumn();
    }
    /** @return list<array<string,mixed>> */private function grouped(string $label,string $dimensions,string $from,string $to,string $join,int $limit=20):array{$q=$this->connection->pdo()->prepare("SELECT {$label} label,COUNT(*) value FROM tickets t {$join} WHERE {$dimensions} AND t.created_at BETWEEN :from AND :to GROUP BY label ORDER BY value DESC LIMIT {$limit}");$q->execute(compact('from','to'));return$q->fetchAll();}
    /** @return list<array<string,mixed>> */private function volume(string $dimensions,string $from,string $to):array{$sql="SELECT day,SUM(created) created,SUM(resolved) resolved,SUM(closed) closed FROM (SELECT DATE(t.created_at) day,1 created,0 resolved,0 closed FROM tickets t WHERE {$dimensions} AND t.created_at BETWEEN :from AND :to UNION ALL SELECT DATE(t.resolved_at),0,1,0 FROM tickets t WHERE {$dimensions} AND t.resolved_at BETWEEN :from2 AND :to2 UNION ALL SELECT DATE(t.closed_at),0,0,1 FROM tickets t WHERE {$dimensions} AND t.closed_at BETWEEN :from3 AND :to3) x GROUP BY day ORDER BY day";$q=$this->connection->pdo()->prepare($sql);$q->execute(['from'=>$from,'to'=>$to,'from2'=>$from,'to2'=>$to,'from3'=>$from,'to3'=>$to]);return$q->fetchAll();}
    /** @return list<array<string,mixed>> */private function slaTrend(string $dimensions,string $from,string $to):array{$sql="SELECT DATE(COALESCE(si.first_response_at,si.response_breached_at)) day,100*SUM(si.response_breached_at IS NULL)/COUNT(*) value FROM tickets t INNER JOIN ticket_sla_instances si ON si.ticket_id=t.id WHERE {$dimensions} AND COALESCE(si.first_response_at,si.response_breached_at) BETWEEN :from AND :to GROUP BY day ORDER BY day";$q=$this->connection->pdo()->prepare($sql);$q->execute(compact('from','to'));return$q->fetchAll();}
    /** @param array<string,mixed> $values @return array<string,mixed> */private function normalize(array $values):array{foreach($values as$key=>$value){if(is_numeric($value))$values[$key]=round((float)$value,1);}return$values;}
}
