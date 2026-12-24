<?php
declare(strict_types=1);

namespace Croute\Menu;

use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Cake\I18n\DateTime;
use Cake\I18n\I18n;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Routing\Exception\MissingRouteException;
use Cake\Routing\Router;
use Croute\Discovery\AutoMenu;
use Croute\Discovery\ControllerScanner;
use Croute\Model\Entity\Item;
use Croute\Model\Table\ItemsTable;
use Croute\Source\SourceRegistry;
use Croute\Visibility\VisibilityCheckerInterface;
use DateTimeInterface;
use InvalidArgumentException;
use Throwable;

/**
 * Builds a menu for the current request: loads the stored tree (cached),
 * applies the visibility rules, expands data sources and embedded menus,
 * resolves URLs and marks the active path.
 *
 * Handles: the handle of a stored menu, or `auto:<name>` for an automatic
 * menu from #[Nav] attributes.
 *
 * Node format (every level):
 *
 * - `id`: item id (null for records and automatic entries)
 * - `type`: link, route, record, group, heading, divider
 * - `title`, `icon`, `description`, `target`, `class`
 * - `url`: the stored URL (string or route array), `href`: the resolved address or null
 * - `options`: theme extras (badge, tone, ...)
 * - `active`: on the path to the current page, `current`: the current page itself
 * - `children`: nested nodes
 *
 * A `source` or `menu` item with a title becomes a parent node holding the
 * inserted entries; without a title the entries take its place.
 */
class MenuBuilder
{
    use LocatorAwareTrait;

    /**
     * Prefix of automatic menu handles.
     *
     * @var string
     */
    public const AUTO_PREFIX = 'auto:';

    /**
     * @var array<string, array<array<string, mixed>>>
     */
    protected array $built = [];

    protected ?VisibilityCheckerInterface $checker;

    /**
     * @param \Cake\Http\ServerRequest|null $request Current request (identity, active path)
     * @param \Croute\Source\SourceRegistry $sources Data sources
     * @param \Croute\Visibility\VisibilityCheckerInterface|null $checker Extra rules; default from config
     */
    public function __construct(
        protected ?ServerRequest $request = null,
        protected SourceRegistry $sources = new SourceRegistry(),
        ?VisibilityCheckerInterface $checker = null,
    ) {
        $this->request ??= Router::getRequest();
        $this->checker = $checker ?? $this->configuredChecker();
    }

    /**
     * The menu for the current request.
     *
     * @param string $handle Menu handle or `auto:<name>`
     * @return array<array<string, mixed>>
     */
    public function build(string $handle): array
    {
        $key = $handle . '|' . I18n::getLocale();
        if (!isset($this->built[$key])) {
            $this->built[$key] = $this->markActive($this->resolve($this->nodesFor($handle, [])));
        }

        return $this->built[$key];
    }

    /**
     * Nodes on the path to the current page, top level first (without
     * children), e.g. for breadcrumbs.
     *
     * @param string $handle Menu handle
     * @return array<array<string, mixed>>
     */
    public function trail(string $handle): array
    {
        $trail = [];
        $nodes = $this->build($handle);
        while ($nodes) {
            $next = [];
            foreach ($nodes as $node) {
                if (!empty($node['active'])) {
                    $next = $node['children'];
                    unset($node['children']);
                    $trail[] = $node;
                    break;
                }
            }
            $nodes = $next;
        }

        return $trail;
    }

    /**
     * Unresolved nodes of a menu; `$stack` guards against menus that embed
     * each other.
     *
     * @param string $handle Handle
     * @param array<int> $stack Menu ids being expanded
     * @return array<array<string, mixed>>
     */
    protected function nodesFor(string $handle, array $stack): array
    {
        if (str_starts_with($handle, static::AUTO_PREFIX)) {
            return $this->checkGenerated((new AutoMenu())->build(substr($handle, strlen(static::AUTO_PREFIX))));
        }
        $menu = $this->stored($handle);
        if ($menu === null || in_array($menu['id'], $stack, true)) {
            return [];
        }

        return $this->convert($menu['items'], [...$stack, $menu['id']]);
    }

