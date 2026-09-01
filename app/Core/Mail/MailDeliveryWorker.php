<?php

declare(strict_types=1);

namespace Intranet\Core\Mail;

use Intranet\Core\Database\Connection;

final class MailDeliveryWorker
{
    public function __construct(private readonly Connection$connection,private readonly MailQueueRepository$queue,private readonly SmtpTransport$transport){}

    /** @return array{claimed:int,sent:int,failed:int} */
    public function run(int$batch):array
    {
        $rows=$this->queue->claim($batch);$sent=0;$failed=0;
        foreach($rows as$row){$start=microtime(true);try{$this->transport->send((string)$row['recipient_email'],(string)($row['recipient_name']??''),(string)$row['subject'],(string)$row['body_html'],(string)$row['body_text']);$duration=(int)round((microtime(true)-$start)*1000);$this->queue->sent((int)$row['id'],$duration);$this->syncNewsletter((int)$row['id'],'sent');$this->health(null);$sent++;}catch(\Throwable$e){$duration=(int)round((microtime(true)-$start)*1000);$terminal=(int)$row['attempt_count']>=(int)$row['max_attempts'];$this->queue->failed((int)$row['id'],$e->getMessage(),(int)$row['attempt_count'],(int)$row['max_attempts'],$duration);if($terminal){$this->syncNewsletter((int)$row['id'],'failed');}$this->health($e->getMessage());$failed++;}}
        return['claimed'=>count($rows),'sent'=>$sent,'failed'=>$failed];
    }

    private function health(?string$error):void{$q=$this->connection->pdo()->prepare($error===null?'UPDATE smtp_health SET last_success_at=UTC_TIMESTAMP(6),last_error=NULL WHERE id=1':'UPDATE smtp_health SET last_error_at=UTC_TIMESTAMP(6),last_error=? WHERE id=1');$q->execute($error===null?[]:[mb_substr($error,0,1000)]);}

    private function syncNewsletter(int$mailQueueId,string$status):void
    {
        $pdo=$this->connection->pdo();
        $q=$pdo->prepare("SELECT run_id FROM newsletter_deliveries WHERE mail_queue_id=? LIMIT 1");$q->execute([$mailQueueId]);$run=$q->fetchColumn();if($run===false)return;
        $pdo->prepare("UPDATE newsletter_deliveries SET status=?,sent_at=IF(?='sent',UTC_TIMESTAMP(6),sent_at) WHERE mail_queue_id=?")->execute([$status,$status,$mailQueueId]);
        $pdo->prepare("UPDATE newsletter_runs SET sent_count=(SELECT COUNT(*) FROM newsletter_deliveries WHERE run_id=? AND status='sent'),failed_count=(SELECT COUNT(*) FROM newsletter_deliveries WHERE run_id=? AND status='failed') WHERE id=?")->execute([$run,$run,$run]);
    }
}
