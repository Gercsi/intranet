<?php

declare(strict_types=1);

namespace Tests\Support;

use Intranet\Core\Config\Config;
use Intranet\Core\Config\ConfigFactory;
use Intranet\Core\Database\Connection;
use Intranet\Core\Database\MigrationRunner;
use PDO;
use PHPUnit\Framework\TestCase;

abstract class DatabaseTestCase extends TestCase
{
    protected static Config $config;
    protected static Connection $connection;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $host = (string) ($_ENV['DB_HOST'] ?? '127.0.0.1');
        $port = (int) ($_ENV['DB_PORT'] ?? 3306);
        $database = (string) ($_ENV['DB_DATABASE'] ?? 'intranet_test');
        if (!preg_match('/^[A-Za-z0-9_]+$/', $database)) {
            self::fail('Unsafe test database name.');
        }
        $server = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", (string) ($_ENV['DB_USERNAME'] ?? 'root'), (string) ($_ENV['DB_PASSWORD'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $server->exec("CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        self::$config = ConfigFactory::fromEnvironment(dirname(__DIR__, 2));
        self::$connection = new Connection(self::$config);
        (new MigrationRunner(self::$connection, dirname(__DIR__, 2) . '/database/migrations'))->migrate();
    }
}
