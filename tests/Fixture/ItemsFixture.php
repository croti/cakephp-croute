<?php
declare(strict_types=1);

namespace Croute\Test\Fixture;

use Croute\Model\Table\ItemsTable;

class ItemsFixture extends CrouteFixture
{
    public string $table = 'croute_items';

    protected string $tableClass = ItemsTable::class;

    /**
     * @var array<array<string, mixed>>
     */
    public array $records = [];
}
