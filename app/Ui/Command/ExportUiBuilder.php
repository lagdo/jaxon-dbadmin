<?php

namespace Lagdo\DbAdmin\App\Ui\Command;

use Jaxon\Script\Call\JxnCall;
use Lagdo\DbAdmin\App\Ajax\Admin\Db\Command\ExportStorage;
use Lagdo\DbAdmin\Support\Translator;
use Lagdo\DbAdmin\App\Ui\Tab\Tab;
use Lagdo\HtmlBuilder\Component\Component;
use Lagdo\HtmlBuilder\HtmlComponent;
use Lagdo\UiBuilder\BuilderInterface;
use stdClass;

use function intdiv;
use function array_map;
use function Jaxon\pm;
use function Jaxon\rq;
use function number_format;
use function sprintf;

class ExportUiBuilder
{
    /**
     * @var string
     */
    private string $databaseNameClass = 'dbadmin-export-database-name';

    /**
     * @var string
     */
    private string $databaseDataClass = 'dbadmin-export-database-data';

    /**
     * @var string
     */
    private string $tableNameClass = 'dbadmin-export-table-name';

    /**
     * @var string
     */
    private string $tableDataClass = 'dbadmin-export-table-data';

    /**
     * @param Translator $trans
     * @param BuilderInterface $ui
     * @param Tab $tab
     */
    public function __construct(private Translator $trans,
        private BuilderInterface $ui, private Tab $tab)
    {}

    /**
     * @return Tab
     */
    protected function tab(): Tab
    {
        return $this->tab;
    }

    /**
     * @return string
     */
    private function formId(): string
    {
        return $this->tab()->app()->id('dbadmin-main-export-form');
    }

    /**
     * @return string
     */
    private function databaseNameId(): string
    {
        return $this->tab()->app()->id($this->databaseNameClass);
    }

    /**
     * @return string
     */
    private function databaseDataId(): string
    {
        return $this->tab()->app()->id($this->databaseDataClass);
    }

    /**
     * @return string
     */
    private function tableNameId(): string
    {
        return $this->tab()->app()->id($this->tableNameClass);
    }

    /**
     * @return string
     */
    private function tableDataId(): string
    {
        return $this->tab()->app()->id($this->tableDataClass);
    }

    /**
     * @return array<string>
     */
    public function databaseIds(): array
    {
        return [
            $this->databaseNameClass,
            $this->databaseNameId(),
            $this->databaseDataClass,
            $this->databaseDataId(),
            $this->tab()->app()->wrapperId(),
        ];
    }

    /**
     * @return array<string>
     */
    public function tableIds(): array
    {
        return [
            $this->tableNameClass,
            $this->tableNameId(),
            $this->tableDataClass,
            $this->tableDataId(),
            $this->tab()->app()->wrapperId(),
        ];
    }

