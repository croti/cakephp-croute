<?php
declare(strict_types=1);

namespace Croute;

use Cake\Cache\Cache;
use Cake\Core\BasePlugin;
use Cake\Core\Configure;
use Cake\Core\PluginApplicationInterface;
use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;
use Cake\Utility\Inflector;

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
    protected bool $consoleEnabled = false;

    /**
     * @var bool
     */
    protected bool $servicesEnabled = false;

    /**
     * @param \Cake\Core\PluginApplicationInterface $app The host application
     * @return void
     */
    public function bootstrap(PluginApplicationInterface $app): void
    {
        static::loadConfig();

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
     * The menu editor at `Croute.editor.path`, by default /admin/croute.
     * The path may lie in any area or none; the controllers always use the
     * plugin's own `Manage` prefix. Set the path to false (or load the plugin
     * with `['routes' => false]`) to connect your own routes.
     *
     * @param \Cake\Routing\RouteBuilder $routes Route builder
     * @return void
     */
    public function routes(RouteBuilder $routes): void
    {
        $path = Configure::read('Croute.editor.path');
        if (!is_string($path) || trim($path, '/') === '') {
            return;
        }

        $routes->scope(
            '/' . trim($path, '/'),
            ['plugin' => 'Croute', 'prefix' => 'Manage'],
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
            unset($editor['prefix']);
        }
        $config['editor'] = $editor + (array)($config['editor'] ?? []);
        unset($config['admin']);

        return $config;
    }
}
