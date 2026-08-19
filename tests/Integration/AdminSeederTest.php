<?php

declare(strict_types=1);

namespace Tests\Integration;

use Intranet\Core\Database\AdminSeeder;
use RuntimeException;
use Tests\Support\DatabaseTestCase;

final class AdminSeederTest extends DatabaseTestCase
{
    public function testSeederRejectsWeakPasswordWithoutCreatingUser(): void
    {
        $this->expectException(RuntimeException::class);
        (new AdminSeeder(self::$connection))->run('weak_' . bin2hex(random_bytes(3)), 'weak@example.test', 'Weak Test', 'short');
    }

    public function testSeederDoesNotOverwriteExistingCredential(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $seeder = new AdminSeeder(self::$connection);
        $seeder->run('duplicate_' . $suffix, 'duplicate_' . $suffix . '@example.test', 'Duplicate Test', 'Secure-Test!Pass9-' . $suffix);
        $this->expectException(RuntimeException::class);
        $seeder->run('duplicate_' . $suffix, 'other_' . $suffix . '@example.test', 'Duplicate Test', 'Another-Secure!Pass9-' . $suffix);
    }
}
