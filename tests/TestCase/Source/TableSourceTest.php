<?php
declare(strict_types=1);

namespace Croute\Test\TestCase\Source;

use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use Croute\CroutePlugin;
use Croute\Source\AutoMenuSource;
use Croute\Source\SourceRegistry;
use Croute\Source\TableSource;
use InvalidArgumentException;

class TableSourceTest extends TestCase
{
    protected array $fixtures = ['plugin.Croute.Categories'];

    public function tearDown(): void
    {
        Configure::delete('Croute');
        CroutePlugin::loadConfig();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $config
     */
    protected function source(array $config = []): TableSource
    {
        return new TableSource($config + [
            'label' => 'Categories',
            'table' => 'Categories',
            'title' => 'name',
            'url' => '/category/{slug}',
            'conditions' => ['active' => true],
            'order' => ['position' => 'ASC'],
            'filterable' => ['featured'],
            'sortable' => ['name'],
        ]);
    }

    public function testFlatList(): void
    {
        $nodes = $this->source()->nodes();

        $this->assertSame(['Sport', 'Football', 'Tech', 'News'], array_column($nodes, 'title'));
        $this->assertSame('/category/foot%20ball', $nodes[1]['url'], 'Placeholders are URL-encoded');
        $this->assertSame('record', $nodes[0]['type']);
    }

    public function testTree(): void
    {
        $nodes = $this->source(['tree' => true])->nodes();

        $this->assertSame(['Tech', 'News'], array_column($nodes, 'title'));
        $this->assertSame('Sport', $nodes[1]['children'][0]['title']);
        $this->assertSame('Football', $nodes[1]['children'][0]['children'][0]['title']);
    }

    public function testTreeDepthAndRoot(): void
    {
        $source = $this->source(['tree' => true]);

        $nodes = $source->nodes(['depth' => 2]);
        $this->assertSame([], $nodes[1]['children'][0]['children']);

        $this->assertSame(['Sport'], array_column($source->nodes(['root' => 1]), 'title'));
    }

    public function testCyclesEnd(): void
    {
        $categories = $this->getTableLocator()->get('Categories');
        // A record its own parent, and a ring News -> Sport -> Football -> News.
        $categories->updateAll(['parent_id' => 5], ['id' => 5]);
        $categories->updateAll(['parent_id' => 3], ['id' => 1]);
        $source = $this->source(['tree' => true]);

        $this->assertSame(['Tech'], array_column($source->nodes(['root' => 5]), 'title'));
        $this->assertSame([], $source->nodes(['root' => 5])[0]['children']);
        $ring = $source->nodes(['root' => 1]);
        $this->assertSame('Sport', $ring[0]['title']);
        $this->assertSame('Football', $ring[0]['children'][0]['title']);
        $this->assertSame([], $ring[0]['children'][0]['children'][0]['children'] ?? [], 'Each record once');
    }

    public function testEditorOptionsAreWhitelisted(): void
    {
        $source = $this->source();

        $this->assertSame(['News'], array_column($source->nodes(['filter' => ['featured' => true]]), 'title'));
        $this->assertCount(4, $source->nodes(['filter' => ['active' => false, 'name' => 'x']]), 'Only filterable fields');

        $sorted = $source->nodes(['sort' => 'name', 'direction' => 'desc']);
        $this->assertSame(['Tech', 'Sport', 'News', 'Football'], array_column($sorted, 'title'));
        $this->assertSame(
            ['Sport', 'Football', 'Tech', 'News'],
            array_column($source->nodes(['sort' => 'slug']), 'title'),
            'Only sortable fields',
        );

        $this->assertCount(2, $source->nodes(['limit' => 2]));
        $this->assertCount(1, $this->source(['limit' => 1])->nodes(['limit' => 50]), 'Config limit is the maximum');
    }

    public function testRouteArrayAndCallables(): void
    {
        $nodes = $this->source([
            'url' => ['controller' => 'Categories', 'action' => 'view', '{id}', '?' => ['s' => '{slug}']],
            'title' => fn($record) => strtoupper($record->get('name')),
        ])->nodes(['limit' => 1]);

        $this->assertSame('SPORT', $nodes[0]['title']);
        $this->assertSame(['controller' => 'Categories', 'action' => 'view', 0 => '2', '?' => ['s' => '{slug}']], $nodes[0]['url']);
    }

    public function testConfigIsChecked(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TableSource(['table' => 'Categories']);
    }

    public function testRegistry(): void
    {
        Configure::write('Croute.sources', [
            'categories' => ['label' => 'Categories', 'table' => 'Categories', 'title' => 'name', 'url' => '/c/{slug}'],
        ]);
        $registry = new SourceRegistry();

        $this->assertTrue($registry->has('categories'));
        $this->assertTrue($registry->has('automatic'));
        $this->assertFalse($registry->has('users'));
        $this->assertInstanceOf(TableSource::class, $registry->get('categories'));
        $this->assertInstanceOf(AutoMenuSource::class, $registry->get('automatic'));
        $this->assertSame(['automatic', 'categories'], array_keys($registry->labels()));

        $this->expectException(InvalidArgumentException::class);
        $registry->get('users');
    }
}
