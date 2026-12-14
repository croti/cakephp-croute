<?php
declare(strict_types=1);

namespace Croute\Model\Table;

use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Croute\Menu\MenuCache;
use function Cake\I18n\__d;

/**
 * Menus: one row per navigation (main, footer, ...), addressed by handle.
 *
 * @property \Cake\ORM\Association\HasMany<\Croute\Model\Table\ItemsTable> $Items
 * @method \Croute\Model\Entity\Menu newEmptyEntity()
 * @method \Croute\Model\Entity\Menu newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \Croute\Model\Entity\Menu get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Croute\Model\Entity\Menu|false save(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \Croute\Model\Entity\Menu saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 */
class MenusTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('croute_menus');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');
        $this->setEntityClass('Croute.Menu');
        $this->addBehavior('Timestamp');

        $this->hasMany('Items', [
            'className' => 'Croute.Items',
            'foreignKey' => 'menu_id',
            'dependent' => true,
            'cascadeCallbacks' => false,
            'sort' => ['Items.lft' => 'ASC'],
        ]);
    }

    /**
     * @return string
     */
    public static function defaultConnectionName(): string
    {
        return (string)Configure::read('Croute.connection', 'default');
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->requirePresence('handle', 'create')
            ->notEmptyString('handle')
            ->maxLength('handle', 100)
            ->regex(
                'handle',
                '/^[a-z0-9][a-z0-9_-]*$/',
                __d('croute', 'Use lower-case letters, digits, "-" and "_" only.'),
            )
            ->requirePresence('name', 'create')
            ->notEmptyString('name')
            ->maxLength('name', 255)
            ->allowEmptyString('description');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['handle'], __d('croute', 'This handle is already in use.')));

        return $rules;
    }

    /**
     * Finder for a menu by its handle: `find('handle', handle: 'main')`.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Croute\Model\Entity\Menu> $query Query
     * @param string $handle Handle
     * @return \Cake\ORM\Query\SelectQuery<\Croute\Model\Entity\Menu>
     */
    public function findHandle(SelectQuery $query, string $handle): SelectQuery
    {
        return $query->where([$this->aliasField('handle') => $handle]);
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
