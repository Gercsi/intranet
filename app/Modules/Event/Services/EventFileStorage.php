<?php

declare(strict_types=1);

namespace Intranet\Modules\Event\Services;

use Intranet\Core\Http\UploadedFile;
use Intranet\Modules\Event\Repositories\EventFileRepository;
use RuntimeException;

final class EventFileStorage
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
        private readonly EventFileRepository $files,
    ) {}

    public function storeAndAttach(UploadedFile $upload, int $eventId, int $userId, string $purpose): int
    {
        if (!$upload->isValid()) { throw new RuntimeException('A feltöltött fájl érvénytelen.'); }
        if ($upload->size <= 0 || $upload->size > $this->maxBytes) { throw new RuntimeException('A fájl meghaladja a megengedett méretet.'); }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($upload->temporaryPath);
        if (!is_string($mime) || !isset(self::ALLOWED[$mime])) { throw new RuntimeException('Ez a fájltípus nem engedélyezett.'); }
        if ($purpose === 'featured' && !str_starts_with($mime, 'image/')) { throw new RuntimeException('A kiemelt fájl csak kép lehet.'); }

        $relative = gmdate('Y/m');
        $directory = rtrim($this->rootPath, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) { throw new RuntimeException('A feltöltési könyvtár nem hozható létre.'); }
        $random = bin2hex(random_bytes(24)) . '.' . self::ALLOWED[$mime];
        $destination = $directory . DIRECTORY_SEPARATOR . $random;
        $moved = move_uploaded_file($upload->temporaryPath, $destination);
        if (!$moved && $this->environment === 'testing') { $moved = copy($upload->temporaryPath, $destination); }
        if (!$moved) { throw new RuntimeException('A fájl nem tárolható.'); }

        try {
            $fileId = $this->files->createStoredFile([
                'path' => $relative, 'random' => $random,
                'original' => mb_substr(basename(str_replace('\\', '/', $upload->clientName)), 0, 255),
                'mime' => $mime, 'extension' => self::ALLOWED[$mime], 'size' => filesize($destination),
                'sha256' => hash_file('sha256', $destination),
            ], $userId);
            $this->files->attach($eventId, $fileId, $purpose);
            return $fileId;
        } catch (\Throwable $exception) {
            @unlink($destination);
            throw $exception;
        }
    }

    /** @param array<string,mixed> $storedFile */
    public function absolutePath(array $storedFile): string
    {
        $path = rtrim($this->rootPath, '/\\') . DIRECTORY_SEPARATOR
            . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $storedFile['storage_path']) . DIRECTORY_SEPARATOR
            . basename((string) $storedFile['random_name']);
        $root = realpath($this->rootPath); $real = realpath($path);
        if ($root === false || $real === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) { throw new RuntimeException('A tárolt fájl útvonala érvénytelen.'); }
        return $real;
    }
}
