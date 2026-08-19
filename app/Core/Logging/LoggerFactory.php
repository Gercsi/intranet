<?php

declare(strict_types=1);

namespace Intranet\Core\Logging;

use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Level;
use Monolog\Logger;

final class LoggerFactory
{
    public static function create(string $path, string $level): Logger
    {
        $handler = new RotatingFileHandler($path, 30, Level::fromName($level));
        $handler->setFormatter(new JsonFormatter());
        return new Logger('intranet', [$handler]);
    }
}
