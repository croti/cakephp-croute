<?php
declare(strict_types=1);

namespace Croute\Integration;

use Cake\Database\Exception\DatabaseException;
use Cake\Log\Log;
use Cake\Routing\Asset;
use Cake\View\View;
use Croute\Menu\MenuBuilder;
use Croute\Model\Table\ItemsTable;
use PDOException;

/**
 * Serves Croute menus to the Cronyx theme. In the app config:
 *
 *     'Cronyx' => [
 *         'menuProvider' => new \Croute\Integration\CronyxMenuProvider([
 *             'frontend' => 'main',   // Cronyx menu => Croute menu handle
 *             'admin' => 'admin',     // or 'auto:admin' for an automatic menu
 *         ]),
 *     ],
 *
 * An unmapped or empty menu, or a database that is not ready yet, keeps
 * the menu configured in `Cronyx.menus`.
 */
class CronyxMenuProvider
{
    /**
     * @var array<string, \Croute\Menu\MenuBuilder>
     */
    protected array $builders = [];

    /**
     * @param array<string, string> $menus Cronyx menu name => Croute handle
     */
    public function __construct(protected array $menus = [])
    {
    }

    /**
     * @param string $menu Cronyx menu name
     * @param \Cake\View\View $view View
     * @return array<array<string, mixed>>|null
     */
    public function __invoke(string $menu, View $view): ?array
    {
        $handle = $this->menus[$menu] ?? null;
        if (!is_string($handle) || $handle === '') {
            return null;
        }
        $request = $view->getRequest();
        $key = spl_object_hash($request);
        $this->builders[$key] ??= new MenuBuilder($request);
        try {
            $nodes = $this->builders[$key]->build($handle);
        } catch (DatabaseException | PDOException $e) {
            Log::warning('Croute menu "' . $handle . '" unavailable: ' . $e->getMessage());

            return null;
        }

        return $nodes === [] ? null : static::convert($nodes);
    }

    /**
     * Croute nodes to Cronyx menu items.
     *
     * @param array<array<string, mixed>> $nodes Nodes
     * @return array<array<string, mixed>>
     */
    public static function convert(array $nodes): array
    {
        $items = [];
        foreach ($nodes as $node) {
            if ($node['type'] === 'divider') {
                $items[] = ['divider' => true];
                continue;
            }
            $options = (array)$node['options'];
            $items[] = [
                'label' => $node['title'],
                'href' => $node['href'],
                'icon' => $node['icon'],
                'description' => $node['description'],
                'badge' => $options['badge'] ?? null,
                'badgeVariant' => $options['badgeVariant'] ?? 'primary',
                'tone' => $options['tone'] ?? 'primary',
                'target' => $node['target'],
                'active' => (bool)$node['active'],
                'header' => $node['href'] === null && $node['children'] === [],
                'mega' => !empty($options['mega']),
                'columns' => $options['columns'] ?? null,
                'megaWidth' => $options['megaWidth'] ?? null,
                'teaser' => !empty($options['teaser']),
                'image' => ItemsTable::isImagePath($options['image'] ?? null) ? Asset::url($options['image']) : null,
                'children' => static::convert($node['children']),
            ];
        }

        return $items;
    }
}
