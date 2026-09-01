<?php

declare(strict_types=1);

namespace Intranet\Modules\Gallery\Services;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Database\Connection;

final class GalleryScheduler
{
    public function __construct(private readonly Connection $connection, private readonly AuditLogger $audit) {}

    public function run(): int
    {
        return $this->connection->transaction(function (): int {
            $rows = $this->connection->pdo()->query("SELECT id FROM galleries WHERE status='scheduled' AND publish_at<=UTC_TIMESTAMP(6) AND (expires_at IS NULL OR expires_at>UTC_TIMESTAMP(6)) FOR UPDATE")->fetchAll();
            if ($rows === []) { return 0; }
            $ids = array_map('intval', array_column($rows, 'id'));
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $this->connection->pdo()->prepare("UPDATE galleries SET status='published' WHERE id IN ({$marks})")->execute($ids);
            foreach ($ids as $id) { $this->audit->record('gallery.published_scheduled', null, 'gallery', (string) $id); }
            return count($ids);
        });
    }
}
