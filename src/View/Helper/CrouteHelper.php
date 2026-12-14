<?php
declare(strict_types=1);

namespace Croute\View\Helper;

use Cake\View\Helper;
use Croute\Menu\MenuBuilder;
use function Cake\Core\h;

/**
 * Menus in templates:
 *
 *     $this->Croute->menu('main');            // nodes (see MenuBuilder)
 *     echo $this->Croute->render('footer');   // simple nested list
 *     $this->Croute->crumbs('main');          // fill the Breadcrumbs helper
 *
 * @property \Cake\View\Helper\BreadcrumbsHelper $Breadcrumbs
 * @extends \Cake\View\Helper<\Cake\View\View>
 */
class CrouteHelper extends Helper
{
    /**
     * @var array<array-key, array<string, mixed>|string>
     */
    protected array $helpers = ['Breadcrumbs'];

    protected ?MenuBuilder $builder = null;

    /**
     * The builder for this view's request.
     *
     * @return \Croute\Menu\MenuBuilder
     */
    public function builder(): MenuBuilder
    {
        return $this->builder ??= new MenuBuilder($this->getView()->getRequest());
    }

    /**
     * @param string $handle Menu handle or `auto:<name>`
     * @return array<array<string, mixed>>
     */
    public function menu(string $handle): array
    {
        return $this->builder()->build($handle);
    }

    /**
     * @param string $handle Menu handle
     * @return array<array<string, mixed>>
     */
    public function trail(string $handle): array
    {
        return $this->builder()->trail($handle);
    }

    /**
     * Add the path to the current page to the Breadcrumbs helper.
     *
     * @param string $handle Menu handle
     * @return $this
     */
    public function crumbs(string $handle)
    {
        foreach ($this->trail($handle) as $node) {
            if ($node['type'] === 'divider' || $node['title'] === '') {
                continue;
            }
            $this->Breadcrumbs->add($node['title'], $node['current'] ? null : $this->unbased($node['href']));
        }

        return $this;
    }

    /**
     * Strips the app base from a built href: the Breadcrumbs helper runs URLs
     * through the router again, which would otherwise add the base twice.
     *
     * @param string|null $href Built href
     * @return string|null
     */
    protected function unbased(?string $href): ?string
    {
        $base = (string)$this->getView()->getRequest()->getAttribute('base');
        if ($href === null || $base === '' || !str_starts_with($href, '/')) {
            return $href;
        }
        if ($href === $base) {
            return '/';
        }

        return str_starts_with($href, $base . '/') ? substr($href, strlen($base)) : $href;
    }

    /**
     * A menu as nested `<ul>` lists (Bootstrap-friendly classes).
     *
     * Options: `class` (outer list, default 'croute-menu nav flex-column'),
     * `childClass` (nested lists), `linkClass`, `depth` (levels, null = all).
     *
     * @param string $handle Menu handle
     * @param array<string, mixed> $options Options
     * @return string
     */
    public function render(string $handle, array $options = []): string
    {
        $options += [
            'class' => 'croute-menu nav flex-column',
            'childClass' => 'croute-submenu nav flex-column',
            'linkClass' => 'nav-link',
            'depth' => null,
        ];
        $nodes = $this->menu($handle);

        return $nodes ? $this->list($nodes, $options, 1, (string)$options['class']) : '';
    }

    /**
     * @param array<array<string, mixed>> $nodes Nodes
     * @param array<string, mixed> $options Options
     * @param int $level Level
     * @param string $class List class
     * @return string
     */
    protected function list(array $nodes, array $options, int $level, string $class): string
    {
        $html = '<ul class="' . h($class) . '">';
        foreach ($nodes as $node) {
            if ($node['type'] === 'divider') {
                $html .= '<li class="croute-divider" role="separator"><hr></li>';
                continue;
            }
            $classes = implode(' ', array_filter([
                'croute-item',
                $node['class'] ?? null,
                $node['active'] ? 'active' : null,
                $node['current'] ? 'current' : null,
            ]));
            $html .= '<li class="' . h($classes) . '">';
            $icon = $node['icon'] ? '<i class="bi bi-' . h($node['icon']) . '" aria-hidden="true"></i> ' : '';
            if ($node['href'] !== null) {
                $html .= '<a class="' . h(trim($options['linkClass'] . ($node['active'] ? ' active' : ''))) . '"'
                    . ' href="' . h($node['href']) . '"'
                    . ($node['current'] ? ' aria-current="page"' : '')
                    . ($node['target'] ? ' target="' . h($node['target']) . '"' : '')
                    . ($node['target'] === '_blank' ? ' rel="noopener"' : '')
                    . '>' . $icon . h($node['title']) . '</a>';
            } else {
                $html .= '<span class="croute-heading">' . $icon . h($node['title']) . '</span>';
            }
            if ($node['children'] && ($options['depth'] === null || $level < (int)$options['depth'])) {
                $html .= $this->list($node['children'], $options, $level + 1, (string)$options['childClass']);
            }
            $html .= '</li>';
        }

        return $html . '</ul>';
    }
}
