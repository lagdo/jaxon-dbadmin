<?php

namespace Lagdo\DbAdmin\Support\Service\Export\FlySystem;

use Lagdo\DbAdmin\Support\Service\Export\ExportOptions;

/**
 * Provide options to write a stream to a local storage with FlySystem.
 */
class LocalStorageAdapter extends AbstractAdapter
{
    /**
     * @inheritDoc
     */
    public function prepareStream(ExportOptions $options): AdapterStream
    {
        // No option or pre-processing required.
        return new AdapterStream($this->openStream($options->totalSize));
    }
}
