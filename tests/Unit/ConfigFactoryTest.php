<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Core\Config\ConfigFactory;
use PHPUnit\Framework\TestCase;

final class ConfigFactoryTest extends TestCase
{
    public function testProcessEnvironmentIsUsedWhenSuperglobalsDoNotContainKey(): void
    {
        $env = $_ENV['APP_URL'] ?? null;
        $server = $_SERVER['APP_URL'] ?? null;
        unset($_ENV['APP_URL'], $_SERVER['APP_URL']);
        putenv('APP_URL=http://process-env.test/base');
        try {
            self::assertSame('http://process-env.test/base', ConfigFactory::fromEnvironment(dirname(__DIR__, 2))->get('app.url'));
        } finally {
            putenv('APP_URL');
            if ($env !== null) { $_ENV['APP_URL'] = $env; }
            if ($server !== null) { $_SERVER['APP_URL'] = $server; }
        }
    }
}
