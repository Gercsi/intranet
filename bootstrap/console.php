<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use Intranet\Core\Config\ConfigFactory;
use Intranet\Core\Database\Connection;

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
Dotenv::createImmutable($basePath)->safeLoad();
$config = ConfigFactory::fromEnvironment($basePath);
date_default_timezone_set((string) $config->get('app.timezone', 'Europe/Budapest'));

return ['base_path' => $basePath, 'config' => $config, 'connection' => new Connection($config)];
