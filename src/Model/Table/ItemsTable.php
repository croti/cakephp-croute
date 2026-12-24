<?php
declare(strict_types=1);

namespace Croute\Model\Table;

use ArrayObject;
use Cake\Core\Configure;
use Cake\Database\Schema\TableSchemaInterface;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Behavior\TreeBehavior;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Croute\CroutePlugin;
use Croute\Menu\MenuCache;
use Croute\Model\Entity\Item;
use function Cake\I18n\__d;

/**
 * Menu items: one tree per menu (Tree behavior scoped by `menu_id`),
 * title and URL translatable (Translate behavior, ShadowTable).
 *
 * @property \Cake\ORM\Association\BelongsTo<\Croute\Model\Table\MenusTable> $Menus
 * @property \Cake\ORM\Association\BelongsTo<\Croute\Model\Table\MenusTable> $IncludedMenus
 * @property \Cake\ORM\Association\BelongsTo<\Croute\Model\Table\ItemsTable> $ParentItems
 * @property \Cake\ORM\Association\HasMany<\Croute\Model\Table\ItemsTable> $ChildItems
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 * @method \Croute\Model\Entity\Item newEmptyEntity()
 * @method \Croute\Model\Entity\Item newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \Croute\Model\Entity\Item get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Croute\Model\Entity\Item|false save(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \Croute\Model\Entity\Item saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 */
class ItemsTable extends Table
{
    /**
     * Columns stored as JSON.
     *
     * @var array<string>
     */
    protected const JSON_COLUMNS = ['route', 'source_options', 'options', 'permissions'];

    /**
     * Keys allowed in a route array.
     *
     * @var array<string>
     */
    public const ROUTE_KEYS = ['plugin', 'prefix', 'controller', 'action', 'pass', '?', '#'];

    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('croute_items');
        $this->setDisplayField('title');
        $this->setPrimaryKey('id');
        $this->setEntityClass('Croute.Item');

        $this->addBehavior('Timestamp');
        $this->addBehavior('Tree');
        $this->addBehavior('Translate', [
            'fields' => ['title', 'url'],
            'translationTable' => 'Croute.ItemsTranslations',
            'defaultLocale' => CroutePlugin::locales()[0],
            'allowEmptyTranslations' => false,
            'validator' => 'translation',
        ]);

        $this->belongsTo('Menus', [
            'className' => 'Croute.Menus',
            'foreignKey' => 'menu_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('IncludedMenus', [
            'className' => 'Croute.Menus',
            'foreignKey' => 'included_menu_id',
        ]);
        $this->belongsTo('ParentItems', [
            'className' => 'Croute.Items',
            'foreignKey' => 'parent_id',
        ]);
        $this->hasMany('ChildItems', [
            'className' => 'Croute.Items',
            'foreignKey' => 'parent_id',
        ]);

