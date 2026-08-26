<?php

declare(strict_types=1);

namespace Tests\Integration;

use Intranet\Core\Database\MigrationRunner;
use Tests\Support\DatabaseTestCase;

final class MigrationTest extends DatabaseTestCase
{
    public function testAllMigrationsAreAppliedWithValidChecksums(): void
    {
        $status = (new MigrationRunner(self::$connection, dirname(__DIR__, 2) . '/database/migrations'))->status();
        self::assertCount(16, $status);
        foreach ($status as $migration) {
            self::assertTrue($migration['applied']);
            self::assertTrue($migration['checksum_valid']);
        }
    }

    public function testExpectedFoundationTablesExist(): void
    {
        $tables = self::$connection->pdo()->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
        foreach (['users', 'user_sessions', 'permissions', 'audit_logs', 'tickets', 'ticket_form_fields', 'ticket_relations', 'outbox_events'] as $table) {
            self::assertContains($table, $tables);
        }
    }

    public function testLatestMigrationCanRollBackAndReapply(): void
    {
        // The test database is intentionally reused between test invocations. Clear only
        // Ticketing fixtures that can validly prevent a destructive schema rollback.
        self::$connection->pdo()->exec('DELETE FROM tickets');
        self::$connection->pdo()->exec('DELETE FROM ticket_routing_rules');
        self::$connection->pdo()->exec('DELETE FROM ticket_sla_targets');
        self::$connection->pdo()->exec('DELETE FROM ticket_sla_policies');
        self::$connection->pdo()->exec('DELETE FROM business_calendar_holidays');
        $runner = new MigrationRunner(self::$connection, dirname(__DIR__, 2) . '/database/migrations');
        self::assertSame('016_uat_ux_events_occurrence_overrides', $runner->down());
        self::assertFalse($runner->status()['016_uat_ux_events_occurrence_overrides']['applied']);
        self::assertSame(['016_uat_ux_events_occurrence_overrides'], $runner->migrate());
        self::assertTrue($runner->status()['016_uat_ux_events_occurrence_overrides']['applied']);
    }
}
