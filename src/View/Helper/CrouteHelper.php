<?php
declare(strict_types=1);

namespace Croute\View\Helper;

use Cake\View\Helper;
use Croute\Menu\MenuBuilder;
use Croute\Model\Table\ItemsTable;
use function Cake\Core\h;

/**
 * Menus in templates:
 *
 *     $this->Croute->menu('main');            // nodes (see MenuBuilder)
 *     echo $this->Croute->render('footer');   // simple nested list
 *     echo $this->Croute->render('main', ['from' => 2]); // sub navigation
 *     echo $this->Croute->navbar('main');     // Bootstrap navbar items, mega menus
 *     $this->Croute->crumbs('main');          // fill the Breadcrumbs helper
 *
 * @property \Cake\View\Helper\BreadcrumbsHelper $Breadcrumbs
 * @property \Cake\View\Helper\HtmlHelper $Html
 * @property \Cake\View\Helper\UrlHelper $Url
 * @extends \Cake\View\Helper<\Cake\View\View>
 */
class CrouteHelper extends Helper
{
    /**
     * @var array<array-key, array<string, mixed>|string>
     */
    protected array $helpers = ['Breadcrumbs', 'Html', 'Url'];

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
            // The Breadcrumbs helper does not escape titles.
            $this->Breadcrumbs->add(h($node['title']), $node['current'] ? null : $this->unbased($node['href']));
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
     * The nodes of one level along the path to the current page: level 1 is
     * the whole menu, level 2 the children of the active top item, and so
     * on. Empty if nothing on the level above is active.
     *
     * @param string $handle Menu handle
     * @param int $level Level, from 1
     * @return array<array<string, mixed>>
     */
    public function branch(string $handle, int $level = 1): array
    {
        $nodes = $this->menu($handle);
        for ($current = 1; $current < $level; $current++) {
            $active = null;
            foreach ($nodes as $node) {
                if (!empty($node['active'])) {
                    $active = $node;
                    break;
                }
            }
            if ($active === null) {
                return [];
            }
            $nodes = $active['children'];
        }

        return $nodes;
    }

    /**
     * A menu as nested `<ul>` lists (Bootstrap-friendly classes).
     *
     * Options:
     *
     * - `class` (outer list, default 'croute-menu nav flex-column'),
     *   `childClass` (nested lists), `linkClass`
     * - `from`: first level shown (default 1); from 2 on the children of the
     *   active item above, so nothing when no item there is active
     * - `to`: last level shown (null = all)
     * - `depth`: number of levels from `from` on (null = all); with `to`
     *   the smaller limit wins
     * - `expand`: 'all' (default) or 'active': below the first level only
     *   the branches on the path to the current page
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
            'from' => 1,
            'to' => null,
            'depth' => null,
            'expand' => 'all',
        ];
        $from = max(1, (int)$options['from']);
        $options['last'] = $this->lastLevel($from, $options['to'], $options['depth']);
        if ($options['last'] !== null && $options['last'] < $from) {
            return '';
        }
        $nodes = $this->branch($handle, $from);

        return $nodes ? $this->list($nodes, $options, $from, (string)$options['class']) : '';
    }

    /**
     * The last level to show, or null for all.
     *
     * @param int $from First level
     * @param mixed $to Last level
     * @param mixed $depth Number of levels
     * @return int|null
     */
    protected function lastLevel(int $from, mixed $to, mixed $depth): ?int
    {
        $limits = [];
        if (is_numeric($to)) {
            $limits[] = (int)$to;
        }
        if (is_numeric($depth)) {
            $limits[] = $from + max(1, (int)$depth) - 1;
        }

        return $limits === [] ? null : min($limits);
    }

    /**
     * Whether the children of a node on a level are shown.
     *
     * @param array<string, mixed> $node Node
     * @param int $level Its level
     * @param array<string, mixed> $options Options with `last` and `expand`
     * @return bool
     */
    protected function opens(array $node, int $level, array $options): bool
    {
        if (!$node['children'] || ($options['last'] !== null && $level >= $options['last'])) {
            return false;
        }

        return ($options['expand'] ?? 'all') !== 'active' || !empty($node['active']);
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
            if ($node['href'] !== null) {
                $html .= $this->anchor($node, (string)$options['linkClass'], $this->label($node, false));
            } else {
                $html .= '<span class="croute-heading">' . $this->label($node, false) . '</span>';
            }
            if ($this->opens($node, $level, $options)) {
                $html .= $this->list($node['children'], $options, $level + 1, (string)$options['childClass']);
            }
            $html .= '</li>';
        }

