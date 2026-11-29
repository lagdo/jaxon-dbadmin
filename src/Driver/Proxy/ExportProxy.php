<?php

namespace Lagdo\DbAdmin\Support\Driver\Proxy;

use Lagdo\DbAdmin\Support\Driver\AbstractDriverProxy;
use Lagdo\DbAdmin\Support\Driver\UiDto\DataDump;
use Lagdo\DbAdmin\Support\Driver\UiDto\ExportContext;
use Lagdo\DbAdmin\Support\Driver\UiDto\TableExport;
use Lagdo\DbAdmin\Driver\Sql\Connection\QueryResultInterface;
use Lagdo\DbAdmin\Driver\Sql\Dto\ColumnDto;
use Lagdo\DbAdmin\Driver\Sql\Dto\ColumnType;
use Lagdo\DbAdmin\Driver\Sql\Dto\RoutineDto;
use Lagdo\DbAdmin\Driver\Sql\Dto\RoutineInfoDto;
use Lagdo\DbAdmin\Driver\Sql\Dto\TableDto;
use Lagdo\Facades\Logger;
use Exception;
use Generator;

use function array_filter;
use function array_keys;
use function array_map;
use function count;
use function implode;
use function is_numeric;
use function ksort;
use function preg_match;
use function rtrim;
use function str_repeat;
use function str_replace;
use function trim;

/**
 * Proxy to export functions
 */
class ExportProxy extends AbstractDriverProxy
{
    /**
     * @var string
     */
    private $version = '0.38.3';

    /**
     * @return TableExport
     */
    private function export(): TableExport
    {
        return new TableExport($this);
    }

    /**
     * Append the new line char to a SQL query for output
     *
     * @param string $query
     * @param int $count
     *
     * @return string
     */
    private function nl(string $query, int $count = 1): string
    {
        return $query . str_repeat("\n", $count);
    }

    /**
     * @param ExportContext $context
     * @param array  $row
     *
     * @return Generator
     */
    private function dumpCsv(ExportContext $context, array $row): Generator
    {
        foreach ($row as $key => $val) {
            if (preg_match('~["\n,;\t]|^0|\.\d*0$~', $val ?? '') || $val === '') {
                $row[$key] = '"' . str_replace('"', '""', $val) . '"';
            }
        }
        $separator = match($context->exportOption('format')) {
            'csv' => ',',
            'tsv' => "\t",
            default => ';',
        };
        yield $this->nl(implode($separator, $row));
    }

    /**
     * Convert a value to string
     *
     * @param mixed $value
     * @param ColumnDto $column
     *
     * @return string
     */
    private function convertToString(mixed $value, ColumnDto $column): string
    {
        // From functions.inc.php
        if ($value === null) {
            return 'NULL';
        }

        if (!preg_match($this->engine()->numberRegex(), $column->type) ||
            preg_match('~\[~', $column->fullType) && is_numeric($value)) {
            $value = $this->engine()->quote(($value === false ? 0 : $value));
        }
        return $this->statement()->unconvertColumn($column, $value);
    }

    /**
     * @param ExportContext $context
     * @param DataDump $dump
     * @param array $row
     * @param QueryResultInterface $result
     *
     * @return array
     */
    private function getColumnNames(ExportContext $context, DataDump $dump,
        array $row, QueryResultInterface $result): array
    {
        // For each entry in the row, fetch a column and get the name.
        // Important: the values in the row are actually not used.
        $names = array_map(fn($_) => $result->fetchColumn()->name(), $row);
        $values = array_map(function(string $name) {
            $name = $this->statement()->escapeId($name);
            return "$name = VALUES($name)";
        }, $names);
        $dump->suffix = $context->exportOption('data_style') !== 'INSERT+UPDATE' ? ';' :
            "\nON DUPLICATE KEY UPDATE " . implode(', ', $values) . ';';

        return $names;
    }

