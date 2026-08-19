<?php

declare(strict_types=1);

namespace Intranet\Core\Validation;

final class Validator
{
    /**
     * @param array<string, mixed> $data
     * @param array<string, list<string>> $rules
     */
    public function validate(array $data, array $rules): ValidationResult
    {
        $errors = [];
        foreach ($rules as $field => $fieldRules) {
            $value = $data[$field] ?? null;
            foreach ($fieldRules as $rule) {
                [$name, $argument] = array_pad(explode(':', $rule, 2), 2, null);
                $message = match ($name) {
                    'required' => ($value === null || (is_string($value) && trim($value) === '')) ? 'validation.required' : null,
                    'string' => ($value !== null && !is_string($value)) ? 'validation.string' : null,
                    'email' => ($value !== null && filter_var($value, FILTER_VALIDATE_EMAIL) === false) ? 'validation.email' : null,
                    'max' => (is_string($value) && mb_strlen($value) > (int) $argument) ? 'validation.max' : null,
                    'min' => (is_string($value) && mb_strlen($value) < (int) $argument) ? 'validation.min' : null,
                    'in' => ($value !== null && !in_array($value, explode(',', (string) $argument), true)) ? 'validation.in' : null,
                    default => 'validation.unknown_rule',
                };
                if ($message !== null) {
                    $errors[$field][] = $message;
                }
            }
        }
        return new ValidationResult($errors);
    }
}
