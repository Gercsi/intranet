<?php

declare(strict_types=1);

namespace Intranet\Core\Mail;

use Intranet\Core\Database\Connection;

final class OutboxMailProjector
{
    public function __construct(
        private readonly Connection$connection,private readonly MessageTemplateRepository$templates,
        private readonly TemplateRenderer$renderer,private readonly MailQueueRepository$queue,
        private readonly string$appUrl,private readonly int$maxAttempts,
    ){}

    /** @return array{events:int,queued:int,skipped:int,failed:int} */
    public function run(int$limit=250):array
    {
        $q=$this->connection->pdo()->query("SELECT * FROM outbox_events WHERE processed_at IS NULL AND available_at<=UTC_TIMESTAMP(6) AND aggregate_type='ticket' ORDER BY id LIMIT ".max(1,min(1000,$limit)));
        $events=$q->fetchAll();$groups=[];
        foreach($events as$event){$payload=json_decode((string)$event['payload'],true)?:[];$key=(string)($payload['correlation_id']??$event['event_id']);$groups[$key][]=$event+['_payload'=>$payload];}
        $queued=0;$skipped=0;$failed=0;
        foreach($groups as$correlation=>$items){try{$result=$this->projectGroup($correlation,$items);$queued+=$result;$skipped+=($result===0?count($items):0);$this->mark($items,null);}catch(\Throwable$e){$failed+=count($items);$this->mark($items,$e->getMessage());}}
        return['events'=>count($events),'queued'=>$queued,'skipped'=>$skipped,'failed'=>$failed];
    }

    /** @param list<array<string,mixed>> $items */
    private function projectGroup(string$correlation,array$items):int
    {
        $types=array_column($items,'event_type');
        if(array_filter($types,static fn($t)=>$t==='ticket.internal_note_added')!==[]){return 0;}
        $supported=['ticket.created','ticket.assigned','ticket.reassigned','ticket.status_changed','ticket.public_comment_added','ticket.resolved','ticket.closed','ticket.reopened','ticket.cancelled'];
        $types=array_values(array_intersect($types,$supported));if($types===[]){return 0;}
        $ticketId=(int)$items[0]['aggregate_id'];$ticket=$this->ticket($ticketId);if($ticket===null){return 0;}
        $payload=[];foreach($items as$item){$payload=array_replace($payload,$item['_payload']);}
        $flow=count($types)>1?'ticket.updated':(string)$types[0];
        $setting=$this->setting($flow)??$this->setting('ticket.updated');if($setting===null||!(bool)$setting['is_active']){return 0;}
        if(!$this->transitionEnabled($setting,$payload)){return 0;}
        $template=$this->templates->activeFor($flow,(string)$ticket['locale'])??$this->templates->activeFor('ticket.updated',(string)$ticket['locale']);if($template===null){return 0;}
        $recipients=$this->recipients($ticket,json_decode((string)$setting['recipient_rules'],true)?:[],$payload,$flow);$count=0;
        foreach($recipients as$user){$values=$this->variables($ticket,$user,$payload);$allowed=json_decode((string)$template['allowed_variables'],true)?:[];$subject=$this->renderer->render((string)$template['subject_template'],$allowed,$values);if(preg_match('/[\r\n]/',$subject)){continue;}$html=$this->renderer->render((string)$template['html_template'],$allowed,$values,true);$text=$this->renderer->render((string)$template['text_template'],$allowed,$values);
            $mode=(string)$setting['delivery_mode'];$scheduled=gmdate('Y-m-d H:i:s');$idKey=$correlation.':'.$user['id'].':'.$ticketId;
            if($mode==='digest'){$interval=(int)$setting['digest_interval_minutes'];$window=(int)(floor(time()/($interval*60))*$interval*60+$interval*60);$scheduled=gmdate('Y-m-d H:i:s',$window);$idKey='digest:'.$window.':'.$user['id'];}
            $mail=['idempotency_key'=>hash('sha256',$idKey),'source_event_id'=>$items[0]['event_id'],'correlation_id'=>$correlation,'flow_name'=>$mode==='digest'?'ticket.digest':$flow,'template_id'=>(int)$template['id'],'recipient_user_id'=>(int)$user['id'],'recipient_email'=>$user['email'],'recipient_name'=>$user['display_name'],'locale'=>$user['locale'],'subject'=>$mode==='digest'?'ACE Intranet – Ticket összefoglaló':$subject,'body_html'=>$html,'body_text'=>$text,'business_type'=>$mode==='digest'?'ticket_digest':'ticket','business_id'=>$mode==='digest'?(string)$window:(string)$ticketId,'scheduled_at'=>$scheduled,'max_attempts'=>$this->maxAttempts];
            $id=$mode==='digest'?$this->queue->enqueueDigest($mail,$ticketId):$this->queue->enqueue($mail);if($id!==null){$count++;}
        }
        return$count;
    }

    /** @return array<string,mixed>|null */ private function setting(string$flow):?array{$q=$this->connection->pdo()->prepare('SELECT * FROM mail_flow_settings WHERE flow_name=?');$q->execute([$flow]);return$q->fetch()?:null;}
    /** @return array<string,mixed>|null */ private function ticket(int$id):?array{$q=$this->connection->pdo()->prepare("SELECT t.*,u.display_name requester_name,u.locale,u.email requester_email,tp.code priority_name,ts.code status_name,ou.name resolver_organization FROM tickets t INNER JOIN users u ON u.id=t.requester_user_id INNER JOIN ticket_priorities tp ON tp.id=t.priority_id INNER JOIN ticket_statuses ts ON ts.id=t.status_id INNER JOIN organizational_units ou ON ou.id=t.destination_organizational_unit_id WHERE t.id=?");$q->execute([$id]);return$q->fetch()?:null;}

