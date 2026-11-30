<?php

declare(strict_types=1);

namespace Portrino\PxDbmigrator\Tests\Unit\DirectoryIterator;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Portrino\PxDbmigrator\DirectoryIterator\SortableDirectoryIterator;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(SortableDirectoryIterator::class)]
final class SortableDirectoryIteratorTest extends UnitTestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = sys_get_temp_dir() . '/px_dbmigrator_' . bin2hex(random_bytes(4));
        mkdir($this->path);
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir($this->path, true);
        parent::tearDown();
    }

    #[Test]
    public function filesAreSortedByteWiseByFilename(): void
    {
        foreach (['b.sh', '2.sql', '1696560849-pages.sql', '10.sql', '123', 'B.sql'] as $filename) {
            touch($this->path . '/' . $filename);
        }

        self::assertSame(
            ['10.sql', '123', '1696560849-pages.sql', '2.sql', 'B.sql', 'b.sh'],
            $this->filenames()
        );
    }

    #[Test]
    public function dotEntriesAreSkippedButDirectoriesAreKept(): void
    {
        touch($this->path . '/1.sql');
        mkdir($this->path . '/archive');

        self::assertSame(['1.sql', 'archive'], $this->filenames());
    }

    #[Test]
    public function emptyDirectoryYieldsNothing(): void
    {
        self::assertSame([], $this->filenames());
    }

    /**
     * @return list<string>
     */
    private function filenames(): array
    {
        $filenames = [];
        foreach (new SortableDirectoryIterator($this->path) as $fileInfo) {
            $filenames[] = $fileInfo->getFilename();
        }
        return $filenames;
    }
}
