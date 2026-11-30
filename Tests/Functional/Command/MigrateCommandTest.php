<?php

declare(strict_types=1);

namespace Portrino\PxDbmigrator\Tests\Functional\Command;

use KonradMichalik\Ttt\Attribute\WithTypo3ConfVars;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Portrino\PxDbmigrator\Command\MigrateCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(MigrateCommand::class)]
#[WithTypo3ConfVars(['EXTENSIONS' => ['px_dbmigrator' => [
    'migrationFolderPath' => 'migrations',
    // PATH lookup: /usr/local/bin in DDEV, /usr/bin on most other systems
    'mysqlBinaryPath' => 'mysql',
    // relative to the public path, the command chdir()s there
    'typo3BinaryPath' => './fake-typo3',
]]])]
final class MigrateCommandTest extends FunctionalTestCase
{
    private const SPECIAL_CHARS_USER = 'px_dbmigrator_test';

    private const SPECIAL_CHARS_PASSWORD = 'p$HOME`id`"x\'y\\z';

    protected array $testExtensionsToLoad = ['portrino/px_dbmigrator'];

    private string $migrationPath;

    private string $originalWorkingDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        // the command chdir()s into the public path for *.sh and *.typo3cms files
        $this->originalWorkingDirectory = (string)getcwd();
        // the test instance (and its files) is shared by all tests of this class
        $this->migrationPath = Environment::getPublicPath() . '/migrations';
        GeneralUtility::rmdir($this->migrationPath, true);
        mkdir($this->migrationPath);
        foreach (['typo3cms-calls.log', 'shell-migration-was-here'] as $leftover) {
            @unlink(Environment::getPublicPath() . '/' . $leftover);
        }