    /**
     * @param array $options
     *
     * @return Component
     */
    private function queriesOptions(array $options): Component
    {
        $hasDbOptions = isset($options['types']) ||
            isset($options['routines']) || isset($options['events']);
        return $this->ui->list(
            $this->ui->when(isset($options['db_style']), fn() =>
                $this->ui->row(
                    $this->ui->col(
                        $this->ui->label($options['db_style']['label'])
                            ->setFor('db_style')
                    )->unit(1, 5),
                    $this->ui->col(
                        $this->ui->select(
                            $this->ui->each($options['db_style']['options'], fn($label) =>
                                $this->ui->option($label)
                                    ->selected($options['db_style']['value'] == $label)
                            )
                        )->setName('db_style')
                    )->unit(4, 5)
                )
            ),
            $this->ui->when($hasDbOptions, fn() =>
                $this->ui->row(
                    $this->ui->col(
                        // Actually an offset. TODO: a parameter for that.
                        $this->ui->html('&nbsp;')
                    )->unit(1, 5),
                    $this->ui->col(
                        $this->ui->when(isset($options['types']), fn() =>
                            $this->ui->inputGroup(
                                $this->ui->label($options['types']['label']),
                                $this->ui->checkbox()
                                    ->checked($options['types']['checked'])
                                    ->setName('types')
                                    ->setValue($options['types']['value'])
                            )->setStyle('width: auto;')
                        ),
                        $this->ui->when(isset($options['routines']), fn() =>
                            $this->ui->inputGroup(
                                $this->ui->label($options['routines']['label']),
                                $this->ui->checkbox()
                                    ->checked($options['routines']['checked'])
                                    ->setName('routines')
                                    ->setValue($options['routines']['value'])
                            )->setStyle('width: auto;')
                        ),
                        $this->ui->when(isset($options['events']), fn() =>
                            $this->ui->inputGroup(
                                $this->ui->label($options['events']['label']),
                                $this->ui->checkbox()
                                    ->checked($options['events']['checked'])
                                    ->setName('events')
                                    ->setValue($options['events']['value'])
                            )->setStyle('width: auto;')
                        )
                    )->unit(4, 5)
                        ->setStyle('display: flex; column-gap: 10px;'),
                )
            ),
            $this->ui->row(
                $this->ui->col(
                    $this->ui->label($options['table_style']['label'])
                        ->setFor('table_style')
                )->unit(1, 5),
                $this->ui->col(
                    $this->ui->select(
                        $this->ui->each($options['table_style']['options'], fn($label) =>
                            $this->ui->option($label)
                                ->selected($options['table_style']['value'] == $label)
                        )
                    )->setName('table_style')
                )->unit(4, 5)
            ),
            $this->ui->row(
                $this->ui->col(
                    // Actually an offset. TODO: a parameter for that.
                    $this->ui->html('&nbsp;')
                )->unit(1, 5),
                $this->ui->col(
                    $this->ui->inputGroup(
                        $this->ui->label($options['auto_increment']['label']),
                        $this->ui->checkbox()
                            ->checked($options['auto_increment']['checked'])
                            ->setName('auto_increment')
                            ->setValue($options['auto_increment']['value'])
                    )->setStyle('width: auto;'),
                    $this->ui->when(isset($options['triggers']), fn() =>
                        $this->ui->inputGroup(
                            $this->ui->label($options['triggers']['label']),
                            $this->ui->checkbox()
                                ->checked($options['triggers']['checked'])
                                ->setName('triggers')
                                ->setValue($options['triggers']['value'])
                        )->setStyle('width: auto;')
                    ),
                )->unit(4, 5)
                    ->setStyle('display: flex; column-gap: 10px;'),
            ),
            $this->ui->row(
                $this->ui->col(
                    $this->ui->label($options['data_style']['label'])
                        ->setFor('data_style')
                )->unit(1, 5),
                $this->ui->col(
                    $this->ui->select(
                        $this->ui->each($options['data_style']['options'], fn($label) =>
                            $this->ui->option($label)
                                ->selected($options['data_style']['value'] == $label)
                        )
                    )->setName('data_style')
                )->unit(4, 5)
            )
        );
    }

    /**
     * @return string
     */
    public function selectActionId(): string
    {
        return $this->tab()->app()->id('dbadmin-export-storage-action');
    }

    /**
     * @return string
     */
    public function storageInputId(): string
    {
        return $this->tab()->app()->id('dbadmin-export-storage-input');
    }

    /**
     * @return string
     */
    public function storageHiddenId(): string
    {
        return $this->tab()->app()->id('dbadmin-export-storage-hidden');
    }

