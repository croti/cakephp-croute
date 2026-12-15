<?php
declare(strict_types=1);

namespace Croute\Editor;

use Croute\Discovery\ControllerScanner;
use Croute\Discovery\RouteTarget;
use Croute\Model\Entity\Item;
use Croute\Source\SourceRegistry;
use Throwable;
use function Cake\I18n\__d;

/**
 * Translates between the item form of the editor and the item columns:
 * a page picked from the discovered actions becomes the `route`, the
 * options of the chosen data source become `source_options`, and fields
 * the chosen type does not use are cleared.
 */
class ItemForm
{
    /**
     * Fields each type keeps; everything else is cleared on save.
     *
     * @var array<string, array<string>>
     */
    public const FIELDS = [
        Item::TYPE_LINK => ['title', 'url', 'icon', 'target', 'options'],
        Item::TYPE_ROUTE => ['title', 'route', 'icon', 'target', 'options'],
        Item::TYPE_SOURCE => ['title', 'source', 'source_options', 'icon'],
        Item::TYPE_MENU => ['title', 'included_menu_id', 'icon'],
        Item::TYPE_HEADING => ['title', 'icon', 'options'],
        Item::TYPE_DIVIDER => [],
    ];

    /**
     * Type-dependent columns.
     *
     * @var array<string>
     */
    protected const TYPED = [
        'title', 'url', 'route', 'source', 'source_options', 'included_menu_id', 'icon', 'target', 'options',
    ];

    /**
     * Keys of `options` the form edits.
     *
     * @var array<string>
     */
    public const OPTION_KEYS = [
        'description', 'badge', 'badgeVariant', 'tone', 'mega', 'columns', 'megaWidth', 'teaser', 'image',
    ];

    /**
     * Allowed values of the mega menu options.
     *
     * @var array<string, array<string>>
     */
    protected const MEGA_VALUES = ['columns' => ['2', '3', '4'], 'megaWidth' => ['full']];

    /**
     * @var array<string, \Croute\Discovery\RouteTarget>|null
     */
    protected ?array $targets = null;

    /**
     * @param \Croute\Discovery\ControllerScanner $scanner Scanner
     * @param \Croute\Source\SourceRegistry $sources Sources
     */
    public function __construct(
        protected ControllerScanner $scanner = new ControllerScanner(),
        protected SourceRegistry $sources = new SourceRegistry(),
    ) {
    }

    /**
     * Type names for the type select.
     *
     * @return array<string, string>
     */
    public static function typeLabels(): array
    {
        return [
            Item::TYPE_LINK => __d('croute', 'Link (address)'),
            Item::TYPE_ROUTE => __d('croute', 'Page of this application'),
            Item::TYPE_SOURCE => __d('croute', 'Data source (records)'),
            Item::TYPE_MENU => __d('croute', 'Another menu'),
            Item::TYPE_HEADING => __d('croute', 'Heading'),
            Item::TYPE_DIVIDER => __d('croute', 'Divider'),
        ];
    }

    /**
     * Discovered actions that may be linked, keyed by RouteTarget::key().
     *
     * @return array<string, \Croute\Discovery\RouteTarget>
     */
    public function targets(): array
    {
        if ($this->targets === null) {
            $this->targets = array_filter($this->scanner->scan(), fn(RouteTarget $target) => !$target->hidden);
        }

        return $this->targets;
    }

    /**
     * Options for the page select, grouped by plugin and prefix.
     *
     * @param string|null $current Key of the stored route, kept if no longer discovered
     * @return array<string, array<string, string>>
     */
    public function targetOptions(?string $current = null): array
    {
        $groups = [];
        foreach ($this->targets() as $key => $target) {
            $group = trim(($target->plugin ?? __d('croute', 'Application')) . ' ' . ($target->prefix ?? ''));
            $label = $target->title() . ' (' . $key . ')';
            if ($target->requiredParams > 0) {
                $label .= ' – ' . __d('croute', 'needs parameters');
            }
            $groups[$group][$key] = $label;
        }
        if ($current !== null && $current !== '' && !isset($this->targets()[$current])) {
            $groups[__d('croute', 'Stored')][$current] = $current;
        }

        return $groups;
    }

    /**
     * Sources and their editor options.
     *
     * @return array<string, array{label: string, options: array<string, mixed>}>
     */
    public function sources(): array
    {
        $sources = [];
        foreach ($this->sources->labels() as $handle => $label) {
            try {
                $options = $this->sources->get($handle)->editorOptions();
            } catch (Throwable) {
                $options = [];
            }
            $sources[$handle] = ['label' => $label, 'options' => $options];
        }

        return $sources;
    }

