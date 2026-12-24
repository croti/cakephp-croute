<?php
declare(strict_types=1);

namespace Croute\Source;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Table;
use InvalidArgumentException;

/**
 * Records of a database table as menu nodes, configured under
 * `Croute.sources.<handle>`:
 *
 *     'categories' => [
 *         'label' => 'Categories',
 *         'table' => 'Categories',
 *         'title' => 'name',                 // field or fn (EntityInterface $e): string
 *         'url' => ['controller' => 'Categories', 'action' => 'view', '{slug}'],
 *         // or '/category/{slug}', or fn (EntityInterface $e): string|array
 *         'finder' => 'all',
 *         'conditions' => ['active' => true],
 *         'order' => ['lft' => 'ASC'],
 *         'tree' => true,                    // nest by parent_id (or the field name)
 *         'icon' => null,                    // icon for every node
 *         'description' => null,             // field for the description
 *         'filterable' => ['featured'],      // fields the editor may filter on
 *         'sortable' => ['name', 'created'], // fields the editor may sort by
 *         'limit' => 100,                    // default and maximum count
 *     ]
 *
 * Editor options (per menu item): `filter` (field => scalar value, only
 * filterable fields), `sort` (a sortable field), `direction` (asc/desc),
 * `limit`, `depth` (tree levels) and `root` (start below this record id).
 */
class TableSource implements SourceInterface
{
    use LocatorAwareTrait;

    /**
     * Hard upper limit of records per source.
     *
     * @var int
     */
    public const MAX_LIMIT = 500;

    /**
     * Deepest level built, also without `depth`.
     *
     * @var int
     */
    public const MAX_DEPTH = 20;

    /**
     * @param array<string, mixed> $config Source configuration
     */
    public function __construct(protected array $config)
    {
        foreach (['table', 'title', 'url'] as $key) {
            if (empty($config[$key])) {
                throw new InvalidArgumentException(sprintf('Croute table source needs `%s`.', $key));
            }
        }
    }

    /**
     * @inheritDoc
     */
    public function label(): string
    {
        return (string)($this->config['label'] ?? $this->config['table']);
    }

    /**
     * @inheritDoc
     */
    public function editorOptions(): array
    {
        return [
            'filter' => $this->fields('filterable'),
            'order' => $this->fields('sortable'),
            'limit' => true,
            'depth' => $this->treeField() !== null,
            'root' => $this->treeField() !== null,
        ];
    }

