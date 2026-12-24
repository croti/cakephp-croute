<?php
declare(strict_types=1);

namespace Croute\Discovery;

use Cake\Cache\Cache;
use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\Utility\Inflector;
use Croute\Attribute\Nav;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;

/**
 * Finds the controller actions of the app and its plugins, including
 * routing prefixes (sub folders such as Controller/Admin) and the
 * #[Nav] attributes on classes and methods.
 *
 * Results are cached (config `Croute.cache`) unless debug is on.
 */
class ControllerScanner
{
    /**
     * Cache key prefix.
     *
     * @var string
     */
    protected const CACHE_KEY = 'discovery';

    /**
     * Public methods every controller has; never actions.
     *
     * @var array<string, true>|null
     */
    protected static ?array $reserved = null;

    /**
     * All actions, sorted, keyed by RouteTarget::key().
     *
     * @param bool $cache Use the cache (off in debug mode anyway)
     * @return array<string, \Croute\Discovery\RouteTarget>
     */
    public function scan(bool $cache = true): array
    {
        $cacheConfig = Configure::read('Croute.cache');
        $useCache = $cache && is_string($cacheConfig) && !Configure::read('debug');
        $key = static::cacheKey();

        if ($useCache) {
            $cached = Cache::read($key, $cacheConfig);
            if (is_array($cached)) {
                $targets = [];
                foreach ($cached as $data) {
                    $target = RouteTarget::fromArray($data);
                    $targets[$target->key()] = $target;
                }

                return $targets;
            }
        }

        $targets = [];
        foreach ($this->locations() as [$plugin, $namespace, $path]) {
            foreach ($this->scanLocation($plugin, $namespace, $path) as $target) {
                $targets[$target->key()] = $target;
            }
        }
        $targets = $this->sort($targets);

        if ($useCache) {
            $data = array_map(fn(RouteTarget $target) => $target->toArray(), array_values($targets));
            Cache::write($key, $data, $cacheConfig);
        }

        return $targets;
    }

    /**
     * Forget cached scans, e.g. after deploying new controllers.
     *
     * @return void
     */
    public static function clearCache(): void
    {
        $cacheConfig = Configure::read('Croute.cache');
        if (is_string($cacheConfig) && Cache::getConfig($cacheConfig)) {
            Cache::delete(static::cacheKey(), $cacheConfig);
        }
    }

    /**
     * @return string
     */
    protected static function cacheKey(): string
    {
        return static::CACHE_KEY . '_' . md5((string)json_encode(Configure::read('Croute.discovery')));
    }

    /**
     * Where to look: [plugin or null, base namespace, controller folder].
     *
     * @return array<array{0: string|null, 1: string, 2: string}>
     */
    protected function locations(): array
    {
        $locations = [];
        $appNamespace = (string)Configure::read('App.namespace', 'App');
        if (defined('APP') && is_dir(APP . 'Controller')) {
            $locations[] = [null, $appNamespace, APP . 'Controller'];
        }

        $plugins = Configure::read('Croute.discovery.plugins', true);
        $exclude = (array)Configure::read('Croute.discovery.exclude', []);
        foreach (Plugin::getCollection() as $plugin) {
            $name = $plugin->getName();
            if (in_array($name, $exclude, true) || ($plugins !== true && !in_array($name, (array)$plugins, true))) {
                continue;
            }
            $path = rtrim($plugin->getClassPath(), '/\\') . DIRECTORY_SEPARATOR . 'Controller';
            if (is_dir($path)) {
                $locations[] = [$name, str_replace('/', '\\', $name), $path];
            }
        }

        return $locations;
    }

