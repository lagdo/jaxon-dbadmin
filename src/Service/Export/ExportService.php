<?php

namespace Lagdo\DbAdmin\Support\Service\Export;

use Lagdo\DbAdmin\Support\Driver\DriverHelper;
use Lagdo\DbAdmin\Support\Driver\DriverProxy;
use Lagdo\DbAdmin\Support\Service\Admin\AuditDatabase;
use Lagdo\DbAdmin\Support\Service\Storage\StatusServiceMixin;
use Lagdo\Facades\Logger;
use Closure;
use Exception;
use Generator;

use function deflate_add;
use function deflate_init;
use function in_array;
use function is_string;
use function pathinfo;
use function set_time_limit;
use function strlen;

/**
 * Read database contents for export.
 */
class ExportService
{
    use StatusServiceMixin;

    /**
     * @param DriverProxy $driver
     * @param StatusService $statusService
     * @param AuditDatabase $auditDb
     */
    public function __construct(private DriverProxy $driver,
        private StatusService $statusService, AuditDatabase $auditDb)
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
        if (($export = $this->statusService->readStatus($jsonFilename)) === null) {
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
            $storage = $this->statusService->getDumpStorage($inputs['storage']);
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
        if (!$this->statusService->verifyHash($connection)) {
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
        $export = $this->statusService->readStatus($options->jsonFilename);
        if ($export !== null) {
            $export['date']['update'] = $this->statusService->now();
            $this->statusService->saveStatus($options->jsonFilename, $update($export));
        }
    }

    /**
     * @param ExportOptions $options
     *
     * @return void
     */
    private function started(ExportOptions $options): void
    {
        $this->updateStatus($options, static function(array $export) {
            $export['status'] = 'running';
            return $export;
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
            $export['result'] = 'failure';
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
            $export['result'] = 'success';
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
     * @param Generator $results
     *
     * @return Generator
     */
    private function compress(Generator $results, int $level = 6): Generator
    {
        $context = deflate_init(ZLIB_ENCODING_GZIP, ['level' => $level]);
        foreach ($results as $result) {
            $compressed = deflate_add($context, $result, ZLIB_NO_FLUSH);
            if ($compressed !== '') {
                yield $compressed;
            }
        }
        yield deflate_add($context, '', ZLIB_FINISH);
    }

    /**
     * @param Generator $results
     * @param ExportOptions $options
     *
     * @return Generator
     */
    private function sendToBrowser(Generator $results, ExportOptions $options): Generator
    {
        $volume = 0;
        $buffer = '';
        foreach ($results as $result) {
            $volume += strlen($result);
            $buffer .= $result;
            if (strlen($buffer) >= $options->bufferLimit) {
                yield $buffer;

                // Update the status
                $this->exported($options, ['volume' => $volume]);

                $buffer = '';
                if ($options->timeLimit > 0) {
                    set_time_limit($options->timeLimit);
                }
            }
        }
        if ($buffer !== '') {
            yield $buffer;
        }

        // Update the status
        $this->completed($options, ['volume' => $volume]);
    }

    /**
     * @param string $message
     *
     * @return string
     */
    private function logMessage(string $message): string
    {
        return $this->statusService->now() . ": $message\n";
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
     * Save the data from the generator in a FlySystem storage.
     *
     * @param Generator $results
     * @param ExportOptions $options
     *
     * @return Closure
     */
    private function saveInStorage(Generator $results, ExportOptions $options): Closure
    {
        $length = 0;
        $volume = 0;
        return function(Closure $writer) use($results, $options, &$volume, &$length) {
            $writer($this->logMessage('[info] Starting export...'));

            $reporter = function(int $bytes) use($writer, $options, &$volume, &$length) {
                $length += $bytes;
                $volume += $bytes;
                if ($length >= $options->bufferLimit) {
                    // Update the status
                    $this->exported($options, ['volume' => $volume]);

                    $length = 0;
                    if ($options->timeLimit > 0) {
                        set_time_limit($options->timeLimit);
                    }
                }
                $this->logStatus($volume, $writer);
            };
            $handle = $this->openStream($results, $reporter);
            $options->storage->writeStream($options->filename(), $handle);

            // Update the status
            $this->completed($options, ['volume' => $volume]);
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
        $this->started($options);

        try {
            $this->driver->selectDatabase($options->server, $options->database, $options->schema);
            $results = $this->driver->exportDatabases($options->databases, $options->inputs);
            if (!is_string($results)) {
                if ($options->inputs['gzip']) {
                    $results = $this->compress($results);
                }
                return $options->storage === null ?
                    $this->sendToBrowser($results, $options) :
                    $this->saveInStorage($results, $options);
            }
        } catch (Exception $e) {
            $results = $e->getMessage();
        }

        // Update the status
        $this->failed($options);

        Logger::error("Unable to export database.", [
            'server' => $options->server,
            'database' => $options->database,
            'schema' => $options->schema,
            'message' => $results,
        ]);
        return null;
    }
}