    /** @param array<string,mixed> $ticket @param array<string,mixed> $rules @param array<string,mixed> $payload @return list<array<string,mixed>> */
    private function recipients(array$ticket,array$rules,array$payload,string$flow):array
    {
        $ids=[];$add=static function(?int$id)use(&$ids):void{if($id!==null&&$id>0)$ids[$id]=true;};
        if(!empty($rules['requester']))$add((int)$ticket['requester_user_id']);if(!empty($rules['assignee']))$add($ticket['assignee_user_id']===null?null:(int)$ticket['assignee_user_id']);
        if(!empty($rules['watchers'])){$q=$this->connection->pdo()->prepare('SELECT user_id FROM ticket_watchers WHERE ticket_id=?');$q->execute([(int)$ticket['id']]);foreach($q->fetchAll(\PDO::FETCH_COLUMN)as$id)$add((int)$id);}
        if(!empty($rules['queue_agents'])&&$ticket['queue_id']!==null){$q=$this->connection->pdo()->prepare("SELECT user_id FROM ticket_queue_agents WHERE queue_id=? AND (?='normal' OR can_view_restricted=1 OR is_manager=1)");$q->execute([(int)$ticket['queue_id'],$ticket['visibility']]);foreach($q->fetchAll(\PDO::FETCH_COLUMN)as$id)$add((int)$id);}
        $actor=(int)($payload['actor_user_id']??0);if($flow==='ticket.public_comment_added'){if($actor===(int)$ticket['requester_user_id'])unset($ids[(int)$ticket['requester_user_id']]);else{$requester=(int)$ticket['requester_user_id'];$watchers=array_filter(array_keys($ids),fn($id)=>$id!==$actor&&$id!==$requester);$ids=array_fill_keys(array_merge([$requester],$watchers),true);}}
        unset($ids[$actor]);if($ids===[])return[];$marks=implode(',',array_fill(0,count($ids),'?'));
        $sql="SELECT DISTINCT u.id,u.email,u.display_name,u.locale FROM users u WHERE u.status='active' AND u.id IN ({$marks}) AND (u.id IN (?,?,?) OR EXISTS(SELECT 1 FROM ticket_explicit_access ea WHERE ea.ticket_id=? AND ea.user_id=u.id) OR EXISTS(SELECT 1 FROM ticket_queue_agents qa WHERE qa.queue_id=? AND qa.user_id=u.id AND (?='normal' OR qa.can_view_restricted=1 OR qa.is_manager=1)) OR (?='normal' AND EXISTS(SELECT 1 FROM ticket_watchers w WHERE w.ticket_id=? AND w.user_id=u.id)))";
        $params=array_merge(array_keys($ids),[(int)$ticket['requester_user_id'],(int)$ticket['creator_user_id'],(int)($ticket['assignee_user_id']??0),(int)$ticket['id'],(int)($ticket['queue_id']??0),$ticket['visibility'],$ticket['visibility'],(int)$ticket['id']]);$q=$this->connection->pdo()->prepare($sql);$q->execute($params);return$q->fetchAll();
    }

    /** @param array<string,mixed>$ticket @param array<string,mixed>$user @param array<string,mixed>$payload @return array<string,string> */ private function variables(array$ticket,array$user,array$payload):array{return['user_name'=>(string)$user['display_name'],'user_email'=>(string)$user['email'],'resolver_name'=>(string)$user['display_name'],'resolver_organization'=>(string)$ticket['resolver_organization'],'requester_name'=>(string)$ticket['requester_name'],'ticket_id'=>(string)$ticket['public_id'],'ticket_title'=>(string)$ticket['title'],'ticket_status'=>(string)($payload['to']??$ticket['status_name']),'ticket_priority'=>(string)$ticket['priority_name'],'ticket_url'=>$this->appUrl.'/tickets/'.$ticket['id'],'comment'=>(string)($payload['comment']??''),'created_at'=>gmdate('c')];}
    /** @param array<string,mixed>$setting @param array<string,mixed>$payload */ private function transitionEnabled(array$setting,array$payload):bool{$rules=json_decode((string)($setting['transition_rules']??''),true);if(!is_array($rules)||!isset($payload['from'],$payload['to']))return true;$key=$payload['from'].'>'.$payload['to'];return!array_key_exists($key,$rules)||(bool)$rules[$key];}
    /** @param list<array<string,mixed>>$items */ private function mark(array$items,?string$error):void{$ids=array_column($items,'id');$marks=implode(',',array_fill(0,count($ids),'?'));if($error===null){$this->connection->pdo()->prepare("UPDATE outbox_events SET processed_at=UTC_TIMESTAMP(6),last_error=NULL WHERE id IN ({$marks})")->execute($ids);return;}$params=array_merge([mb_substr($error,0,1000)],$ids);$this->connection->pdo()->prepare("UPDATE outbox_events SET attempts=attempts+1,last_error=?,available_at=DATE_ADD(UTC_TIMESTAMP(6),INTERVAL LEAST(60,POW(2,attempts)) MINUTE) WHERE id IN ({$marks})")->execute($params);}
}
