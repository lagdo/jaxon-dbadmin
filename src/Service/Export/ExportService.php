<?php

namespace Lagdo\DbAdmin\Support\Service\Export;

use Lagdo\DbAdmin\Support\Driver\DriverHelper;
use Lagdo\DbAdmin\Support\Driver\DriverProxy;
use Lagdo\DbAdmin\Support\Driver\UiDto\ExportContext;
use Lagdo\DbAdmin\Support\Service\Admin\AuditDatabase;
use Lagdo\DbAdmin\Support\Service\Storage\StatusServiceMixin;
use Lagdo\Facades\Logger;
use Closure;
use Generator;
use Throwable;

use function deflate_add;
use function deflate_init;
use function in_array;
use function pathinfo;
use function set_time_limit;
use function strlen;
use function time;

/**
 * Read database contents for export.
 */
class ExportService
{
    use StatusServiceMixin;

    /**
     * @param DriverProxy $driver
     * @param StatusService $status
     * @param AuditDatabase $auditDb
     */
    public function __construct(private DriverProxy $driver,
        private StatusService $status, AuditDatabase $auditDb)
    {
        // This is required for the driver setup to complete.
        DriverHelper::setupDriver();
        // Make sure the connection to the audit database is closed.
        $auditDb->closeConnection();
    }

    /**
     * @param string $jsonFilename
     * @param array $options
     *
     * @return ExportOptions|null
     */
    public function options(string $jsonFilename, array $options): ExportOptions|null
    {
        if (pathinfo($jsonFilename, PATHINFO_EXTENSION) !== 'json') {
            Logger::error("Unsupported extension of file $jsonFilename.");
            return null;
        }
        if (($export = $this->status->readStatus($jsonFilename)) === null) {
            Logger::error("Unable to read export status file $jsonFilename.");
            return null;
        }

        $inputs = $export['inputs'];
        $storage = null;
        if ($inputs['action'] === 'store') {
            if (($inputs['storage'] ?? '') === '') {
                Logger::error("No storage defined in export status file $jsonFilename.");
                return null;
            }
            $storage = $this->status->getDumpStorage($inputs['storage']);
            if ($storage === null) {
                Logger::error("Unable to open the export dump storage.", [
                    'storage' => $inputs['storage'],
                ]);
                return null;
            }
        }

        $timeLimit = $options['timeLimit'] ?? -1;
        $bufferLimit = $options['bufferLimit'] ?? 32768;

        $connection = $export['connect'];
        $server = $connection['server'] ?? '';
        $database = $connection['database'] ?? '';
        $schema = $connection['schema'] ?? '';
        $this->driver->selectDatabase($server, $database, $schema);
        if (!$this->status->verifyHash($connection)) {
            Logger::error("The hash for status file $jsonFilename doesn't match.");
            return null;
        }

        $extension = $export['file']['extension'];
        if (!in_array($extension, ['sql', 'csv', 'txt'], true)) {
            $filename = "{$export['file']['name']}.{$extension}";
            Logger::error("Unsupported extension of file {$filename}.");
            return null;
        }

        $databases = $export['databases'];
        $inputs = $export['inputs'];

        $action = $inputs['action'] ?? 'save';
        $contentDisposition = 'attachment';
        if ($action === 'open') {
            // Can't open a gzipped file.
            $inputs['gzip'] = false;
            $contentDisposition = 'inline';
        }
        $contentType = match(true) {
            $inputs['gzip'] => 'application/gzip',
            $action === 'open' => 'text/plain',
            $extension === 'sql' => 'application/sql',
            $extension === 'csv' => 'text/csv',
            default => 'text/plain',
        };

        return new ExportOptions($jsonFilename, $inputs, $export['file'],
            $contentType, $contentDisposition, $server, $database, $schema,
            $databases, $bufferLimit, $timeLimit, $storage);
    }

    /**
     * @param ExportOptions $options
     * @param Closure $update
     *
     * @return void
     */
    private function updateStatus(ExportOptions $options, Closure $update): void
    {
        $export = $this->status->readStatus($options->jsonFilename);
        if ($export !== null) {
            $export['date']['update'] = $this->status->now();
            $this->status->saveStatus($options->jsonFilename, $update($export));
        }
    }

