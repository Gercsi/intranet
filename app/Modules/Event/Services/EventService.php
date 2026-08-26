<?php

declare(strict_types=1);

namespace Intranet\Modules\Event\Services;

use DateTimeImmutable;
use DateTimeZone;
use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Database\Connection;
use Intranet\Core\Validation\BusinessDate;
use Intranet\Modules\Event\Exceptions\EventAccessDenied;
use Intranet\Modules\Event\Exceptions\EventValidationException;
use Intranet\Modules\Event\Policies\EventPolicy;
use Intranet\Modules\Event\Repositories\EventAudienceRepository;
use Intranet\Modules\Event\Repositories\EventNotificationRepository;
use Intranet\Modules\Event\Repositories\EventRepository;
use Intranet\Modules\News\Services\NewsContentSanitizer;
use PDO;

final class EventService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly EventRepository $events,
        private readonly EventAudienceRepository $audience,
        private readonly EventNotificationRepository $notifications,
        private readonly EventPolicy $policy,
        private readonly NewsContentSanitizer $sanitizer,
        private readonly AuditLogger $audit,
        private readonly AuthContext $auth,
        private readonly Authorizer $authorizer,
        private readonly string $timezone = 'Europe/Budapest',
    ) {}

    /** @param array<string,mixed> $data */
    public function save(array $data, ?int $id = null): int
    {
        $actor = $this->actor();
        $organizationId = $this->requiredId($data, 'owner_organizational_unit_id');
        $existing = $id === null ? null : $this->events->find($id);
        if ($existing === null) {
            if (!$this->policy->canCreateFor($organizationId)) { throw new EventAccessDenied(); }
        } elseif (!$this->policy->canEdit($existing)
            || ((int) $existing['owner_organizational_unit_id'] !== $organizationId && !$this->policy->canCreateFor($organizationId))) {
            throw new EventAccessDenied();
        }
        $scopeEvent = $existing ?? ['id' => 0, 'owner_organizational_unit_id' => $organizationId, 'organizer_user_id' => $actor];
        if (!$this->policy->canManageTargets($scopeEvent)) { throw new EventAccessDenied(); }
        if ($this->ids($data['manager_user_ids'] ?? []) !== [] && !$this->policy->canManageDelegates($scopeEvent)) { throw new EventAccessDenied(); }
        if (!$this->policy->hasGlobalPermission('event.manage_targets')
            && (!$this->audience->isRestrictedToOrganization($data,'visibility',$organizationId)
                || (isset($data['registration_enabled']) && !$this->audience->isRestrictedToOrganization($data,'eligibility',$organizationId)))) {
            throw new EventAccessDenied();
        }
        $values = $this->validate($data);
        if ($values['recurrence'] !== 'none' && !$this->policy->canManageRecurrence($scopeEvent)) { throw new EventAccessDenied(); }
        $this->validateAudience($data, (bool) $values['registration']);

        return $this->connection->transaction(function (PDO $pdo) use ($data, $id, $actor, $organizationId, $existing, $values): int {
            $sqlValues = [
                'category' => $values['category'], 'owner' => $organizationId, 'organizer' => $values['organizer'] ?? $actor,
                'title' => $values['title'], 'summary' => $values['summary'], 'description' => $this->sanitizer->sanitize($values['description']),
                'language' => $values['language'], 'location' => $values['location'], 'online' => $values['online'],
                'starts' => $values['starts'], 'ends' => $values['ends'], 'registration' => $values['registration'],
                'registration_open' => $values['registration_open'], 'deadline' => $values['deadline'],
                'registration_company' => isset($data['registration_company_wide']) ? 1 : 0,
                'capacity' => $values['capacity'], 'waitlist' => $values['registration'] && isset($data['waitlist_enabled']) ? 1 : 0,
                'company' => isset($data['is_company_wide']) ? 1 : 0, 'publish_at' => $values['publish_at'],
                'recurrence' => $values['recurrence'], 'recurrence_until' => $values['recurrence_until'],
                'reminder24' => isset($data['reminder_24h']) ? 1 : 0, 'reminder1' => isset($data['reminder_1h']) ? 1 : 0,
            ];
            if ($id === null) {
                $query = $pdo->prepare(
                    "INSERT INTO events(public_id,category_id,owner_organizational_unit_id,organizer_user_id,title,summary,description,language,location,online_meeting_url,starts_at,ends_at,registration_enabled,registration_open_at,registration_company_wide,registration_deadline,max_attendees,waitlist_enabled,status,is_company_wide,publish_at,recurrence_type,recurrence_until,reminder_24h,reminder_1h,created_at,updated_at) "
                    . "VALUES ('PENDING',:category,:owner,:organizer,:title,:summary,:description,:language,:location,:online,:starts,:ends,:registration,:registration_open,:registration_company,:deadline,:capacity,:waitlist,'draft',:company,:publish_at,:recurrence,:recurrence_until,:reminder24,:reminder1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))",
                );
                $query->execute($sqlValues); $id = (int) $pdo->lastInsertId();
                $publicId = 'EVT-' . gmdate('Y') . '-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
                $pdo->prepare('UPDATE events SET public_id=:public WHERE id=:id')->execute(['public' => $publicId, 'id' => $id]);
                $eventType = 'event.created';
            } else {
                $query = $pdo->prepare('UPDATE events SET category_id=:category,owner_organizational_unit_id=:owner,organizer_user_id=:organizer,title=:title,summary=:summary,description=:description,language=:language,location=:location,online_meeting_url=:online,starts_at=:starts,ends_at=:ends,registration_enabled=:registration,registration_open_at=:registration_open,registration_company_wide=:registration_company,registration_deadline=:deadline,max_attendees=:capacity,waitlist_enabled=:waitlist,is_company_wide=:company,publish_at=:publish_at,recurrence_type=:recurrence,recurrence_until=:recurrence_until,reminder_24h=:reminder24,reminder_1h=:reminder1,version=version+1,updated_at=UTC_TIMESTAMP(6) WHERE id=:id');
                $query->execute($sqlValues + ['id' => $id]); $eventType = 'event.updated';
                if (in_array($existing['status'], ['published', 'scheduled'], true)
                    && ($existing['starts_at'] !== $sqlValues['starts'] || $existing['ends_at'] !== $sqlValues['ends'] || $existing['location'] !== $sqlValues['location'])) {
                    $this->notifications->emit('event.changed', $id, ['old_starts_at' => $existing['starts_at'], 'starts_at' => $sqlValues['starts'], 'old_location' => $existing['location'], 'location' => $sqlValues['location']]);
                }
            }
            $this->audience->replace($id, $data); $this->audience->materialize($id);
            $this->replaceDelegates($pdo, $id, $this->ids($data['manager_user_ids'] ?? []), $actor);
            $this->generateOccurrences($pdo, $id, $sqlValues['starts'], $sqlValues['ends'], $sqlValues['recurrence'], $sqlValues['recurrence_until'], $existing !== null);
            $this->audit->record($eventType, $actor, 'event', (string) $id, oldValues: $existing, newValues: $this->safe($sqlValues));
            return $id;
        });
    }

    public function submit(int $id): void { $event=$this->event($id); if(!$this->policy->canSubmit($event)||!in_array($event['status'],['draft','rejected'],true))throw new EventAccessDenied(); $this->state($id,"status='pending_approval',submitted_by=:actor,submitted_at=UTC_TIMESTAMP(6),rejection_reason=NULL",'event.submitted'); }
    public function approve(int $id): void { $event=$this->event($id); if(!$this->policy->canApprove($event)||$event['status']!=='pending_approval')throw new EventAccessDenied(); $status=$this->publicationStatus($event); $this->state($id,"status='{$status}',approved_by=:actor,approved_at=UTC_TIMESTAMP(6),published_by=:publisher,published_at=IF('{$status}'='published',UTC_TIMESTAMP(6),NULL)",'event.approved',true,['publisher'=>$this->actor()]); }
    public function reject(int $id,string $reason): void { $event=$this->event($id);$reason=trim($reason);if(!$this->policy->canApprove($event)||$event['status']!=='pending_approval')throw new EventAccessDenied();if($reason==='')$this->fail('reason','Elutasítási indok szükséges.');$this->state($id,"status='rejected',rejected_by=:actor,rejected_at=UTC_TIMESTAMP(6),rejection_reason=:reason",'event.rejected',false,['reason'=>$reason]); }
    public function publish(int $id): void { $event=$this->event($id);if(!$this->policy->canPublish($event))throw new EventAccessDenied();$status=$this->publicationStatus($event);$this->state($id,"status='{$status}',published_by=:actor,published_at=IF('{$status}'='published',UTC_TIMESTAMP(6),NULL)",'event.published',true); }

    public function cancel(int $id,string $reason): void
    {
        $event=$this->event($id);if(!$this->policy->canCancel($event))throw new EventAccessDenied();$actor=$this->actor();$reason=trim($reason);
        $this->connection->transaction(function(PDO $pdo)use($id,$actor,$reason,$event):void{
            $query=$pdo->prepare('SELECT id FROM events WHERE id=:id FOR UPDATE');$query->execute(['id'=>$id]);
            $query=$pdo->prepare('SELECT id FROM event_occurrences WHERE event_id=:id FOR UPDATE');$query->execute(['id'=>$id]);
            $pdo->prepare("UPDATE events SET status='cancelled',cancelled_by=:actor,cancelled_at=UTC_TIMESTAMP(6),cancellation_reason=:reason,updated_at=UTC_TIMESTAMP(6),version=version+1 WHERE id=:id")->execute(compact('actor','reason','id'));
            $pdo->prepare("UPDATE event_occurrences SET status='cancelled',cancellation_reason=:reason,updated_at=UTC_TIMESTAMP(6) WHERE event_id=:id AND status='scheduled'")->execute(compact('reason','id'));
            $this->audit->record('event.cancelled',$actor,'event',(string)$id,newValues:['reason'=>$reason]);$this->notifications->emit('event.cancelled',$id,['title'=>$event['title'],'original_starts_at'=>$event['starts_at'],'reason'=>$reason,'message'=>'Az eseményt lemondták.']);
        });
    }

    public function archive(int $id):void{$event=$this->event($id);if(!$this->policy->canArchive($event))throw new EventAccessDenied();$this->state($id,"status='archived',archived_at=UTC_TIMESTAMP(6)",'event.archived');}

    public function duplicate(int $id):int
    {
        $event=$this->event($id);if(!$this->policy->canCreateFor((int)$event['owner_organizational_unit_id']))throw new EventAccessDenied();$data=$event;
        $data['title']='Másolat – '.$event['title'];$data['starts_at']=$this->local((string)$event['starts_at']);$data['ends_at']=$this->local((string)$event['ends_at']);
        $data['registration_open_at']=$event['registration_open_at']?$this->local((string)$event['registration_open_at']):'';$data['registration_deadline']=$event['registration_deadline']?$this->local((string)$event['registration_deadline']):'';$data['publish_at']='';$data['category_id']=$event['category_id'];
        foreach(['registration_enabled','is_company_wide','registration_company_wide','waitlist_enabled','reminder_24h','reminder_1h']as$checkbox)if(!(bool)$event[$checkbox])unset($data[$checkbox]);
        $visibility=$this->audience->get($id,'visibility');$eligibility=$this->audience->get($id,'eligibility');foreach(['organizations'=>'organization','groups'=>'group','roles'=>'role','users'=>'user']as$plural=>$singular){$data['visibility_'.$singular.'_ids']=$visibility[$plural];$data['eligibility_'.$singular.'_ids']=$eligibility[$plural];}
        $data['visibility_include_descendants']=1;$data['eligibility_include_descendants']=1;$query=$this->connection->pdo()->prepare('SELECT user_id FROM event_managers WHERE event_id=:id');$query->execute(['id'=>$id]);$data['manager_user_ids']=$query->fetchAll(PDO::FETCH_COLUMN);return$this->save($data);
    }

    /** @param array<string,mixed> $data */
    public function occurrenceUpdate(int $id,array $data):void
    {
        $occurrence=$this->events->occurrence($id);
        if($occurrence===null||!$this->policy->canEdit($occurrence))throw new EventAccessDenied();
        $starts=$this->utc((string)($data['starts_at']??''));$ends=$this->utc((string)($data['ends_at']??''));
        if(strtotime($ends)<=strtotime($starts))$this->fail('ends_at','A befejezés a kezdés után legyen.');
        $open=$this->nullableDate($data,'registration_open_at_override');
        $deadline=$this->nullableDate($data,'registration_deadline_override');
        if($open!==null&&$deadline!==null&&strtotime($deadline)<=strtotime($open))$this->fail('registration_deadline_override','A határidő a regisztráció megnyitása után legyen.');
        $values=['starts'=>$starts,'ends'=>$ends,'location'=>$this->nullable($data,'location'),'online'=>$this->url($data,'online_meeting_url'),'capacity'=>$this->positive($data,'capacity'),'registration'=>$this->booleanOverride($data,'registration_enabled_override'),'open'=>$open,'deadline'=>$deadline,'waitlist'=>$this->booleanOverride($data,'waitlist_enabled_override'),'id'=>$id];
        $this->connection->pdo()->prepare('UPDATE event_occurrences SET starts_at=:starts,ends_at=:ends,location_override=:location,online_meeting_url_override=:online,capacity_override=:capacity,registration_enabled_override=:registration,registration_open_at_override=:open,registration_deadline_override=:deadline,waitlist_enabled_override=:waitlist,updated_at=UTC_TIMESTAMP(6) WHERE id=:id')->execute($values);
        $this->audit->record('event.occurrence_updated',$this->actor(),'event_occurrence',(string)$id,oldValues:$occurrence,newValues:$this->safe($data));$this->notifications->emit('event.changed',(int)$occurrence['event_id'],['occurrence_id'=>$id]);
    }
    public function occurrenceCancel(int $id,string $reason):void{$occurrence=$this->events->occurrence($id);if($occurrence===null||!$this->policy->canCancel($occurrence))throw new EventAccessDenied();$reason=trim($reason);$this->connection->pdo()->prepare("UPDATE event_occurrences SET status='cancelled',cancellation_reason=:reason,updated_at=UTC_TIMESTAMP(6) WHERE id=:id")->execute(['reason'=>$reason,'id'=>$id]);$this->audit->record('event.occurrence_cancelled',$this->actor(),'event_occurrence',(string)$id,newValues:['reason'=>$reason]);$this->notifications->emit('event.cancelled',(int)$occurrence['event_id'],['occurrence_id'=>$id,'title'=>$occurrence['title'],'original_starts_at'=>$occurrence['starts_at'],'reason'=>$reason,'message'=>'Az eseményt lemondták.']);}

    /** @param array<string,mixed> $data */ public function category(array $data):int{if(!$this->authorizer->canAny('event.manage_categories'))throw new EventAccessDenied();$id=(int)($data['id']??0);$values=['code'=>$this->code($data),'hu'=>$this->text($data,'name_hu'),'en'=>$this->text($data,'name_en'),'description'=>$this->nullable($data,'description'),'sort'=>max(0,(int)($data['sort_order']??0)),'active'=>isset($data['is_active'])?1:0];if($id>0){if(!$values['active']){$query=$this->connection->pdo()->prepare("SELECT COUNT(*) FROM events WHERE category_id=:id AND status NOT IN ('archived','cancelled')");$query->execute(['id'=>$id]);if((int)$query->fetchColumn()>0)$this->fail('is_active','Aktív esemény használja a kategóriát.');}$this->connection->pdo()->prepare('UPDATE event_categories SET code=:code,name_hu=:hu,name_en=:en,description=:description,sort_order=:sort,is_active=:active WHERE id=:id')->execute($values+['id'=>$id]);}else{$this->connection->pdo()->prepare('INSERT INTO event_categories(code,name_hu,name_en,description,sort_order,is_active) VALUES (:code,:hu,:en,:description,:sort,:active)')->execute($values);$id=(int)$this->connection->pdo()->lastInsertId();}$this->audit->record('event.category_saved',$this->actor(),'event_category',(string)$id,newValues:$values);return$id;}

    /** @param array<string,mixed> $extra */ private function state(int $id,string $set,string $type,bool $notify=false,array $extra=[]):void{$actor=$this->actor();$this->connection->transaction(function(PDO $pdo)use($id,$set,$type,$notify,$extra,$actor):void{$sql="UPDATE events SET {$set},updated_at=UTC_TIMESTAMP(6),version=version+1 WHERE id=:id";preg_match_all('/:([a-zA-Z_][a-zA-Z0-9_]*)/',$sql,$matches);$values=array_intersect_key(['id'=>$id,'actor'=>$actor]+$extra,array_flip($matches[1]));$pdo->prepare($sql)->execute($values);$this->audience->materialize($id);$this->audit->record($type,$actor,'event',(string)$id,newValues:$extra);if($notify)$this->notifications->emit($type,$id,$extra);});}
    /** @param array<string,mixed> $event */ private function publicationStatus(array $event):string{return$event['publish_at']!==null&&strtotime($event['publish_at'].' UTC')>time()?'scheduled':'published';}
    /** @param array<string,mixed> $data */ private function validateAudience(array $data,bool $registration):void{$visible=isset($data['is_company_wide']);foreach(['visibility_organization_ids','visibility_group_ids','visibility_role_ids','visibility_user_ids']as$key)$visible=$visible||$this->ids($data[$key]??[])!==[];if(!$visible)$this->fail('visibility','Legalább egy láthatósági célcsoport szükséges.');if(!$registration)return;$eligible=isset($data['registration_company_wide']);foreach(['eligibility_organization_ids','eligibility_group_ids','eligibility_role_ids','eligibility_user_ids']as$key)$eligible=$eligible||$this->ids($data[$key]??[])!==[];if(!$eligible)$this->fail('eligibility','Regisztrációs eseményhez legalább egy jogosultsági célcsoport szükséges.');}

    /** @param array<string,mixed> $data @return array<string,mixed> */ private function validate(array $data):array{$starts=$this->utc($this->text($data,'starts_at'));$ends=$this->utc($this->text($data,'ends_at'));if(strtotime($ends)<=strtotime($starts))$this->fail('ends_at','A befejezés a kezdés után legyen.');$registration=isset($data['registration_enabled'])?1:0;$open=$this->nullableDate($data,'registration_open_at');$deadline=$this->nullableDate($data,'registration_deadline');if($open&&$deadline&&strtotime($deadline)<=strtotime($open))$this->fail('registration_deadline','A határidő a regisztráció megnyitása után legyen.');$recurrence=(string)($data['recurrence_type']??'none');if(!in_array($recurrence,['none','daily','weekly','biweekly','monthly'],true))$this->fail('recurrence_type','Érvénytelen ismétlődés.');$until=$recurrence==='none'?null:$this->nullable($data,'recurrence_until');if($recurrence!=='none'&&$until===null)$this->fail('recurrence_until','Ismétlődő sorozathoz záródátum szükséges.');if($until!==null){try{$until=BusinessDate::date($until);}catch(\Throwable){$this->fail('recurrence_until','Érvénytelen dátum.');}}$language=(string)($data['language']??'hu');if(!in_array($language,['hu','en'],true))$this->fail('language','Érvénytelen nyelv.');return['category'=>$this->requiredId($data,'category_id'),'organizer'=>$this->id($data,'organizer_user_id'),'title'=>$this->text($data,'title'),'summary'=>$this->text($data,'summary'),'description'=>$this->text($data,'description'),'language'=>$language,'location'=>$this->nullable($data,'location'),'online'=>$this->url($data,'online_meeting_url'),'starts'=>$starts,'ends'=>$ends,'registration'=>$registration,'registration_open'=>$registration?$open:null,'deadline'=>$registration?$deadline:null,'capacity'=>$registration?$this->positive($data,'max_attendees'):null,'publish_at'=>$this->nullableDate($data,'publish_at'),'recurrence'=>$recurrence,'recurrence_until'=>$until];}

    private function generateOccurrences(PDO $pdo,int $event,string $starts,string $ends,string $type,?string $until,bool $replace):void{if($replace){$query=$pdo->prepare("SELECT COUNT(*) FROM event_registrations WHERE event_id=:event AND status IN ('registered','waitlisted')");$query->execute(['event'=>$event]);if((int)$query->fetchColumn()>0)return;$pdo->prepare('DELETE FROM event_occurrences WHERE event_id=:event')->execute(['event'=>$event]);}$start=new DateTimeImmutable($starts,new DateTimeZone('UTC'));$end=new DateTimeImmutable($ends,new DateTimeZone('UTC'));$limit=$until?new DateTimeImmutable($until.' 23:59:59',new DateTimeZone('UTC')):$start;$query=$pdo->prepare("INSERT INTO event_occurrences(event_id,sequence_no,starts_at,ends_at,status) VALUES (?,?,?,?,'scheduled')");for($sequence=1;$start<=$limit&&$sequence<=366;$sequence++){$query->execute([$event,$sequence,$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s')]);if($type==='none')break;$step=match($type){'daily'=>'+1 day','weekly'=>'+1 week','biweekly'=>'+2 weeks','monthly'=>'+1 month'};$start=$start->modify($step);$end=$end->modify($step);}}
    /** @param list<int> $users */ private function replaceDelegates(PDO $pdo,int $event,array $users,int $actor):void{$pdo->prepare('DELETE FROM event_managers WHERE event_id=:event')->execute(['event'=>$event]);$query=$pdo->prepare('INSERT INTO event_managers(event_id,user_id,delegated_by,created_at) VALUES (?,?,?,UTC_TIMESTAMP(6))');foreach($users as$user)$query->execute([$event,$user,$actor]);if($users!==[])$this->audit->record('event.delegates_updated',$actor,'event',(string)$event,newValues:['manager_user_ids'=>$users]);}

    /** @return array<string,mixed> */ private function event(int $id):array{return$this->events->find($id)??throw new EventValidationException(['id'=>['Esemény nem található.']]);}private function actor():int{return$this->auth->id()??throw new EventAccessDenied();}
    private function utc(string $value):string{try{return BusinessDate::utcDateTime($value,$this->timezone);}catch(\Throwable){$this->fail('datetime','Érvénytelen dátum.');}}private function local(string $value):string{return(new DateTimeImmutable($value,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($this->timezone))->format('Y-m-d\TH:i');}
    /** @param array<string,mixed> $data */private function booleanOverride(array $data,string $key):?int{$value=(string)($data[$key]??'');return in_array($value,['0','1'],true)?(int)$value:null;}
    /** @param array<string,mixed> $data */private function nullableDate(array $data,string $key):?string{$value=$this->nullable($data,$key);return$value===null?null:$this->utc($value);}/** @param array<string,mixed> $data */private function url(array $data,string $key):?string{$value=$this->nullable($data,$key);if($value!==null&&filter_var($value,FILTER_VALIDATE_URL)===false)$this->fail($key,'Érvényes URL szükséges.');return$value;}/** @param array<string,mixed> $data */private function positive(array $data,string $key):?int{$value=(int)($data[$key]??0);return$value>0?$value:null;}/** @param array<string,mixed> $data */private function id(array $data,string $key):?int{$value=(int)($data[$key]??0);return$value>0?$value:null;}/** @param array<string,mixed> $data */private function requiredId(array $data,string $key):int{return$this->id($data,$key)??throw new EventValidationException([$key=>['Kötelező választás.']]);}/** @param array<string,mixed> $data */private function text(array $data,string $key):string{$value=trim((string)($data[$key]??''));if($value==='')$this->fail($key,'Kötelező mező.');return$value;}/** @param array<string,mixed> $data */private function nullable(array $data,string $key):?string{$value=trim((string)($data[$key]??''));return$value===''?null:$value;}/** @param array<string,mixed> $data */private function code(array $data):string{$value=strtolower($this->text($data,'code'));if(!preg_match('/^[a-z0-9][a-z0-9_-]{1,79}$/',$value))$this->fail('code','Érvénytelen kód.');return$value;}/** @return list<int> */private function ids(mixed $value):array{if(!is_array($value))$value=[$value];return array_values(array_unique(array_filter(array_map('intval',$value),static fn(int $id):bool=>$id>0)));}/** @param array<string,mixed> $values @return array<string,mixed> */private function safe(array $values):array{unset($values['_csrf']);return$values;}private function fail(string $key,string $message):never{throw new EventValidationException([$key=>[$message]]);}
}