    /**
     * The stored tree of a menu as plain arrays, cached per language.
     *
     * @param string $handle Handle
     * @return array{id: int, items: array<array<string, mixed>>}|null
     */
    protected function stored(string $handle): ?array
    {
        $data = MenuCache::remember('menu_' . md5($handle) . '_' . I18n::getLocale(), function () use ($handle) {
            /** @var \Croute\Model\Table\MenusTable $menus */
            $menus = $this->fetchTable('Croute.Menus');
            $menu = $menus->find('handle', handle: $handle)->select(['id'])->disableHydration()->first();
            if ($menu === null) {
                return ['id' => null, 'items' => []];
            }
            /** @var \Croute\Model\Table\ItemsTable $items */
            $items = $this->fetchTable('Croute.Items');
            $tree = $items->find('menu', menuId: (int)$menu['id'])
                ->contain(['IncludedMenus' => ['fields' => ['IncludedMenus.id', 'IncludedMenus.handle']]])
                ->find('threaded')
                ->toArray();

            return ['id' => (int)$menu['id'], 'items' => $this->export($tree)];
        });

        return $data['id'] === null ? null : $data;
    }

    /**
     * Entities to cacheable arrays.
     *
     * @param array<\Cake\Datasource\EntityInterface> $items Items
     * @return array<array<string, mixed>>
     */
    protected function export(array $items): array
    {
        $list = [];
        foreach ($items as $item) {
            $data = [];
            foreach (
                [
                    'id', 'type', 'title', 'url', 'route', 'source', 'source_options', 'icon', 'target',
                    'css_class', 'options', 'active', 'visibility', 'visible_from', 'visible_until', 'permissions',
                ] as $field
            ) {
                $value = $item->get($field);
                $data[$field] = $value instanceof DateTimeInterface ? $value->format('Y-m-d H:i:s') : $value;
            }
            $data['included_menu'] = $item->get('included_menu')?->get('handle');
            $data['children'] = $this->export((array)($item->get('children') ?? []));
            $list[] = $data;
        }

        return $list;
    }

    /**
     * Stored items to nodes, honouring visibility and expanding sources
     * and embedded menus.
     *
     * @param array<array<string, mixed>> $items Items
     * @param array<int> $stack Menu ids being expanded
     * @return array<array<string, mixed>>
     */
    protected function convert(array $items, array $stack): array
    {
        $nodes = [];
        foreach ($items as $item) {
            if (($item['type'] ?? null) === Item::TYPE_ROUTE && is_array($item['route'] ?? null)) {
                $item['route'] = ControllerScanner::currentRoute($item['route']);
            }
            if (!$this->isVisible($item)) {
                continue;
            }
            $children = $this->convert($item['children'], $stack);
            $type = (string)$item['type'];
            if ($type === Item::TYPE_HEADING && $item['children'] !== [] && $children === []) {
                // Everything below it is hidden.
                continue;
            }

            if ($type === Item::TYPE_SOURCE || $type === Item::TYPE_MENU) {
                $inserted = $type === Item::TYPE_SOURCE
                    ? $this->sourceNodes((string)$item['source'], (array)($item['source_options'] ?? []))
                    : ($item['included_menu'] !== null ? $this->nodesFor((string)$item['included_menu'], $stack) : []);
                $inserted = [...$inserted, ...$children];
                if ((string)$item['title'] === '') {
                    array_push($nodes, ...$inserted);
                    continue;
                }
                $nodes[] = $this->node($item, 'group', null, $inserted);
                continue;
            }

            $url = match ($type) {
                Item::TYPE_LINK => $item['url'],
                Item::TYPE_ROUTE => $this->routeUrl((array)$item['route']),
                default => null,
            };
            $nodes[] = $this->node($item, $type, $url, $children);
        }

        return $this->tidy($nodes);
    }

    /**
     * Drop dividers at the start, at the end and after another divider
     * (left over when items around them are hidden).
     *
     * @param array<array<string, mixed>> $nodes Nodes of one level
     * @return array<array<string, mixed>>
     */
    protected function tidy(array $nodes): array
    {
        $tidy = [];
        foreach ($nodes as $node) {
            $divider = ($node['type'] ?? null) === Item::TYPE_DIVIDER;
            $last = $tidy === [] ? null : $tidy[array_key_last($tidy)];
            if ($divider && ($last === null || ($last['type'] ?? null) === Item::TYPE_DIVIDER)) {
                continue;
            }
            $tidy[] = $node;
        }
        while ($tidy !== [] && ($tidy[array_key_last($tidy)]['type'] ?? null) === Item::TYPE_DIVIDER) {
            array_pop($tidy);
        }

        return $tidy;
    }

