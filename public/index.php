<?php

declare(strict_types=1);

use Intranet\Core\Config\ConfigFactory;
use Intranet\Core\Http\Request;

$basePath = dirname(__DIR__);
ini_set('display_errors', '0');
if (!is_file($basePath . '/vendor/autoload.php')) {
    http_response_code(503);
    echo 'Application dependencies are not installed.';
    exit;
}

try {
    /** @var \Intranet\Core\Http\Application $app */
    $app = require $basePath . '/bootstrap/app.php';
    $config = ConfigFactory::fromEnvironment($basePath);
    $app->run(Request::fromGlobals((string) $config->get('app.base_path', '')));
} catch (Throwable $exception) {
    $requestId = bin2hex(random_bytes(12));
    error_log(sprintf('[%s] Intranet bootstrap failure: %s', $requestId, $exception->getMessage()));
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    echo "The application is temporarily unavailable. Reference: {$requestId}";
}
