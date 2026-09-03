<?php

declare(strict_types=1);

namespace Tests\Integration;

use PDO;
use Tests\Support\DatabaseTestCase;

final class BookingSchemaTest extends DatabaseTestCase
{
    public function testBookingTablesAndPermissionCatalogExist(): void
    {
        $tables = self::$connection->pdo()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        foreach ([
            'booking_resource_types', 'booking_resources', 'booking_resource_audiences',
            'booking_availability_rules', 'booking_availability_overrides', 'booking_custom_fields',
            'booking_custom_values', 'booking_recurrence_series', 'resource_bookings',
            'booking_waitlist', 'booking_notification_deliveries',
        ] as $table) {
            self::assertContains($table, $tables);
        }

        self::assertSame(8, (int) self::$connection->pdo()->query("SELECT COUNT(*) FROM permissions WHERE code LIKE 'booking.%'")->fetchColumn());
        self::assertGreaterThanOrEqual(7, (int) self::$connection->pdo()->query('SELECT COUNT(*) FROM booking_resource_types')->fetchColumn());
    }

    public function testDefaultRoleBoundariesDoNotGrantBusinessAdministrationToSystemAdmin(): void
    {
        $pdo = self::$connection->pdo();
        self::assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM role_permissions rp INNER JOIN roles r ON r.id=rp.role_id INNER JOIN permissions p ON p.id=rp.permission_id WHERE r.code='system_admin' AND p.code LIKE 'booking.%'")->fetchColumn());
        self::assertSame(3, (int) $pdo->query("SELECT COUNT(*) FROM role_permissions rp INNER JOIN roles r ON r.id=rp.role_id INNER JOIN permissions p ON p.id=rp.permission_id WHERE r.code='intranet_user' AND p.code LIKE 'booking.%'")->fetchColumn());
    }
}
