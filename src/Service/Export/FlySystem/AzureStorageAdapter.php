<?php

namespace Lagdo\DbAdmin\Support\Service\Export\FlySystem;

use Lagdo\DbAdmin\Support\Service\Export\ExportOptions;

/**
 * Provide options to write a stream to an Azure Blob storage with FlySystem.
 */
class AzureStorageAdapter extends AbstractAdapter
{
    /**
     * @var int
     */
    private const TRANSFER_SIZE = 1024 * 1024; // 1 MB

    /**
     * @inheritDoc
     */
    public function prepareStream(ExportOptions $options): AdapterStream
    {
        $options->totalSize = 0;
        foreach ($this->outputs() as $output) {
            $options->totalSize += strlen($output);

            // Update the status
            $this->reportStatus();
        }

        return new AdapterStream($this->openStream($options->totalSize), [
            'ContentLength' => $options->totalSize,
            // Force block splitting (Put Block + Put Block List)
            'initialTransferSize' => 0, // self::TRANSFER_SIZE, // 1 MB
            'maximumTransferSize' => self::TRANSFER_SIZE, // 1 MB per HTTP PUT request
            'maximumConcurrency' => 1,
            'httpHeaders' => [
                'contentType' => $options->contentType,
            ],
        ]);
    }
}
