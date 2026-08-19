<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use Intranet\Core\AppFactory;
use Intranet\Core\Config\ConfigFactory;

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
Dotenv::createImmutable($basePath)->safeLoad();
$config = ConfigFactory::fromEnvironment($basePath);
date_default_timezone_set((string) $config->get('app.timezone', 'Europe/Budapest'));

return AppFactory::create($config);