        // Stands in for typo3BinaryPath: records its arguments, fails on "fail"
        $fakeTypo3Binary = Environment::getPublicPath() . '/fake-typo3';
        file_put_contents(
            $fakeTypo3Binary,
            "#!/bin/sh\necho \"\$@\" >> typo3cms-calls.log\n[ \"\$1\" = fail ] && { echo 'command failed'; exit 1; }\nexit 0\n"
        );
        chmod($fakeTypo3Binary, 0755);
    }

    protected function tearDown(): void
    {
        chdir($this->originalWorkingDirectory);
        parent::tearDown();
    }

    #[Test]
    public function sqlMigrationIsExecutedAndRecordedOnce(): void
    {
        $this->addMigration('1-page.sql', $this->insertPageSql(4711));

        $tester = $this->runMigrations();
        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Migration of 1 file completed.', $tester->getDisplay());
        self::assertTrue($this->pageExists(4711));
        self::assertTrue($this->migrationStatus('1-page.sql')['success'] ?? false);

        $secondRun = $this->runMigrations();
        self::assertSame(Command::SUCCESS, $secondRun->getStatusCode());
        self::assertStringContainsString('Everything up to date.', $secondRun->getDisplay());
    }

    #[Test]
    public function missingMigrationFolderIsCreatedAndTheRunSucceeds(): void
    {
        GeneralUtility::rmdir($this->migrationPath, true);

        $tester = $this->runMigrations();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertDirectoryExists($this->migrationPath);
        self::assertStringContainsString('Everything up to date.', $tester->getDisplay());
    }

    #[Test]
    public function migrationStopsAtFirstFailingFileAndDoesNotRecordIt(): void
    {
        $this->addMigration('1-ok.sql', $this->insertPageSql(1));
        $this->addMigration('2-broken.sql', 'INSERT INTO table_that_does_not_exist VALUES (1);');
        $this->addMigration('3-later.sql', $this->insertPageSql(3));

        $tester = $this->runMigrations();

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('File 2-broken.sql', $tester->getDisplay());
        self::assertTrue($this->pageExists(1));
        self::assertFalse($this->pageExists(3));
        self::assertNotNull($this->migrationStatus('1-ok.sql'));
        self::assertNull($this->migrationStatus('2-broken.sql'));
        self::assertNull($this->migrationStatus('3-later.sql'));
    }

    /**
     * @see https://github.com/portrino/px_dbmigrator/issues/5
     */
    #[Test]
    #[WithTypo3ConfVars(['DB' => ['Connections' => ['Default' => [
        'user' => self::SPECIAL_CHARS_USER,
        'password' => self::SPECIAL_CHARS_PASSWORD,
    ]]]])]
    public function sqlMigrationWorksWithShellSpecialCharsInDatabasePassword(): void
    {
        // The connection opened in setUp() still uses the test framework's credentials
        $connection = $this->getConnectionPool()->getConnectionByName(ConnectionPool::DEFAULT_CONNECTION_NAME);
        $user = self::SPECIAL_CHARS_USER;
        $connection->executeStatement(sprintf("DROP USER IF EXISTS '%s'@'%%'", $user));
        $connection->executeStatement(sprintf(
            "CREATE USER '%s'@'%%' IDENTIFIED BY %s",
            $user,
            $connection->quote(self::SPECIAL_CHARS_PASSWORD)
        ));
        $connection->executeStatement(sprintf("GRANT ALL ON `%s`.* TO '%s'@'%%'", $connection->getDatabase(), $user));

        try {
            $this->addMigration('1-page.sql', $this->insertPageSql(5));
            $tester = $this->runMigrations();
        } finally {
            $connection->executeStatement(sprintf("DROP USER '%s'@'%%'", $user));
        }

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertTrue($this->pageExists(5));
    }

    #[Test]
    public function shellMigrationRunsInPublicPath(): void
    {
        $this->addMigration('1-touch.sh', 'touch shell-migration-was-here');

        $tester = $this->runMigrations();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertFileExists(Environment::getPublicPath() . '/shell-migration-was-here');
        self::assertNotNull($this->migrationStatus('1-touch.sh'));
    }

    #[Test]
    public function failingShellMigrationIsReportedAndNotRecorded(): void
    {
        $this->addMigration('1-fail.sh', "echo 'shell said no'\nexit 3");

        $tester = $this->runMigrations();

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('shell said no', $tester->getDisplay());
        self::assertNull($this->migrationStatus('1-fail.sh'));
    }

    #[Test]
    #[TestWith(['1-commands.typo3'])]
    #[TestWith(['1-commands.typo3cms'], 'former extension')]
    public function typo3MigrationPassesEveryCommandLineButComments(string $filename): void
    {
        $this->addMigration(
            $filename,
            "# a comment\ncache:flush\n\n// another comment\nupgrade:run --no-interaction\n"
        );

        $tester = $this->runMigrations();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertTrue($this->migrationStatus($filename)['success'] ?? false);
        self::assertSame(
            "cache:flush\nupgrade:run --no-interaction\n",
            file_get_contents(Environment::getPublicPath() . '/typo3cms-calls.log')
        );
    }

    #[Test]
    #[WithTypo3ConfVars(['EXTENSIONS' => ['px_dbmigrator' => [
        'typo3BinaryPath' => '',
        'typo3cmsBinaryPath' => './fake-typo3',
    ]]])]
    public function legacyTypo3cmsBinaryPathIsUsedWhenTypo3BinaryPathIsEmpty(): void
    {
        $this->addMigration('1-commands.typo3cms', 'cache:flush');

        $tester = $this->runMigrations();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame("cache:flush\n", file_get_contents(Environment::getPublicPath() . '/typo3cms-calls.log'));
    }

    #[Test]
    #[WithTypo3ConfVars(['EXTENSIONS' => ['px_dbmigrator' => ['typo3cmsBinaryPath' => './missing-binary']]])]
    public function typo3BinaryPathTakesPrecedenceOverLegacySetting(): void
    {
        $this->addMigration('1-commands.typo3cms', 'cache:flush');

        $tester = $this->runMigrations();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame("cache:flush\n", file_get_contents(Environment::getPublicPath() . '/typo3cms-calls.log'));
    }

    /**
     * The former template default './vendor/bin/typo3' counts as not configured
     */
    #[Test]
    #[TestWith([true, 'vendor/bin/typo3'], 'composer mode: below the project path')]
    #[TestWith([false, 'public/typo3/sysext/core/bin/typo3'], 'classic mode: below the public path')]
    #[WithTypo3ConfVars(['EXTENSIONS' => ['px_dbmigrator' => [
        'typo3BinaryPath' => '',
        'typo3cmsBinaryPath' => './vendor/bin/typo3',
    ]]])]
    public function defaultTypo3BinaryDependsOnInstallationMode(bool $composerMode, string $binary): void
    {
        // A public path below the project path, like Composer's web-dir "public"
        $projectPath = Environment::getPublicPath() . '/project';
        $publicPath = $projectPath . '/public';
        GeneralUtility::rmdir($projectPath, true);
        GeneralUtility::mkdir_deep($publicPath . '/migrations');
        GeneralUtility::mkdir_deep(dirname($projectPath . '/' . $binary));
        copy(Environment::getPublicPath() . '/fake-typo3', $projectPath . '/' . $binary);
        chmod($projectPath . '/' . $binary, 0755);
        file_put_contents($publicPath . '/migrations/1-commands.typo3cms', "cache:flush\n");

        $tester = $this->runMigrationsWithPaths($composerMode, $projectPath, $publicPath);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame("cache:flush\n", file_get_contents($publicPath . '/typo3cms-calls.log'));
    }

    #[Test]
    #[TestWith(
        [new WithTypo3ConfVars(['EXTENSIONS' => ['px_dbmigrator' => ['migrationFolderPath' => '']]])],
        'empty default: project root'
    )]
    #[TestWith(
        [new WithTypo3ConfVars(['EXTENSIONS' => ['px_dbmigrator' => ['migrationFolderPath' => '../migrations']]])],
        'configured path: relative to the web root'
    )]
    public function migrationFolderBesideASeparateWebRoot(WithTypo3ConfVars $configuration): void
    {
        // A public path below the project path, like Composer's web-dir "public"
        $projectPath = Environment::getPublicPath() . '/project';
        $publicPath = $projectPath . '/public';
        GeneralUtility::rmdir($projectPath, true);
        GeneralUtility::mkdir_deep($publicPath);
        GeneralUtility::mkdir_deep($projectPath . '/migrations');
        file_put_contents($projectPath . '/migrations/1-page.sql', $this->insertPageSql(7));

        $tester = $this->runMigrationsWithPaths(true, $projectPath, $publicPath);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Migration path: ' . realpath($projectPath . '/migrations'), $tester->getDisplay());
        self::assertTrue($this->pageExists(7));
    }

    #[Test]
    public function failingTypo3cmsCommandStopsTheFile(): void
    {
        $this->addMigration('1-commands.typo3cms', "fail\ncache:flush\n");

        $tester = $this->runMigrations();

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('command failed', $tester->getDisplay());
        self::assertSame("fail\n", file_get_contents(Environment::getPublicPath() . '/typo3cms-calls.log'));
        self::assertNull($this->migrationStatus('1-commands.typo3cms'));
    }

    #[Test]
    public function fileWithUnknownExtensionIsRecordedWithoutBeingExecuted(): void
    {
        $this->addMigration('README.md', 'Not a migration');

        $tester = $this->runMigrations();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertTrue($this->migrationStatus('README.md')['success'] ?? false);
    }

    #[Test]
    public function migrationsRecordedInLegacyNamespaceAreNotExecutedAgain(): void
    {
        $this->getConnectionPool()->getConnectionForTable('sys_registry')->insert('sys_registry', [
            'entry_namespace' => 'Appzap\\Migrator',
            'entry_key' => 'migrationStatus:1-page.sql',
            'entry_value' => serialize(['tstamp' => 1, 'success' => true]),
        ]);
        $this->addMigration('1-page.sql', $this->insertPageSql(1));

        $tester = $this->runMigrations();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Everything up to date.', $tester->getDisplay());
        self::assertFalse($this->pageExists(1));
        self::assertNotNull($this->migrationStatus('1-page.sql'));
    }

    private function runMigrations(): CommandTester
    {
        $command = $this->get(CommandRegistry::class)->getCommandByIdentifier('migration:migrateall');
        $tester = new CommandTester($command);
        $tester->execute([]);
        return $tester;
    }

    /**
     * Runs the command in another installation layout; the test framework's instance has
     * project path = public path
     */
    private function runMigrationsWithPaths(bool $composerMode, string $projectPath, string $publicPath): CommandTester
    {
        $originalEnvironment = [
            Environment::getContext(),
            Environment::isCli(),
            Environment::isComposerMode(),
            Environment::getProjectPath(),
            Environment::getPublicPath(),
            Environment::getVarPath(),
            Environment::getConfigPath(),
            Environment::getCurrentScript(),
            Environment::isWindows() ? 'WINDOWS' : 'UNIX',
        ];
        Environment::initialize(
            Environment::getContext(),
            true,
            $composerMode,
            $projectPath,
            $publicPath,
            Environment::getVarPath(),
            Environment::getConfigPath(),
            Environment::getCurrentScript(),
            $originalEnvironment[8]
        );
        try {
            return $this->runMigrations();
        } finally {
            Environment::initialize(...$originalEnvironment);
        }
    }

    private function addMigration(string $filename, string $content): void
    {
        file_put_contents($this->migrationPath . '/' . $filename, $content . "\n");
    }

    private function insertPageSql(int $uid): string
    {
        return sprintf("INSERT INTO pages (uid, pid, title) VALUES (%d, 0, 'Created by migration');", $uid);
    }

    private function pageExists(int $uid): bool
    {
        return $this->getConnectionPool()->getConnectionForTable('pages')
            ->count('uid', 'pages', ['uid' => $uid]) === 1;
    }

    /**
     * Read from the database, not through the Registry, which caches entries in memory
     *
     * @return array{tstamp: int|null, success: bool}|null
     */
    private function migrationStatus(string $filename): ?array
    {
        $value = $this->getConnectionPool()->getConnectionForTable('sys_registry')
            ->select(
                ['entry_value'],
                'sys_registry',
                ['entry_namespace' => 'PxDbmigrator', 'entry_key' => 'migrationStatus:' . $filename]
            )
            ->fetchOne();
        if (!is_string($value)) {
            return null;
        }
        /** @var array{tstamp: int|null, success: bool} $status */
        $status = unserialize($value, ['allowed_classes' => false]);
        return $status;
    }
}