    /**
     * @param ExportContext $context
     * @param DataDump $dump
     * @param array $columns
     * @param array $row
     * @param array $columnNames
     *
     * @return Generator
     */
    private function dumpRow(ExportContext $context, DataDump $dump,
        array $columns, array $row, array $columnNames): Generator
    {
        if ($context->exportOption('format') !== 'sql') {
            if ($context->exportOption('data_style') === 'table') {
                yield from $this->dumpCsv($context, $columnNames);
                $context->setExportOption('data_style', 'INSERT');
            }
            yield from $this->dumpCsv($context, $row);
            return;
        }

        if ($dump->insert === '') {
            $tableName = $this->statement()->escapeTableName($dump->table);
            $escape = $this->statement()->escapeId(...);
            $columnNames = implode(', ', array_map($escape, $columnNames));
            $dump->insert = "INSERT INTO $tableName ($columnNames) VALUES";
        }
        foreach ($row as $columnName => $value) {
            $column = $columns[$columnName];
            $row[$columnName] = $this->convertToString($value, $column);
        }

        $dump->addRow($row);
        if ($dump->limitExceeded()) {
            yield $this->nl($dump->makeQuery());
        }
    }

    /**
     * @param ExportContext $context
     * @param DataDump $dump
     * @param QueryResultInterface $result
     *
     * @return Generator
     */
    private function dumpRows(ExportContext $context, DataDump $dump,
        QueryResultInterface $result): Generator
    {
        $columns = $context->exportOption('format') !== 'sql' ?
            [] : $this->engine()->columns($dump->table);
        $columnNames = null;
        $fetchStatement = $dump->table !== '' ?
            static fn(QueryResultInterface $result) => $result->fetchAssoc() :
            static fn(QueryResultInterface $result) => $result->fetchRow();
        while ($row = $fetchStatement($result)) {
            $columnNames ??= $this->getColumnNames($context, $dump, $row, $result);
            yield from $this->dumpRow($context, $dump, $columns, $row, $columnNames);
        }
        if (count($dump->dataRows) > 0) {
            yield $this->nl($dump->makeQuery());
        }
    }

    /**
     * @param ExportContext $context
     * @param string $table
     *
     * @return Generator
     */
    private function dumpTableData(ExportContext $context, string $table): Generator
    {
        if (!$context->exportOption('data_style')) {
            return;
        }

        $columns = $this->engine()->columns($table);
        $columns = $this->statement()->convertColumns(array_keys($columns), $columns);
        $query = "SELECT *$columns FROM " . $this->statement()->escapeTableName($table);

        // Use a separate connection to fetch data.
        $result = $context->connection->executeQuery($query, true);
        if ($result->hasError()) {
            if ($context->exportOption('format') === 'sql') {
                $comment = str_replace("\n", ' ', $this->engine()->error());
                yield $this->nl("-- $comment" , 2);
            }
            return;
        }

        $maxRowSize = ($this->engine()->sqlite() ? 0 : 1048576); // default, minimum is 1024
        $separator = $maxRowSize > 0 ? "\n" : ' ';
        $dump = new DataDump($table, $maxRowSize, $separator);

        if ($context->exportOption('format') === 'sql' &&
            $context->exportOption('data_style') === 'TRUNCATE+INSERT') {
            yield $this->nl($this->statement()->getTruncateTableQuery($table) . ";", 2);
        }
        yield from $this->dumpRows($context, $dump, $result);
    }

    /**
     * @param string $table
     * @param string $style
     * @param int    $tableType
     * @param bool   $autoIncrement
     *
     * @return string
     */
    private function getCreateQuery(string $table, string $style,
        int $tableType, bool $autoIncrement): string
    {
        if ($tableType !== 2) {
            return $this->statement()->getExportTableQueries($table, $autoIncrement, $style);
        }

        $columns = $this->engine()->columns($table);
        $callback = fn(ColumnDto $column, string $columnName) =>
            $this->statement()->escapeId($columnName) . ' ' . $column->fullType;
        $columns = implode(', ', array_map($callback, $columns, array_keys($columns)));

        $tableName = $this->statement()->escapeTableName($table);
        return "CREATE TABLE $tableName ($columns)";
    }

    /**
     * Export table structure
     *
     * @param string $table
     * @param string $style
     * @param int    $tableType       0 table, 1 view, 2 temporary view table
     * @param bool   $autoIncrement
     *
     * @return Generator
     */
    private function addCreateQuery(string $table, string $style,
        int $tableType, bool $autoIncrement): Generator
    {
        $query = $this->getCreateQuery($table, $style, $tableType, $autoIncrement);
        if (!$query) {
            return;
        }

        $this->statement()->setUtf8mb4($query);
        $charset = $this->statement()->getCharsetQuery();
        if ($charset !== '') {
            yield $this->nl("$charset;", 2);
        }
        if ($style === 'DROP+CREATE' || $tableType === 1) {
            $tableClause = $tableType === 2 ? 'VIEW' : 'TABLE';
            $tableName = $this->statement()->escapeTableName($table);
            yield $this->nl("DROP $tableClause IF EXISTS $tableName;");
        }
        if ($tableType === 1) {
            $query = $this->statement()->removeDefiner($query);
        }
        yield $this->nl("$query;", 2);
    }

