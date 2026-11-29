<?php

namespace Lagdo\DbAdmin\Support\Service\Export;

use League\Flysystem\Filesystem;

class ExportOptions
{
    /**
     * @var int
     */
    public int $length = 0;

    /**
     * @var int
     */
    public int $totalSize = 0;

    /**
     * @var int
     */
    public int $transferSize = 0;

    /**
     * @var int
     */
    public int $reportTimestamp = 0;

    /**
     * @param string $jsonFilename
     * @param array $inputs
     * @param array $file
     * @param string $contentType
     * @param string $contentDisposition
     * @param string $server
     * @param string $database
     * @param string $schema
     * @param array $databases
     * @param int $bufferLimit
     * @param int $timeLimit
     * @param Filesystem|null $storage
     */
    public function __construct(
        public readonly string $jsonFilename,
        public readonly array $inputs,
        public readonly array $file,
        public readonly string $contentType,
        public readonly string $contentDisposition,
        // The database to connect to.
        public readonly string $server,
        public readonly string $database,
        public readonly string $schema,
        // The data to export
        public readonly array $databases,
        // The other options
        public readonly int $bufferLimit,
        public readonly int $timeLimit,
        public readonly Filesystem|null $storage
    )
    {}

    /**
     * @return string
     */
    public function filename(): string
    {
        $filename = "{$this->file['name']}.{$this->file['extension']}";
        return $this->inputs['gzip'] ? "{$filename}.gz" : $filename;
    }

    /**
     * @return string
     */
    public function contentType(): string
    {
        return "{$this->contentType}; charset=utf-8";
    }

    /**
     * @return string
     */
    public function contentDisposition(): string
    {
        $filename = $this->inputs['action'] !== 'store' ?
            $this->filename() : "{$this->file['name']}.log";
        return "{$this->contentDisposition}; filename=\"{$filename}\"";
    }
}
