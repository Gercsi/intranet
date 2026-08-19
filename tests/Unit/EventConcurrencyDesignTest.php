<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class EventConcurrencyDesignTest extends TestCase
{
    public function testCapacityAndWaitlistUseLocksAndDatabaseUniqueness():void
    {
        $service=file_get_contents(dirname(__DIR__,2).'/app/Modules/Event/Services/EventRegistrationService.php');
        $migration=file_get_contents(dirname(__DIR__,2).'/database/migrations/010_events_module.sql');
        self::assertStringContainsString('FOR UPDATE',$service);
        self::assertStringContainsString('uq_event_occurrence_user UNIQUE (occurrence_id,user_id)',$migration);
        self::assertStringContainsString('uq_event_occurrence_queue UNIQUE (occurrence_id,queue_position)',$migration);
        self::assertStringContainsString("status='registered'",$service);
    }
}
