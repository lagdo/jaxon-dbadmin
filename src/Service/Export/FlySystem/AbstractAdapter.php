<?php

namespace Lagdo\DbAdmin\Support\Service\Export\FlySystem;

use Lagdo\DbAdmin\Support\Service\Export\ExportOptions;
use Lagdo\DbAdmin\Support\Service\Storage\GeneratorStream;
use Closure;
use Generator;

use function fclose;
use function fopen;
use function in_array;
use function is_resource;
use function stream_get_wrappers;
use function stream_wrapper_register;
use function stream_context_create;

/**
 * Provide options to write a stream to a FlyStstem storage.
 */
abstract class AbstractAdapter
{
    /**
     * @var Closure
     */
    private Closure $prepareReporter;

    /**
     * @var Closure
     */
    private Closure $exportReporter;

    /**
     * @var Closure
     */
    private Closure $factory;

    /**
     * @var resource
     */
    protected mixed $handle;

    /**
     * @param Closure $reporter
     *
     * @return static
     */
    public function withPrepareReporter(Closure $reporter): static
    {
        $this->prepareReporter = $reporter;
        return $this;
    }

    /**
     * @param Closure $reporter
     *
     * @return static
     */
    public function withExportReporter(Closure $reporter): static
    {
        $this->exportReporter = $reporter;
        return $this;
    }

    /**
     * @param Closure $factory
     *
     * @return static
     */
    public function withFactory(Closure $factory): static
    {
        $this->factory = $factory;
        return $this;
    }

    /**
     * @param int $totalSize
     *
     * @return resource
     */
    protected function openStream(int $totalSize): mixed
    {
        if (!in_array('generator', stream_get_wrappers(), true)) {
            stream_wrapper_register('generator', GeneratorStream::class);
        }

        // This context will be made available in the GeneratorStream class.
        $context = stream_context_create([
            'generator' => [
                'factory' => $this->factory,
                'reporter' => $this->exportReporter,
                'size' => $totalSize,
            ],
        ]);
        return $this->handle = fopen('generator://stream', 'rb', false, $context);
    }

    /**
     * @param ExportOptions $options
     *
     * @return AdapterStream
     */
    abstract public function prepareStream(ExportOptions $options): AdapterStream;

    /**
     * @return void
     */
    public function closeStream(): void
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    /**
     * @return void
     */
    protected function reportStatus(): void
    {
        ($this->prepareReporter)();
    }

    /**
     * @return Generator
     */
    protected function outputs(): Generator
    {
        return ($this->factory)();
    }

    /**
     * @param string $driver
     *
     * @return AbstractAdapter|null
     */
    public static function get(string $driver): AbstractAdapter|null
    {
        return match($driver) {
            'local' => new LocalStorageAdapter(),
            'aws-s3' => new AwsS3StorageAdapter(),
            'azure-blob' => new AzureStorageAdapter(),
            // 'google-cloud' => new GcpStorageAdapter(),
            'temp' => new TempStorageAdapter(),
            default => null,
        };
    }
}
