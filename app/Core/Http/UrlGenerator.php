<?php

declare(strict_types=1);

namespace Intranet\Core\Http;

final class UrlGenerator
{
    public function __construct(private readonly string $basePath)
    {
    }

    public function to(string $path): string
    {
        return $this->basePath . '/' . ltrim($path, '/');
    }
}
