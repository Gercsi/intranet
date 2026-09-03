<?php

declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\DatabaseTestCase;

final class TrainingSchemaTest extends DatabaseTestCase
{
    public function testP0TrainingTablesAndPermissionsExist(): void
    {
        $tables=self::$connection->pdo()->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
        foreach(['training_courses','training_course_versions','training_classrooms','training_enrollments','training_modules','training_lessons','training_questions','training_assessments','training_attempts','training_certificates','qualifications','user_qualifications','training_recertifications'] as $table) self::assertContains($table,$tables);
        $count=(int)self::$connection->pdo()->query("SELECT COUNT(*) FROM permissions WHERE code LIKE 'training.%'")->fetchColumn();self::assertSame(15,$count);
    }

    public function testSystemAdminDoesNotReceiveBusinessTrainingPermissions(): void
    {
        $count=(int)self::$connection->pdo()->query("SELECT COUNT(*) FROM role_permissions rp INNER JOIN roles r ON r.id=rp.role_id INNER JOIN permissions p ON p.id=rp.permission_id WHERE r.code='system_admin' AND p.code LIKE 'training.%'")->fetchColumn();
        self::assertSame(0,$count);
    }
}
