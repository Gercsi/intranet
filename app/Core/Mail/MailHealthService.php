<?php

declare(strict_types=1);

namespace Intranet\Core\Mail;

use Intranet\Core\Database\Connection;

final class MailHealthService
{
    public function __construct(private readonly Connection$connection,private readonly MailConfiguration$config,private readonly SmtpTransport$transport){}
    /** @return array<string,mixed> */ public function status():array{return$this->config->publicSummary()+($this->connection->pdo()->query('SELECT last_success_at,last_error_at,last_error FROM smtp_health WHERE id=1')->fetch()?:[]);}
    public function test():void{try{$this->transport->testConnection();$this->connection->pdo()->exec("UPDATE smtp_health SET last_success_at=UTC_TIMESTAMP(6),last_error=NULL WHERE id=1");}catch(\Throwable$e){$q=$this->connection->pdo()->prepare('UPDATE smtp_health SET last_error_at=UTC_TIMESTAMP(6),last_error=? WHERE id=1');$q->execute([mb_substr($e->getMessage(),0,1000)]);throw$e;}}
}
