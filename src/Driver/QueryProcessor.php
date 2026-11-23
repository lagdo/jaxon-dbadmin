<?php

namespace Lagdo\DbAdmin\Support\Driver;

use Lagdo\DbAdmin\Driver\Sql\Connection\AbstractConnection;
use Lagdo\DbAdmin\Support\Driver\UiDto\Dql\QueryRowsetDto;
use Lagdo\DbAdmin\Support\Driver\UiDto\Dql\SelectDqDto;
use Lagdo\DbAdmin\Support\Driver\UiDto\Dql\SelectResult;
use Lagdo\DbAdmin\Support\Driver\UiDto\Dql\SelectRowsetDto;
use Lagdo\DbAdmin\Support\Driver\UiDto\QueryListDto;
use Lagdo\DbAdmin\Support\Driver\UiDto\QueryOptions;
use Lagdo\DbAdmin\Support\Driver\UiDto\QueryResultDto;
use Lagdo\DbAdmin\Support\Service\Admin\QueryLogger;
use Lagdo\DbAdmin\Support\Service\Admin\QueryTimer;
use Lagdo\DbAdmin\Support\Service\Query\QuerySplitter;
use Lagdo\DbAdmin\Support\Service\Query\QueryStream;
use Lagdo\Facades\Logger;
use Generator;

use function count;
use function implode;
use function is_array;
use function preg_match;

/**
 * Execute one or more queries, and format the results.
 * Handles durations, batches, transactions and audit logging.
 */
class QueryProcessor extends AbstractDriverProxy
{
    /**
     * Connection for exploring indexes and EXPLAIN (to not replace FOUND_ROWS())
     * //! PDO - silent error
     *
     * @var AbstractConnection
     */
    private $connection = null;

    /**
     * @var QuerySplitter
     */
    private QuerySplitter $querySplitter;

    /**
     * @var QueryTimer
     */
    private QueryTimer $queryTimer;

    /**
     * @var QueryLogger|null
     */
    private QueryLogger|null $queryLogger;

    /**
     * @var SelectResult
     */
    private SelectResult $selectResult;

    /**
     * @param QuerySplitter $querySplitter
     *
     * @return static
     */
    public function setQuerySplitter(QuerySplitter $querySplitter): static
    {
        $this->querySplitter = $querySplitter;
        return $this;
    }

    /**
     * @param QueryTimer $queryTimer
     *
     * @return static
     */
    public function setQueryTimer(QueryTimer $queryTimer): static
    {
        $this->queryTimer = $queryTimer;
        return $this;
    }

    /**
     * @param QueryLogger|null $queryLogger
     *
     * @return static
     */
    public function setQueryLogger(QueryLogger|null $queryLogger): static
    {
        $this->queryLogger = $queryLogger;
        return $this;
    }

    /**
     * @param bool $enabled
     *
     * @return static
     */
    public function withTimer(bool $enabled): static
    {
        $this->queryTimer?->enabled($enabled);
        return $this;
    }

    /**
     * @param bool $enabled
     *
     * @return static
     */
    public function withLogger(bool $enabled): static
    {
        $this->queryLogger?->enabled($enabled);
        return $this;
    }

    /**
     * @return SelectResult
     */
    private function result(): SelectResult
    {
        return $this->selectResult ??= new SelectResult($this);
    }

    /**
     * Open a second connection to the server
     *
     * @return void
     */
    private function openNewConnection()
    {
        // Connection for exploring indexes and EXPLAIN (to not replace FOUND_ROWS())
        //! PDO - silent error
        // TODO: use this connection to execute EXPLAIN queries.
        if ($this->connection === null && $this->engine()->database() !== '') {
            $database = $this->engine()->database();
            $schema = $this->engine()->schema();
            $this->connection = $this->engine()->openNewConnection($database, $schema);
        }
    }

    /**
     * Execute a query, and return the number of errors
     *
     * @param array $query
     * @param QueryResultDto $resultDto
     *
     * @return void
     */
    private function executeSpecialQuery(array $query, QueryResultDto $resultDto): void
    {
        // Special type of queries (upsert only for now).
        [$type, [$update, $insert]] = $query;
        if ($type !== 'upsert') {
            return; // Skip queries with unknown type.
        }

        // Execute the update query of the upsert.
        $resultDto->queries++;
        if ($this->engine()->executeQuery($update)->hasError()) {
            $resultDto->errors++;
            return;
        }
        if ($this->engine()->affectedRows() > 0) {
            return; // The update was successful.
        }

        // Execute the insert query of the upsert.
        $resultDto->queries++;
        if ($this->engine()->executeQuery($insert)->hasError()) {
            $resultDto->errors++;
        }
    }

    /**
     * @param string $query
     *
     * @return void
     */
    private function executeUseStatement(string $query): void
    {
        $space = $this->engine()->spaceRegex();
        if (preg_match("~^$space*+USE\\b~i", $query)) {
            $this->connection->executeQuery($query);
        }
    }

    /**
     * @param QueryResultDto $resultDto
     *
     * @return void
     */
    public function executeQueryBatch(QueryResultDto $resultDto): void
    {
        if (count($resultDto->batchBuffer) === 0) {
            return;
        }

        $queries = implode(';', $resultDto->batchBuffer);
        $resultDto->batchBuffer = [];
        $result = $this->engine()->executeMultiQuery($queries);
        $resultDto->error = '';
        if ($result->hasError()) {
            $resultDto->errors++;
            $resultDto->error = $this->engine()->errorMessage();
        }
    }

