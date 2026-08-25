<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Repositories;

use Intranet\Core\Database\Connection;

final class NewsFileRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function createStoredFile(array $file, int $userId): int
    {
        $query = $this->connection->pdo()->prepare(
            "INSERT INTO stored_files (storage_disk, storage_path, random_name, original_name, mime_type, extension, size_bytes, sha256, uploaded_by, scan_status, created_at) "
            . "VALUES ('private', :path, :random, :original, :mime, :extension, :size, :sha256, :user, 'not_configured', UTC_TIMESTAMP(6))",
        );
        $query->execute($file + ['user' => $userId]);
        return (int) $this->connection->pdo()->lastInsertId();
    }

    public function attach(int $newsId, int $fileId, string $purpose, bool $public = false): void
    {
        if ($purpose === 'featured') {
            $query = $this->connection->pdo()->prepare("DELETE FROM news_files WHERE news_id = :news AND purpose = 'featured'");
            $query->execute(['news' => $newsId]);
        }
        $query = $this->connection->pdo()->prepare('INSERT INTO news_files (news_id, file_id, purpose, is_public, sort_order) VALUES (:news, :file, :purpose, :public, 0)');
        $query->execute(['news' => $newsId, 'file' => $fileId, 'purpose' => $purpose, 'public' => $public ? 1 : 0]);
    }

    /** @return list<array<string, mixed>> */
    public function forNews(int $newsId): array
    {
        $query = $this->connection->pdo()->prepare(
            'SELECT sf.*, nf.purpose, nf.is_public FROM news_files nf INNER JOIN stored_files sf ON sf.id = nf.file_id '
            . 'WHERE nf.news_id = :news AND sf.deleted_at IS NULL ORDER BY nf.purpose DESC, nf.sort_order, sf.id',
        );
        $query->execute(['news' => $newsId]);
        return $query->fetchAll();
    }

    /** @return list<array<string,mixed>> */
    public function publicForNews(int $newsId): array
    {
        $query=$this->connection->pdo()->prepare('SELECT sf.*,nf.purpose,nf.is_public FROM news_files nf INNER JOIN stored_files sf ON sf.id=nf.file_id WHERE nf.news_id=:news AND nf.is_public=1 AND sf.deleted_at IS NULL ORDER BY nf.purpose DESC,nf.sort_order,sf.id');
        $query->execute(['news'=>$newsId]);
        return $query->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function findPublic(int $fileId): ?array
    {
        $query=$this->connection->pdo()->prepare("SELECT sf.*,nf.news_id,nf.purpose FROM stored_files sf INNER JOIN news_files nf ON nf.file_id=sf.id INNER JOIN news n ON n.id=nf.news_id WHERE sf.id=:file AND sf.deleted_at IS NULL AND nf.is_public=1 AND n.is_public=1 AND n.is_company_wide=1 AND n.status='published' AND n.published_at<=UTC_TIMESTAMP(6) AND (n.expires_at IS NULL OR n.expires_at>UTC_TIMESTAMP(6)) AND NOT EXISTS(SELECT 1 FROM news_target_organizational_units x WHERE x.news_id=n.id) AND NOT EXISTS(SELECT 1 FROM news_target_groups x WHERE x.news_id=n.id) AND NOT EXISTS(SELECT 1 FROM news_target_roles x WHERE x.news_id=n.id) AND NOT EXISTS(SELECT 1 FROM news_target_users x WHERE x.news_id=n.id) LIMIT 1");
        $query->execute(['file'=>$fileId]); $row=$query->fetch(); return is_array($row)?$row:null;
    }

    /** @param list<int> $publicFileIds */
    public function setPublicFlags(int $newsId, array $publicFileIds): void
    {
        $this->connection->pdo()->prepare('UPDATE news_files SET is_public=0 WHERE news_id=:news')->execute(['news'=>$newsId]);
        if ($publicFileIds===[]) return;
        $marks=implode(',',array_fill(0,count($publicFileIds),'?'));
        $this->connection->pdo()->prepare("UPDATE news_files SET is_public=1 WHERE news_id=? AND file_id IN ({$marks})")->execute(array_merge([$newsId],$publicFileIds));
    }

    /** @return array<string, mixed>|null */
    public function findForVisibleNews(int $fileId, int $userId): ?array
    {
        $query = $this->connection->pdo()->prepare(
            "SELECT sf.*, nf.news_id, nf.purpose FROM stored_files sf INNER JOIN news_files nf ON nf.file_id = sf.id "
            . "INNER JOIN news n ON n.id = nf.news_id INNER JOIN news_recipients nr ON nr.news_id = n.id AND nr.user_id = :user "
            . "WHERE sf.id = :file AND sf.deleted_at IS NULL AND n.status = 'published' AND n.published_at <= UTC_TIMESTAMP(6) "
            . 'AND (n.expires_at IS NULL OR n.expires_at > UTC_TIMESTAMP(6)) LIMIT 1',
        );
        $query->execute(['file' => $fileId, 'user' => $userId]);
        $row = $query->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findForManagedNews(int $fileId): ?array
    {
        $query = $this->connection->pdo()->prepare('SELECT sf.*, nf.news_id, nf.purpose FROM stored_files sf INNER JOIN news_files nf ON nf.file_id = sf.id WHERE sf.id = :file LIMIT 1');
        $query->execute(['file' => $fileId]);
        $row = $query->fetch();
        return is_array($row) ? $row : null;
    }
}
