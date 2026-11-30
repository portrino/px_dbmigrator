<?php

namespace Portrino\PxDbmigrator\DirectoryIterator;

/**
 * @implements \IteratorAggregate<string, \SplFileInfo>
 */
class SortableDirectoryIterator implements \IteratorAggregate
{
    /**
     * @var array<string, \SplFileInfo>
     */
    private readonly array $files;

    public function __construct(string $path)
    {
        $files = [];
        foreach (new \DirectoryIterator($path) as $file) {
            if ($file->isDot()) {
                continue;
            }
            $files[$file->getFilename()] = $file->getFileInfo();
        }
        // SORT_STRING compares byte-wise like the former strcmp(), also for numeric filenames
        ksort($files, SORT_STRING);
        $this->files = $files;
    }

    public function getIterator(): \Traversable
    {
        return new \ArrayIterator($this->files);
    }
}