    /**
     * @param string|array $query
     * @param QueryOptions $options
     * @param QueryResultDto $resultDto
     * @param SelectDqDto|null $select
     *
     * @return void
     */
    private function executeQuery(string|array $query, QueryOptions $options,
        QueryResultDto $resultDto, SelectDqDto|null $select): void
    {
        if (is_array($query)) {
            $this->executeSpecialQuery($query, $resultDto);
            return;
        }

        $resultDto->queries++;
        if ($select === null && $this->connection !== null) {
            $this->executeUseStatement($query);
        }

        if ($select === null && $options->inBatch) {
            $resultDto->batchBuffer[] = $query;
            if ($options->batchSize > 0 &&
                count($resultDto->batchBuffer) >= $options->batchSize) {
                // Execute the batched queries.
                $this->executeQueryBatch($resultDto);
            }
            return;
        }

        $result = $this->engine()->executeQuery($query);
        if ($result->hasError()) {
            $resultDto->errors++;
            $resultDto->error = $this->engine()->errorMessage();
        }

        if (!$options->getRowsets) {
            return;
        }

        $rowset = match(true) {
            $result->hasError() => $select === null ?
                new QueryRowsetDto(error: $resultDto->error) :
                new SelectRowsetDto(error: $resultDto->error),
            $options->onlyErrors => null, // Rowset skipped.
            $select !== null => $this->result()->getSelectRowset($result, $select),
            default => $this->result()->getQueryRowset($result, $options->limit),
        };
        if ($rowset !== null) {
            $rowset->query = $query;
            $resultDto->rowsets[] = $rowset;
        }
    }

    /**
     * @param QueryResultDto $result
     * @param array|Generator $queries
     * @param QueryOptions $options
     * @param SelectDqDto|null $select
     *
     * @return Generator
     */
    private function results(QueryResultDto $result, array|Generator $queries,
        QueryOptions $options, SelectDqDto|null $select = null): Generator
    {
        // The second connection must be created before executing the queries.
        $this->openNewConnection();

        $options->stopOnError = $options->stopOnError || $options->inTransaction;

        if ($options->inTransaction) {
            $this->engine()->begin();
        }
        $this->queryLogger?->setCategoryToEditor();

        foreach ($queries as $query) {
            $this->executeQuery($query, $options, $result, $select);
            $result->duration += $this->queryTimer?->duration() ?? 0;
            yield $result;

            if ($options->stopOnError && $result->errors > 0) {
                break;
            }
        }

        // There might be some remaining queries in the batch buffer.
        if ($options->inBatch && count($result->batchBuffer) > 0) {
            $this->executeQueryBatch($result);
            $result->duration += $this->queryTimer?->duration() ?? 0;
            yield $result;
        }

        if ($options->inTransaction) {
            $result->errors > 0 ? $this->engine()->rollback() : $this->engine()->commit();
        }
    }

    /**
     * @param array|Generator $queries
     * @param QueryOptions $options
     * @param SelectDqDto|null $select
     *
     * @return QueryResultDto
     */
    private function executeQueries(array|Generator $queries,
        QueryOptions $options, SelectDqDto|null $select = null): QueryResultDto
    {
        $resultDto = new QueryResultDto();
        foreach ($this->results($resultDto, $queries, $options, $select) as $_) {
            // Nothing to do. We just need to read values from the generator.
        }

        return $resultDto;
    }

    /**
     * @param QueryStream $stream
     * @param QueryOptions $options
     *
     * @return QueryResultDto
     */
    public function executeQueryStream(QueryStream $stream, QueryOptions $options): QueryResultDto
    {
        $queries = $this->querySplitter->splitQueries($stream);
        return $this->withTimer(true)
            ->withLogger(true)
            ->executeQueries($queries, $options);
    }

    /**
     * @param QueryListDto $list
     * @param QueryOptions $options
     * @param SelectDqDto|null $select
     *
     * @return QueryResultDto
     */
    public function executeQueryList(QueryListDto $list, QueryOptions $options,
        SelectDqDto|null $select = null): QueryResultDto
    {
        if ($list->error !== null || count($list->queries ?? []) === 0) {
            $resultDto = new QueryResultDto();
            $resultDto->errors = 1;
            $resultDto->error = $list->error ?? $this->utils()
                ->lang('Cannot execute an empty query list.');
            return $resultDto;
        }

        return $this->withTimer($options->withTimer)
            ->withLogger($options->withLogger)
            ->executeQueries($list->queries, $options, $select);
    }

    // /**
    //  * @param string $query
    //  *
    //  * @return bool
    //  */
    // private function queryIsValid(string $query): bool
    // {
    //     return true;
    // }

    /**
     * @param string $query
     *
     * @return bool
     */
    private function queryIsSupported(string $query): bool
    {
        // The PostgreSQL COPY query is currently not supported.
        return preg_match("/^COPY\s/si", $query) === 0;
    }

    /**
     * @param QueryStream $stream
     *
     * @return Generator
     */
    public function readQueries(QueryStream $stream): Generator
    {
        $queries = $this->querySplitter->splitQueries($stream);
        foreach ($queries as $query) {
            // if (!$this->queryIsValid($query)) {
            //     Logger::error('Invalid query found.', ['query' => $query]);
            //     yield null;
            //     return;
            // }
            if (!$this->queryIsSupported($query)) {
                Logger::error('Unsupported query found.', ['query' => $query]);
                yield null;
                return;
            }
            // The query is both valid and supported.
            yield $query;
        }
    }

    /**
     * @param QueryStream $stream
     * @param QueryOptions $options
     *
     * @return Generator
     */
    public function executeImport(QueryStream $stream, QueryOptions $options): Generator
    {
        $options->getRowsets = false;
        $options->inTransaction = false;

        $resultDto = new QueryResultDto();
        $queries = $this->querySplitter->splitQueries($stream);
        return $this->withTimer(true)
            ->withLogger(false)
            ->results($resultDto, $queries, $options);
    }
}
