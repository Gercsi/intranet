<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Repositories;

use Intranet\Core\Database\Connection;

final class TicketFileRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @param array<string,mixed> $file */
    public function createStoredFile(array $file,int $userId): int { $q=$this->connection->pdo()->prepare("INSERT INTO stored_files(storage_disk,storage_path,random_name,original_name,mime_type,extension,size_bytes,sha256,uploaded_by,scan_status,created_at) VALUES ('private',:path,:random,:original,:mime,:extension,:size,:sha256,:user,'not_configured',UTC_TIMESTAMP(6))");$q->execute($file+['user'=>$userId]);return(int)$this->connection->pdo()->lastInsertId(); }
    public function attach(int $ticketId,int $fileId,?int $commentId=null): void { $q=$this->connection->pdo()->prepare('INSERT INTO ticket_files(ticket_id,file_id,comment_id,uploaded_at) VALUES (:ticket,:file,:comment,UTC_TIMESTAMP(6))');$q->execute(['ticket'=>$ticketId,'file'=>$fileId,'comment'=>$commentId]); }
    /** @return list<array<string,mixed>> */
    public function forTicket(int $ticketId): array { $q=$this->connection->pdo()->prepare('SELECT sf.*,tf.comment_id FROM ticket_files tf INNER JOIN stored_files sf ON sf.id=tf.file_id WHERE tf.ticket_id=:ticket AND sf.deleted_at IS NULL ORDER BY tf.uploaded_at');$q->execute(['ticket'=>$ticketId]);return$q->fetchAll(); }
    /** @return array<string,mixed>|null */
    public function find(int $fileId): ?array { $q=$this->connection->pdo()->prepare('SELECT sf.*,tf.ticket_id,tf.comment_id FROM stored_files sf INNER JOIN ticket_files tf ON tf.file_id=sf.id WHERE sf.id=:file AND sf.deleted_at IS NULL LIMIT 1');$q->execute(['file'=>$fileId]);$r=$q->fetch();return is_array($r)?$r:null; }
}
