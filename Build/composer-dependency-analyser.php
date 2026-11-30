<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;

return (new Configuration())
    ->addPathToScan(__DIR__ . '/../Classes', isDev: false)
    ->addPathToScan(__DIR__ . '/../Tests', isDev: true);
