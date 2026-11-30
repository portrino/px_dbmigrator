<?php

declare(strict_types=1);

/*
 * Shared PHPUnit bootstrap. Works in the extension root (.Build/vendor) and in the
 * DDEV instances (.Build/<version>/vendor), where this package is a path dependency
 * and Composer doesn't load its autoload-dev.
 */
/** @var \Composer\Autoload\ClassLoader $classLoader */
$classLoader = require PHPUNIT_COMPOSER_INSTALL;
$classLoader->addPsr4('Portrino\\PxDbmigrator\\Tests\\', dirname(__DIR__) . '/Tests/');

if (getenv('PX_DBMIGRATOR_FUNCTIONAL') === '1') {
    require \Composer\InstalledVersions::getInstallPath('typo3/testing-framework')
        . '/Resources/Core/Build/FunctionalTestsBootstrap.php';
}
