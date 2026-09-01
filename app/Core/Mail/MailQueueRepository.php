<?php

declare(strict_types=1);

namespace Intranet\Core\Mail;

use Intranet\Core\Database\Connection;
use PDO;

final class MailQueueRepository
{
    public function __construct(private readonly Connection $connection) {}

    /** @param array<string,mixed> $mail */
    public function enqueue(array $mail): ?int
    {
        if(filter_var((string)$mail['recipient_email'],FILTER_VALIDATE_EMAIL)===false){return null;}
        $q=$this->connection->pdo()->prepare("INSERT IGNORE INTO mail_queue(idempotency_key,source_event_id,correlation_id,flow_name,template_id,recipient_user_id,recipient_email,recipient_name,locale,subject,body_html,body_text,business_type,business_id,status,scheduled_at,max_attempts) VALUES(:key,:event,:correlation,:flow,:template,:user,:email,:name,:locale,:subject,:html,:text,:business_type,:business_id,'pending',:scheduled,:max_attempts)");
        $q->execute([
            'key'=>$mail['idempotency_key'],'event'=>$mail['source_event_id']??null,'correlation'=>$mail['correlation_id']??null,
            'flow'=>$mail['flow_name'],'template'=>$mail['template_id']??null,'user'=>$mail['recipient_user_id']??null,
            'email'=>mb_strtolower(trim((string)$mail['recipient_email'])),'name'=>trim((string)($mail['recipient_name']??''))?:null,
            'locale'=>$mail['locale']??'hu','subject'=>$mail['subject'],'html'=>$mail['body_html'],'text'=>$mail['body_text'],
            'business_type'=>$mail['business_type']??null,'business_id'=>$mail['business_id']??null,
            'scheduled'=>$mail['scheduled_at']??gmdate('Y-m-d H:i:s.u'),'max_attempts'=>$mail['max_attempts']??5,
        ]);
        return$q->rowCount()===1?(int)$this->connection->pdo()->lastInsertId():null;
    }

    /** @param array<string,mixed> $mail */
    public function enqueueDigest(array $mail, int $ticketId): ?int
    {
        if(filter_var((string)$mail['recipient_email'],FILTER_VALIDATE_EMAIL)===false){return null;}
        return $this->connection->transaction(function(PDO $pdo)use($mail,$ticketId):?int{
            $lookup=$pdo->prepare("SELECT id,body_html,body_text,status FROM mail_queue WHERE idempotency_key=? FOR UPDATE");$lookup->execute([$mail['idempotency_key']]);$existing=$lookup->fetch();
            $htmlBlock='<!--ticket:'.$ticketId.'-->'.(string)$mail['body_html'].'<!--/ticket:'.$ticketId.'-->';
            $textBlock='[ticket:'.$ticketId."]\n".(string)$mail['body_text']."\n[/ticket:{$ticketId}]";
            if($existing!==false){
                if(!in_array($existing['status'],['pending','retry'],true)){return null;}
                $html=$this->replaceBlock((string)$existing['body_html'],$htmlBlock,'<!--ticket:'.$ticketId.'-->','<!--/ticket:'.$ticketId.'-->');
                $text=$this->replaceBlock((string)$existing['body_text'],$textBlock,'[ticket:'.$ticketId."]\n","\n[/ticket:{$ticketId}]");
                $pdo->prepare("UPDATE mail_queue SET body_html=?,body_text=?,scheduled_at=?,correlation_id=?,status='pending',next_retry_at=NULL WHERE id=?")->execute([$html,$text,$mail['scheduled_at'],$mail['correlation_id']??null,$existing['id']]);
                return(int)$existing['id'];
            }
            $mail['body_html']='<h1>ACE Intranet – Ticket összefoglaló</h1>'.$htmlBlock;
            $mail['body_text']="ACE Intranet – Ticket összefoglaló\n\n".$textBlock;
            return $this->enqueue($mail);
        });
    }

    /** @return list<array<string,mixed>> */
    public function claim(int $limit): array
    {
        return $this->connection->transaction(function(PDO $pdo)use($limit):array{
            $q=$pdo->prepare("SELECT * FROM mail_queue WHERE status IN ('pending','retry') AND scheduled_at<=UTC_TIMESTAMP(6) AND (next_retry_at IS NULL OR next_retry_at<=UTC_TIMESTAMP(6)) ORDER BY id LIMIT ".max(1,min(200,$limit)).' FOR UPDATE');$q->execute();$rows=$q->fetchAll();
            if($rows!==[]){$ids=array_column($rows,'id');$marks=implode(',',array_fill(0,count($ids),'?'));$u=$pdo->prepare("UPDATE mail_queue SET status='processing',processing_started_at=UTC_TIMESTAMP(6),attempt_count=attempt_count+1 WHERE id IN ({$marks})");$u->execute($ids);foreach($rows as&$row){$row['attempt_count']=(int)$row['attempt_count']+1;}}
            return$rows;
        });
    }

    public function sent(int$id,int$duration):void{$this->connection->transaction(function(PDO$p)use($id,$duration):void{$p->prepare("UPDATE mail_queue SET status='sent',sent_at=UTC_TIMESTAMP(6),last_error=NULL,next_retry_at=NULL WHERE id=?")->execute([$id]);$p->prepare("INSERT INTO mail_delivery_logs(mail_queue_id,outcome,duration_ms) VALUES(?,'sent',?)")->execute([$id,$duration]);});}
    public function failed(int$id,string$error,int$attempt,int$max,int$duration):void
    {
        $retry=$attempt<$max;$minutes=min(60,2**max(0,$attempt-1));$safe=mb_substr($error,0,1000);
        $this->connection->transaction(function(PDO$p)use($id,$safe,$retry,$minutes,$duration):void{$p->prepare("UPDATE mail_queue SET status=?,last_error=?,next_retry_at=".($retry?'DATE_ADD(UTC_TIMESTAMP(6),INTERVAL '.$minutes.' MINUTE)':'NULL')." WHERE id=?")->execute([$retry?'retry':'failed',$safe,$id]);$p->prepare("INSERT INTO mail_delivery_logs(mail_queue_id,outcome,error_message,duration_ms) VALUES(?,?,?,?)")->execute([$id,$retry?'retry':'failed',$safe,$duration]);});
    }

    /** @return list<array<string,mixed>> */
    public function deliveries(int$limit=500):array{$q=$this->connection->pdo()->query('SELECT q.*,u.display_name user_display_name FROM mail_queue q LEFT JOIN users u ON u.id=q.recipient_user_id ORDER BY q.id DESC LIMIT '.max(1,min(2000,$limit)));return$q->fetchAll();}

    private function replaceBlock(string$current,string$replacement,string$start,string$end):string
    {
        $from=strpos($current,$start);if($from===false){return$current."\n".$replacement;}$to=strpos($current,$end,$from);if($to===false){return$current."\n".$replacement;}$to+=strlen($end);return substr($current,0,$from).$replacement.substr($current,$to);
    }
}