    /**
     * @param array<string, mixed> $item Stored item
     * @param string $type Node type
     * @param array<array-key, mixed>|string|null $url URL
     * @param array<array<string, mixed>> $children Children
     * @return array<string, mixed>
     */
    protected function node(array $item, string $type, array|string|null $url, array $children): array
    {
        $options = (array)($item['options'] ?? []);
        $description = $options['description'] ?? null;
        unset($options['description']);

        return [
            'id' => $item['id'],
            'type' => $type,
            'title' => (string)$item['title'],
            'url' => $url,
            'icon' => $item['icon'],
            'description' => is_string($description) ? $description : null,
            'target' => $item['target'],
            'class' => $item['css_class'],
            'options' => $options,
            'children' => $children,
        ];
    }

    /**
     * @param string $handle Source handle
     * @param array<string, mixed> $options Editor options
     * @return array<array<string, mixed>>
     */
    protected function sourceNodes(string $handle, array $options): array
    {
        if (!$this->sources->has($handle)) {
            return [];
        }

        return $this->checkGenerated($this->sources->get($handle)->nodes($options));
    }

    /**
     * Nodes from data sources and automatic menus go through the checker
     * too, as items without id: type `route` (URL array in `route`) or
     * `link` (URL string in `url`), `generated` true.
     *
     * @param array<array<string, mixed>> $nodes Generated nodes
     * @return array<array<string, mixed>>
     */
    protected function checkGenerated(array $nodes): array
    {
        if ($this->checker === null) {
            return $nodes;
        }
        $kept = [];
        foreach ($nodes as $node) {
            $url = $node['url'] ?? null;
            $item = [
                'id' => null,
                'type' => match (true) {
                    is_array($url) => Item::TYPE_ROUTE,
                    is_string($url) => Item::TYPE_LINK,
                    default => (string)($node['type'] ?? Item::TYPE_HEADING),
                },
                'title' => $node['title'] ?? '',
                'url' => is_string($url) ? $url : null,
                'route' => is_array($url) ? $url : null,
                'permissions' => null,
                'options' => $node['options'] ?? [],
                'generated' => true,
            ];
            if (!$this->checker->isVisible($item, $this->request)) {
                continue;
            }
            $node['children'] = $this->checkGenerated((array)($node['children'] ?? []));
            $kept[] = $node;
        }

        return $kept;
    }

    /**
     * Stored route to a Router URL array: `pass` becomes positional, and an
     * empty plugin or prefix is set to false so the current one is not used.
     *
     * @param array<string, mixed> $route Route
     * @return array<array-key, mixed>
     */
    protected function routeUrl(array $route): array
    {
        $pass = array_values((array)($route['pass'] ?? []));
        unset($route['pass']);
        $route['plugin'] = empty($route['plugin']) ? false : $route['plugin'];
        $route['prefix'] = empty($route['prefix']) ? false : $route['prefix'];

        return [...$route, ...$pass];
    }

    /**
     * Built-in rules (active, guests/users, time window), then the checker.
     *
     * @param array<string, mixed> $item Stored item
     * @return bool
     */
    protected function isVisible(array $item): bool
    {
        if (empty($item['active'])) {
            return false;
        }
        $signedIn = $this->request?->getAttribute('identity') !== null;
        if (
            ($item['visibility'] === Item::VISIBLE_GUESTS && $signedIn)
            || ($item['visibility'] === Item::VISIBLE_USERS && !$signedIn)
        ) {
            return false;
        }
        $now = DateTime::now();
        if (!empty($item['visible_from']) && $now < new DateTime($item['visible_from'])) {
            return false;
        }
        if (!empty($item['visible_until']) && $now > new DateTime($item['visible_until'])) {
            return false;
        }

        return $this->checker === null || $this->checker->isVisible($item, $this->request);
    }

    /**
     * Add `href`; drop route nodes whose route does not exist (unless they
     * have children, which keep them as a plain parent).
     *
     * @param array<array<string, mixed>> $nodes Nodes
     * @return array<array<string, mixed>>
     */
    protected function resolve(array $nodes): array
    {
        $resolved = [];
        foreach ($nodes as $node) {
            $node['children'] = $this->resolve($node['children'] ?? []);
            $node += ['id' => null, 'target' => null, 'class' => null, 'description' => null, 'icon' => null];
            $node['options'] ??= [];
            $url = $node['url'] ?? null;
            if (is_array($url) && ($node['type'] ?? null) === 'route' && isset($url['controller'])) {
                $url = $this->routeUrl($url);
            }
            try {
                $node['href'] = $this->href($url);
            } catch (MissingRouteException) {
                if (!$node['children']) {
                    continue;
                }
                $node['href'] = null;
            }
            $resolved[] = $node;
        }

        return $resolved;
    }

