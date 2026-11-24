<?php

namespace Lagdo\DbAdmin\Support\Service\Storage;

use League\Flysystem\Filesystem;

use function is_string;
use function Jaxon\storage;
use function number_format;

trait StorageMixin
{
    /**
     * @var string
     */
    public const DATETIME_FORMAT = 'Y-m-d H:i:s.v';

    /**
     * @param int|null $size
     *
     * @return string
     */
    private function formatSize(int|null $size): string
    {
        return match(true) {
            $size === null => '',
            $size >= 1 << 30 => number_format($size / (1 << 30), 2) . 'GB',
            $size >= 1 << 20 => number_format($size / (1 << 20), 2) . 'MB',
            $size >= 1 << 10 => number_format($size / (1 << 10), 2) . 'KB',
            default => number_format($size) . ' bytes',
        };
    }

    /**
     * @param array $options
     *
     * @return Filesystem|null
     */
    private function makeStorage(array $options): Filesystem|null
    {
        $directory = $options['directory'] ?? null;
        if(is_string($directory))
        {
            return storage()->adapter('local')->make($directory);
        }

        $storage = $options['storage'] ?? null;
        return is_string($storage) ? storage()->get($storage) : null;
    }
}
