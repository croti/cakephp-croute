<?php
declare(strict_types=1);

namespace Croute\Test\TestCase\Model\Table;

use Cake\TestSuite\TestCase;
use Croute\Model\Table\MenusTable;

class MenusTableTest extends TestCase
{
    protected array $fixtures = [
        'plugin.Croute.Menus',
        'plugin.Croute.Items',
        'plugin.Croute.ItemsTranslations',
    ];

    protected MenusTable $Menus;

    public function setUp(): void
    {
        parent::setUp();
        /** @var \Croute\Model\Table\MenusTable $menus */
        $menus = $this->getTableLocator()->get('Croute.Menus');
        $this->Menus = $menus;
    }

    public function testHandleRules(): void
    {
        $menu = $this->Menus->newEntity(['handle' => 'Main Menu', 'name' => 'Main']);
        $this->assertArrayHasKey('regex', $menu->getError('handle'));

        $menu = $this->Menus->newEntity(['handle' => 'main', 'name' => '']);
        $this->assertNotEmpty($menu->getError('name'));

        $this->Menus->saveOrFail($this->Menus->newEntity(['handle' => 'main', 'name' => 'Main']));
        $duplicate = $this->Menus->newEntity(['handle' => 'main', 'name' => 'Other']);
        $this->assertFalse($this->Menus->save($duplicate));
        $this->assertNotEmpty($duplicate->getError('handle'));
    }

    public function testFindHandle(): void
    {
        $this->Menus->saveOrFail($this->Menus->newEntity(['handle' => 'footer', 'name' => 'Footer']));

        $menu = $this->Menus->find('handle', handle: 'footer')->first();
        $this->assertNotNull($menu);
        $this->assertSame('Footer', $menu->get('name'));
        $this->assertNull($this->Menus->find('handle', handle: 'nope')->first());
    }

    public function testDeleteRemovesItems(): void
    {
        $menu = $this->Menus->saveOrFail($this->Menus->newEntity(['handle' => 'main', 'name' => 'Main']));
        $items = $this->Menus->Items;
        $items->saveOrFail($items->newEntity(['menu_id' => $menu->id, 'type' => 'divider']));

        $this->Menus->deleteOrFail($menu);

        $this->assertSame(0, $items->find()->count());
    }
}
