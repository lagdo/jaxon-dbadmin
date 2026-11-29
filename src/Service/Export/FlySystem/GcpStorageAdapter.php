<?php

namespace Lagdo\DbAdmin\Support\Service\Export\FlySystem;

use Exception;
use Lagdo\DbAdmin\Support\Service\Export\ExportOptions;

/**
 * Provide options to write a stream to a GCP Cloud storage with FlySystem.
 */
class GcpStorageAdapter extends AbstractAdapter
{
    /**
     * @inheritDoc
     */
    public function prepareStream(ExportOptions $options): AdapterStream
    {
        throw new Exception('This stream mode is not yet supported.');

//         $options->totalSize = 0;
//         foreach ($this->outputs() as $output) {
//             $options->totalSize += strlen($output);
//
//             // Update the status
//             $this->reportStatus();
//         }
//
//         return new AdapterStream($this->openStream($options->totalSize), [
//             'metadata' => [
//                 'contentType' => $options->contentType,
//             ],
//             // 'ContentLength' => $options->totalSize,
//         ]);
    }
}
