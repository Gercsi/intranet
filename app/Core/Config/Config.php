<?php

declare(strict_types=1);

namespace Intranet\Core\Config;

use InvalidArgumentException;

final class Config
{
    /** @param array<string, mixed> $values */
    public function __construct(private readonly array $values)
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->values;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    public function requireString(string $key): string
    {
        $value = $this->get($key);
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException(sprintf('Missing required configuration: %s', $key));
        }

        return $value;
    }
}
