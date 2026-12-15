<?php
declare(strict_types=1);

namespace Croute\Test\Fixture;

use Croute\Model\Table\MenusTable;

class MenusFixture extends CrouteFixture
{
    public string $table = 'croute_menus';

    protected string $tableClass = MenusTable::class;

    /**
     * @var array<array<string, mixed>>
     */
    public array $records = [];
}
