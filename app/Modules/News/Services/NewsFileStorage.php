<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Services;

use Intranet\Core\Http\UploadedFile;
use Intranet\Modules\News\Repositories\NewsFileRepository;
use Intranet\Core\Database\Connection;
use RuntimeException;

final class NewsFileStorage
{
    private const ALLOWED = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
        'application/pdf' => 'pdf',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        'text/plain' => 'txt',
    ];

    public function __construct(
        private readonly string $rootPath,
        private readonly int $maxBytes,
        private readonly string $environment,
        private readonly NewsFileRepository $files,
        private readonly ?Connection $connection = null,
    ) {
    }

    public function storeAndAttach(UploadedFile $upload, int $newsId, int $userId, string $purpose, bool $public = false): int
    {
        if (!$upload->isValid()) { throw new RuntimeException('Invalid uploaded file.'); }
        $limit=$purpose==='video'?$this->videoLimit():$this->maxBytes;
        if ($upload->size <= 0 || $upload->size > $limit) { throw new RuntimeException('Uploaded file exceeds the configured size limit.'); }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($upload->temporaryPath);
        $allowed=self::ALLOWED+['video/mp4'=>'mp4'];
        if (!is_string($mime) || !isset($allowed[$mime])) { throw new RuntimeException('Uploaded file type is not allowed.'); }
        if ($purpose === 'featured' && !str_starts_with($mime, 'image/')) { throw new RuntimeException('Featured file must be an image.'); }
        if($purpose==='video'&&($mime!=='video/mp4'||strtolower(pathinfo($upload->clientName,PATHINFO_EXTENSION))!=='mp4')){throw new RuntimeException('Only validated MP4 video is allowed.');}

        $relative = gmdate('Y/m');
        $directory = rtrim($this->rootPath, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) { throw new RuntimeException('Cannot create upload directory.'); }
        $randomName = bin2hex(random_bytes(24)) . '.' . $allowed[$mime];
        $destination = $directory . DIRECTORY_SEPARATOR . $randomName;
        $moved = move_uploaded_file($upload->temporaryPath, $destination);
        if (!$moved && $this->environment === 'testing') { $moved = copy($upload->temporaryPath, $destination); }
        if (!$moved) { throw new RuntimeException('Cannot store uploaded file.'); }

        try {
            $fileId = $this->files->createStoredFile([
                'path' => $relative, 'random' => $randomName,
                'original' => mb_substr(basename(str_replace('\\', '/', $upload->clientName)), 0, 255),
                'mime' => $mime, 'extension' => $allowed[$mime], 'size' => filesize($destination),
                'sha256' => hash_file('sha256', $destination),
            ], $userId);
            $this->files->attach($newsId, $fileId, $purpose, $public);
            return $fileId;
        } catch (\Throwable $exception) {
            @unlink($destination);
            throw $exception;
        }
    }
    private function videoLimit():int{if($this->connection===null)return max($this->maxBytes,104857600);try{$q=$this->connection->pdo()->prepare("SELECT JSON_UNQUOTE(setting_value) FROM system_settings WHERE setting_key='media.video.max_bytes'");$q->execute();$v=(int)$q->fetchColumn();return max(1048576,min(524288000,$v?:104857600));}catch(\Throwable){return 104857600;}}

    public function absolutePath(array $storedFile): string
    {
        $path = rtrim($this->rootPath, '/\\') . DIRECTORY_SEPARATOR
            . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $storedFile['storage_path']) . DIRECTORY_SEPARATOR
            . basename((string) $storedFile['random_name']);
        $root = realpath($this->rootPath);
        $real = realpath($path);
        if ($root === false || $real === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) { throw new RuntimeException('Stored file path is invalid.'); }
        return $real;
    }
}
