<?php

namespace Lagdo\DbAdmin\App\Ajax\Admin\Db\Server;

use Jaxon\Attributes\Attribute\After;
use Lagdo\DbAdmin\App\Ajax\Admin\Db\Command\ExportTrait;

class Export extends Component
{
    use ExportTrait;

    /**
     * @return array
     */
    protected function exportSelection(): array
    {
        return $this->exportUi->databaseIds();
    }

    /**
     * @return string
     */
    protected function section(): string
    {
        return 'server';
    }

    /**
     * @inheritDoc
     */
    protected function before(): void
    {
        $this->activateServerCommandMenu('server-export');
    }

    /**
     * Show the export form for a server
     *
     * @return void
     */
    #[After('showBreadcrumbs')]
    public function server(): void
    {
        $this->render();
    }

    /**
     * Export a set of databases on a server
     *
     * @param array $formValues
     *
     * @return void
     */
    public function export(array $formValues): void
    {
        $databases = [];
        foreach ($formValues['database_list'] ?? [] as $database) {
            $databases[$database]['*']['table'] = true;
            $databases[$database]['*']['data'] = false;
        }
        foreach ($formValues['database_data'] ?? [] as $database) {
            if(!isset($databases[$database]['*']['table'])) {
                $databases[$database]['*']['table'] = false;
            }
            $databases[$database]['*']['data'] = true;
        }

        $this->exportDb($databases, $formValues);
    }
}