    /**
     * @param string|null $plugin Plugin name
     * @param string $namespace Base namespace
     * @param string $path Controller folder
     * @return array<\Croute\Discovery\RouteTarget>
     */
    protected function scanLocation(?string $plugin, string $namespace, string $path): array
    {
        $excluded = (array)Configure::read('Croute.discovery.excludeControllers', []);
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        );
        $targets = [];
        foreach ($files as $file) {
            /** @var \SplFileInfo $file */
            $name = $file->getFilename();
            if (!str_ends_with($name, 'Controller.php')) {
                continue;
            }
            $relative = substr($file->getPath(), strlen($path));
            $segments = array_values(array_filter(preg_split('#[/\\\\]#', $relative) ?: []));
            if (in_array('Component', $segments, true)) {
                continue;
            }
            $controller = substr($name, 0, -strlen('Controller.php'));
            $prefix = static::routingPrefix($plugin, $segments ? implode('/', $segments) : null);
            $id = ($plugin !== null ? $plugin . '.' : '') . ($prefix !== null ? $prefix . '/' : '') . $controller;
            if (in_array($controller, $excluded, true) || in_array($id, $excluded, true)) {
                continue;
            }

            $class = $namespace . '\\Controller\\' . ($segments ? implode('\\', $segments) . '\\' : '')
                . $controller . 'Controller';
            if (!class_exists($class)) {
                continue;
            }
            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract() || !$reflection->isSubclassOf(Controller::class)) {
                continue;
            }
            array_push($targets, ...$this->targets($reflection, $plugin, $prefix, $controller));
        }

        return $targets;
    }

    /**
     * The routing prefix of a controller folder: as named, unless
     * `Croute.discovery.prefixes` maps it (plugin => [folder => prefix]).
     *
     * @param string|null $plugin Plugin, null for the app
     * @param string|null $folder Folder below Controller, e.g. 'Manage'
     * @return string|null
     */
    public static function routingPrefix(?string $plugin, ?string $folder): ?string
    {
        if ($plugin === null || $folder === null) {
            return $folder;
        }
        $prefix = Configure::read('Croute.discovery.prefixes.' . $plugin);
        $prefix = is_array($prefix) ? ($prefix[$folder] ?? null) : null;

        return is_string($prefix) && trim($prefix, '/') !== '' ? trim($prefix, '/') : $folder;
    }

    /**
     * A stored route with the prefix its plugin announces now
     * (`Croute.discovery.prefixes`): a menu item saved as
     * `Crier` + `Manage` leads to `Admin` once Crier's prefix is Admin.
     *
     * @param array<string, mixed> $route Route
     * @return array<string, mixed>
     */
    public static function currentRoute(array $route): array
    {
        $plugin = $route['plugin'] ?? null;
        $prefix = $route['prefix'] ?? null;
        if (is_string($plugin) && $plugin !== '' && is_string($prefix) && $prefix !== '') {
            $route['prefix'] = static::routingPrefix($plugin, $prefix);
        }

        return $route;
    }

    /**
     * Actions of one controller class.
     *
     * @param \ReflectionClass<\Cake\Controller\Controller> $class Controller class
     * @param string|null $plugin Plugin
     * @param string|null $prefix Prefix
     * @param string $controller Controller name
     * @return array<\Croute\Discovery\RouteTarget>
     */
    protected function targets(ReflectionClass $class, ?string $plugin, ?string $prefix, string $controller): array
    {
        $classNav = $this->nav($class->getAttributes(Nav::class));
        if ($classNav?->hidden) {
            return [];
        }
        $domain = $classNav->domain
            ?? ($plugin !== null ? Inflector::underscore(str_replace('/', '', $plugin)) : 'default');

        $targets = [];
        foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (!$this->isAction($method)) {
                continue;
            }
            $action = $method->getName();
            $nav = $this->nav($method->getAttributes(Nav::class));
            if ($nav?->hidden) {
                continue;
            }
            $isIndex = $action === 'index';
            $own = $nav ?? ($isIndex ? $classNav : null);

            $targets[] = new RouteTarget(
                plugin: $plugin,
                prefix: $prefix,
                controller: $controller,
                action: $action,
                requiredParams: $method->getNumberOfRequiredParameters(),
                label: $nav->label ?? ($isIndex ? $classNav?->label : null),
                icon: $nav->icon ?? $classNav?->icon,
                group: $nav->group ?? $classNav?->group,
                menus: $nav && $nav->menus() ? $nav->menus() : ($classNav?->menus() ?? []),
                order: $nav->order ?? ($isIndex ? $classNav?->order : null),
                description: $nav->description ?? ($isIndex ? $classNav?->description : null),
                options: $own->options ?? [],
                domain: $nav->domain ?? $domain,
                attributed: $own !== null,
            );
        }

        return $targets;
    }

    /**
     * A public, non-static method of the controller itself that is not
     * part of CakePHP's controller API or a shared AppController.
     *
     * @param \ReflectionMethod $method Method
     * @return bool
     */
    protected function isAction(ReflectionMethod $method): bool
    {
        if ($method->isStatic() || $method->isConstructor() || $method->isAbstract()) {
            return false;
        }
        $name = $method->getName();
        if (str_starts_with($name, '_') || isset(static::reserved()[strtolower($name)])) {
            return false;
        }
        $declaring = $method->getDeclaringClass();

        return !str_starts_with($declaring->getName(), 'Cake\\')
            && $declaring->getShortName() !== 'AppController';
    }

    /**
     * @return array<string, true>
     */
    protected static function reserved(): array
    {
        if (static::$reserved === null) {
            static::$reserved = [];
            foreach ((new ReflectionClass(Controller::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                static::$reserved[strtolower($method->getName())] = true;
            }
        }

        return static::$reserved;
    }

    /**
     * @param array<\ReflectionAttribute<\Croute\Attribute\Nav>> $attributes Attributes
     * @return \Croute\Attribute\Nav|null
     */
    protected function nav(array $attributes): ?Nav
    {
        return $attributes ? $attributes[0]->newInstance() : null;
    }

    /**
     * App first, then plugins by name; within: prefix, group, order, title.
     *
     * @param array<string, \Croute\Discovery\RouteTarget> $targets Targets
     * @return array<string, \Croute\Discovery\RouteTarget>
     */
    protected function sort(array $targets): array
    {
        uasort($targets, function (RouteTarget $a, RouteTarget $b): int {
            return [
                $a->plugin !== null, (string)$a->plugin, (string)$a->prefix, (string)$a->group,
                $a->order ?? PHP_INT_MAX, $a->controller, $a->action !== 'index', $a->title(),
            ] <=> [
                $b->plugin !== null, (string)$b->plugin, (string)$b->prefix, (string)$b->group,
                $b->order ?? PHP_INT_MAX, $b->controller, $b->action !== 'index', $b->title(),
            ];
        });

        return $targets;
    }
}
