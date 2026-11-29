<?php

namespace Lagdo\DbAdmin\Support\Driver\Proxy;

use Jaxon\Request\Upload\FileInterface;
use Lagdo\DbAdmin\Support\Driver\UiDto\ExportContext;
use Lagdo\DbAdmin\Support\Driver\UiDto\QueryListDto;
use Lagdo\DbAdmin\Support\Driver\UiDto\QueryOptions;
use Lagdo\DbAdmin\Support\Driver\UiDto\QueryResultDto;
use League\Flysystem\Filesystem;
use Generator;

/**
 * Proxy to table query functions
 */
trait QueryTrait
{
    use AbstractProxyTrait;

    /**
     * Get the proxy
     *
     * @return QueryProxy
     */
    protected function queryProxy(): QueryProxy
    {
        return $this->di()->g(QueryProxy::class);
    }

    /**
     * Get the proxy
     *
     * @return ExportProxy
     */
    protected function exportProxy(): ExportProxy
    {
        return $this->di()->g(ExportProxy::class);
    }

    /**
     * Get data for insert on a table
     *
     * @param string $table
     *
     * @return array
     */
    public function getInsertData(string $table): array
    {
        $this->connectToSchema();
        return $this->queryProxy()->getInsertData($table);
    }

    /**
     * Build the SQL query to insert a new item in a table
     *
     * @param string $table
     * @param array  $values
     *
     * @return QueryListDto
     */
    public function getInsertRowQuery(string $table, array $values): QueryListDto
    {
        $this->connectToSchema();
        return $this->queryProxy()->getInsertRowQuery($table, $values);
    }

    /**
     * Insert a new item in a table
     *
     * @param string $table
     * @param array  $values
     *
     * @return QueryResultDto
     */
    public function insertItem(string $table, array $values): QueryResultDto
    {
        $this->connectToSchema();
        return $this->queryProxy()->insertItem($table, $values);
    }

    /**
     * Get data for update/delete in a table
     *
     * @param string $table
     * @param array  $rowIds
     *
     * @return array
     */
    public function getRowForUpdate(string $table, array $rowIds = []): array
    {
        $this->connectToSchema();
        return $this->queryProxy()->getRowForUpdate($table, $rowIds);
    }

    /**
     * Build the SQL query to update one or more items in a table
     *
     * @param string $table
     * @param array  $rowIds
     * @param array  $values
     *
     * @return QueryListDto
     */
    public function getUpdateRowQuery(string $table, array $rowIds, array $values): QueryListDto
    {
        $this->connectToSchema();
        return $this->queryProxy()->getUpdateRowQuery($table, $rowIds, $values);
    }

    /**
     * Update one or more items in a table
     *
     * @param string $table
     * @param array  $rowIds
     * @param array  $values
     *
     * @return QueryResultDto
     */
    public function updateRow(string $table, array $rowIds, array $values): QueryResultDto
    {
        $this->connectToSchema();
        return $this->queryProxy()->updateRow($table, $rowIds, $values);
    }

    /**
     * Build the SQL query to delete one or more items in a table
     *
     * @param string $table
     * @param array  $rowIds
     *
     * @return QueryListDto
     */
    public function getDeleteRowQuery(string $table, array $rowIds): QueryListDto
    {
        $this->connectToSchema();
        return $this->queryProxy()->getDeleteRowQuery($table, $rowIds);
    }

    /**
     * Delete one or more items in a table
     *
     * @param string $table
     * @param array  $rowIds
     *
     * @return QueryResultDto
     */
    public function deleteRow(string $table, array $rowIds): QueryResultDto
    {
        $this->connectToSchema();
        return $this->queryProxy()->deleteRow($table, $rowIds);
    }

    /**
     * Prepare a query
     *
     * @return void
     */
    public function prepareQueryExec()
    {
        $this->breadcrumbs(true)->item($this->utils()->lang('Query'));
    }

    /**
     * Execute the queries in a string
     *
     * @param string $queryText       The queries to execute
     * @param QueryOptions $options
     *
     * @return QueryResultDto
     */
    public function executeQueriesInText(string $queryText, QueryOptions $options): QueryResultDto
    {
        $this->connectToSchema();
        return $this->queryProxy()->executeQueriesInText($queryText, $options);
    }

    /**
     * Get data for import
     *
     * @return array
     */
    public function getImportOptions(): array
    {
        $this->connectToDatabase();
        $this->breadcrumbs(true)->item($this->utils()->lang('Import'));
        return $this->queryProxy()->getImportOptions();
    }

    /**
     * Execute the queries in an uploaded file
     *
     * @param FileInterface $file The uploaded file
     * @param QueryOptions $options
     *
     * @return QueryResultDto
     */
    public function executeQueriesInFile(FileInterface $file, QueryOptions $options): QueryResultDto
    {
        $this->connectToSchema();
        return $this->queryProxy()->executeQueriesInFile($file, $options);
    }

    /**
     * Check the queries in a file
     *
     * @param Filesystem $fs
     * @param string $path
     * @param QueryOptions $options
     *
     * @return Generator|null
     */
    public function prepareImport(Filesystem $fs, string $path,
        QueryOptions $options): Generator|null
    {
        $this->connectToSchema();
        return $this->queryProxy()->prepareImport($fs, $path, $options);
    }

    /**
     * Execute the queries in a file
     *
     * @param Filesystem $fs
     * @param string $path
     * @param QueryOptions $options
     *
     * @return Generator|null
     */
    public function executeImport(Filesystem $fs, string $path,
        QueryOptions $options): Generator|null
    {
        $this->connectToSchema();
        return $this->queryProxy()->executeImport($fs, $path, $options);
    }

    /**
     * Get data for export
     *
     * @return array
     */
    public function getExportOptions(): array
    {
        $this->connectToDatabase();
        $this->breadcrumbs(true)->item($this->utils()->lang('Export'));
        return $this->exportProxy()->getExportOptions();
    }

    /**
     * @return array
     */
    public function getExportSelection(): array
    {
        $this->connectToServer();
        return $this->exportProxy()->getExportSelection();
    }

    /**
     * @param array  $options       The export options
     *
     * @return ExportContext
     */
    public function createExportContext(array $options): ExportContext
    {
        $this->connectToServer();
        return $this->exportProxy()->createExportContext($options);
    }

    /**
     * Export databases
     * The databases and tables parameters are array where the keys are names and the values
     * are boolean which indicate whether the corresponding data should be exported too.
     *
     * @param array  $databases     The databases to dump
     * @param ExportContext $context   The export context
     *
     * @return Generator
     */
    public function executeExport(array $databases, ExportContext $context): Generator
    {
        $this->connectToServer();
        return $this->exportProxy()->executeExport($databases, $context);
    }
}
