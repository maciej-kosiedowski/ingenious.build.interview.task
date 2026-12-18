<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/tests',
        __DIR__ . '/bootstrap/app.php',
    ])
    ->withSkip([
        __DIR__ . '/src/Modules/Notifications',
        __DIR__ . '/tests/Unit/Notification',
        __DIR__ . '/tests/Feature/Notification',
        __DIR__ . '/tests/TestCase.php',
    ])
    ->withCache(__DIR__ . '/.rector-cache')
    ->withPhpSets(php85: true)
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        privatization: true,
        phpunitCodeQuality: true,
    )
    ->withAttributesSets(phpunit: true)
    ->withImportNames(importShortClasses: false, removeUnusedImports: true);
