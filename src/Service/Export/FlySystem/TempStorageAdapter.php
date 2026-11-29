<?php

namespace Lagdo\DbAdmin\Support\Service\Export\FlySystem;

use Exception;
use Lagdo\DbAdmin\Support\Service\Export\ExportOptions;

use function fclose;
use function fflush;
use function fopen;
use function fwrite;
use function rtrim;
use function strlen;
use function unlink;

/**
 * Export the database to a temp dir.
 */
class TempStorageAdapter extends AbstractAdapter
{
    /**
     * @var string
     */
    private string $tempDir;

    /**
     * @var string
     */
    private string $tempFilePath;

    /**
     * @var ExportOptions
     */
    private ExportOptions $options;

    /**
     * @param string $tempDir
     *
     * @return static
     */
    public function withTempDir(string $tempDir): static
    {
        $this->tempDir = rtrim($tempDir, '/');
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function prepareStream(ExportOptions $options): AdapterStream
    {
        $this->options = $options;
        $this->tempFilePath = "{$this->tempDir}/{$options->filename()}";
        if (!($handle = fopen($this->tempFilePath, 'wb'))) {
            throw new Exception("Unable to open file {$this->tempFilePath} for writing.");
        }

        $options->totalSize = 0;
        $threshold = 5_000_000;
        foreach ($this->outputs() as $output) {
            $length = strlen($output);
            $options->totalSize += $length;
            fwrite($handle, $output, $length);
            // Flush every 5MB.
            if ($options->totalSize > $threshold) {
                fflush($handle);
                $threshold = $options->totalSize + 5_000_000;
            }

            // Update the status
            $this->reportStatus();
        }

        fflush($handle);
        fclose($handle);

        return new AdapterStream($this->handle = fopen($this->tempFilePath, 'rb'));
    }

    /**
     * @return void
     */
    public function closeStream(): void
    {
        parent::closeStream();
        // Delete the temp file.
        unlink($this->tempFilePath);
        // Update the transfer size
        $this->options->transferSize = $this->options->totalSize;
    }
}