    /**
     * @inheritDoc
     */
    public function nodes(array $options = []): array
    {
        $table = $this->table();
        $query = $table->find((string)($this->config['finder'] ?? 'all'));
        if (!empty($this->config['conditions'])) {
            $query->where($this->config['conditions']);
        }

        $filterable = $this->fields('filterable');
        foreach ((array)($options['filter'] ?? []) as $field => $value) {
            if (in_array($field, $filterable, true) && (is_scalar($value) || $value === null)) {
                $query->where([$table->aliasField((string)$field) . ($value === null ? ' IS' : '') => $value]);
            }
        }

        $sort = $options['sort'] ?? null;
        if (is_string($sort) && in_array($sort, $this->fields('sortable'), true)) {
            $direction = strtolower((string)($options['direction'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';
            $query->orderBy([$table->aliasField($sort) => $direction], true);
        } elseif (!empty($this->config['order'])) {
            $query->orderBy($this->config['order']);
        }

        $max = min(static::MAX_LIMIT, max(1, (int)($this->config['limit'] ?? static::MAX_LIMIT)));
        $limit = isset($options['limit']) && is_numeric($options['limit']) ? (int)$options['limit'] : $max;
        $query->limit(max(1, min($limit, $max)));

        $parentField = $this->treeField();
        $records = $query->all()->toList();
        if ($parentField === null) {
            return array_map(fn(EntityInterface $record) => $this->node($record), $records);
        }

        $root = isset($options['root']) && is_numeric($options['root']) ? (int)$options['root'] : null;
        $depth = isset($options['depth']) && is_numeric($options['depth']) ? max(1, (int)$options['depth']) : null;

        return $this->nest($records, $parentField, $root, $depth);
    }

    /**
     * Nest records by their parent field. Records whose parent is not in
     * the result (filtered out or beyond the limit) become top level,
     * unless a root is given.
     *
     * @param array<\Cake\Datasource\EntityInterface> $records Records
     * @param string $parentField Parent field
     * @param int|null $root Start below this id
     * @param int|null $depth Levels to keep
     * @return array<array<string, mixed>>
     */
    protected function nest(array $records, string $parentField, ?int $root, ?int $depth): array
    {
        $primary = $this->table()->getPrimaryKey();
        $primary = is_array($primary) ? (string)reset($primary) : $primary;
        $byParent = [];
        $ids = [];
        foreach ($records as $record) {
            $ids[(string)$record->get($primary)] = true;
        }
        foreach ($records as $record) {
            $parent = $record->get($parentField);
            $key = $parent !== null && ($root !== null || isset($ids[(string)$parent])) ? (string)$parent : '';
            $byParent[$key][] = $record;
        }

        // Each record once, and never deeper than MAX_DEPTH: a cycle in the
        // data (a record its own parent, A -> B -> A) must not run forever.
        $visited = [];
        $build = function (string $parent, int $level) use (&$build, &$byParent, &$visited, $primary, $depth): array {
            $nodes = [];
            foreach ($byParent[$parent] ?? [] as $record) {
                $id = (string)$record->get($primary);
                if (isset($visited[$id])) {
                    continue;
                }
                $visited[$id] = true;
                $node = $this->node($record);
                if (($depth === null || $level < $depth) && $level < static::MAX_DEPTH) {
                    $node['children'] = $build((string)$record->get($primary), $level + 1);
                }
                $nodes[] = $node;
            }

            return $nodes;
        };

        return $build($root !== null ? (string)$root : '', 1);
    }

    /**
     * @param \Cake\Datasource\EntityInterface $record Record
     * @return array<string, mixed>
     */
    protected function node(EntityInterface $record): array
    {
        $title = $this->config['title'];
        $description = $this->config['description'] ?? null;

        return [
            'title' => is_callable($title) ? (string)$title($record) : (string)$record->get((string)$title),
            'url' => $this->url($record),
            'icon' => isset($this->config['icon']) && is_string($this->config['icon']) ? $this->config['icon'] : null,
            'description' => is_string($description) ? $record->get($description) : null,
            'target' => null,
            'class' => null,
            'options' => [],
            'type' => 'record',
            'children' => [],
        ];
    }

    /**
     * Fill `{field}` placeholders of the URL pattern.
     *
     * @param \Cake\Datasource\EntityInterface $record Record
     * @return array<array-key, mixed>|string
     */
    protected function url(EntityInterface $record): array|string
    {
        $url = $this->config['url'];
        if (is_callable($url)) {
            return $url($record);
        }
        $replace = fn(string $value, bool $encode) => (string)preg_replace_callback(
            '/\{(\w+)\}/',
            function (array $match) use ($record, $encode): string {
                $value = (string)$record->get($match[1]);

                return $encode ? rawurlencode($value) : $value;
            },
            $value,
        );
        if (is_string($url)) {
            return $replace($url, true);
        }

        return array_map(fn($value) => is_string($value) ? $replace($value, false) : $value, (array)$url);
    }

    /**
     * @return string|null
     */
    protected function treeField(): ?string
    {
        $tree = $this->config['tree'] ?? false;
        if ($tree === true) {
            return 'parent_id';
        }

        return is_string($tree) && $tree !== '' ? $tree : null;
    }

    /**
     * @param string $key Config key with a field list
     * @return array<string>
     */
    protected function fields(string $key): array
    {
        return array_values(array_filter((array)($this->config[$key] ?? []), 'is_string'));
    }

    /**
     * @return \Cake\ORM\Table
     */
    protected function table(): Table
    {
        return $this->fetchTable((string)$this->config['table']);
    }
}
