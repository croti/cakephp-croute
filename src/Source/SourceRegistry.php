<?php
declare(strict_types=1);

namespace Croute\Source;

use Cake\Core\Configure;
use InvalidArgumentException;

/**
 * The data sources menu items may use: the built-in `automatic` source
 * plus everything configured under `Croute.sources`.
 */
class SourceRegistry
{
    /**
     * Handle of the built-in source for automatic menus.
     *
     * @var string
     */
    public const AUTOMATIC = 'automatic';

    /**
     * @var array<string, \Croute\Source\SourceInterface>
     */
    protected array $instances = [];

    /**
     * Whether a source with this handle exists.
     *
     * @param string $handle Handle
     * @return bool
     */
    public function has(string $handle): bool
    {
        return $handle === static::AUTOMATIC || is_array(Configure::read('Croute.sources.' . $handle));
    }

    /**
     * @param string $handle Handle
     * @return \Croute\Source\SourceInterface
     * @throws \InvalidArgumentException For an unknown handle or a bad class
     */
    public function get(string $handle): SourceInterface
    {
        if (isset($this->instances[$handle])) {
            return $this->instances[$handle];
        }
        if ($handle === static::AUTOMATIC) {
            return $this->instances[$handle] = new AutoMenuSource();
        }

        $config = Configure::read('Croute.sources.' . $handle);
        if (!is_array($config)) {
            throw new InvalidArgumentException(sprintf('Unknown Croute source `%s`.', $handle));
        }
        $class = $config['className'] ?? TableSource::class;
        if (!is_string($class) || !is_subclass_of($class, SourceInterface::class)) {
            throw new InvalidArgumentException(sprintf(
                'Croute source `%s`: `%s` must implement %s.',
                $handle,
                is_string($class) ? $class : get_debug_type($class),
                SourceInterface::class,
            ));
        }
        unset($config['className']);

        return $this->instances[$handle] = new $class($config);
    }

    /**
     * Handles and editor labels of all sources.
     *
     * @return array<string, string>
     */
    public function labels(): array
    {
        $labels = [static::AUTOMATIC => $this->get(static::AUTOMATIC)->label()];
        foreach (array_keys((array)Configure::read('Croute.sources', [])) as $handle) {
            $labels[(string)$handle] = $this->get((string)$handle)->label();
        }

        return $labels;
    }
}
