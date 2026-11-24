<?php

namespace Lagdo\DbAdmin\App\Ajax\Admin\Db\Command;

use Lagdo\DbAdmin\App\Ajax\Admin\Db\FuncComponent;
use Lagdo\DbAdmin\App\Ui\Command\ExportUiBuilder;
use Lagdo\DbAdmin\Support\Service\Export\StatusService;

class ExportStorage extends FuncComponent
{
    /**
     * @param ExportUiBuilder $exportUi
     * @param StatusService $statusService
     */
    public function __construct(private ExportUiBuilder $exportUi,
        private StatusService $statusService)
    {}

    /**
     * @return void
     */
    public function showStorages(): void
    {
        $storages = $this->statusService->getStorageLabels();
        $title = $this->trans()->lang('Select a storage');
        $content = $this->exportUi->selectStorageForm($storages);
        $buttons = [[
            'title' => 'Cancel',
            'class' => 'danger',
            'click' => 'close',
        ],[
            'title' => 'Select',
            'class' => 'primary',
            'click' => $this->rq()
                ->selectStorage($this->exportUi->storageSelectValue()),
        ]];
        $this->modal()->show($title, $content, $buttons);
    }

    /**
     * @param string $value
     * @param string $label
     *
     * @return void
     */
    private function setStorageValues(string $value, string $label): void
    {
        $this->modal()->hide();
        $this->response()->jq('#' . $this->exportUi->storageHiddenId())
            ->attr('value', $value);
        $this->response()->jq('#' . $this->exportUi->storageInputId())
            ->attr('value', $label);
    }

    /**
     * @param string $storage
     *
     * @return void
     */
    public function selectStorage(string $storage): void
    {
        if ($storage === '') {
            $this->setStorageValues('', '');
            return;
        }

        $storages = $this->statusService->getStorageLabels();
        if (!isset($storages[$storage])) {
            $this->alert()
                ->title($this->trans()->lang('Error'))
                ->error('Unable to find the selected storage.');
            return;
        }

        $this->setStorageValues($storage, $storages[$storage]);
    }

    /**
     * @param string $storage
     *
     * @return void
     */
    public function showDumps(string $storage): void
    {
        if ($storage === '') {
            $this->alert()
                ->title($this->trans()->lang('Error'))
                ->error('Please select a storage.');
            return;
        }

        if (($dumps = $this->statusService->getDumps($storage)) === null) {
            $this->alert()
                ->title($this->trans()->lang('Error'))
                ->error('Unable to find the selected storage.');
            return;
        }

        $this->modal()->hide();

        $title = $this->trans()->lang('%s files',
            $this->statusService->getStorageLabel($storage));
        $content = $this->exportUi->showDumps($dumps);
        $buttons = [[
            'title' => 'Fermer',
            'class' => 'secondary',
            'click' => 'close',
        ]];
        $this->modal()->show($title, $content, $buttons);
    }
}
