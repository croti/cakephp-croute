<?php
declare(strict_types=1);

namespace Croute\Menu;

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Closure;

/**
 * Cache of the stored menu trees. Saving or deleting a menu or item bumps
 * a version number, which retires every cached tree at once.
 */
class MenuCache
{
    /**
     * @var string
     */
    protected const VERSION_KEY = 'menus_version';

    /**
     * Read through the cache; without a cache config the value is built.
     *
     * @template T
     * @param string $key Key (without version)
     * @param \Closure(): T $build Builder
     * @return T
     */
    public static function remember(string $key, Closure $build): mixed
    {
        $config = static::config();
        if ($config === null) {
            return $build();
        }

        return Cache::remember($key . '_v' . static::version($config), $build, $config);
    }

    /**
     * Invalidate all cached menus.
     *
     * @return void
     */
    public static function bump(): void
    {
        $config = static::config();
        if ($config !== null) {
            Cache::write(static::VERSION_KEY, static::version($config) + 1, $config);
        }
    }

    /**
     * @param string $config Cache config
     * @return int
     */
    protected static function version(string $config): int
    {
        $version = Cache::read(static::VERSION_KEY, $config);

        return is_int($version) ? $version : 1;
    }

    /**
     * @return string|null
     */
    protected static function config(): ?string
    {
        $config = Configure::read('Croute.cache');

        return is_string($config) && $config !== '' && Cache::getConfig($config) !== null ? $config : null;
    }
}
