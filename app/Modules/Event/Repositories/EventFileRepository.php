<?php

declare(strict_types=1);

namespace Intranet\Modules\Event\Repositories;

use Intranet\Core\Database\Connection;

final class EventFileRepository
{
    public function __construct(private readonly Connection $connection) {}

    /** @param array<string,mixed> $file */
    public function createStoredFile(array $file, int $userId): int
    {
        $query = $this->connection->pdo()->prepare(
            "INSERT INTO stored_files(storage_disk,storage_path,random_name,original_name,mime_type,extension,size_bytes,sha256,uploaded_by,scan_status,created_at) "
            . "VALUES ('private',:path,:random,:original,:mime,:extension,:size,:sha256,:user,'not_configured',UTC_TIMESTAMP(6))",
        );
        $query->execute($file + ['user' => $userId]);
        return (int) $this->connection->pdo()->lastInsertId();
    }

    public function attach(int $eventId, int $fileId, string $purpose): void
    {
        if ($purpose === 'featured') {
            $query = $this->connection->pdo()->prepare("DELETE FROM event_files WHERE event_id=:event AND purpose='featured'");
            $query->execute(['event' => $eventId]);
        }
        $query = $this->connection->pdo()->prepare('INSERT INTO event_files(event_id,file_id,purpose) VALUES (:event,:file,:purpose)');
        $query->execute(['event' => $eventId, 'file' => $fileId, 'purpose' => $purpose]);
    }

    /** @return list<array<string,mixed>> */
    public function forEvent(int $eventId): array
    {
        $query = $this->connection->pdo()->prepare(
            'SELECT sf.*,ef.purpose FROM event_files ef INNER JOIN stored_files sf ON sf.id=ef.file_id '
            . 'WHERE ef.event_id=:event AND sf.deleted_at IS NULL ORDER BY ef.purpose DESC,sf.id',
        );
        $query->execute(['event' => $eventId]);
        return $query->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function find(int $fileId): ?array
    {
        $query = $this->connection->pdo()->prepare(
            'SELECT sf.*,ef.event_id,ef.purpose FROM event_files ef INNER JOIN stored_files sf ON sf.id=ef.file_id '
            . 'WHERE sf.id=:file AND sf.deleted_at IS NULL LIMIT 1',
        );
        $query->execute(['file' => $fileId]);
        $row = $query->fetch();
        return is_array($row) ? $row : null;
    }
}