    /**
     * @param ExportContext $context
     * @param string $table
     * @param string $style
     * @param int    $tableType       0 table, 1 view, 2 temporary view table
     *
     * @return Generator
     */
    private function dumpCreateTableOrView(ExportContext $context, string $table,
        string $style, int $tableType = 0): Generator
    {
        if ($context->exportOption('format') !== 'sql') {
            yield "\xef\xbb\xbf"; // UTF-8 byte order mark
            if ($style) {
                $columns = array_keys($this->engine()->columns($table));
                yield from $this->dumpCsv($context, $columns);
            }
            return;
        }
        if (!$style) {
            return;
        }

        $autoIncrement = (bool)$context->exportOption('auto_increment');
        yield from $this->addCreateQuery($table, $style, $tableType, $autoIncrement);
    }

    /**
     * @param string $table
     *
     * @return Generator
     */
    private function dumpTableTriggers(string $table): Generator
    {
        if (($triggers = $this->statement()->getCreateTriggerQuery($table)) !== '') {
            yield $this->nl("\nDELIMITER ;;\n{$triggers}\nDELIMITER ;");
        }
    }

    /**
     * @param ExportContext $context
     * @param TableDto $status
     *
     * @return Generator
     */
    private function dumpTable(ExportContext $context, TableDto $status): Generator
    {
        $options = $context->tableOptions($status);
        $dumpTable = $options['table'];
        $style = $dumpTable ? $context->exportOption('table_style') : '';
        $tableType = $this->engine()->isView($status) ? 2 : 0;
        yield from $this->dumpCreateTableOrView($context, $status->name, $style, $tableType);

        $dumpData = $options['data'];
        if ($dumpData) {
            yield from $this->dumpTableData($context, $status->name);
        }
        if ($context->toSql && $context->exportOption('triggers') && $dumpTable) {
            yield from $this->dumpTableTriggers($status->name);
        }
    }

    /**
     * @param array<TableDto> $tables
     *
     * @return Generator
     */
    private function dumpForeignKeys(array $tables): Generator
    {
        $tables = array_filter($tables, $this->engine()->isTable(...));
        foreach ($tables as $status) {
            $queries = $this->statement()->getForeignKeyQueries($status);
            foreach ($queries as $query) {
                yield $this->nl($query);
            }
            if (count($queries) > 0) {
                yield "\n";
            }
        }
    }

    /**
     * @param ExportContext $context
     *
     * @return Generator
     */
    private function dumpTables(ExportContext $context): Generator
    {
        foreach ($context->tables() as $table) {
            if ($context->toSql) {
                yield "\n";
            }
            yield from $this->dumpTable($context, $table);
        }

        if ($this->engine()->pgsql() && $context->toSql) {
            // Add FKs after creating tables (except in MySQL which uses SET FOREIGN_KEY_CHECKS=0)
            yield "\n";
            yield from $this->dumpForeignKeys($context->tables());
        }
    }

    /**
     * @param ExportContext $context
     *
     * @return Generator
     */
    private function dumpViews(ExportContext $context): Generator
    {
        $views = array_filter($context->tables(), $this->engine()->isView(...));
        foreach ($views as $view) {
            $style = $context->exportOption('table_style');
            yield from $this->dumpCreateTableOrView($context, $view->name, $style, 1);
        }
    }

    /**
     * Get data for export
     *
     * @param string $table
     *
     * @return array
     */
    public function getExportOptions(string $table = ''): array
    {
        $export = $this->export();
        $database = $this->currentDb()->name;
        return $database === '' ? [
            'databases' => $export->getDatabases(),
            'options' => $export->getBaseOptions($database, $table),
            'prefixes' => [],
        ] : [
            'tables' => $export->getDbTables(),
            'options' => $export->getBaseOptions($database, $table),
            'prefixes' => [],
        ];
    }

