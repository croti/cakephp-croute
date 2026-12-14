<?php
declare(strict_types=1);

namespace Croute\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

class CategoriesFixture extends TestFixture
{
    /**
     * @var array<array<string, mixed>>
     */
    public array $records = [
        ['id' => 1, 'parent_id' => null, 'name' => 'News', 'slug' => 'news', 'active' => true, 'featured' => true, 'position' => 2],
        ['id' => 2, 'parent_id' => 1, 'name' => 'Sport', 'slug' => 'sport', 'active' => true, 'featured' => false, 'position' => 1],
        ['id' => 3, 'parent_id' => 2, 'name' => 'Football', 'slug' => 'foot ball', 'active' => true, 'featured' => false, 'position' => 1],
        ['id' => 4, 'parent_id' => null, 'name' => 'Archive', 'slug' => 'archive', 'active' => false, 'featured' => false, 'position' => 3],
        ['id' => 5, 'parent_id' => null, 'name' => 'Tech', 'slug' => 'tech', 'active' => true, 'featured' => false, 'position' => 1],
    ];
}
