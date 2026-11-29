<?php

namespace Lagdo\DbAdmin\App\Ajax\Admin\Db\Command;

use Jaxon\Attributes\Attribute\Inject;
use Lagdo\DbAdmin\App\Ajax\Admin\Page\PageActions;
use Lagdo\DbAdmin\App\Ui\Command\ExportUiBuilder;
use Lagdo\DbAdmin\Support\Driver\DriverProxy;
use Lagdo\DbAdmin\Support\Service\Export\StatusService;

trait ExportTrait
{
    /**
     * @var ExportUiBuilder
     */
    #[Inject]
    private ExportUiBuilder $exportUi;

    /**
     * @var StatusService
     */
    #[Inject]
    private StatusService $statusService;

    /**
     * @return DriverProxy
     */
    abstract protected function driver(): DriverProxy;

    /**
     * @return array
     */
    abstract protected function exportSelection(): array;

    /**
     * @return string
     */
    abstract protected function section(): string;

    /**
     * @return void
     */
    protected function after(): void
    {
        $this->response()
            ->jo('jaxon.dbadmin')
            ->setExportEventHandlers(...$this->exportSelection());
        $this->response()
            ->jq('#' . $this->exportUi->selectActionId())
            ->trigger('change');
    }

    /**
     * @return string
     */
    protected function content(): string
    {
        // Set main menu buttons
        $this->cl(PageActions::class)->clear();

        $options = $this->driver()->getExportOptions();
        return $this->exportUi->export($this->rq(), $options);
    }

    /**
     * @param array  $databases     The databases to dump
     * @param array  $formValues
     *
     * @return void
     */
    protected function exportDb(array $databases, array $formValues): void
    {
        if ($this->statusService->statusStorage() === null) {
            $this->alert()
                ->title($this->trans()->lang('Error'))
                ->error('The export feature is not setup.');
            return;
        }

        $errorMessage = $this->statusService->checkInputs($formValues);
        if ($errorMessage !== null) {
            $this->alert()
                ->title($this->trans()->lang('Error'))
                ->error($errorMessage);
            return;
        }

        // Create the export status file.
        $status = $this->statusService->initStatus($databases, $formValues);
        if ($status === null) {
            $this->alert()
                ->title($this->trans()->lang('Error'))
                ->error('Unable to create the export status file.');
            return;
        }

        [$exportId, $exportUrl] = $status;
        $action = $formValues['action'] ?? 'save';
        $action === 'open' ?
            $this->response()->jo()->open($exportUrl, '_blank')->focus() :
            $this->response()->jo('jaxon.dbadmin')->downloadFile($exportUrl);

        $showImportStatusFunc = $this->section() . 'ExportStatus';
        $this->response()->jo('jaxon.dbadmin')
            ->$showImportStatusFunc($exportId, '', 0, 200);
    }

    /**
     * @param string $exportId
     * @param string $status
     * @param int $failures
     *
     * @return void
     */
    public function showStatus(string $exportId, string $status, int $failures = 0): void
    {
        $showExportStatusFunc = $this->section() . 'ExportStatus';
        $delay = 2000; // 2 seconds.
        $export = $this->statusService->readStatus("$exportId.json");
        if ($export === null) {
            if ($failures++ < 5) {
                $this->response()->jo('jaxon.dbadmin')
                    ->$showExportStatusFunc($exportId, $status, $failures, $delay);
            }
            return;
        }

        $currStatus = $export['status'];
        if ($currStatus !== $status) {
            // The status has changed.
            $this->cl(StatusMenuButton::class)
                ->set('status', $currStatus)
                ->set('result', $export['result'] ?? '')
                ->render();
        }
        $this->cl(StatusContent::class)
            ->set('content', $this->exportUi->exportStatus($export))
            ->render();
        if ($currStatus !== 'completed') {
            $this->response()->jo('jaxon.dbadmin')
                ->$showExportStatusFunc($exportId, $currStatus, 0, $delay);
        }
    }
}
