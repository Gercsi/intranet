<?php

declare(strict_types=1);

$basePath = dirname(__DIR__);
$source = $basePath . '/vendor/twbs/bootstrap/dist';
$target = $basePath . '/public/assets/vendor/bootstrap';
if (!is_dir($source)) {
    fwrite(STDERR, "Bootstrap package is not installed.\n");
    exit(1);
}
foreach (['css/bootstrap.min.css', 'js/bootstrap.bundle.min.js'] as $relative) {
    $destination = $target . '/' . $relative;
    if (!is_dir(dirname($destination)) && !mkdir(dirname($destination), 0775, true) && !is_dir(dirname($destination))) {
        throw new RuntimeException('Cannot create asset directory.');
    }
    if (!copy($source . '/' . $relative, $destination)) {
        throw new RuntimeException("Cannot copy asset: {$relative}");
    }
}
echo "Bootstrap assets installed.\n";
