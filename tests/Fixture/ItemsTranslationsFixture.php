<?php
declare(strict_types=1);

namespace Croute\Test\Fixture;

use Croute\Model\Table\ItemsTranslationsTable;

class ItemsTranslationsFixture extends CrouteFixture
{
    public string $table = 'croute_items_translations';

    protected string $tableClass = ItemsTranslationsTable::class;

    /**
     * @var array<array<string, mixed>>
     */
    public array $records = [];
}
