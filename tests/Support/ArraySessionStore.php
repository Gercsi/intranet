<?php

declare(strict_types=1);

namespace Tests\Support;

use Intranet\Core\Session\SessionStoreInterface;

final class ArraySessionStore implements SessionStoreInterface
{
    /** @var array<string, mixed> */
    public array $values = [];
    public int $regenerations = 0;
    public bool $invalidated = false;

    public function get(string $key, mixed $default = null): mixed { return $this->values[$key] ?? $default; }
    public function put(string $key, mixed $value): void { $this->values[$key] = $value; }
    public function remove(string $key): void { unset($this->values[$key]); }
    public function regenerate(bool $deleteOldSession = true): void { $this->regenerations++; }
    public function invalidate(): void { $this->values = []; $this->invalidated = true; }
}
