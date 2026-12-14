<?php
declare(strict_types=1);

namespace Croute\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\Entity;

/**
 * A menu item.
 *
 * @property int $id
 * @property int $menu_id
 * @property int|null $parent_id
 * @property int|null $lft
 * @property int|null $rght
 * @property string $type
 * @property string|null $title
 * @property string|null $url
 * @property array<string, mixed>|null $route
 * @property string|null $source
 * @property array<string, mixed>|null $source_options
 * @property int|null $included_menu_id
 * @property string|null $icon
 * @property string|null $target
 * @property string|null $css_class
 * @property array<string, mixed>|null $options
 * @property bool $active
 * @property string $visibility
 * @property \Cake\I18n\DateTime|null $visible_from
 * @property \Cake\I18n\DateTime|null $visible_until
 * @property array<string, mixed>|null $permissions
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property array<\Croute\Model\Entity\Item> $children
 * @property \Croute\Model\Entity\Menu|null $included_menu
 * @property array<string, \Cake\Datasource\EntityInterface> $_translations
 */
class Item extends Entity
{
    use TranslateTrait;

    public const TYPE_LINK = 'link';
    public const TYPE_ROUTE = 'route';
    public const TYPE_SOURCE = 'source';
    public const TYPE_MENU = 'menu';
    public const TYPE_HEADING = 'heading';
    public const TYPE_DIVIDER = 'divider';

    /**
     * @var array<string>
     */
    public const TYPES = [
        self::TYPE_LINK,
        self::TYPE_ROUTE,
        self::TYPE_SOURCE,
        self::TYPE_MENU,
        self::TYPE_HEADING,
        self::TYPE_DIVIDER,
    ];

    public const VISIBLE_ALL = 'all';
    public const VISIBLE_GUESTS = 'guests';
    public const VISIBLE_USERS = 'users';

    /**
     * @var array<string>
     */
    public const VISIBILITIES = [self::VISIBLE_ALL, self::VISIBLE_GUESTS, self::VISIBLE_USERS];

    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => true,
        'id' => false,
        'lft' => false,
        'rght' => false,
        'created' => false,
        'modified' => false,
    ];
}
