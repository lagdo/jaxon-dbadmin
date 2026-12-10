<?php

namespace Lagdo\DbAdmin\App;

use Jaxon\App\Ajax\Jaxon;
use Jaxon\Di\Container;
use Lagdo\DbAdmin\App\Ui\Tab\Tab;
use Lagdo\DbAdmin\Support\DiAlias\AuthInterface;
use Lagdo\DbAdmin\Support\Provider\Config\SecretConfigProvider;
use Lagdo\DbAdmin\Support\Provider\Secret\KeyBuilderInterface;
use Lagdo\DbAdmin\Support\Service\Export\StorageInterface as ExportStorage;
use Lagdo\DbAdmin\Support\Service\Import\StorageInterface as ImportStorage;
use Lagdo\UiBuilder\BuilderInterface;
use Lagdo\UiBuilder\Jaxon\Builder;
use Closure;

use function class_exists;
use function file_exists;
use function in_array;
use function is_a;
use function is_array;
use function is_string;
use function Jaxon\storage;

trait PackageConfigMixin
{
    /**
     * @var bool
     */
    private static bool $registered = false;

    /**
     * @var array
     */
    private static array $services = [];

    /**
     * @param Closure|string|null $definition
     *
     * @return Closure|null
     */
    private static function serviceDefinition(Closure|string|null $definition): Closure|null
    {
        return match(true) {
            is_a($definition, Closure::class) => $definition,
            class_exists($definition) => fn(Container $di) => $di->make($definition),
            default => null,
        };
    }

    /**
     * @param Closure|string|null $auth
     *
     * @return array
     */
    private static function registerAuth(Closure|string|null $auth): array
    {
        return $auth === null ? [] :
            [AuthInterface::class => self::serviceDefinition($auth)];
    }

    /**
     * @param Closure|string|null $export
     *
     * @return array
     */
    private static function registerExport(Closure|string|null $export): array
    {
        return $export === null ? [] :
            [ExportStorage::class => self::serviceDefinition($export)];
    }

    /**
     * @param Closure|string|null $import
     *
     * @return array
     */
    private static function registerImport(Closure|string|null $import): array
    {
        return $import === null ? [] :
            [ImportStorage::class => self::serviceDefinition($import)];
    }

    /**
     * @param array $secret
     *
     * @return array
     */
    private static function registerSecret(array $secret): array
    {
        if (!isset($secret['reader']) || !isset($secret['key'])) {
            self::$services['alias'] = [];
            return [SecretConfigProvider::class => fn() => new SecretConfigProvider()];
        }

        self::$services['alias'] = [SecretConfigProvider::class => $secret['reader']];
        return [KeyBuilderInterface::class => self::serviceDefinition($secret['key'])];
    }

    /**
     * @param array $template
     * @param Jaxon $jaxon
     *
     * @return array
     */
    private static function registerUiBuilder(array $template, Jaxon $jaxon): array
    {
        $jaxon->setAppOption('template', $template['name']);
        return [BuilderInterface::class => static function(Container $di) use($template) {
            $builder = Builder::init($di->make($template['builder']));
            $tab = $di->g(Tab::class);
            $builder->registerComponentHelper('tbn', $tab->helper(...));
            return $builder;
        }];
    }

    /**
     * @param array $storage
     * @param Jaxon $jaxon
     *
     * @return void
     */
    private static function registerStorage(array $storage, Jaxon $jaxon): void
    {
        if (isset($storage['adapters'])) {
            $adapters = $jaxon->getAppOption('storage.adapters', []);
            $jaxon->setAppOptions([
                ...$adapters,
                ...$storage['adapters'],
            ], 'storage.adapters');
        }
        if (isset($storage['stores'])) {
            $stores = $jaxon->getAppOption('storage.stores', []);
            $jaxon->setAppOptions([
                ...$stores,
                ...$storage['stores'],
            ], 'storage.stores');
        }
        if (isset($storage['upload'])) {
            $upload = $jaxon->getAppOption('upload', []);
            $jaxon->setAppOptions([
                ...$upload,
                ...$storage['upload'],
                'enabled' => true,
            ], 'upload');
        }
    }