    /**
     * @param array $options
     *
     * @return Component
     */
    private function outputOptions(array $options): Component
    {
        $selectActionId = $this->selectActionId();
        $storageId = $this->storageHiddenId();
        $storageValue = pm()->input($storageId);
        $storageFieldId = $this->tab()->app()->id('dbadmin-export-storage-field');
        $gzipFieldId = $this->tab()->app()->id('dbadmin-export-gzip-field');

        $format = $options['format'];
        $gzip = $options['gzip'];

        return $this->ui->list(
            $this->ui->row(
                $this->ui->col(
                    $this->ui->label($this->trans->lang('Filename'))
                )->unit(1, 5),
                $this->ui->col(
                    $this->ui->input()
                        ->setName('filename')
                        ->setPlaceholder($this->trans->lang('Without extension'))
                )->unit(4, 5)
            ),
            $this->ui->row(
                $this->ui->col(
                    $this->ui->label('Action')
                )->unit(1, 5),
                $this->ui->col(
                    $this->ui->div(
                        $this->ui->select(
                            $this->ui->option('Save')
                                ->setValue('save'),
                            $this->ui->option('Open')
                                ->setValue('open'),
                            $this->ui->option('Store')
                                ->setValue('store'),
                        )->setId($selectActionId)
                            ->setName('action')
                            ->jxnOn('change', jo('jaxon.dbadmin')
                                ->onExportActionChanged($selectActionId, $storageFieldId, $gzipFieldId))
                    )->setStyle('flex: 1;'),
                    $this->ui->div(
                        $this->ui->select(
                            $this->ui->each($format['options'], fn($label, $value) =>
                                $this->ui->option($label)
                                    ->selected($format['value'] === $value)
                                    ->setValue($value)
                            )
                        )->setName('format')
                            // ->shrink()
                    )->setStyle('flex: 1;'),
                    $this->ui->div(
                        $this->ui->inputGroup(
                            $this->ui->label('Gzip'),
                            $this->ui->checkbox()
                                ->setValue('gzip')
                                ->setName('gzip')
                                ->when($gzip['disabled'], fn($checkbox) => $checkbox->disable())
                        )
                    )->setId($gzipFieldId)
                )->unit(4, 5)
                    ->setStyle('display: flex; column-gap: 10px;')
            ),
            $this->ui->row(
                $this->ui->col(
                    $this->ui->label('Storage')
                )->unit(1, 5),
                $this->ui->col(
                    $this->ui->div(
                        $this->ui->inputGroup(
                            $this->ui->button('<i class="fa-solid fa-folder"></i>')
                                ->secondary()
                                ->outline()
                                ->disable()
                                ->jxnClick(rq(ExportStorage::class)->showStorages()),
                            // This input displays the chosen storage label.
                            $this->ui->input()
                                ->setValue('')
                                ->setReadonly('readonly')
                                ->setId($this->storageInputId())
                                ->disable(),
                            $this->ui->button('<i class="fa-solid fa-file-lines"></i>')
                                ->secondary()
                                ->outline()
                                ->disable()
                                ->jxnClick(rq(ExportStorage::class)
                                    ->showDumps($storageValue)->ifne($storageValue, '')),
                        ),
                        // A hidden input for the chosen storage real value.
                        $this->ui->input()
                            ->setName('storage')
                            ->setType('hidden')
                            ->setId($storageId)
                    )->setStyle('flex: 1;')
                )->unit(4, 5)
            )->setId($storageFieldId)
        );
    }

    /**
     * @param stdClass $head
     * @param stdClass $body
     *
     * @return HtmlComponent
     */
    private function selectionCard(stdClass $head, stdClass $body): HtmlComponent
    {
        return $this->ui->card(
            $this->ui->cardHeader(
                $this->ui->div(
                    $this->ui->inputGroup(
                        $this->ui->checkbox()
                            ->checked(true)
                            ->setId($head->allNameId),
                        $this->ui->input()
                            ->setValue($head->allNameLabel)
                            ->setDisabled(true),
                        $this->ui->input()
                            ->setValue($head->allDataLabel)
                            ->setStyle('text-align: right;')
                            ->setDisabled(true),
                        $this->ui->checkbox()
                            ->checked(true)
                            ->setId($head->allDataId)
                    )
                )->setClass('jaxon-dbadmin-export-items-header')
            ),
            $this->ui->cardBody(
                $this->ui->div(
                    $this->ui->each($body->items, fn($item, $pos) =>
                        $this->ui->div(
                            $this->ui->inputGroup(
                                $this->ui->checkbox()
                                    ->checked(true)
                                    ->setName($body->checkName)
                                    ->setClass($body->nameClass)
                                    ->setValue($item->name)
                                    ->setDataPos($pos),
                                $this->ui->input()
                                    ->setValue($item->name)
                                    ->setDisabled(true),
                                $this->ui->checkbox()
                                    ->checked(true)
                                    ->setName($body->checkData)
                                    ->setId($this->tab()->app()->id("{$body->dataClass}-{$pos}"))
                                    ->setClass($body->dataClass)
                                    ->setValue($item->name)
                            )
                        )
                    )
                )->setClass('jaxon-dbadmin-export-items-content')
            )
         );
    }

