<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/app',
        __DIR__ . '/include',
        __DIR__ . '/index.php',
        __DIR__ . '/top.php',
        __DIR__ . '/reloadFilters.php',
        __DIR__ . '/import.php',
    ])
    ->withAutoloadPaths([__DIR__ . '/vendor/autoload.php'])
    ->withPhpSets(php85: true);
