<?php

namespace Lagdo\DbAdmin\App;

use Jaxon\Plugin\AbstractPackage;
use Lagdo\DbAdmin\App\Ajax\Audit\AppFunc;
use Lagdo\DbAdmin\Support\Provider\Config\SecretConfigProvider;
use Lagdo\DbAdmin\Support\Provider\Config\ServerConfigProvider;

use function dirname;
use function Jaxon\jaxon;
use function Jaxon\rq;

/**
 * Jaxon DbAdmin audit package
 */
class DbAuditPackage extends AbstractPackage
{
    use PackageConfigTrait;

    /**
     * Get the path to the config file
     *
     * @return string|array
     */
    public static function config(): string
    {
        return dirname(__DIR__) . '/config/dbaudit.php';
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
        $jaxon->setAppOption('assets.file', 'audit');

        // Register the services.
        $app = self::registerServices($configDir, $jaxon);

        // Register the package.
        $jaxon->registerPackage(self::class, [
            'ui' => $app['ui'],
            'audit' => $app['audit'],
            'reader' => [
                'server' => ServerConfigProvider::class,
                'secret' => SecretConfigProvider::class,
            ],
        ]);
    }

    /**
     * @return string
     */
    public function editor(): string
    {
        return '';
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
        return '{
    (function(self) {
      self.noCursor = [];
    })(jaxon.dbadmin);

    // Start the application.
    ' . rq(AppFunc::class)->start() . ';
  }';
    }
}
