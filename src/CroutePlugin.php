<?php
declare(strict_types=1);

namespace Croute;

use Cake\Cache\Cache;
use Cake\Console\CommandCollection;
use Cake\Core\BasePlugin;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\Core\PluginApplicationInterface;
use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;
use Cake\Utility\Inflector;
use Croute\Command\InstallCommand;
use Croute\Install\AppConfigFile;

/**
 * Croute navigation plugin.
 */
class CroutePlugin extends BasePlugin
{
    /**
     * @var bool
     */
    protected bool $routesEnabled = true;

    /**
     * @var bool
     */
    protected bool $middlewareEnabled = false;

    /**
     * @var bool
     */
    protected bool $consoleEnabled = true;

    /**
     * @var bool
     */
    protected bool $servicesEnabled = false;

    /**
     * Whether the controller alias autoloader is registered.
     *
     * @var bool
     */
    protected static bool $aliasing = false;

    /**
     * Routing prefix of the editor pages: `Croute.editor.prefix`, by default
     * `Manage`; e.g. "Admin", nested "Admin/Users". Each segment is
     * camelized ("admin" becomes "Admin"). Empty: `Manage`.
     *
     * @return string
     */
    public static function prefix(): string
    {
        $prefix = Configure::read('Croute.editor.prefix');
        $prefix = is_string($prefix) ? trim($prefix, '/ ') : '';
        if ($prefix === '') {
            return 'Manage';
        }

        return implode('/', array_map(
            fn(string $part): string => Inflector::camelize(Inflector::underscore(trim($part))),
            explode('/', $prefix),
        ));
    }

    /**
     * URL path of the editor pages: `Croute.editor.path`, by default
     * /admin/croute; null: /<prefix>/croute; false or empty: no routes.
     *
     * @return string|null
     */
    public static function path(): ?string
    {
        $path = Configure::read('Croute.editor.path');
        if ($path === null) {
            $path = implode('/', array_map(
                [Inflector::class, 'dasherize'],
                explode('/', static::prefix()),
            )) . '/croute';
        }
        if (!is_string($path) || trim($path, '/') === '') {
            return null;
        }

        return '/' . trim($path, '/');
    }

    /**
     * URL array of a editor page with the configured prefix, for
     * links from outside those pages (inside them prefix and plugin are
     * inherited).
     *
     * @param array<array-key, mixed> $url Controller, action, pass …
     * @return array<array-key, mixed>
     */
    public static function url(array $url): array
    {
        return ['prefix' => static::prefix(), 'plugin' => 'Croute'] + $url;
    }

    /**
     * Autoloader for the controllers under another prefix. They exist once,
     * in `Croute\Controller\Manage`; for the prefix Admin CakePHP looks
     * for `Croute\Controller\Admin\…Controller`, which this autoloader
     * answers with an alias of the real class (only for the prefix
     * configured at that moment).
     *
     * @return void
     */
    public static function aliasControllers(): void
    {
        if (static::$aliasing) {
            return;
        }
        static::$aliasing = true;
        spl_autoload_register(function (string $class): void {
            $prefix = static::prefix();
            if ($prefix === 'Manage') {
                return;
            }
            $namespace = 'Croute\\Controller\\' . str_replace('/', '\\', $prefix) . '\\';
            if (!str_starts_with($class, $namespace)) {
                return;
            }
            $name = substr($class, strlen($namespace));
            $isController = $name !== '' && !str_contains($name, '\\') && str_ends_with($name, 'Controller');
            if ($isController && class_exists('Croute\\Controller\\Manage\\' . $name)) {
                class_alias('Croute\\Controller\\Manage\\' . $name, $class);
            }
        });
    }

    /**
     * Tell the controller scanners of Crowd (permission matrix) and Croute
     * (route picker, automatic menus) that the controllers in Manage answer
     * to the configured prefix: `<Plugin>.discovery.prefixes`.
     *
     * @return void
     */
    public static function announcePrefix(): void
    {
        $prefix = static::prefix();
        foreach (['Crowd', 'Croute'] as $scanner) {
            if (!Plugin::isLoaded($scanner)) {
                continue;
            }
            $key = $scanner . '.discovery.prefixes.Croute.Manage';
            if ($prefix === 'Manage') {
                Configure::delete($key);
            } else {
                Configure::write($key, $prefix);
            }
        }
    }

