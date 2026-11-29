<?php

namespace Lagdo\DbAdmin\Support\Driver\UiDto;

use Lagdo\DbAdmin\Driver\EngineInterface;
use Lagdo\DbAdmin\Driver\Sql\Connection\ConnectionInterface;
use Lagdo\DbAdmin\Driver\Sql\Dto\RoutineDto;
use Lagdo\DbAdmin\Driver\Sql\Dto\TableDto;
use Lagdo\DbAdmin\Driver\Sql\Dto\UserTypeDto;
use Closure;

use function array_filter;
use function count;
use function preg_match;

class ExportContext
{
    /**
     * @var string
     */
    public string $database;

    /**
     * @var array
     */
    public array $tableOptions;

    /**
     * @var array
     */
    private array $tables;

    /**
     * @var bool
     */
    public readonly bool $toSql;

    /**
     * @var string
     */
    public readonly string $timestamp;

    /**
     * @var array
     */
    private array $types;

    /**
     * @var array
     */
    private array $routines;

    /**
     * @var array
     */
    private array $events;

    /**
     * @var ConnectionInterface
     */
    public ConnectionInterface $connection;

    /**
     * @var bool
     */
    public bool $failed = false;

    /**
     * @param array $exportOptions
     * @param EngineInterface $engine
     * @param Closure $timestamp
     */
    public function __construct(private array $exportOptions,
        private EngineInterface $engine, Closure $timestamp)
    {
        $this->toSql = preg_match('~sql~', $exportOptions['format']) === 1;
        $this->timestamp = $this->toSql ? $timestamp() : '';
    }

    /**
     * @param string $name
     *
     * @return mixed
     */
    public function exportOption(string $name): mixed
    {
        return $this->exportOptions[$name];
    }

    /**
     * @param TableDto $table
     *
     * @return array
     */
    public function tableOptions(TableDto $table): array
    {
        return $this->tableOptions[$table->name] ?? $this->tableOptions['*'];
    }

    /**
     * @param TableDto $table
     *
     * @return bool
     */
    private function exportTable(TableDto $table): bool
    {
        return isset($this->tableOptions['*']) || isset($this->tableOptions[$table->name]);
    }

    /**
     * @return array<TableDto>
     */
    private function _tables(): array
    {
        return array_filter($this->engine->tableStatuses(true), $this->exportTable(...));
    }

    /**
     * @return array<TableDto>
     */
    public function tables(): array
    {
        return $this->tables ??= $this->_tables();
    }

    /**
     * @return array<UserTypeDto>
     */
    public function types(): array
    {
        return $this->types ??= $this->exportOption('types') ?
            $this->engine->userTypes(true) : [];
    }

    /**
     * @return array<RoutineDto>
     */
    public function routines(): array
    {
        return $this->routines ??= $this->exportOption('routines') ?
            $this->engine->routines() : [];
    }

    /**
     * @return array<array<string, string>>
     */
    public function events(): array
    {
        return $this->events ??= $this->exportOption('events') ?
            $this->engine->rows('SHOW EVENTS') : [];
    }

    /**
     * @return bool
     */
    public function changeDelimiter(): bool
    {
        return $this->engine->sql() && (count($this->types()) > 0 ||
            count($this->routines()) > 0 || count($this->events()) > 0);
    }

    /**
     * @return string
     */
    public function databaseStyle(): string
    {
        return $this->tableOptions['db_style'] ?? '';
    }

    /**
     * @return bool
     */
    public function truncateQuery(): bool
    {
        return $this->exportOptions['format'] === 'sql' &&
            $this->exportOptions['data_style'] === 'TRUNCATE+INSERT';
    }

    /**
     * @param string $name
     * @param mixed $value
     *
     * @return void
     */
    public function setExportOption(string $name, mixed $value): void
    {
        $this->exportOptions[$name] = $value;
    }
}
