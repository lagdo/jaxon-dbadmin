<?php

namespace Lagdo\DbAdmin\App;

use Jaxon\Di\Container;
use Jaxon\Plugin\AbstractPackage;
use Jaxon\Plugin\CssCode;
use Jaxon\Plugin\CssCodeGeneratorInterface;
use Jaxon\Plugin\JsCode;
use Jaxon\Plugin\JsCodeGeneratorInterface;
use Jaxon\Script\Call\JxnCall;
use Lagdo\DbAdmin\App\Ajax\Admin\AppFunc;
use Lagdo\DbAdmin\App\Ajax\Admin\Db\Database\Export as DatabaseExport;
use Lagdo\DbAdmin\App\Ajax\Admin\Db\Database\Import as DatabaseImport;
use Lagdo\DbAdmin\App\Ajax\Admin\Db\Server\Export as ServerExport;
use Lagdo\DbAdmin\App\Ajax\Admin\Db\Server\Import as ServerImport;
use Lagdo\DbAdmin\Support\Provider\Config\SecretConfigProvider;
use Lagdo\DbAdmin\Support\Provider\Config\ServerConfigProvider;
use Lagdo\DbAdmin\Support\Provider\PackageConfigProvider;

use function dirname;
use function file_exists;
use function json_encode;
use function str_replace;
use function Jaxon\jaxon;
use function Jaxon\rq;

/**
 * Jaxon DbAdmin package
 */
class DbAdminPackage extends AbstractPackage implements CssCodeGeneratorInterface, JsCodeGeneratorInterface
{
    use PackageConfigTrait;

    /**
     * @inheritDoc
     */
    public static function config(): string
    {
        return dirname(__DIR__) . '/config/dbadmin.php';
    }

    /**
     * Helper function for the config middleware
     *
     * @param string $configDir
     * @param string $requestUri
     *
     * @return void
     */
    public static function register(string $configDir, string $requestUri): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        $jaxon = jaxon();
        $jaxon->setOption('core.request.uri', $requestUri);
        $jaxon->setAppOption('assets.file', 'admin');

        // Register the services.
        $app = self::registerServices($configDir, $jaxon);

        // Register the package.
        $databaseFile = match(true) {
            file_exists("$configDir/database.json") => "$configDir/database.json",
            file_exists("$configDir/database.yaml") => "$configDir/database.yaml",
            file_exists("$configDir/database.yml") => "$configDir/database.yml",
            default => "$configDir/database.php",
        };
        $foreigns = require "$configDir/foreigns.php";
        $jaxon->registerPackage(self::class, [
            'ui' => $app['ui'],
            'export' => $app['export'] ?? [],
            'import' => $app['import'] ?? [],
            'audit' => [
                'enabled' => $app['audit']['enabled'] ?? false,
                'users' => $app['audit']['users'] ?? [],
                'database' => $app['audit']['database'] ?? [],
            ],
            'reader' => [
                'server' => ServerConfigProvider::class,
                'secret' => SecretConfigProvider::class,
            ],
            'foreigns' => $foreigns,
            'provider' => static fn(array $options, Container $di) =>
                $di->g(PackageConfigProvider::class)
                    ->config($databaseFile)
                    ->getOptions($options),
        ]);
    }

    /**
     * @inheritDoc
     */
    public function getCssCode(): CssCode
    {
        $config = $this->getConfig();
        $editor = $config->getOption('ui.query.editor', 'cm');
        $assetsUrl = $config->getOption('ui.assets.url', '/dbadmin');
        $html = $this->view()->render("dbadmin::editor::$editor/css");
        // PureCSS framework.
        $html .= '
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/purecss@3.0.0/build/pure-min.css" integrity="sha384-X38yfunGUhNzHpBaEBsWLO+A0HDYOQi8ufWDkZ0k9e0eXz/tH3II7uKZ9msv++Ls" crossorigin="anonymous">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/purecss@3.0.0/build/grids-responsive-min.css">';
        $urls = [
            // Spinner CSS code.
            "$assetsUrl/app/spin.css",
            "$assetsUrl/app/layout.css",
            "$assetsUrl/app/styles.css",
            // DbAdmin tables CSS code.
            "$assetsUrl/app/table.css",
        ];

        return new CssCode(sHtml: $html, aUrls: $urls);
    }

    /**
     * @inheritDoc
     */
    public function getJsCode(): JsCode
    {
        $config = $this->getConfig();
        $editor = $config->getOption('ui.query.editor', 'cm');
        $assetsUrl = $config->getOption('ui.assets.url', '/dbadmin');
        $html = $this->view()->render("dbadmin::editor::$editor/js");
        $urls = [
            // Spinner javascript code.
            "$assetsUrl/app/spin.js",
            "$assetsUrl/app/script.js",
            "$assetsUrl/editor/index.js",
            "$assetsUrl/editor/$editor.js",
        ];

        return new JsCode(sHtml: "$html", aUrls: $urls);
    }

    /**
     * @param JxnCall $call
     *
     * @return string
     */
    private function showStatus(JxnCall $call): string
    {
        // Replace quoted placeholders with js vars.
        $code = str_replace(
            ['"__dump__"', '"__status__"', '"__failures__"'],
            ['dump', ' status', ' failures'],
            (string)$call->showStatus('__dump__', '__status__', '__failures__')
        );
        return " = (dump, status, failures, delay) => setTimeout(() => $code, delay)";
    }

    /**
     * Get the javascript code to include into the page
     *
     * The code must NOT be enclosed in HTML tags.
     *
     * @return string
     */
    public function getReadyScript(): string
    {
        $rqServerExport = rq(ServerExport::class);
        $rqDatabaseExport = rq(DatabaseExport::class);
        $rqServerImport = rq(ServerImport::class);
        $rqDatabaseImport = rq(DatabaseImport::class);
        $noCursor = [
            ['func' => $rqServerExport->_class() . '.showStatus'],
            ['func' => $rqDatabaseExport->_class() . '.showStatus'],
            ['func' => $rqServerImport->_class() . '.showStatus'],
            ['func' => $rqDatabaseImport->_class() . '.showStatus'],
        ];
        return '{
    (function(self) {
      self.serverExportStatus' . $this->showStatus($rqServerExport) . ';
      self.databaseExportStatus' . $this->showStatus($rqDatabaseExport) . ';
      self.serverImportStatus' . $this->showStatus($rqServerImport) . ';
      self.databaseImportStatus' . $this->showStatus($rqDatabaseImport) . ';
      self.noCursor = ' . json_encode($noCursor) . ';
    })(jaxon.dbadmin);

    // Start the application.
    ' . rq(AppFunc::class)->start() . ';
  }';
    }
}