        // The tree is per menu: scope the Tree behavior to the menu of the
        // entity before the behavior's own callbacks run.
        $scope = function (EventInterface $event, EntityInterface $entity): void {
            $menuId = $entity->get('menu_id');
            if ($menuId === null && !$entity->isNew()) {
                $menuId = $this->find()
                    ->select(['menu_id'])
                    ->where([$this->aliasField('id') => $entity->get('id')])
                    ->disableHydration()
                    ->first()['menu_id'] ?? null;
            }
            if ($menuId !== null) {
                $this->tree((int)$menuId);
            }
        };
        $this->getEventManager()->on('Model.beforeSave', ['priority' => 1], $scope);
        $this->getEventManager()->on('Model.beforeDelete', ['priority' => 1], $scope);
    }

    /**
     * @return string
     */
    public static function defaultConnectionName(): string
    {
        return (string)Configure::read('Croute.connection', 'default');
    }

    /**
     * JSON columns, also on databases that store them as text.
     *
     * @return \Cake\Database\Schema\TableSchemaInterface
     */
    public function getSchema(): TableSchemaInterface
    {
        $schema = parent::getSchema();
        foreach (static::JSON_COLUMNS as $column) {
            if ($schema->hasColumn($column) && $schema->getColumnType($column) !== 'json') {
                $schema->setColumnType($column, 'json');
            }
        }

        return $schema;
    }

    /**
     * The Tree behavior limited to one menu, for moveUp(), moveDown(),
     * recover() and the other tree methods:
     *
     *     $items->tree($menuId)->moveUp($item);
     *
     * @param int $menuId Menu id
     * @return \Cake\ORM\Behavior\TreeBehavior
     */
    public function tree(int $menuId): TreeBehavior
    {
        /** @var \Cake\ORM\Behavior\TreeBehavior $tree */
        $tree = $this->getBehavior('Tree');
        $tree->setConfig('scope', [$this->aliasField('menu_id') => $menuId], false);

        return $tree;
    }

    /**
     * Items of one menu in tree order: `find('menu', menuId: 1)`.
     * Combine with `find('threaded')` for a nested result.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Croute\Model\Entity\Item> $query Query
     * @param int $menuId Menu id
     * @return \Cake\ORM\Query\SelectQuery<\Croute\Model\Entity\Item>
     */
    public function findMenu(SelectQuery $query, int $menuId): SelectQuery
    {
        return $query
            ->where([$this->aliasField('menu_id') => $menuId])
            ->orderBy([$this->aliasField('lft') => 'ASC']);
    }

    /**
     * Moves an item below another parent (null: top level) to a position
     * among its new siblings (0: first), as the editor's drag & drop does.
     *
     * @param \Croute\Model\Entity\Item $item Item, freshly loaded
     * @param int|null $parentId New parent
     * @param int $position Position among the siblings
     * @return bool False if the parent is the item itself, one of its
     *   descendants or in another menu
     */
    public function moveItem(Item $item, ?int $parentId, int $position): bool
    {
        if ($parentId !== null) {
            /** @var \Croute\Model\Entity\Item|null $parent */
            $parent = $this->find()
                ->select(['id', 'menu_id', 'lft', 'rght'])
                ->where([$this->aliasField('id') => $parentId])
                ->first();
            if (
                $parent === null
                || $parent->id === $item->id
                || $parent->menu_id !== $item->menu_id
                || ($parent->lft > $item->lft && $parent->rght < $item->rght)
            ) {
                return false;
            }
        }

        return $this->getConnection()->transactional(function () use ($item, $parentId, $position): bool {
            if ($item->parent_id !== $parentId) {
                $item->parent_id = $parentId;
                if (!$this->save($item)) {
                    return false;
                }
            }

            $siblings = $this->find()
                ->select(['id'])
                ->where([
                    $this->aliasField('menu_id') => $item->menu_id,
                    $this->aliasField('parent_id') . ($parentId === null ? ' IS' : '') => $parentId,
                ])
                ->orderBy([$this->aliasField('lft') => 'ASC'])
                ->all()
                ->extract('id')
                ->toList();
            $index = (int)array_search($item->id, $siblings, true);
            $position = max(0, min($position, count($siblings) - 1));

            $fresh = $this->get($item->id);
            $tree = $this->tree($item->menu_id);
            if ($index > $position) {
                $tree->moveUp($fresh, $index - $position);
            } elseif ($index < $position) {
                $tree->moveDown($fresh, $position - $index);
            }
            // Tree moves fire no save events.
            MenuCache::bump();

            return true;
        });
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $is = fn(string ...$types) => fn(array $context): bool => in_array(
            $context['data']['type'] ?? ($context['newRecord'] ? Item::TYPE_LINK : null),
            $types,
            true,
        );

        // Required on create for the types that need them.
        $required = fn(string ...$types) => fn(array $context): bool => $context['newRecord']
            && $is(...$types)($context);

        return $validator
            ->requirePresence('title', $required(Item::TYPE_LINK, Item::TYPE_ROUTE, Item::TYPE_HEADING))
            ->requirePresence('url', $required(Item::TYPE_LINK))
            ->requirePresence('route', $required(Item::TYPE_ROUTE))
            ->requirePresence('source', $required(Item::TYPE_SOURCE))
            ->requirePresence('included_menu_id', $required(Item::TYPE_MENU))
            ->requirePresence('menu_id', 'create')
            ->integer('menu_id')
            ->allowEmptyString('parent_id')
            ->integer('parent_id')
            ->inList('type', Item::TYPES)
            ->maxLength('title', 255)
            ->notEmptyString(
                'title',
                __d('croute', 'Please enter a title.'),
                $is(Item::TYPE_LINK, Item::TYPE_ROUTE, Item::TYPE_HEADING),
            )
            ->maxLength('url', 2048)
            ->notEmptyString('url', __d('croute', 'Please enter an address.'), $is(Item::TYPE_LINK))
            ->add('url', 'safe', [
                'rule' => [static::class, 'isSafeUrl'],
                'message' => __d('croute', 'Only web, e-mail and phone links are allowed.'),
            ])
            ->notEmptyArray('route', __d('croute', 'Please choose a page.'), $is(Item::TYPE_ROUTE))
            ->add('route', 'valid', [
                'rule' => [static::class, 'isValidRoute'],
                'message' => __d('croute', 'The route needs a controller and an action.'),
            ])
            ->notEmptyString('source', __d('croute', 'Please choose a data source.'), $is(Item::TYPE_SOURCE))
            ->maxLength('source', 100)
            ->allowEmptyArray('source_options')
            ->notEmptyString(
                'included_menu_id',
                __d('croute', 'Please choose a menu.'),
                $is(Item::TYPE_MENU),
            )
            ->allowEmptyString('icon')
            ->regex(
                'icon',
                '/^[a-z0-9][a-z0-9-]*$/',
                __d('croute', 'Icon names use lower-case letters, digits and "-".'),
            )
            ->allowEmptyString('target')
            ->inList('target', ['_self', '_blank'])
            ->allowEmptyString('css_class')
            ->maxLength('css_class', 255)
            ->regex('css_class', '/^[A-Za-z0-9_\- ]*$/')
            ->allowEmptyArray('options')
            ->addNested('options', (new Validator())
                ->allowEmptyString('image')
                ->maxLength('image', 2048)
                ->add('image', 'path', [
                    'rule' => [static::class, 'isImagePath'],
                    'message' => __d('croute', 'Enter a web address or a path such as img/teaser.jpg.'),
                ]))
            ->boolean('active')
            ->inList('visibility', Item::VISIBILITIES)
            ->allowEmptyDateTime('visible_from')
            ->dateTime('visible_from')
            ->allowEmptyDateTime('visible_until')
            ->dateTime('visible_until')
            ->add('visible_until', 'afterFrom', [
                'rule' => function ($value, array $context): bool {
                    $from = $context['data']['visible_from'] ?? null;
                    if (empty($value) || empty($from)) {
                        return true;
                    }

                    return strtotime((string)$value) >= strtotime((string)$from);
                },
                'message' => __d('croute', 'The end must not be before the start.'),
            ])
            ->allowEmptyArray('permissions');
    }

    /**
     * Translated titles and addresses (`_translations` in forms).
     *
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationTranslation(Validator $validator): Validator
    {
        return $validator
            ->allowEmptyString('title')
            ->maxLength('title', 255)
            ->allowEmptyString('url')
            ->maxLength('url', 2048)
            ->add('url', 'safe', [
                'rule' => [static::class, 'isSafeUrl'],
                'message' => __d('croute', 'Only web, e-mail and phone links are allowed.'),
            ]);
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->existsIn('menu_id', 'Menus'), ['errorField' => 'menu_id']);
        $rules->add($rules->existsIn('included_menu_id', 'IncludedMenus'), ['errorField' => 'included_menu_id']);
        $rules->add(function (EntityInterface $entity): bool {
            $parentId = $entity->get('parent_id');
            if ($parentId === null) {
                return true;
            }
            $parent = $this->find()
                ->select(['menu_id'])
                ->where([$this->aliasField('id') => $parentId])
                ->disableHydration()
                ->first();

            return $parent !== null && (int)$parent['menu_id'] === (int)$entity->get('menu_id');
        }, 'parentInMenu', [
            'errorField' => 'parent_id',
            'message' => __d('croute', 'The parent item must belong to the same menu.'),
        ]);
        $rules->add(function (EntityInterface $entity): bool {
            $parentId = $entity->get('parent_id');
            if ($parentId === null || $entity->isNew()) {
                return true;
            }
            if ((int)$parentId === (int)$entity->get('id')) {
                return false;
            }
            $self = $this->find()->select(['lft', 'rght'])
                ->where([$this->aliasField('id') => $entity->get('id')])
                ->disableHydration()
                ->first();
            $parent = $this->find()->select(['lft'])
                ->where([$this->aliasField('id') => $parentId])
                ->disableHydration()
                ->first();
            if ($self === null || $parent === null) {
                return true;
            }

            return !((int)$parent['lft'] > (int)$self['lft'] && (int)$parent['lft'] < (int)$self['rght']);
        }, 'parentNotBelow', [
            'errorField' => 'parent_id',
            'message' => __d('croute', 'An item cannot be placed below itself.'),
        ]);
        $rules->add(function (EntityInterface $entity): bool {
            $included = $entity->get('included_menu_id');

            return $included === null || (int)$included !== (int)$entity->get('menu_id');
        }, 'notSelf', [
            'errorField' => 'included_menu_id',
            'message' => __d('croute', 'A menu cannot include itself.'),
        ]);

        return $rules;
    }

    /**
     * Normalise JSON fields coming from forms (empty string => null).
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \ArrayObject<string, mixed> $data Request data
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options): void
    {
        foreach (static::JSON_COLUMNS as $column) {
            if (isset($data[$column]) && $data[$column] === '') {
                $data[$column] = null;
            }
        }
    }

    /**
     * Allows web, e-mail and phone links and relative addresses; rejects
     * other schemes such as `javascript:`.
     *
     * @param mixed $value Value
     * @return bool
     */
    public static function isSafeUrl(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        // Browsers drop tabs and line breaks anywhere in a URL and control
        // characters and spaces in front: "java<TAB>script:" is "javascript:".
        $value = (string)preg_replace('/[\x00-\x20\x7F]+/', '', $value);
        // Browsers read "/\host" as "//host": another site that looks like a path.
        if (str_starts_with($value, '/\\')) {
            return false;
        }
        if (preg_match('/^[a-z][a-z0-9+.\-]*:/i', $value)) {
            return (bool)preg_match('/^(https?|mailto|tel):/i', $value);
        }

        return true;
    }

    /**
     * An image address: a http(s) URL, a path from the webroot or a plugin
     * asset (`Plugin.img/file.jpg`), without quotes, spaces or other schemes.
     *
     * @param mixed $value Value
     * @return bool
     */
    public static function isImagePath(mixed $value): bool
    {
        if (!is_string($value) || $value === '' || preg_match('/[\s"\'<>\\\\]/', $value)) {
            return false;
        }
        if (preg_match('/^[a-z][a-z0-9+.\-]*:/i', $value)) {
            return (bool)preg_match('#^https?://#i', $value);
        }

        return true;
    }

    /**
     * A route array with string `controller` and `action` and only known keys.
     *
     * @param mixed $value Value
     * @return bool
     */
    public static function isValidRoute(mixed $value): bool
    {
        if (!is_array($value)) {
            return false;
        }
        if (array_diff(array_keys($value), static::ROUTE_KEYS) !== []) {
            return false;
        }
        foreach (['controller', 'action'] as $key) {
            if (!isset($value[$key]) || !is_string($value[$key]) || $value[$key] === '') {
                return false;
            }
        }
        foreach (['plugin', 'prefix'] as $key) {
            if (isset($value[$key]) && !is_string($value[$key])) {
                return false;
            }
        }

        return !isset($value['pass']) || (is_array($value['pass']) && array_is_list($value['pass']));
    }

    /**
     * Built menus are cached: retire them after every change.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @return void
     */
    public function afterSave(EventInterface $event, EntityInterface $entity): void
    {
        MenuCache::bump();
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @return void
     */
    public function afterDelete(EventInterface $event, EntityInterface $entity): void
    {
        MenuCache::bump();
    }
}
