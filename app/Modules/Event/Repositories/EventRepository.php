<?php

declare(strict_types=1);

namespace Intranet\Modules\Event\Repositories;

use Intranet\Core\Database\Connection;
use PDO;

final class EventRepository
{
    public function __construct(private readonly Connection $connection) {}

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $query=$this->connection->pdo()->prepare($this->base().' WHERE e.id=:id');$query->execute(compact('id'));$row=$query->fetch();return is_array($row)?$row:null;
    }

    /** @return array<string,mixed>|null */
    public function visible(int $id,int $user):?array
    {
        $query=$this->connection->pdo()->prepare($this->base()." INNER JOIN event_audience_recipients ar ON ar.event_id=e.id AND ar.audience_type='visibility' AND ar.user_id=:user WHERE e.id=:id AND e.status IN ('scheduled','published','completed') AND (e.publish_at IS NULL OR e.publish_at<=UTC_TIMESTAMP(6))");$query->execute(compact('id','user'));$row=$query->fetch();return is_array($row)?$row:null;
    }

    /** @param array<string,mixed> $filters @return list<array<string,mixed>> */
    public function listVisible(int $user,array $filters=[]):array
    {
        $where=["e.status IN ('scheduled','published')","(e.publish_at IS NULL OR e.publish_at<=UTC_TIMESTAMP(6))","o.status='scheduled'","o.ends_at>=UTC_TIMESTAMP(6)"];$params=['user'=>$user];
        if(($filters['view']??'')==='mine'){$where[]="EXISTS(SELECT 1 FROM event_registrations mr WHERE mr.occurrence_id=o.id AND mr.user_id=:mine AND mr.status='registered')";$params['mine']=$user;}
        if(($filters['view']??'')==='waitlist'){$where[]="EXISTS(SELECT 1 FROM event_registrations wr WHERE wr.occurrence_id=o.id AND wr.user_id=:wait AND wr.status='waitlisted')";$params['wait']=$user;}
        foreach(['category_id'=>'e.category_id','language'=>'e.language','organizer_user_id'=>'e.organizer_user_id']as$key=>$column){$value=$filters[$key]??'';if($value!==''){$where[]="$column=:$key";$params[$key]=$value;}}
        if(!empty($filters['registration_enabled']))$where[]='e.registration_enabled=1';
        if(!empty($filters['from'])){$where[]='o.starts_at>=:from';$params['from']=$filters['from'].' 00:00:00';}
        if(!empty($filters['to'])){$where[]='o.starts_at<DATE_ADD(:to,INTERVAL 1 DAY)';$params['to']=$filters['to'].' 00:00:00';}
        $sql=$this->occurrenceBase()." INNER JOIN event_audience_recipients ar ON ar.event_id=e.id AND ar.audience_type='visibility' AND ar.user_id=:user WHERE ".implode(' AND ',$where).' ORDER BY o.starts_at LIMIT 200';
        $query=$this->connection->pdo()->prepare($sql);$query->execute($params);return$query->fetchAll();
    }

    /** @param array<string,mixed> $filters @return list<array<string,mixed>> */
    public function adminList(array $filters=[]):array
    {
        $where=['1=1'];$params=[];
        if(($filters['query']??'')!==''){$where[]='(e.title LIKE :query OR e.public_id LIKE :query)';$params['query']='%'.$filters['query'].'%';}
        foreach(['status'=>'e.status','category_id'=>'e.category_id','owner_organizational_unit_id'=>'e.owner_organizational_unit_id','organizer_user_id'=>'e.organizer_user_id','language'=>'e.language','registration_enabled'=>'e.registration_enabled']as$key=>$column){if(($filters[$key]??'')!==''){$where[]="$column=:$key";$params[$key]=$filters[$key];}}
        if(($filters['manager_user_id']??'')!==''){$where[]='EXISTS(SELECT 1 FROM event_managers em WHERE em.event_id=e.id AND em.user_id=:manager)';$params['manager']=$filters['manager_user_id'];}
        if(($filters['full']??'')==='1')$where[]='e.max_attendees IS NOT NULL AND (SELECT COUNT(*) FROM event_registrations fr WHERE fr.event_id=e.id AND fr.status=\'registered\')>=e.max_attendees';
        if(!empty($filters['from'])){$where[]='e.starts_at>=:from';$params['from']=$filters['from'].' 00:00:00';}
        if(!empty($filters['to'])){$where[]='e.starts_at<DATE_ADD(:to,INTERVAL 1 DAY)';$params['to']=$filters['to'].' 00:00:00';}
        $query=$this->connection->pdo()->prepare($this->base().' WHERE '.implode(' AND ',$where).' ORDER BY e.updated_at DESC LIMIT 300');$query->execute($params);return$query->fetchAll();
    }

    /** @return list<array<string,mixed>> */ public function occurrences(int $event):array{$query=$this->connection->pdo()->prepare($this->occurrenceBase().' WHERE e.id=:event ORDER BY o.starts_at');$query->execute(compact('event'));return$query->fetchAll();}
    /** @return array<string,mixed>|null */ public function occurrence(int $id):?array{$query=$this->connection->pdo()->prepare($this->occurrenceBase().' WHERE o.id=:id');$query->execute(compact('id'));$row=$query->fetch();return is_array($row)?$row:null;}
    /** @return array<string,mixed>|null */ public function registration(int $occurrence,int $user):?array{$query=$this->connection->pdo()->prepare("SELECT r.*,(SELECT COUNT(*) FROM event_registrations x WHERE x.occurrence_id=r.occurrence_id AND x.status='waitlisted' AND x.queue_position<=r.queue_position) waitlist_position FROM event_registrations r WHERE r.occurrence_id=:occurrence AND r.user_id=:user");$query->execute(compact('occurrence','user'));$row=$query->fetch();return is_array($row)?$row:null;}
    /** @return list<array<string,mixed>> */ public function participants(int $event):array{$query=$this->connection->pdo()->prepare('SELECT r.*,u.display_name,u.email,o.starts_at,o.ends_at,ou.name organization_name FROM event_registrations r INNER JOIN users u ON u.id=r.user_id INNER JOIN event_occurrences o ON o.id=r.occurrence_id LEFT JOIN user_organizational_units uou ON uou.user_id=u.id AND uou.is_primary=1 LEFT JOIN organizational_units ou ON ou.id=uou.organizational_unit_id WHERE r.event_id=:event ORDER BY o.starts_at,r.status,r.queue_position,r.registered_at');$query->execute(compact('event'));return$query->fetchAll();}

    /** @return array<string,int|float> */
    public function report(int $event):array
    {
        $query=$this->connection->pdo()->prepare("SELECT (SELECT COUNT(DISTINCT user_id) FROM event_audience_recipients WHERE event_id=:visibility AND audience_type='visibility') targeted,(SELECT COUNT(DISTINCT user_id) FROM event_audience_recipients WHERE event_id=:eligible AND audience_type='registration') eligible,(SELECT COUNT(*) FROM event_registrations WHERE event_id=:registered AND status='registered') registered,(SELECT COUNT(*) FROM event_registrations WHERE event_id=:waitlisted AND status='waitlisted') waitlisted,(SELECT COUNT(*) FROM event_registrations WHERE event_id=:cancelled AND status='cancelled') cancelled,(SELECT COUNT(*) FROM event_registrations WHERE event_id=:attended AND attendance_status='attended') attended,(SELECT COUNT(*) FROM event_registrations WHERE event_id=:no_show AND attendance_status='no_show') no_show");
        $query->execute(['visibility'=>$event,'eligible'=>$event,'registered'=>$event,'waitlisted'=>$event,'cancelled'=>$event,'attended'=>$event,'no_show'=>$event]);return array_map(static fn($value)=>(int)($value??0),$query->fetch()?:[]);
    }

    /** @return list<array<string,mixed>> */
    public function organizationReport(int $event):array
    {
        $query=$this->connection->pdo()->prepare("SELECT COALESCE(ou.name,'Nincs elsődleges szervezeti egység') organization_name,SUM(r.status='registered') registered,SUM(r.attendance_status='attended') attended,SUM(r.attendance_status='no_show') no_show FROM event_registrations r INNER JOIN users u ON u.id=r.user_id LEFT JOIN user_organizational_units uou ON uou.user_id=u.id AND uou.is_primary=1 LEFT JOIN organizational_units ou ON ou.id=uou.organizational_unit_id WHERE r.event_id=:event GROUP BY ou.id,ou.name ORDER BY ou.name");$query->execute(compact('event'));return$query->fetchAll();
    }

    /** @return list<int> */ public function managerIds(int $event):array{$query=$this->connection->pdo()->prepare('SELECT user_id FROM event_managers WHERE event_id=:event');$query->execute(compact('event'));return array_map('intval',$query->fetchAll(PDO::FETCH_COLUMN));}

    /** @return array<string,list<array<string,mixed>>> */
    public function lookups():array
    {
        $pdo=$this->connection->pdo();return[
            'categories'=>$pdo->query('SELECT * FROM event_categories ORDER BY sort_order,name_hu')->fetchAll(),
            'organizations'=>$pdo->query("SELECT ou.id,ou.name,ou.code,GROUP_CONCAT(ancestor.name ORDER BY closure.depth DESC SEPARATOR ' / ') path FROM organizational_units ou LEFT JOIN organizational_unit_closure closure ON closure.descendant_id=ou.id LEFT JOIN organizational_units ancestor ON ancestor.id=closure.ancestor_id WHERE ou.is_active=1 AND ou.deleted_at IS NULL GROUP BY ou.id,ou.name,ou.code ORDER BY path,ou.name")->fetchAll(),
            'users'=>$pdo->query("SELECT id,display_name FROM users WHERE status='active' ORDER BY display_name")->fetchAll(),
            'groups'=>$pdo->query('SELECT id,name FROM user_groups WHERE is_active=1 ORDER BY name')->fetchAll(),
            'roles'=>$pdo->query('SELECT id,name FROM roles WHERE is_active=1 ORDER BY name')->fetchAll(),
        ];
    }

    private function base():string{return"SELECT e.*,c.name_hu category_name,c.name_en category_name_en,c.code category_code,ou.name owner_name,u.display_name organizer_name,(SELECT GROUP_CONCAT(mu.display_name ORDER BY mu.display_name SEPARATOR ', ') FROM event_managers em INNER JOIN users mu ON mu.id=em.user_id WHERE em.event_id=e.id) manager_names,(SELECT sf.id FROM event_files ef INNER JOIN stored_files sf ON sf.id=ef.file_id AND sf.deleted_at IS NULL WHERE ef.event_id=e.id AND ef.purpose='featured' LIMIT 1) featured_file_id FROM events e INNER JOIN event_categories c ON c.id=e.category_id INNER JOIN organizational_units ou ON ou.id=e.owner_organizational_unit_id INNER JOIN users u ON u.id=e.organizer_user_id";}
    private function occurrenceBase():string{return"SELECT o.*,e.public_id,e.title,e.summary,e.description,e.language,e.location,e.online_meeting_url,e.registration_company_wide,e.max_attendees,e.owner_organizational_unit_id,e.organizer_user_id,e.status event_status,c.name_hu category_name,c.name_en category_name_en,ou.name owner_name,u.display_name organizer_name,COALESCE(o.location_override,e.location) effective_location,COALESCE(o.online_meeting_url_override,e.online_meeting_url) effective_online_url,COALESCE(o.registration_enabled_override,e.registration_enabled) registration_enabled,COALESCE(o.registration_open_at_override,e.registration_open_at) registration_open_at,COALESCE(o.registration_deadline_override,e.registration_deadline) registration_deadline,COALESCE(o.capacity_override,e.max_attendees) capacity,COALESCE(o.waitlist_enabled_override,e.waitlist_enabled) waitlist_enabled,(SELECT COUNT(*) FROM event_registrations rr WHERE rr.occurrence_id=o.id AND rr.status='registered') registered_count,(SELECT sf.id FROM event_files ef INNER JOIN stored_files sf ON sf.id=ef.file_id AND sf.deleted_at IS NULL WHERE ef.event_id=e.id AND ef.purpose='featured' LIMIT 1) featured_file_id FROM event_occurrences o INNER JOIN events e ON e.id=o.event_id INNER JOIN event_categories c ON c.id=e.category_id INNER JOIN organizational_units ou ON ou.id=e.owner_organizational_unit_id INNER JOIN users u ON u.id=e.organizer_user_id";}
}
