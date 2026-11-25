<?php

namespace Lagdo\DbAdmin\App\Ui;

use Lagdo\DbAdmin\App\Ajax\Admin\AppFunc;
use Lagdo\DbAdmin\App\Ajax\Admin\DbFunc;
use Lagdo\DbAdmin\App\Ajax\Admin\Menu\Database\Command as DatabaseCommand;
use Lagdo\DbAdmin\App\Ajax\Admin\Menu\Database\Schemas as MenuSchemas;
use Lagdo\DbAdmin\App\Ajax\Admin\Menu\Sections as MenuSections;
use Lagdo\DbAdmin\App\Ajax\Admin\Menu\Server\Command as ServerCommand;
use Lagdo\DbAdmin\App\Ajax\Admin\Menu\Server\Databases as MenuDatabases;
use Lagdo\DbAdmin\App\Ajax\Admin\Page\AppTabMenu;
use Lagdo\DbAdmin\App\Ajax\Admin\Page\Content;
use Lagdo\DbAdmin\App\Ajax\Admin\Db\Command\StatusContent;
use Lagdo\DbAdmin\App\Ajax\Admin\Db\Command\StatusMenuButton;
use Lagdo\DbAdmin\App\Ui\Tab\Tab;
use Lagdo\DbAdmin\Support\Translator;
use Lagdo\UiBuilder\BuilderInterface;

use function count;
use function Jaxon\cl;
use function Jaxon\pm;
use function Jaxon\rq;

class AdminUiBuilder
{
    use PageTrait;
    use UiTabTrait;

    /**
     * @param Translator $trans
     * @param BuilderInterface $ui
     * @param Tab $tab
     */
    public function __construct(private Translator $trans,
        BuilderInterface $ui, private Tab $tab)
    {
        $this->ui = $ui;
    }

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
    public function hostSelectId(): string
    {
        return $this->tab()->app()->id('jaxon-dbadmin-dbhost-select');
    }

    /**
     * @param string $contentType
     *
     * @return array<string>
     */
    public function contentIds(string $contentType): array
    {
        return [
            "dbadmin-table-$contentType",
            $this->tab()->app()->id("dbadmin-table-$contentType"),
            $this->tab()->app()->wrapperId(),
        ];
    }

    /**
     * @param array<string> $servers
     * @param string $default
     *
     * @return string
     */
    public function sidebarHeader(array $servers, string $default): string
    {
        return $this->ui->build(
            $this->ui->form(
                $this->ui->inputGroup(
                    $this->ui->select(
                        $this->ui->each($servers, fn($serverName, $serverId) =>
                            $this->ui->option($serverName)
                                ->selected($serverId === $default)
                                ->setValue($serverId)
                        )
                    )->setId($this->hostSelectId()),
                    $this->ui->button($this->ui->text('Show'))
                        ->primary()
                        ->setClass('btn-select')
                        ->jxnClick(rq(DbFunc::class)->server(pm()->select($this->hostSelectId())))
                )
            )
        );
    }

    /**
     * @param bool $visible
     *
     * @return string
     */
    public function sidebarToggleButton(bool $visible): string
    {
        $icon = $visible ? 'fa-angle-double-left' : 'fa-angle-double-right';
        return $this->ui->build(
            $this->ui->button(
                $this->ui->html('<i class="fa ' . $icon . '"></i>&nbsp;')
            )->primary()
                ->outline()
                ->jxnClick(rq(AppFunc::class)->toggleSidebar())
        );
    }

    /**
     * @param bool $serverAccess
     *
     * @return string
     */
    public function sidebarContent(bool $serverAccess): string
    {
        return $this->ui->build(
            $this->ui->when($serverAccess, fn() =>
                $this->ui->div()
                    ->setStyle('margin-bottom: 10px;')
                    ->tbnBindApp(rq(ServerCommand::class))
            ),
            $this->ui->div()
                ->setStyle('margin-bottom: 10px;')
                ->tbnBindApp(rq(MenuDatabases::class)),
            $this->ui->div()
                ->setStyle('margin-bottom: 10px;')
                ->tbnBindApp(rq(MenuSchemas::class)),
            $this->ui->div()
                ->setStyle('margin-bottom: 10px;')
                ->tbnBindApp(rq(DatabaseCommand::class)),
            $this->ui->div()
                ->setStyle('margin-bottom: 10px;')
                ->tbnBindApp(rq(MenuSections::class))
        );
    }

    /**
     * @param array $breadcrumbs
     *
     * @return string
     */
    public function breadcrumbs(array $breadcrumbs): string
    {
        $last = count($breadcrumbs) - 1;
        $curr = 0;
        return $this->ui->build(
            $this->ui->breadcrumb(
                $this->ui->each($breadcrumbs, fn($breadcrumb) =>
                    $this->ui->breadcrumbItem($this->ui->html($breadcrumb))
                        ->active($curr++ === $last)
                        ->enabled(false) // No link.
                )
            )->setStyle('margin: 2px 0;')
        );
    }

    /**
     * @param array $actions
     *
     * @return string
     */
    public function actions(array $actions): string
    {
        return $this->ui->build(
            $this->ui->buttonGroup(
                $this->ui->each($actions, fn($action, $class) =>
                    $this->ui->button(['class' => $class],
                        $this->ui->text($action['title'])
                    )->outline()
                        ->primary()
                        ->jxnClick($action['handler'])
                )
            )->setClass('dbadmin-main-action-group')
        );
    }

    /**
     * @return string
     */
    public function content(): string
    {
        return $this->ui->build(
            $this->ui->div()->tbnBindApp(rq(Content::class))
        );
    }

    /**
     * @return string
     */
    public function layout(): string
    {
        $contentId = 'dbadmin-server-tab-content';

        return $this->ui->build(
            $this->ui->div(
                $this->ui->div(
                    $this->ui->div(
                        $this->ui->text('Jaxon DbAdmin')
                    )->setClass('jaxon-dbadmin-page-header_title'),
                    $this->ui->tabs(
                        $this->ui->tabNav(
                            $this->tabNavItem('&nbsp;', true)
                        )->setId('dbadmin-server-tab-nav')
                    )->content($contentId)
                        ->setClass('jaxon-dbadmin-page-header_items'),
                    $this->ui->div()
                        ->jxnBind(rq(AppTabMenu::class))
                        ->setClass('jaxon-dbadmin-page-header_menus'),
                    $this->ui->div(
                        $this->ui->dropdown(
                            $this->ui->dropdownButton(
                                $this->ui->span(
                                    cl(StatusMenuButton::class)->html()
                                )->jxnBind(rq(StatusMenuButton::class))
                            )->primary(),
                            $this->ui->dropdownMenu()
                                ->jxnBind(rq(StatusContent::class))
                                ->setStyle('width: 400px;')
                        )->right()
                    )->setStyle('margin-left: 2px;')
                )->setClass('jaxon-dbadmin-page-header'),
                $this->ui->tabContent(
                    $this->tabContentItem(true)
                )->setId($contentId)
            )->setId('jaxon-dbadmin')
        );
    }
}