    /**
     * @param array<array-key, mixed>|string|null $url URL
     * @return string|null
     */
    protected function href(array|string|null $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }
        if (is_array($url)) {
            return Router::url($url);
        }
        if (str_starts_with($url, '/') && !str_starts_with($url, '//') && !str_starts_with($url, '/\\')) {
            return Router::url($url);
        }

        // Also for old rows and nodes of other sources: no javascript: and the like.
        return ItemsTable::isSafeUrl($url) ? $url : null;
    }

    /**
     * Mark the node of the current page (`current`) and its ancestors
     * (`active`). Without an exact match the longest matching parent path
     * wins, so /blog/my-post keeps "Blog" active.
     *
     * @param array<array<string, mixed>> $nodes Nodes
     * @return array<array<string, mixed>>
     */
    protected function markActive(array $nodes): array
    {
        $current = $this->currentPath();
        $best = null;
        $bestScore = 0;
        $walk = function (array $nodes, array $path) use (&$walk, &$best, &$bestScore, $current): void {
            foreach ($nodes as $index => $node) {
                $nodePath = [...$path, $index];
                $href = $this->path($node['href'] ?? null);
                if ($href !== null && $current !== null) {
                    $score = 0;
                    if ($href === $current) {
                        $score = PHP_INT_MAX;
                    } elseif ($href !== '/' && str_starts_with($current, $href . '/')) {
                        $score = strlen($href);
                    }
                    if ($score > $bestScore) {
                        $best = $nodePath;
                        $bestScore = $score;
                    }
                }
                $walk($node['children'], $nodePath);
            }
        };
        $walk($nodes, []);

        $mark = function (array $nodes, array $path, int $depth) use (&$mark, $best, $bestScore): array {
            foreach ($nodes as $index => &$node) {
                $onPath = $best !== null && isset($best[$depth]) && $best[$depth] === $index
                    && array_slice($best, 0, $depth) === $path;
                $node['active'] = $onPath;
                $node['current'] = $onPath && count($best) === $depth + 1 && $bestScore === PHP_INT_MAX;
                $node['children'] = $mark($node['children'], [...$path, $index], $depth + 1);
            }

            return $nodes;
        };

        return $mark($nodes, [], 0);
    }

    /**
     * Path of the current request including the base, without trailing slash.
     *
     * @return string|null
     */
    protected function currentPath(): ?string
    {
        if ($this->request === null) {
            return null;
        }

        return $this->normalise((string)$this->request->getAttribute('base') . $this->request->getPath());
    }

    /**
     * Local path of an address, or null for external links and anchors.
     *
     * @param mixed $href Address
     * @return string|null
     */
    protected function path(mixed $href): ?string
    {
        if (!is_string($href) || $href === '' || $href[0] !== '/' || str_starts_with($href, '//')) {
            return null;
        }
        $path = parse_url($href, PHP_URL_PATH);

        return is_string($path) ? $this->normalise($path) : null;
    }

    /**
     * @param string $path Path
     * @return string
     */
    protected function normalise(string $path): string
    {
        $path = rtrim($path, '/');

        return $path === '' ? '/' : $path;
    }

    /**
     * @return \Croute\Visibility\VisibilityCheckerInterface|null
     */
    protected function configuredChecker(): ?VisibilityCheckerInterface
    {
        $checker = Configure::read('Croute.visibilityChecker');
        if ($checker === null || $checker instanceof VisibilityCheckerInterface) {
            return $checker;
        }
        if (is_string($checker) && is_subclass_of($checker, VisibilityCheckerInterface::class)) {
            try {
                return new $checker();
            } catch (Throwable $e) {
                $message = 'Croute.visibilityChecker cannot be created: ' . $e->getMessage();
                throw new InvalidArgumentException($message, 0, $e);
            }
        }

        throw new InvalidArgumentException(
            'Croute.visibilityChecker must implement ' . VisibilityCheckerInterface::class,
        );
    }
}