    /**
     * @param array $databases
     *
     * @return HtmlComponent
     */
    private function databases(array $databases): HtmlComponent
    {
        $head = (object)[
            'allNameId' => $this->databaseNameId() . '-all',
            'allNameLabel' => $databases['headers'][0],
            'allDataId' => $this->databaseDataId() . '-all',
            'allDataLabel' => $databases['headers'][1],
        ];
        $body = (object)[
            'checkName' => 'database_list[]',
            'nameClass' => $this->databaseNameClass,
            'checkData' => 'database_data[]',
            'dataClass' => $this->databaseDataClass,
            'items' => array_map(fn(array $database) => (object)[
                'name' => $database['name'],
            ], $databases['details']),
        ];

        return $this->selectionCard($head, $body);
    }

    /**
     * @param array $tables
     *
     * @return HtmlComponent
     */
    private function tables(array $tables): HtmlComponent
    {
        $head = (object)[
            'allNameId' => $this->tableNameId() . '-all',
            'allNameLabel' => $tables['headers'][0],
            'allDataId' => $this->tableDataId() . '-all',
            'allDataLabel' => $tables['headers'][1],
        ];
        $body = (object)[
            'checkName' => 'table_list[]',
            'nameClass' => $this->tableNameClass,
            'checkData' => 'table_data[]',
            'dataClass' => $this->tableDataClass,
            'items' => array_map(fn(array $table) => (object)[
                'name' => $table['name'],
            ], $tables['details']),
        ];

        return $this->selectionCard($head, $body);
    }

    /**
     * @param JxnCall $rqExport
     * @param array $options
     *
     * @return string
     */
    public function export(JxnCall $rqExport, array $options): string
    {
        $formId = $this->formId();
        return $this->ui->build(
            $this->ui->div(
                $this->ui->form(
                    $this->ui->row(
                        $this->ui->col(
                            $this->ui->card(
                                $this->ui->cardHeader(
                                    $this->ui->text('Queries')
                                ),
                                $this->ui->cardBody(
                                    $this->queriesOptions($options['options'])
                                )
                            ),
                            $this->ui->card(
                                $this->ui->cardHeader(
                                    $this->ui->text('Output')
                                ),
                                $this->ui->cardBody(
                                    $this->outputOptions($options['options']),
                                    $this->ui->div(
                                        $this->ui->button($this->ui->text($this->trans->lang('Export')))
                                            ->primary()
                                            ->setStyle('padding-left: 30px; padding-right: 30px;')
                                            ->jxnClick($rqExport->export(pm()->form($formId)))
                                    )->setStyle('margin-top: 10px;')
                                )
                            )->setStyle('margin-top: 10px;')
                        )->unit(1, 2),
                        $this->ui->col(
                            $this->ui->pick(
                                $this->ui->when(isset($options['databases']), fn() =>
                                    $this->databases($options['databases'])
                                ),
                                $this->ui->when(isset($options['tables']), fn() =>
                                    $this->tables($options['tables'])
                                )
                            )
                        )->unit(1, 2)
                            ->setStyle('padding-left: 15px;')
                    )
                )->setId($formId)
            )->setStyle('margin-right: 3px;')
        );
    }

    /**
     * @return string
     */
    private function storageSelectId(): string
    {
        return $this->tab()->app()->id('dbadmin-export-select-storage');
    }