    /**
     * @param ExportOptions $options
     *
     * @return void
     */
    private function preparing(ExportOptions $options): void
    {
        $this->updateStatus($options, function(array $export) {
            $export['status'] = 'preparing';
            $export['duration']['total'] = $this->totalDuration($export['date']);
            return $export;
        });
    }

    /**
     * @param ExportOptions $options
     * @param array $count
     *
     * @return void
     */
    private function running(ExportOptions $options, array $count): void
    {
        $this->updateStatus($options, static function(array $import) use($count) {
            $import['status'] = 'running';
            $import['count'] = $count;
            return $import;
        });
    }

    /**
     * @param ExportOptions $options
     *
     * @return void
     */
    private function failed(ExportOptions $options): void
    {
        $this->updateStatus($options, static function(array $export) {
            $export['status'] = 'completed';
            $export['result'] = 'failed';
            return $export;
        });
    }

    /**
     * @param ExportOptions $options
     * @param array $count
     *
     * @return void
     */
    private function completed(ExportOptions $options, array $count): void
    {
        $this->updateStatus($options, function(array $export) use($count) {
            $export['count'] = $count;
            $export['duration']['total'] = $this->totalDuration($export['date']);
            $export['status'] = 'completed';
            $export['result'] = 'done';
            return $export;
        });
    }

    /**
     * @param ExportOptions $options
     * @param array $count
     *
     * @return void
     */
    private function exported(ExportOptions $options, array $count): void
    {
        $this->updateStatus($options, function(array $export) use($count) {
            $export['count'] = $count;
            $export['duration']['total'] = $this->totalDuration($export['date']);
            return $export;
        });
    }

    /**
     * @param string $message
     *
     * @return string
     */
    private function logMessage(string $message): string
    {
        return $this->status->now() . ": $message\n";
    }

    /**
     * @param int $bytesSent
     * @param Closure $writer
     *
     * @return void
     */
    private function logStatus(int $bytesSent, Closure $writer): void
    {
        $size = $this->formatSize($bytesSent);
        $message = "[summary] {$size} written.";
        $writer($this->logMessage($message));
    }

    /**
     * @param Generator $outputs
     *
     * @return Generator
     */
    private function compress(Generator $outputs, int $level = 6): Generator
    {
        $context = deflate_init(ZLIB_ENCODING_GZIP, ['level' => $level]);
        foreach ($outputs as $output) {
            $compressed = deflate_add($context, $output, ZLIB_NO_FLUSH);
            if ($compressed !== '') {
                yield $compressed;
            }
        }
        yield deflate_add($context, '', ZLIB_FINISH);
    }

    /**
     * @param ExportContext $context
     * @param ExportOptions $options
     *
     * @return Generator
     */
    private function getOutputs(ExportContext $context, ExportOptions $options): Generator
    {
        $outputs = $this->driver->executeExport($options->databases, $context);
        return $options->inputs['gzip'] ? $this->compress($outputs) : $outputs;
    }

    /**
     * @param ExportContext $context
     * @param ExportOptions $options
     *
     * @return Generator
     */
    private function sendToBrowser(ExportContext $context, ExportOptions $options): Generator
    {
        // Update the status
        $this->running($options, [
            'total' => $options->totalSize,
            'sent' => 0,
        ]);

        $errorMessage = null;
        $errorReason = '';
        try {
            $buffer = '';
            foreach ($this->getOutputs($context, $options) as $output) {
                $options->transferSize += strlen($output);
                $buffer .= $output;
                if (strlen($buffer) >= $options->bufferLimit) {
                    yield $buffer;

                    // Update the status
                    $this->exported($options, [
                        'total' => $options->totalSize,
                        'sent' => $options->transferSize,
                    ]);

                    $buffer = '';
                    if ($options->timeLimit > 0) {
                        set_time_limit($options->timeLimit);
                    }
                }
            }
            if ($buffer !== '') {
                yield $buffer;
            }
        } catch (Throwable $e) {
            $errorMessage = 'Export to browser failed.';
            $errorReason = $e->getMessage();
        }

        if ($errorMessage !== null) {
            // Update the status
            $this->failed($options);
            Logger::error($errorMessage, ['reason' => $errorReason]);
            yield $this->logMessage("[error] $errorMessage");
            return;
        }

        // Update the status
        $this->completed($options, [
            'total' => $options->totalSize,
            'sent' => $options->transferSize,
        ]);
    }

