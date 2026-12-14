<?php
declare(strict_types=1);

namespace Croute\Discovery;

use Cake\Utility\Inflector;
use function Cake\I18n\__d;

/**
 * A controller action found by the ControllerScanner: something a menu
 * item can link to. Plain data, so a scan can be cached.
 */
final class RouteTarget
{
    /**
     * @param string|null $plugin Plugin name, null for the app
     * @param string|null $prefix Routing prefix, e.g. 'Admin' or 'Admin/Shop'
     * @param string $controller Controller name without suffix
     * @param string $action Action (method) name
     * @param int $requiredParams Required method parameters (pass arguments)
     * @param string|null $label Title from the #[Nav] attribute
     * @param string|null $icon Icon
     * @param string|null $group Group path
     * @param array<string> $menus Automatic menus
     * @param int|null $order Position within the group
     * @param string|null $description Short text
     * @param bool $hidden Hidden from editor and automatic menus
     * @param array<string, mixed> $options Theme extras
     * @param string $domain Translation domain for label, group and description
     * @param bool $attributed Whether the action itself (or, for index, its class) carries #[Nav]
     */
    public function __construct(
        public readonly ?string $plugin,
        public readonly ?string $prefix,
        public readonly string $controller,
        public readonly string $action,
        public readonly int $requiredParams = 0,
        public readonly ?string $label = null,
        public readonly ?string $icon = null,
        public readonly ?string $group = null,
        public readonly array $menus = [],
        public readonly ?int $order = null,
        public readonly ?string $description = null,
        public readonly bool $hidden = false,
        public readonly array $options = [],
        public readonly string $domain = 'default',
        public readonly bool $attributed = false,
    ) {
    }

    /**
     * Unique key, e.g. "Admin/Posts::index" or "Shop.Products::view".
     *
     * @return string
     */
    public function key(): string
    {
        return ($this->plugin !== null ? $this->plugin . '.' : '')
            . ($this->prefix !== null ? $this->prefix . '/' : '')
            . $this->controller . '::' . $this->action;
    }

    /**
     * Route array for Router::url(), stored with `route` items.
     *
     * @return array<string, mixed>
     */
    public function route(): array
    {
        return [
            'plugin' => $this->plugin,
            'prefix' => $this->prefix,
            'controller' => $this->controller,
            'action' => $this->action,
        ];
    }

    /**
     * Title for menus and the editor: the #[Nav] label (translated) or one
     * made from the names ("Posts", "Posts: Add").
     *
     * @return string
     */
    public function title(): string
    {
        if ($this->label !== null && $this->label !== '') {
            return __d($this->domain, $this->label);
        }
        $controller = Inflector::humanize(Inflector::underscore($this->controller));
        if ($this->action === 'index') {
            return $controller;
        }

        return $controller . ': ' . Inflector::humanize(Inflector::underscore($this->action));
    }

    /**
     * @param array<string, mixed> $data Exported data
     * @return self
     */
    public static function fromArray(array $data): self
    {
        return new self(...$data);
    }

    /**
     * Data for the cache.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
