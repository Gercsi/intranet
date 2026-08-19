<?php

declare(strict_types=1);

namespace Intranet\Core\Session;

interface SessionStoreInterface
{
    public function get(string $key, mixed $default = null): mixed;
    public function put(string $key, mixed $value): void;
    public function remove(string $key): void;
    public function regenerate(bool $deleteOldSession = true): void;
    public function invalidate(): void;
}
