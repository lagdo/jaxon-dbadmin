<?php

namespace Lagdo\DbAdmin\Support\Service\Export;

use Lagdo\DbAdmin\Driver\Utils\TranslatorInterface;
use Lagdo\DbAdmin\Support\Driver\DriverProxy;
use Lagdo\DbAdmin\Support\Service\Storage\FileSystemService;
use Lagdo\DbAdmin\Support\Service\Storage\StatusStorageMixin;

use function in_array;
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
     * @param StorageInterface $storage
     * @param DriverProxy $driver
     * @param TranslatorInterface $trans
     * @param FileSystemService $nameService
     */
    public function __construct(private StorageInterface $storage,
        private DriverProxy $driver, private TranslatorInterface $trans,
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
     * @return string|null
     */
    public function initStatus(array $databases, array $inputs): string|null
    {
        $extensions = [
            'sql' => 'sql',
            'csv' => 'csv',
            'csv;' => 'csv',
            'tsv' => 'txt',
        ];
        $format = $inputs['format'] ?? 'sql';
        $extension = $extensions[$format] ?? $extensions['sql'];

        $jsonFilename = $this->nameService->randomName();
        if (($filename = $inputs['filename']) === '') {
            $filename = $jsonFilename;
        }
        $jsonFilename = "$jsonFilename.json";
        $saved = $this->saveStatus($jsonFilename, [
            'status' => 'starting',
            'file' => [
                'name' => $filename,
                'extension' => $extension,
            ],
            'databases' => $databases,
            'inputs' => $this->inputs($inputs),
            'connect' => $this->connection(),
            ...$this->dates(),
            'count' => ['total' => 0],
        ]);
        // Return the link to the exported file.
        return !$saved ? null : $this->storage->url($jsonFilename);
    }
}
