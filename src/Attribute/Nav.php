<?php
declare(strict_types=1);

namespace Croute\Attribute;

use Attribute;

/**
 * Navigation hints for a controller or an action.
 *
 * On the class it describes the controller (its `index` action) and sets
 * defaults for its actions; on a method it describes that action:
 *
 *     #[Nav(label: 'Posts', icon: 'file-text', group: 'Content', menu: 'admin', order: 10)]
 *     class PostsController extends AppController
 *     {
 *         #[Nav(label: 'New post', icon: 'plus-lg', order: 20)]
 *         public function add() {}
 *
 *         #[Nav(hidden: true)]
 *         public function export() {}
 *     }
 *
 * - `label`: title, translated with `__d($domain, $label)`
 * - `group`: parent entry in automatic menus; nest with "/" ("Content/Media")
 * - `menu`: automatic menu(s) the entry belongs to, e.g. 'admin'
 * - `order`: position within its group (lower first)
 * - `hidden`: never offered in the editor or automatic menus
 * - `options`: extras for the theme, e.g. ['badge' => 'new', 'tone' => 'success']
 * - `domain`: translation domain; default: the plugin (underscored) or 'default'
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final class Nav
{
    /**
     * @param string|null $label Title
     * @param string|null $icon Icon name (e.g. Bootstrap Icons without "bi-")
     * @param string|null $group Group path in automatic menus
     * @param array<string>|string|null $menu Automatic menu handle(s)
     * @param int|null $order Position within the group
     * @param string|null $description Short text, e.g. for rich dropdowns
     * @param bool $hidden Never offered
     * @param array<string, mixed> $options Theme extras
     * @param string|null $domain Translation domain
     */
    public function __construct(
        public readonly ?string $label = null,
        public readonly ?string $icon = null,
        public readonly ?string $group = null,
        public readonly array|string|null $menu = null,
        public readonly ?int $order = null,
        public readonly ?string $description = null,
        public readonly bool $hidden = false,
        public readonly array $options = [],
        public readonly ?string $domain = null,
    ) {
    }

    /**
     * Automatic menus as a list.
     *
     * @return array<string>
     */
    public function menus(): array
    {
        return array_values(array_filter((array)$this->menu, 'is_string'));
    }
}