    /**
     * @param array $app
     * @param string $entry
     * @param string $option
     * @param mixed $value
     *
     * @return array
     */
    private static function mergeOption(array $app,
        string $entry, string $option, mixed $value): array
    {
        $newValue = !is_array($value) ? $value : [
            ...($app[$entry][$option] ?? []),
            ...$value,
        ];
        $app[$entry] = [
            ...($app[$entry] ?? []),
            $option => $newValue,
        ];
        return $app;
    }

    /**
     * @param array $app
     * @param string $configDir
     * @param Jaxon $jaxon
     *
     * @return array
     */
    private static function appConfig(array $app, string $configDir, Jaxon $jaxon): array
    {
        $servicesDir = "$configDir/services";
        if (file_exists("$servicesDir/user.php")) {
            $user = require "$servicesDir/user.php";
            if (isset($user['auth'])) {
                $app['auth'] = $user['auth'];
            }
        }

        if (file_exists("$configDir/storage.php")) {
            $storage = require "$configDir/storage.php";
            if (isset($storage['drivers'])) {
                foreach ($storage['drivers'] as $driver => $factory) {
                    storage()->registerDriver($driver, $factory);
                }
            }
            if (isset($storage['adapters'])) {
                $app = self::mergeOption($app, 'storage', 'adapters', $storage['adapters']);
            }
            if (isset($storage['stores'])) {
                $app = self::mergeOption($app, 'storage', 'stores', $storage['stores']);
            }
            if (isset($storage['upload'])) {
                $app = self::mergeOption($app, 'storage', 'upload', $storage['upload']);
            }
        }

        if (file_exists("$servicesDir/storage.php")) {
            $storage = require "$servicesDir/storage.php";
            if (isset($storage['export'])) {
                $app = self::mergeOption($app, 'storage', 'export', $storage['export']);
            }
            if (isset($storage['import'])) {
                $app = self::mergeOption($app, 'storage', 'import', $storage['import']);
            }
            if (isset($storage['drivers'])) {
                foreach ($storage['drivers'] as $driver => $factory) {
                    storage()->registerDriver($driver, $factory);
                }
            }
        }

        if (is_string($app['ui']['template'] ?? null) &&
            file_exists("$servicesDir/template.php")) {
            $templates = require "$servicesDir/template.php";
            $template = $app['ui']['template'];
            $app['ui']['template'] = [
                'name' => $template,
                'builder' => $templates[$template]['builder'],
            ];
            $dialogs = $templates[$template]['dialogs'] ?? null;
            if (is_array($dialogs)) {
                // Wait until the config file is loaded before applying these options,
                // and make sure the options are merged with the existing.
                $jaxon->callback()->boot(fn() =>
                    $jaxon->setAppOptions($dialogs, 'dialogs.default'));
            }
        }

        if (is_string($app['secret'] ?? null) &&
            file_exists("$servicesDir/secret.php")) {
            $secrets = require "$servicesDir/secret.php";
            if (isset($secrets[$app['secret']])) {
                $app['secret'] = $secrets[$app['secret']];
            }
        }

        return $app;
    }

    /**
     * @param string $configDir
     * @param Jaxon $jaxon
     *
     * @return array
     */
    public static function registerServices(string $configDir, Jaxon $jaxon): array
    {
        $app = require "$configDir/app.php";
        $app = self::appConfig($app, $configDir, $jaxon);
        self::$services['set'] = [
            ...self::registerAuth($app['auth'] ?? null),
            ...self::registerExport($app['storage']['export'] ?? null),
            ...self::registerImport($app['storage']['import'] ?? null),
            ...self::registerSecret($app['secret'] ?? []),
            ...self::registerUiBuilder($app['ui']['template'] ?? [], $jaxon),
        ];

        // Set the storage options.
        self::registerStorage($app['storage'] ?? [], $jaxon);

        return $app;
    }

    /**
     * @param string $userId
     *
     * @return bool
     */
    public function checkAuditAccess(string $userId): bool
    {
        return !$this->getOption('audit.enabled', false) ? false :
            in_array($userId, $this->getOption('audit.users', []));
    }

    /**
     * @return string
     */
    abstract protected static function configFilePath(): string;

    /**
     * @return array
     */
    public static function config(): array
    {
        $config = include self::configFilePath();
        return [
            ...$config,
            'container' => [
                ...$config['container'],
                'set' => [
                    ...$config['container']['set'],
                    ...self::$services['set'],
                ],
                'alias' => [
                    ...$config['container']['alias'],
                    ...self::$services['alias'],
                ],
            ],
        ];
    }
}