    /**
     * @return array
     */
    public function getExportSelection(): array
    {
        $export = $this->export();
        return [
            'action' => array_keys($export->getSelectActionValues()),
            'format' => array_keys($export->getSelectFormatValues()),
            'db_style' => $export->getSelectDatabaseValues(),
            'table_style' => $export->getSelectTableValues(),
            'data_style' => $export->getSelectDataValues(),
        ];
    }

    /**
     * @param ExportContext $context
     *
     * @return Generator
     */
    private function dumpTypes(ExportContext $context): Generator
    {
        $types = $context->types();
        if (count($types) === 0) {
            return;
        }

        $style = $context->databaseStyle();
        foreach ($types as $type) {
            yield "\n"; // Empty line
            if (count($type->enums) === 0) {
                //! https://github.com/postgres/postgres/blob/REL_17_4/src/bin/pg_dump/pg_dump.c#L10846
                yield $this->nl("-- Could not export type {$type->name}");
                continue;
            }

            $typeName = $this->statement()->escapeId($type->name);
            if ($style !== 'DROP+CREATE') {
                yield $this->nl("DROP TYPE IF EXISTS $typeName;;");
            }
            $enums = implode("', '", $type->enums);
            yield $this->nl("CREATE TYPE $typeName AS ENUM ('$enums');");
        }
    }

    /**
     * @param array<ColumnType> $params
     *
     * @return string
     */
    private function getRoutineParams(array $params): string
    {
        $params = array_filter($params, fn($param) => $param->name !== '');
        ksort($params); // enforce params order
        $regex = "~^(" . $this->engine()->inout() . ")\$~";

        $params = array_map(function($param) use($regex) {
            $inout = preg_match($regex, $param->inout) ? "{$param->inout} " : '';
            return $inout . $this->statement()->escapeId($param->name) .
                $this->statement()->getColumnType($param, 'CHARACTER SET');
        },$params);
        return implode(', ', $params);
    }

    /**
     * Generate SQL query for creating routine
     *
     * @param RoutineDto $routine
     * @param RoutineInfoDto $routineInfo
     *
     * @return string
     */
    private function getRoutineQuery(RoutineDto $routine, RoutineInfoDto $routineInfo): string
    {
        $routineName = $this->statement()->escapeId(trim($routine->name));
        $routineParams = $this->getRoutineParams($routineInfo->params);
        $routineReturns = $routine->type !== 'FUNCTION' ? '' :
            ' RETURNS' . $this->statement()->getColumnType($routineInfo->return, 'CHARACTER SET');
        $routineLanguage = $routineInfo->language ? " LANGUAGE {$routineInfo->language}" : '';
        $definition = rtrim($routineInfo->definition, ';');
        $routineDefinition = !$this->engine()->pgsql() ? "\n$definition;" :
            ' AS ' . $this->engine()->quote($definition);

        return "CREATE {$routine->type} $routineName ($routineParams)" .
            "{$routineReturns}{$routineLanguage}{$routineDefinition};";
    }

    /**
     * @param ExportContext $context
     *
     * @return Generator
     */
    private function dumpRoutines(ExportContext $context): Generator
    {
        $routines = $context->routines();
        if (count($routines) === 0) {
            return;
        }

        $style = $context->databaseStyle();
        foreach ($routines as $routine) {
            $routineName = $this->statement()->escapeId(trim($routine->name));
            $routineInfo = $this->engine()->routine($routine->specificName, $routine->type);
            if ($routineInfo === null) {
                continue;
            }

            $create = $this->getRoutineQuery($routine, $routineInfo);
            $this->statement()->setUtf8mb4($create);
            $charset = $this->statement()->getCharsetQuery();
            yield $this->nl($charset, $charset === '' ? 1 : 2);
            if ($style !== 'DROP+CREATE') {
                yield $this->nl("DROP {$routine->type} IF EXISTS $routineName;;");
            }
            yield $this->nl($create);
        }
    }

    /**
     * @param ExportContext $context
     *
     * @return Generator
     */
    private function dumpEvents(ExportContext $context): Generator
    {
        $events = $context->events();
        if (count($events) === 0) {
            return;
        }

        $style = $context->databaseStyle();
        foreach ($events as $row) {
            $eventName = $this->statement()->escapeId($row['Name']);
            $sql = "SHOW CREATE EVENT $eventName";
            $create = $this->statement()->removeDefiner($this->engine()->columnValue($sql, 3));
            $this->statement()->setUtf8mb4($create);
            $charset = $this->statement()->getCharsetQuery();
            yield $this->nl($charset, $charset === '' ? 1 : 2);
            if ($style !== 'DROP+CREATE') {
                yield $this->nl("DROP EVENT IF EXISTS $eventName;;");
            }
            yield $this->nl("$create;;", 2);
        }
    }

