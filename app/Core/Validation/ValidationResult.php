<?php

declare(strict_types=1);

namespace Intranet\Core\Validation;

final class ValidationResult
{
    /** @param array<string, list<string>> $errors */
    public function __construct(private readonly array $errors)
    {
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    /** @return array<string, list<string>> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function first(string $field): ?string
    {
        return $this->errors[$field][0] ?? null;
    }
}