    /**
     * @param \Cake\Core\PluginApplicationInterface $app The host application
     * @return void
     */
    public function bootstrap(PluginApplicationInterface $app): void
    {
        static::loadConfig();
        static::aliasControllers();
        static::announcePrefix();

        if (Configure::read('Croute.cache') === '_croute_' && !Cache::getConfig('_croute_')) {
            Cache::setConfig('_croute_', [
                'className' => 'File',
                'prefix' => 'croute_',
                'path' => CACHE . 'croute' . DS,
                'duration' => '+1 day',
            ]);
        }
    }

    /**
     * @param \Cake\Console\CommandCollection $commands Commands
     * @return \Cake\Console\CommandCollection
     */
    public function console(CommandCollection $commands): CommandCollection
    {
        return $commands->add('croute install', InstallCommand::class);
    }

    /**
     * The menu editor at `Croute.editor.path`, by default /admin/croute.
     * The path may lie in any area or none; the routing prefix is
     * `Croute.editor.prefix` (default `Manage`). Set the path to false (or
     * load the plugin with `['routes' => false]`) to connect your own routes.
     *
     * @param \Cake\Routing\RouteBuilder $routes Route builder
     * @return void
     */
    public function routes(RouteBuilder $routes): void
    {
        $path = static::path();
        if ($path === null) {
            return;
        }
        static::aliasControllers();

        $routes->scope(
            $path,
            ['plugin' => 'Croute', 'prefix' => static::prefix()],
            function (RouteBuilder $routes): void {
                $routes->setRouteClass(DashedRoute::class);
                $routes->connect('/', ['controller' => 'Menus', 'action' => 'index']);
                $routes->fallbacks();
            },
        );
    }

    /**
     * Write the merged configuration to `Configure::read('Croute')`.
     *
     * App values win over the defaults; lists are replaced as a whole.
     *
     * @return void
     */
    public static function loadConfig(): void
    {
        /** @var array<string, mixed> $defaults */
        $defaults = require dirname(__DIR__) . DS . 'config' . DS . 'croute.php';
        $defaults = static::merge($defaults, static::legacyEditor(AppConfigFile::read()));
        $config = (array)Configure::read('Croute', []);
        $config = static::legacyEditor($config);
        Configure::write('Croute', static::merge($defaults, $config));
    }

    /**
     * Recursive merge for associative arrays; lists replace the default.
     *
     * @param array<array-key, mixed> $defaults Defaults
     * @param array<array-key, mixed> $values App values
     * @return array<array-key, mixed>
     */
    public static function merge(array $defaults, array $values): array
    {
        foreach ($values as $key => $value) {
            if (
                is_array($value)
                && isset($defaults[$key])
                && is_array($defaults[$key])
                && !array_is_list($value)
                && !array_is_list($defaults[$key])
            ) {
                $defaults[$key] = static::merge($defaults[$key], $value);
            } else {
                $defaults[$key] = $value;
            }
        }

        return $defaults;
    }

    /**
     * Configured languages; the first is the main (untranslated) one.
     *
     * @return array<string>
     */
    public static function locales(): array
    {
        $locales = array_values(array_filter((array)Configure::read('Croute.locales', []), 'is_string'));
        if ($locales === []) {
            $locales = [(string)Configure::read('App.defaultLocale', 'en_US')];
        }

        return $locales;
    }

    /**
     * Read the editor settings of older configs (`Croute.admin`, with a
     * routing `prefix`) as `Croute.editor`.
     *
     * @param array<string, mixed> $config App config
     * @return array<string, mixed>
     */
    protected static function legacyEditor(array $config): array
    {
        if (!isset($config['admin']) || !is_array($config['admin'])) {
            return $config;
        }
        $editor = $config['admin'];
        if (array_key_exists('prefix', $editor)) {
            $prefix = $editor['prefix'];
            $editor['path'] = is_string($prefix) && $prefix !== ''
                ? '/' . Inflector::dasherize($prefix) . '/croute'
                : false;
            if (!is_string($prefix) || $prefix === '') {
                unset($editor['prefix']);
            }
        }
        $config['editor'] = $editor + (array)($config['editor'] ?? []);
        unset($config['admin']);

        return $config;
    }
}
