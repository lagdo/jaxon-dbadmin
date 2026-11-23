<?php

namespace Lagdo\DbAdmin\Support\Service\Import;

use Jaxon\App\Ajax\Jaxon;
use Lagdo\DbAdmin\Support\Driver\DriverProxy;
use Lagdo\DbAdmin\Support\Service\Storage\FileSystemService;
use Lagdo\DbAdmin\Support\Service\Storage\StatusStorageMixin;
use League\Flysystem\FileAttributes;
use League\Flysystem\StorageAttributes;

use function array_values;
use function pathinfo;

/**
 * Read storage options for import.
 */
class StatusService
{
    use StatusStorageMixin;

    /**
     * @param Jaxon $jaxon
     * @param DriverProxy $driver
     * @param StorageInterface $storage
     * @param FileSystemService $nameService
     */
    public function __construct(private Jaxon $jaxon, private DriverProxy $driver,
        private StorageInterface $storage, private FileSystemService $nameService)
    {}

    /**
     * @inheritDoc
     */
    protected function statusOptions(): array
    {
        return $this->storage->status();
    }

    /**
     * @inheritDoc
     */
    protected function storagePath(string $filename): string
    {
        return $this->storage->path($filename);
    }

    /**
     * @return array<string, array<string, string>>
     */
    protected function dumpStorages(): array
    {
        return $this->storage->dumps();
    }

    /**
     * @return array<string, string>
     */
    protected function dumpLabels(): array
    {
        return $this->storage->dumpLabels();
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
     * @param array $inputs
     *
     * @return array
     */
    private function inputs(array $inputs): array
    {
        return [
            'error_stops' => $inputs['error_stops'] ?? false,
            'only_errors' => $inputs['only_errors'] ?? false,
        ];
    }

    /**
     * @return array
     */
    private function count(): array
    {
        return [
            'total' => 0,
            'runs' => 0,
            'errors' => 0,
        ];
    }

    /**
     * @param array $fileOptions
     * @param array $inputs
     *
     * @return array|null
     */
    public function initStatus(array $fileOptions, array $inputs): array|null
    {
        $filename = $this->nameService->randomName();
        $fileOptions['log'] = "{$filename}_" .
            pathinfo($fileOptions['path'], PATHINFO_FILENAME) . '.log';
        $jsonFilename = "$filename.json";
        $saved = $this->saveStatus($jsonFilename, [
            'status' => 'starting',
            'file' => $fileOptions,
            ...$this->dates(),
            'inputs' => $this->inputs($inputs),
            'connect' => $this->connection(),
            'count' => $this->count(),
        ]);
        // Return the link to the exported file.
        return !$saved ? null : [$filename, $this->storage->url($jsonFilename)];
    }

    /**
     * @return array|null
     */
    public function uploadStorageOptions(): array|null
    {
        return $this->jaxon->getAppOption("upload.files.dump",
            $this->jaxon->getAppOption("upload.default", null));
    }

    /**
     * @param string $storage
     * @param string $dump
     *
     * @return FileAttributes|null
     */
    public function getDump(string $storage, string $dump): FileAttributes|null
    {
        if (($storage = $this->getDumpStorage($storage)) === null) {
            return null;
        }

        $dumps = $storage->listContents('/')
            ->filter(fn(StorageAttributes $attributes) =>
                $attributes->isFile() && $attributes->path() === $dump)
            ->toArray();
        return array_values($dumps)[0] ?? null;
    }

    /**
     * @param FileAttributes $dump
     *
     * @return string
     */
    public function getDumpLabel(FileAttributes $dump): string
    {
        return $this->makeDumpLabel($dump, $this->storage->dumpLabels());
    }
}
