<?php

declare(strict_types=1);

namespace Tests\Integration;

use Intranet\Core\Session\DatabaseSessionHandler;
use Tests\Support\DatabaseTestCase;

final class SessionHandlerTest extends DatabaseTestCase
{
    public function testSessionPayloadIsPersistedReadAndDestroyedByHashedId(): void
    {
        $_SESSION = [];
        $handler = new DatabaseSessionHandler(self::$connection, 3600, self::$config->requireString('app.key'), '127.0.0.1', 'PHPUnit');
        $id = bin2hex(random_bytes(24));
        self::assertTrue($handler->write($id, 'payload-data'));
        self::assertSame('payload-data', $handler->read($id));
        $storedId = self::$connection->pdo()->query('SELECT id_hash FROM user_sessions ORDER BY created_at DESC LIMIT 1')->fetchColumn();
        self::assertNotSame($id, $storedId);
        self::assertTrue($handler->destroy($id));
        self::assertSame('', $handler->read($id));
    }
}
