<?php

use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([__DIR__ . '/test'])
    ->withPreparedSets(phpunitCodeQuality: true, phpunitMockToStub: true);