    /**
     * Request data to item data.
     *
     * @param array<string, mixed> $data Form data
     * @return array<string, mixed>
     */
    public function toEntityData(array $data): array
    {
        $type = (string)($data['type'] ?? Item::TYPE_LINK);
        $keep = static::FIELDS[$type] ?? [];

        if (in_array('route', $keep, true)) {
            $key = (string)($data['route_target'] ?? '');
            $data['route'] = $this->route($key, (string)($data['route_pass'] ?? ''));
            // A page without a title gets the action's.
            if (trim((string)($data['title'] ?? '')) === '' && isset($this->targets()[$key])) {
                $data['title'] = $this->targets()[$key]->title();
            }
        }
        if (in_array('source_options', $keep, true)) {
            $source = (string)($data['source'] ?? '');
            $byType = (array)($data['source_options_by'] ?? []);
            $data['source_options'] = $this->sourceOptions((array)($byType[$source] ?? []));
        }
        if (in_array('options', $keep, true)) {
            $options = array_filter(
                array_intersect_key((array)($data['options'] ?? []), array_flip(static::OPTION_KEYS)),
                fn($value) => is_scalar($value) && trim((string)$value) !== '',
            );
            $options = array_map(fn($value) => trim((string)$value), $options);
            $options = $this->megaOptions($options);
            $data['options'] = $options === [] ? null : $options;
        }
        foreach (static::TYPED as $field) {
            if (!in_array($field, $keep, true)) {
                $data[$field] = null;
            }
        }
        // Empty texts are stored as NULL.
        foreach (['title', 'url', 'icon', 'target', 'css_class', 'source', 'included_menu_id'] as $field) {
            if (isset($data[$field]) && is_string($data[$field]) && trim($data[$field]) === '') {
                $data[$field] = null;
            }
        }
        if (isset($data['_translations']) && is_array($data['_translations'])) {
            foreach ($data['_translations'] as $locale => $fields) {
                $fields = array_intersect_key((array)$fields, array_flip(['title', 'url']));
                $data['_translations'][$locale] = array_intersect_key($fields, array_flip($keep));
            }
        }
        unset($data['route_target'], $data['route_pass'], $data['source_options_by']);

        return $data;
    }

    /**
     * Item to the form fields `toEntityData()` reads.
     *
     * @param \Croute\Model\Entity\Item $item Item
     * @return array<string, mixed>
     */
    public function toFormData(Item $item): array
    {
        $data = [];
        if (is_array($item->route)) {
            $data['route_target'] = static::routeKey($item->route);
            $data['route_pass'] = implode('/', array_map('strval', (array)($item->route['pass'] ?? [])));
        }
        if ($item->source !== null) {
            $data['source_options_by'] = [$item->source => $item->source_options ?? []];
        }

        return $data;
    }

    /**
     * Key of a stored route, as RouteTarget::key() builds it.
     *
     * @param array<string, mixed> $route Route
     * @return string
     */
    public static function routeKey(array $route): string
    {
        $route = ControllerScanner::currentRoute($route);
        $plugin = $route['plugin'] ?? null;
        $prefix = $route['prefix'] ?? null;

        return (is_string($plugin) && $plugin !== '' ? $plugin . '.' : '')
            . (is_string($prefix) && $prefix !== '' ? $prefix . '/' : '')
            . ($route['controller'] ?? '') . '::' . ($route['action'] ?? '');
    }

    /**
     * @param string $key Target key
     * @param string $pass Parameters, separated by "/"
     * @return array<string, mixed>|null Null for an unknown page (validation reports it)
     */
    protected function route(string $key, string $pass): ?array
    {
        $target = $this->targets()[$key] ?? null;
        if ($target === null) {
            return null;
        }
        $route = $target->route();
        $params = array_values(array_filter(array_map('trim', explode('/', $pass)), fn($value) => $value !== ''));
        if ($params !== []) {
            $route['pass'] = $params;
        }

        return $route;
    }

    /**
     * Mega menu options: `mega` and `teaser` true or dropped, `columns` and
     * `megaWidth` only with `mega` and only allowed values.
     *
     * @param array<string, string> $options Trimmed options
     * @return array<string, mixed>
     */
    protected function megaOptions(array $options): array
    {
        if (in_array($options['teaser'] ?? '', ['1', 'true', 'on'], true)) {
            $options['teaser'] = true;
        } else {
            unset($options['teaser']);
        }
        $mega = in_array($options['mega'] ?? '', ['1', 'true', 'on'], true);
        unset($options['mega']);
        foreach (static::MEGA_VALUES as $key => $allowed) {
            if (!$mega || !in_array($options[$key] ?? '', $allowed, true)) {
                unset($options[$key]);
            }
        }
        if (!$mega) {
            return $options;
        }
        $options['mega'] = true;
        if (isset($options['columns'])) {
            $options['columns'] = (int)$options['columns'];
        }

        return $options;
    }

    /**
     * Drops empty values and casts numbers.
     *
     * @param array<array-key, mixed> $options Options
     * @return array<string, mixed>|null
     */
    protected function sourceOptions(array $options): ?array
    {
        $clean = [];
        foreach ($options as $key => $value) {
            if (is_array($value)) {
                $value = $this->sourceOptions($value);
            } elseif (is_string($value)) {
                $value = trim($value);
                if ($value === '') {
                    $value = null;
                } elseif (in_array($key, ['limit', 'depth', 'root'], true) && is_numeric($value)) {
                    $value = (int)$value;
                }
            }
            if ($value !== null) {
                $clean[(string)$key] = $value;
            }
        }

        return $clean === [] ? null : $clean;
    }
}
