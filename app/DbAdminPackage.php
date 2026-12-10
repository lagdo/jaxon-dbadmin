<?php

namespace Lagdo\DbAdmin\App;

use Jaxon\Di\Container;
use Jaxon\Plugin\AbstractPackage;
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
class DbAdminPackage extends AbstractPackage
{
    use PackageConfigMixin;

    /**
     * @inheritDoc
     */
    protected static function configFilePath(): string
    {
        return dirname(__DIR__) . '/config/dbadmin.php';
    }

    /**
     * Register the package.
     *
     * @param string $configDir
     * @param string $requestUri
     * @param string $assetsFile
     *
     * @return void
     */
    public static function register(string $configDir,
        string $requestUri, string $assetsFile = ''): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        $jaxon = jaxon();
        $jaxon->setOption('core.request.uri', $requestUri);
        if ($assetsFile !== '') {
            $jaxon->setAppOption('assets.file', $assetsFile);
        }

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
     * @return string
     */
    public function editor(): string
    {
        return $this->getConfig()->getOption('ui.query.editor', 'cm');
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
        return "(dump, status, failures, delay) => setTimeout(() => $code, delay)";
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
      self.serverExportStatus = ' . $this->showStatus($rqServerExport) . ';
      self.databaseExportStatus = ' . $this->showStatus($rqDatabaseExport) . ';
      self.serverImportStatus = ' . $this->showStatus($rqServerImport) . ';
      self.databaseImportStatus = ' . $this->showStatus($rqDatabaseImport) . ';
      self.noCursor = ' . json_encode($noCursor) . ';
    })(jaxon.dbadmin);

    // Start the application.
    ' . rq(AppFunc::class)->start() . ';
  }';
    }
}
