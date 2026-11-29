<?php

namespace Lagdo\DbAdmin\Support\Service\Storage;

use Lagdo\DbAdmin\Support\Driver\DriverProxy;
use League\Flysystem\FileAttributes;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemException;
use League\Flysystem\StorageAttributes;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToWriteFile;
use DateTime;

use function array_combine;
use function array_diff_key;
use function array_filter;
use function array_map;
use function hash;
use function json_decode;
use function json_encode;
use function round;

trait StatusStorageMixin
{
    use StorageMixin;

    /**
     * @var int
     */
    private const INACTIVITY_DELAY = 3_000;

    /**
     * @var int
     */
    private const EXPIRATION_DELAY = 10_000;

    /**
     * @var Filesystem|null
     */
    private Filesystem|null $fs;

    /**
     * @var DriverProxy
     */
    private DriverProxy $driver;

    /**
     * @return array
     */
    abstract protected function statusOptions(): array;

    /**
     * @param string $filename
     *
     * @return string
     */
    abstract protected function storagePath(string $filename): string;

    /**
     * @return array<string, array<string, string>>
     */
    abstract protected function dumpStorages(): array;

    /**
     * @return array<string, string>
     */
    abstract protected function dumpLabels(): array;

    /**
     * @return string
     */
    public function now(): string
    {
        return (new DateTime())->format(self::DATETIME_FORMAT);
    }

    /**
     * @return array
     */
    private function dates(): array
    {
        $now = $this->now();
        return [
            'date' => [
                'create' => $now,
                'update' => $now,
            ],
            'duration' => [
                'total' => 0,
                'queries' => 0,
            ],
        ];
    }

    /**
     * @return Filesystem|null
     */
    public function statusStorage(): Filesystem|null
    {
        return $this->fs ??= $this->makeStorage($this->statusOptions());
    }

    /**
     * @param array $values
     *
     * @return string
     */
    private function hash(array $values): string
    {
        return hash('sha256', json_encode($values));
    }

    /**
     * @return array
     */
    private function connection(): array
    {
        $serverOptions = $this->driver->getServerConfig()->getValues();
        // Don't take the password in the hash.
        $serverOptions = array_diff_key($serverOptions, ['password' => '']);
        $currentDb = $this->driver->currentDb();
        $connection = [
            'server' => $currentDb->server,
            'database' => $currentDb->name,
            'schema' => $currentDb->schema,
        ];
        return [
            ...$connection,
            'hash' => $this->hash([...$serverOptions, ...$connection]),
        ];
    }

    /**
     * @param array $connection
     *
     * @return bool
     */
    public function verifyHash(array $connection): bool
    {
        $serverOptions = $this->driver->getServerConfig()->getValues();
        // Don't take the password in the hash.
        $serverOptions = array_diff_key($serverOptions, ['password' => '']);
        $hash = $connection['hash'];
        $connection = array_diff_key($connection, ['hash' => '']);

        return $hash === $this->hash([...$serverOptions, ...$connection]);
    }

    /**
     * @param string $filename
     * @param array $content
     *
     * @return bool
     */
    public function saveStatus(string $filename, array $content): bool
    {
        try {
            if (($storage = $this->statusStorage()) === null) {
                return false;
            }

            $storage->write($this->storagePath($filename),
                json_encode($content, JSON_PRETTY_PRINT));
        } catch (FilesystemException|UnableToWriteFile) {
            return false;
        }

        return true;
    }

    /**
     * @param string $filename
     *
     * @return array|null
     */
    public function readStatus(string $filename): array|null
    {
        try {
            if (($storage = $this->statusStorage()) === null) {
                return null;
            }

            $filepath = $this->storagePath($filename);
            return !$storage->fileExists($filepath) ? null :
                json_decode($storage->read($filepath), true);
        } catch (FilesystemException|UnableToReadFile) {
            return null;
        }
    }

    /**
     * @param string $filename
     *
     * @return array|null
     */
    public function getStatus(string $filename): array|null
    {
        $content = $this->readStatus($filename);
        if ($content === null || $content['status'] === 'completed') {
            return $content;
        }

        // Check if the export status is still being updated.
        $format = self::DATETIME_FORMAT;
        $updateDate = $content['date']['update'];
        $now = new DateTime();
        $updateTs = DateTime::createFromFormat($format, $updateDate);
        if ($now < $updateTs) {
            return null; // This should not happen. Stop the updates.
        }

        $seconds = $now->getTimestamp() - $updateTs->getTimestamp();
        $microseconds = (int)$now->format('u') - (int)$updateTs->format('u');
        $delay = (int)round(($seconds * 1000) + ($microseconds / 1000));
        return match(true) {
            $delay > self::EXPIRATION_DELAY => [
                ...$content,
                'status' => 'completed',
                'result' => 'aborted',
            ],
            $delay > self::INACTIVITY_DELAY => [
                ...$content,
                'status' => 'inactive',
                'result' => '',
            ],
            default => $content,
        };
    }

    /**
     * @param string $storage
     *
     * @return array|null
     */
    public function getDumpStorageOptions(string $storage): array|null
    {
        $options = $this->dumpStorages()[$storage] ?? null;
        return match(true) {
            isset($options['directory']) => [
                'shared' => $options['shared'] ?? false,
                'directory' => $options['directory'],
            ],
            isset($options['storage']) => [
                'shared' => $options['shared'] ?? false,
                'storage' => $options['storage'],
            ],
            default => null,
        };
    }

    /**
     * @return array<string, string>
     */
    public function getStorageLabels(): array
    {
        $makeLabel = fn(array $dump) => !$this->makeStorage($dump) ? null : $dump['label'];
        $storages = array_map($makeLabel, $this->dumpStorages());
        return array_filter($storages, fn($label) => $label !== null);
    }

    /**
     * @param string $storage
     *
     * @return string
     */
    public function getStorageLabel(string $storage): string
    {
        return $this->dumpStorages()[$storage]['label'] ?? '';
    }

    /**
     * @param FileAttributes $dump
     * @param array $labels
     *
     * @return string
     */
    private function makeDumpLabel(FileAttributes $dump, array $labels): string
    {
        $size = $this->formatSize($dump->fileSize());
        $path = $dump->path();
        $label = $labels[$path] ?? $path;
        return $size === '' ? $label : "$label ($size)";
    }

    /**
     * @param array<FileAttributes> $dumps
     *
     * @return array<string, string>
     */
    private function formatDumps(array $dumps): array
    {
        $labels = array_map(fn(FileAttributes $dump) =>
            $this->makeDumpLabel($dump, $this->dumpLabels()), $dumps);
        $paths = array_map(fn(FileAttributes $dump) => $dump->path(), $dumps);
        return array_combine($paths, $labels);
    }

    /**
     * @param string $storage
     *
     * @return Filesystem|null
     */
    public function getDumpStorage(string $storage): Filesystem|null
    {
        $options = $this->getDumpStorageOptions($storage);
        return $options === null ? null : $this->makeStorage($options);
    }

    /**
     * @param string $storage
     *
     * @return array<string, string>|null
     */
    public function getDumps(string $storage): array|null
    {
        if (($options = $this->getDumpStorageOptions($storage)) === null) {
            return null;
        }
        if (($storage = $this->getDumpStorage($storage)) === null) {
            return null;
        }

        $rootDir = $options['shared'] ? '/' : $this->storagePath('/');
        $dumps = $storage->listContents($rootDir)
            ->filter(fn(StorageAttributes $attributes) => $attributes->isFile())
            ->toArray();
        return $this->formatDumps($dumps);
    }
}