    /**
     * @return mixed
     */
    public function storageSelectValue(): mixed
    {
        return pm()->select($this->storageSelectId());
    }

    /**
     * @param array<string, string> $storages
     *
     * @return string
     */
    public function selectStorageForm(array $storages): string
    {
        return $this->ui->build(
            $this->ui->form(
                $this->ui->formField(
                    $this->ui->select(
                        $this->ui->option('')->selected(),
                        $this->ui->each($storages, fn(string $label, string $value) =>
                            $this->ui->option($label)
                                ->setValue($value))
                    )->setId($this->storageSelectId())
                )->label('Storage')
            )
        );
    }

    /**
     * @param array<string, string> $dumps
     *
     * @return string
     */
    public function showDumps(array $dumps): string
    {
        return $this->ui->build(
            $this->ui->each($dumps, fn(string $label) => $this->ui->div($label))
        );
    }

    /**
     * @param int $duration
     *
     * @return string
     */
    private function formatDuration(int $duration): string
    {
        $milliseconds = $duration % 1000;
        $seconds = intdiv($duration, 1000);
        if ($seconds < 60) {
            return sprintf('%02d.%03d', $seconds, $milliseconds);
        }

        $minutes = intdiv($seconds, 60);
        $seconds %= 60;
        if ($minutes < 60) {
            return sprintf('%02d:%02d.%03d', $minutes, $seconds, $milliseconds);
        }

        $hours = intdiv($minutes, 60);
        $minutes %= 60;
        return sprintf('%02d:%02d:%02d.%03d', $hours, $minutes, $seconds, $milliseconds);
    }

    /**
     * @param int $size
     *
     * @return string
     */
    private function formatSize(int $size): string
    {
        return match(true) {
            $size >= 1 << 30 => number_format($size / (1 << 30), 2) . 'GB',
            $size >= 1 << 20 => number_format($size / (1 << 20), 2) . 'MB',
            $size >= 1 << 10 => number_format($size / (1 << 10), 2) . 'KB',
            default => number_format($size) . ' bytes',
        };
    }

    /**
     * @param array $export
     *
     * @return string
     */
    public function exportStatus(array $export): string
    {
        $filename = $export['file']['name'];
        $status = $export['status'];
        $result = $export['result'] ?? '(undefined)';
        $count = $export['count'];
        $sent = $this->formatSize($count['sent'] ?? 0);
        $duration = $this->formatDuration($export['duration']['total']);

        return $this->ui->build(
            $this->ui->div(
                $this->ui->span("File: {$filename}."),
                $this->ui->html('<br/>'),
                $this->ui->span("Started at: {$export['date']['create']}."),
                $this->ui->html('<br/>'),
                $this->ui->when($status === 'preparing', fn() =>
                    $this->ui->list(
                        $this->ui->span("Total duration: {$duration}. Volume: -"),
                        $this->ui->html('<br/>'),
                        $this->ui->span("Status: {$status}. ")
                            ->setStyle('vertical-align: top;'),
                        $this->ui->progress()
                            ->setStyle('margin-left: 20px; height: 22px;')
                    )
                ),
                $this->ui->when($status === 'running' || $status === 'completed', fn() =>
                    $this->ui->list(
                        $this->ui->span("Total duration: {$duration}. Size: {$sent}"),
                        $this->ui->html('<br/>')
                    )
                ),
                $this->ui->when($status === 'running', fn() =>
                    $this->ui->list(
                        $this->ui->span("Status: {$status}. ")
                            ->setStyle('vertical-align: top;'),
                        $this->ui->progress()
                            ->when($count['total'] > 0, fn($progress) =>
                                $progress->setMax($count['total'])
                                    ->setValue($count['sent'])
                            )->setStyle('margin-left: 20px; height: 22px;')
                    )
                ),
                $this->ui->when($status === 'completed', fn() =>
                    $this->ui->html("Status: {$status}. Result: {$result}.")
                )
            )->setStyle('padding: 10px;')
        );
    }
}
