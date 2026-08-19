<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Core\Validation\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testValidPayloadPasses(): void
    {
        $result = (new Validator())->validate(['email' => 'user@example.com'], ['email' => ['required', 'email', 'max:254']]);
        self::assertTrue($result->isValid());
    }

    public function testInvalidPayloadCollectsErrors(): void
    {
        $result = (new Validator())->validate(['email' => 'bad'], ['email' => ['email', 'min:10']]);
        self::assertFalse($result->isValid());
        self::assertCount(2, $result->errors()['email']);
    }
}
