<?php

namespace Lagdo\DbAdmin\Support\Service\Export;

use Jaxon\App\Ajax\Jaxon;
use Lagdo\DbAdmin\Driver\Utils\TranslatorInterface;
use Lagdo\DbAdmin\Support\Driver\DriverProxy;
use Lagdo\DbAdmin\Support\Service\Export\FlySystem\AbstractAdapter;
use Lagdo\DbAdmin\Support\Service\Export\FlySystem\TempStorageAdapter;
use Lagdo\DbAdmin\Support\Service\Storage\FileSystemService;
use Lagdo\DbAdmin\Support\Service\Storage\StatusStorageMixin;

use function in_array;
use function is_string;
use function mb_strlen;
use function preg_match;
use function trim;

/**
 * Read storage options for export.
 */
class StatusService
{
    use StatusStorageMixin;

    /**
     * @param Jaxon $jaxon
     * @param DriverProxy $driver
     * @param StorageInterface $storage
     * @param TranslatorInterface $trans
     * @param FileSystemService $nameService
     */
    public function __construct(private Jaxon $jaxon, private DriverProxy $driver,
        private StorageInterface $storage, private TranslatorInterface $trans,
        private FileSystemService $nameService)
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
        return [];
    }

    /**
     * @param array $inputs
     *
     * @return string|null
     */
    public function checkInputs(array $inputs): string|null
    {
        if (($filename = $inputs['filename']) !== '') {
            $maxlen = 150;
            if (mb_strlen($filename) > $maxlen) {
                return $this->trans->lang('The filename length is greated than %d.', $maxlen);
            }
            if (!preg_match('/^[a-zA-Z][a-zA-Z0-9\-\_]*$/', $filename)) {
                return $this->trans->lang('The filename "%s" is invalid', $filename);
            }
        }
        foreach($this->driver->getExportSelection() as $name => $values) {
            if(isset($inputs[$name]) && !in_array(trim($inputs[$name]), $values)) {
                return $this->trans->lang('The "%s" value is incorrect.', $name);
            }
        }
        if ($inputs['action'] === 'store') {
            $storages = $this->storage->dumps();
            if (!isset($storages[$inputs['storage']])) {
                return $this->trans->lang('Unable to find the selected storage.');
            }
        }

        return null; // No error.
    }

    /**
     * @param array $inputs
     *
     * @return array
     */
    private function inputs(array $inputs): array
    {
        $booleans = ['types', 'routines', 'events', 'auto_increment', 'triggers', 'gzip'];
        // Convert checkbox values to boolean
        foreach ($booleans as $boolean) {
            $inputs[$boolean] = isset($inputs[$boolean]);
        }

        return $inputs;
    }

    /**
     * @param array $databases
     * @param array $inputs
     *
     * @return array|null
     */
    public function initStatus(array $databases, array $inputs): array|null
    {
        $extensions = [
            'sql' => 'sql',
            'csv' => 'csv',
            'csv;' => 'csv',
            'tsv' => 'txt',
        ];
        $format = $inputs['format'] ?? 'sql';
        $extension = $extensions[$format] ?? $extensions['sql'];

        $exportId = $this->nameService->randomName();
        if (($filename = $inputs['filename']) === '') {
            $filename = $exportId;
        }
        $jsonFilename = "$exportId.json";
        $saved = $this->saveStatus($jsonFilename, [
            'status' => 'starting',
            'result' => '',
            'file' => [
                'name' => $filename,
                'extension' => $extension,
            ],
            'databases' => $databases,
            'inputs' => $this->inputs($inputs),
            'connect' => $this->connection(),
            ...$this->dates(),
            'count' => ['total' => 0, 'sent' => 0],
        ]);
        // Return the link to the exported file.
        return !$saved ? null : [$exportId, $this->storage->url($jsonFilename)];
    }

    /**
     * @param string $store
     * @param string $option
     * @param mixed $default
     *
     * @return mixed
     */
    private function storeOption(string $store, string $option, mixed $default): mixed
    {
        return $this->jaxon->getAppOption("storage.stores.{$store}.{$option}", $default);
    }

    /**
     * @param string $adapter
     * @param string $option
     * @param mixed $default
     *
     * @return mixed
     */
    private function adapterOption(string $adapter, string $option, mixed $default): mixed
    {
        return $this->jaxon->getAppOption("storage.adapters.{$adapter}.{$option}", $default);
    }

    /**
     * @param string $storage
     *
     * @return AbstractAdapter|null
     */
    public function getStorageAdapter(string $storage): AbstractAdapter|null
    {
        if ($storage === '') {
            return null;
        }

        $storageId = $this->getDumpStorageOptions($storage)['storage'];
        $adapterId = $this->storeOption($storageId, 'adapter', '');
        if ($adapterId === '') {
            return null;
        }
        if ($adapterId === 'local') {
            return AbstractAdapter::get('local');
        }
        $tempDir = $this->storeOption($storageId, 'tmp_dir', null);
        if (!is_string($tempDir)) {
            $driverId = $this->adapterOption($adapterId, 'driver', '');
            return AbstractAdapter::get($driverId);
        }

        /** @var TempStorageAdapter */
        $adapter = AbstractAdapter::get('temp');
        return $adapter->withTempDir($tempDir);
    }
}