        return $html . '</ul>';
    }

    /**
     * The items of a Bootstrap navbar (`<ul class="navbar-nav">`): items
     * with children open a dropdown, items marked as mega menu in the
     * editor a wide panel with columns (element `Croute.croute/mega`).
     * The `<nav>`, brand and toggler stay in the layout.
     *
     * Options: `class` (default 'croute-navbar navbar-nav'), `to` (last
     * level, default 3; deeper levels follow their parent indented),
     * `assets` (add croute.css to the `css` block, default true).
     *
     * @param string $handle Menu handle
     * @param array<string, mixed> $options Options
     * @return string
     */
    public function navbar(string $handle, array $options = []): string
    {
        $options += ['class' => 'croute-navbar navbar-nav', 'to' => 3, 'assets' => true];
        $nodes = $this->menu($handle);
        if ($nodes === []) {
            return '';
        }
        if ($options['assets']) {
            $this->Html->css('Croute.croute', ['block' => true, 'once' => true]);
        }
        $last = is_numeric($options['to']) ? max(1, (int)$options['to']) : null;

        $html = '<ul class="' . h((string)$options['class']) . '">';
        foreach ($nodes as $node) {
            if ($node['type'] === 'divider') {
                continue;
            }
            $classes = ['nav-item', 'croute-item', $node['class'] ?? null, $node['active'] ? 'active' : null];
            if (!$node['children'] || $last === 1) {
                $html .= '<li class="' . h(implode(' ', array_filter($classes))) . '">'
                    . ($node['href'] !== null
                        ? $this->anchor($node, 'nav-link', $this->label($node))
                        : '<span class="nav-link croute-heading">' . $this->label($node) . '</span>')
                    . '</li>';
                continue;
            }
            $mega = static::isMega($node);
            $classes[] = 'dropdown';
            if ($mega) {
                // The panel is placed against the navbar, not the item.
                $classes[] = 'croute-mega-item';
                $classes[] = 'position-static';
            }
            $html .= '<li class="' . h(implode(' ', array_filter($classes))) . '">'
                . '<button type="button" class="nav-link dropdown-toggle' . ($node['active'] ? ' active' : '') . '"'
                . ' data-bs-toggle="dropdown" aria-expanded="false"'
                . ($mega ? ' data-bs-auto-close="outside"' : '') . '>'
                . $this->label($node) . '</button>';
            if ($mega) {
                $html .= $this->getView()->element('Croute.croute/mega', [
                    'node' => $node,
                    'columns' => static::megaColumns($node),
                    'teaser' => static::megaTeaser($node),
                    'last' => $last,
                ]);
            } else {
                $html .= '<ul class="dropdown-menu">';
                if ($node['href'] !== null) {
                    $html .= '<li>' . $this->anchor($node, 'dropdown-item', $this->label($node)) . '</li>'
                        . '<li><hr class="dropdown-divider"></li>';
                }
                $html .= $this->dropdownItems($node['children'], 2, $last) . '</ul>';
            }
            $html .= '</li>';
        }

        return $html . '</ul>';
    }

    /**
     * Whether a node opens a mega menu.
     *
     * @param array<string, mixed> $node Node
     * @return bool
     */
    public static function isMega(array $node): bool
    {
        return !empty($node['options']['mega']) && $node['children'] !== [];
    }

    /**
     * Whether a node is marked as the teaser of a mega menu.
     *
     * @param array<string, mixed> $node Node
     * @return bool
     */
    public static function isTeaser(array $node): bool
    {
        return !empty($node['options']['teaser']) && $node['type'] !== 'divider';
    }

    /**
     * The teaser of a mega menu: its first child marked as teaser in the
     * editor, shown as a card with image beside the columns.
     *
     * @param array<string, mixed> $node Node
     * @return array<string, mixed>|null
     */
    public static function megaTeaser(array $node): ?array
    {
        foreach ($node['children'] as $child) {
            if (static::isTeaser($child)) {
                return $child;
            }
        }

        return null;
    }

    /**
     * The address of a node's image (option `image`): a URL, a path from
     * the webroot or a plugin asset (`Plugin.img/file.jpg`). Anything
     * with another scheme gives null (see ItemsTable::isImagePath()).
     *
     * @param array<string, mixed> $node Node
     * @return string|null
     */
    public function image(array $node): ?string
    {
        $image = $node['options']['image'] ?? null;
        if (!ItemsTable::isImagePath($image)) {
            return null;
        }

        return $this->Url->assetUrl((string)$image);
    }

    /**
     * The columns of a mega menu: every child with children of its own is
     * a column headed by it; children without children are gathered in
     * columns without heading. Dividers and the teaser are dropped.
     *
     * @param array<string, mixed> $node Node
     * @return array<array{heading: array<string, mixed>|null, items: array<array<string, mixed>>}>
     */
    public static function megaColumns(array $node): array
    {
        $columns = [];
        $loose = null;
        foreach ($node['children'] as $child) {
            if ($child['type'] === 'divider' || static::isTeaser($child)) {
                continue;
            }
            if ($child['children'] !== []) {
                if ($loose !== null) {
                    $columns[] = $loose;
                    $loose = null;
                }
                $columns[] = [
                    'heading' => $child,
                    'items' => array_values(array_filter($child['children'], fn($item) => $item['type'] !== 'divider')),
                ];
                continue;
            }
            if ($child['href'] === null) {
                // A heading with nothing below it.
                continue;
            }
            $loose ??= ['heading' => null, 'items' => []];
            $loose['items'][] = $child;
        }
        if ($loose !== null) {
            $columns[] = $loose;
        }

        return $columns;
    }

    /**
     * Entries of a dropdown, deeper levels indented after their parent.
     *
     * @param array<array<string, mixed>> $nodes Nodes
     * @param int $level Their level
     * @param int|null $last Last level shown
     * @return string
     */
    protected function dropdownItems(array $nodes, int $level, ?int $last): string
    {
        $html = '';
        $indent = $level > 2 ? ' croute-level croute-level-' . min($level - 2, 4) : '';
        foreach ($nodes as $node) {
            if ($node['type'] === 'divider') {
                $html .= '<li><hr class="dropdown-divider"></li>';
                continue;
            }
            $html .= '<li>' . ($node['href'] !== null
                ? $this->anchor($node, 'dropdown-item' . $indent, $this->label($node))
                : '<h6 class="dropdown-header' . $indent . '">' . $this->label($node) . '</h6>') . '</li>';
            if ($node['children'] && ($last === null || $level < $last)) {
                $html .= $this->dropdownItems($node['children'], $level + 1, $last);
            }
        }

        return $html;
    }

    /**
     * Icon, title and (with `$badge`) badge of a node, escaped.
     *
     * @param array<string, mixed> $node Node
     * @param bool $badge With badge
     * @return string
     */
    public function label(array $node, bool $badge = true): string
    {
        $html = $node['icon'] ? '<i class="bi bi-' . h($node['icon']) . '" aria-hidden="true"></i> ' : '';
        $html .= h($node['title']);
        $text = $node['options']['badge'] ?? null;
        if ($badge && is_scalar($text) && (string)$text !== '') {
            $tone = (string)($node['options']['badgeVariant'] ?? 'primary');
            $tone = preg_match('/^[a-z]+$/', $tone) ? $tone : 'primary';
            $html .= ' <span class="badge bg-' . $tone . '-subtle text-' . $tone . '-emphasis">'
                . h((string)$text) . '</span>';
        }

        return $html;
    }

    /**
     * The link of a node.
     *
     * @param array<string, mixed> $node Node with `href`
     * @param string $class Link class (`active` is added on the path)
     * @param string $content Inner HTML
     * @return string
     */
    public function anchor(array $node, string $class, string $content): string
    {
        return '<a class="' . h(trim($class . ($node['active'] ? ' active' : ''))) . '"'
            . ' href="' . h((string)$node['href']) . '"'
            . ($node['current'] ? ' aria-current="page"' : '')
            . ($node['target'] ? ' target="' . h($node['target']) . '"' : '')
            . ($node['target'] === '_blank' ? ' rel="noopener"' : '')
            . '>' . $content . '</a>';
    }
}
