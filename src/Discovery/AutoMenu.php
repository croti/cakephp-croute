<?php
declare(strict_types=1);

namespace Croute\Discovery;

use Cake\Core\Configure;
use function Cake\I18n\__d;

/**
 * Builds a menu from #[Nav(menu: '...')] attributes: every attributed
 * action without required parameters, nested by its group path.
 *
 * Result: a list of nodes in Croute's node format (see MenuBuilder):
 * `title`, `url`, `icon`, `description`, `options`, `type`, `children`.
 */
class AutoMenu
{
    /**
     * @param \Croute\Discovery\ControllerScanner $scanner Scanner
     */
    public function __construct(protected ControllerScanner $scanner = new ControllerScanner())
    {
    }

    /**
     * Handles of all automatic menus found in the code.
     *
     * @return array<string>
     */
    public function handles(): array
    {
        $handles = [];
        foreach ($this->scanner->scan() as $target) {
            foreach ($target->menus as $menu) {
                $handles[$menu] = true;
            }
        }
        ksort($handles);

        return array_keys($handles);
    }

    /**
     * @param string $menu Menu handle used in #[Nav(menu: ...)]
     * @return array<array<string, mixed>>
     */
    public function build(string $menu): array
    {
        $root = ['children' => [], 'order' => null];
        foreach ($this->scanner->scan() as $target) {
            if (!$target->attributed || $target->requiredParams > 0 || !in_array($menu, $target->menus, true)) {
                continue;
            }
            $node = &$root;
            $path = '';
            foreach ($this->groupPath($target->group) as $group) {
                $path = $path === '' ? $group : $path . '/' . $group;
                if (!isset($node['children']['group:' . $path])) {
                    $node['children']['group:' . $path] = $this->groupNode($path, $group, $target->domain);
                }
                $node = &$node['children']['group:' . $path];
            }
            $node['children'][$target->key()] = [
                'title' => $target->title(),
                'url' => $target->route(),
                'icon' => $target->icon,
                'description' => $target->description !== null ? __d($target->domain, $target->description) : null,
                'options' => $target->options,
                'type' => 'route',
                'order' => $target->order,
                'children' => [],
            ];
            unset($node);
        }

        return $this->finish($root['children']);
    }

    /**
     * @param string|null $group Group path
     * @return array<string>
     */
    protected function groupPath(?string $group): array
    {
        return $group === null ? [] : array_values(array_filter(array_map('trim', explode('/', $group))));
    }

    /**
     * @param string $path Full group path
     * @param string $name Last segment
     * @param string $domain Translation domain of the first action in it
     * @return array<string, mixed>
     */
    protected function groupNode(string $path, string $name, string $domain): array
    {
        $groups = (array)Configure::read('Croute.groups', []);
        $config = isset($groups[$path]) && is_array($groups[$path]) ? $groups[$path] : [];
        $label = isset($config['label']) && is_string($config['label']) ? $config['label'] : $name;

        return [
            'title' => __d($domain, $label),
            'url' => null,
            'icon' => isset($config['icon']) && is_string($config['icon']) ? $config['icon'] : null,
            'description' => null,
            'options' => [],
            'type' => 'group',
            'order' => isset($config['order']) && is_int($config['order']) ? $config['order'] : null,
            'children' => [],
        ];
    }

    /**
     * Sort and clean up the collected nodes.
     *
     * @param array<string, array<string, mixed>> $nodes Nodes
     * @return array<array<string, mixed>>
     */
    protected function finish(array $nodes): array
    {
        return $this->strip($this->order($nodes));
    }

    /**
     * Sort siblings by order, then title. A group without configured
     * order takes the lowest order of its children.
     *
     * @param array<array-key, array<string, mixed>> $nodes Nodes
     * @return array<array<string, mixed>>
     */
    protected function order(array $nodes): array
    {
        foreach ($nodes as &$node) {
            $node['children'] = $this->order($node['children']);
            if ($node['order'] === null && $node['type'] === 'group') {
                $orders = array_filter(array_column($node['children'], 'order'), 'is_int');
                $node['order'] = $orders ? min($orders) : null;
            }
        }
        unset($node);

        usort($nodes, fn(array $a, array $b): int => [$a['order'] ?? PHP_INT_MAX, $a['title']]
            <=> [$b['order'] ?? PHP_INT_MAX, $b['title']]);

        return $nodes;
    }

    /**
     * Remove the helper key `order`.
     *
     * @param array<array<string, mixed>> $nodes Nodes
     * @return array<array<string, mixed>>
     */
    protected function strip(array $nodes): array
    {
        return array_map(function (array $node): array {
            unset($node['order']);
            $node['children'] = $this->strip($node['children']);

            return $node;
        }, $nodes);
    }
}
