<?php
declare(strict_types=1);

namespace Croute\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

class MenusFixture extends TestFixture
{
    public string $table = 'croute_menus';

    /**
     * @var array<array<string, mixed>>
     */
    public array $records = [];
}