    /**
     * @param ExportContext $context
     *
     * @return Generator
     */
    private function dumpSqlExportHeader(ExportContext $context): Generator
    {
        $isMySql = $this->engine()->sql();
        if ($isMySql) {
            // Set some options in database server
            $this->engine()->execute("SET time_zone = '+00:00'");
            $this->engine()->execute("SET sql_mode = ''");
        }

        $driver = $this->engine()->name();
        $server = str_replace("\n", ' ', $this->engine()->serverInfo());
        yield $this->nl("-- Jaxon DbAdmin {$this->version} {$driver} {$server} dump", 2);
        if ($isMySql) {
            yield $this->nl("SET NAMES utf8;");
            yield $this->nl("SET time_zone = '+00:00';");
            yield $this->nl("SET foreign_key_checks = 0;");
            if ($context->exportOption('data_style')) {
                yield $this->nl("SET sql_mode = 'NO_AUTO_VALUE_ON_ZERO';");
            }
        }
    }

    /**
     * @param ExportContext $context
     *
     * @return Generator
     */
    private function dumpSqlDatabaseHeader(ExportContext $context): Generator
    {
        $style = $context->databaseStyle();
        if ($style !== '') {
            yield $this->nl($this->statement()->getUseDatabaseQuery($context->database, $style));
        }

        // MySQL requires to change the delimiter
        $changeDelimiter = $context->changeDelimiter();
        if ($changeDelimiter) {
            yield "\nDELIMITER ;;\n";
        }
        yield from $this->dumpTypes($context);
        yield from $this->dumpRoutines($context);
        yield from $this->dumpEvents($context);
        // MySQL requires to change the delimiter
        if ($changeDelimiter) {
            yield "\nDELIMITER ;\n";
        }
    }

    /**
     * @param ExportContext $context
     *
     * @return Generator
     */
    private function exportDatabase(ExportContext $context): Generator
    {
        if ($context->toSql) {
            yield from $this->dumpSqlDatabaseHeader($context);
        }
        if (!$context->exportOption('table_style') && !$context->exportOption('data_style')) {
            return;
        }

        yield from $this->dumpTables($context);
        // Dump the views after all the tables
        yield from $this->dumpViews($context);
    }

    /**
     * @param array  $options       The export options
     *
     * @return ExportContext
     */
    public function createExportContext(array $options): ExportContext
    {
        $timestamp = fn(): string => gmdate("Y-m-d H:i:s e");
        return new ExportContext($options, $this->engine(), $timestamp);
    }

    /**
     * @param array  $databases     The databases to dump
     * @param ExportContext $context   The export context
     *
     * @return Generator
     */
    public function executeExport(array $databases, ExportContext $context): Generator
    {
        $context->failed = false;

        if ($context->toSql) {
            try {
                $this->engine()->openMainConnection('');
                yield from $this->dumpSqlExportHeader($context);
            } catch (Exception $e) {
                $context->failed = true;
                Logger::error('Error on database import.', ['message' => $e->getMessage()]);
            } finally {
                $this->engine()->closeConnection();
            }

            if ($context->failed) {
                return;
            }
        }

        foreach ($databases as $database => $tableOptions) {
            $context->database = $database;
            $context->tableOptions = $tableOptions;

            $connection = $this->engine()->openNewConnection($database);
            if ($connection === null) {
                $context->failed = true;
                Logger::error('Error on database import.', [
                    'message' => "Unable to connect to database $database",
                ]);
                return;
            }
            $context->connection = $connection;

            try {
                $this->engine()->openMainConnection($context->database);
                yield from $this->exportDatabase($context);
            } catch (Exception $e) {
                $context->failed = true;
                Logger::error('Error on database import.', ['message' => $e->getMessage()]);
            } finally {
                $this->engine()->closeConnection();
                $connection->close();
            }

            if ($context->failed) {
                return;
            }
        }

        if ($context->toSql) {
            yield $this->nl("-- {$context->timestamp}");
        }
    }
}
