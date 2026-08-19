<?php

declare(strict_types=1);

namespace Tests\Integration;

use Intranet\Core\AppFactory;
use Intranet\Core\Http\Application;
use Tests\Support\DatabaseTestCase;

final class EventApplicationWiringTest extends DatabaseTestCase
{
    public function testApplicationFactoryBuildsWithEventsModule():void
    {
        self::assertInstanceOf(Application::class,AppFactory::create(self::$config));
    }
}
