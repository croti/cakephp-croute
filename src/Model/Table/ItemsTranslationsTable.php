<?php
declare(strict_types=1);

namespace Croute\Model\Table;

use Cake\Core\Configure;
use Cake\ORM\Table;

/**
 * Translations of menu item titles and URLs (ShadowTable strategy).
 */
class ItemsTranslationsTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('croute_items_translations');
        $this->setPrimaryKey(['id', 'locale']);
    }

    /**
     * @return string
     */
    public static function defaultConnectionName(): string
    {
        return (string)Configure::read('Croute.connection', 'default');
    }
}
