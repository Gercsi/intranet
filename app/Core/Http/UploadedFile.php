<?php

declare(strict_types=1);

namespace Intranet\Core\Http;

final class UploadedFile
{
    public function __construct(
        public readonly string $clientName,
        public readonly string $temporaryPath,
        public readonly int $size,
        public readonly int $error,
    ) {
    }

    public function isValid(): bool
    {
        return $this->error === UPLOAD_ERR_OK && $this->temporaryPath !== '' && is_file($this->temporaryPath);
    }
}