    /**
     * @param ExportOptions $options
     * @param Closure $writer
     *
     * @return Closure
     */
    private function getPrepareReporter(ExportOptions $options, Closure $writer): Closure
    {
        return function() use($options, $writer) {
            // Print this log each 2 seconds.
            if (($timestamp = time()) > $options->reportTimestamp + 1) {
                $options->reportTimestamp = $timestamp;
                // Update the status
                $this->preparing($options);
                $writer($this->logMessage('[info] Preparing...'));
            }
        };
    }

    /**
     * @param ExportOptions $options
     * @param Closure $writer
     *
     * @return Closure
     */
    private function getExportReporter(ExportOptions $options, Closure $writer): Closure
    {
        return function(int $bytes) use($options, $writer) {
            $options->length += $bytes;
            $options->transferSize += $bytes;
            if ($options->length >= $options->bufferLimit) {
                // Update the status
                $this->exported($options, [
                    'total' => $options->totalSize,
                    'sent' => $options->transferSize,
                ]);

                $options->length = 0;
                if ($options->timeLimit > 0) {
                    set_time_limit($options->timeLimit);
                }
            }
            $this->logStatus($options->transferSize, $writer);
        };
    }

    /**
     * @param ExportOptions $options
     * @param Closure $writer
     * @param string $message
     * @param string $reason
     *
     * @return void
     */
    private function reportStorageError(ExportOptions $options,
        Closure $writer, string $message, string $reason): void
    {
        // Update the status
        $this->failed($options);
        Logger::error($message, ['reason' => $reason]);
        $writer($this->logMessage("[error] $message"));
    }

    /**
     * @param ExportContext $context
     * @param ExportOptions $options
     *
     * @return Closure
     */
    private function saveToStorage(ExportContext $context, ExportOptions $options): Closure
    {
        return function(Closure $writer) use($context, $options) {
            $writer($this->logMessage('[info] Preparing export...'));
            $errorMessage = 'Export preparation failed.';
            $storageId = $options->inputs['storage'];

            $adapter = $this->status->getStorageAdapter($storageId);
            if ($adapter === null) {
                $this->reportStorageError($options, $writer, $errorMessage,
                    'No FlySystem adapter provided for the selected storage.');
                return;
            }

            $options->reportTimestamp = time();
            // Generator factory.
            $factory = fn() => $this->getOutputs($context, $options);
            try {
                $this->driver->resetCharset();
                $stream = $adapter->withFactory($factory)
                    ->withPrepareReporter($this->getPrepareReporter($options, $writer))
                    ->withExportReporter($this->getExportReporter($options, $writer))
                    ->prepareStream($options);
            } catch (Throwable $e) {
                $this->reportStorageError($options, $writer, $errorMessage, $e->getMessage());
                return;
            }

            if ($options->totalSize > 0) {
                $writer($this->logMessage("[info] {$options->totalSize} bytes to transfer."));
            }
            // Update the status
            $this->running($options, [
                'total' => $options->totalSize,
                'sent' => 0,
            ]);
            $writer($this->logMessage('[info] Running export...'));

            try {
                $this->driver->resetCharset();
                $options->storage->writeStream($options->filename(),
                    $stream->handle, $stream->options);
                $adapter->closeStream();
            } catch (Throwable $e) {
                $errorMessage = 'Export to storage failed.';
                $this->reportStorageError($options, $writer, $errorMessage, $e->getMessage());
                return;
            }

            // Update the status
            $this->completed($options, [
                'total' => $options->totalSize,
                'sent' => $options->transferSize,
            ]);
            $writer($this->logMessage('[info] Export completed.'));
        };
    }

    /**
     * @param ExportOptions $options
     *
     * @return Generator|Closure|null
     */
    public function export(ExportOptions $options): Generator|Closure|null
    {
        if ($options->timeLimit >= 0) {
            set_time_limit($options->timeLimit);
        }

        // Update the status
        $this->preparing($options);

        $this->driver->selectDatabase($options->server, $options->database, $options->schema);
        $options->transferSize = 0;
        $context = $this->driver->createExportContext($options->inputs);
        return $options->storage === null ?
            $this->sendToBrowser($context, $options) :
            $this->saveToStorage($context, $options);
    }
}
