<?php

namespace Lagdo\DbAdmin\Support\Service\Export;

/**
 * Read and write database export files.
 */
abstract class AbstractStorage implements StorageInterface
{
    /**
     * @inheritDoc
     */
    public function dumps(): array
    {
        return [];
    }
}
