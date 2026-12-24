<?php
declare(strict_types=1);

namespace Croute\Test\TestCase\Model\Table;

use Cake\Core\Configure;
use Cake\I18n\I18n;
use Cake\TestSuite\TestCase;
use Croute\CroutePlugin;
use Croute\Model\Entity\Item;
use Croute\Model\Table\ItemsTable;
use Croute\Model\Table\MenusTable;

class ItemsTableTest extends TestCase
{
    protected array $fixtures = [
        'plugin.Croute.Menus',
        'plugin.Croute.Items',
        'plugin.Croute.ItemsTranslations',
    ];

    protected MenusTable $Menus;

    protected ItemsTable $Items;

    protected string $locale;

    public function setUp(): void
    {
        parent::setUp();
        $this->locale = I18n::getLocale();
        Configure::write('Croute.locales', ['en_US', 'de_DE']);
        $this->getTableLocator()->clear();
        /** @var \Croute\Model\Table\MenusTable $menus */
        $menus = $this->getTableLocator()->get('Croute.Menus');
        $this->Menus = $menus;
        /** @var \Croute\Model\Table\ItemsTable $items */
        $items = $this->getTableLocator()->get('Croute.Items');
        $this->Items = $items;
    }

    public function tearDown(): void
    {
        I18n::setLocale($this->locale);
        CroutePlugin::loadConfig();
        Configure::write('Croute.locales', []);
        parent::tearDown();
    }

    protected function menu(string $handle): int
    {
        return $this->Menus->saveOrFail($this->Menus->newEntity(['handle' => $handle, 'name' => ucfirst($handle)]))->id;
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function item(int $menuId, string $title, ?int $parentId = null, array $data = []): Item
    {
        return $this->Items->saveOrFail($this->Items->newEntity($data + [
            'menu_id' => $menuId,
            'parent_id' => $parentId,
            'type' => 'link',
            'title' => $title,
            'url' => '/' . strtolower($title),
        ]));
    }

    public function testEachMenuHasItsOwnTree(): void
    {
        $main = $this->menu('main');
        $footer = $this->menu('footer');

        $a = $this->item($main, 'A');
        $this->item($main, 'A1', $a->id);
        $this->item($main, 'B');
        $f = $this->item($footer, 'F');

        $this->assertSame(1, $f->lft);
        $this->assertSame(2, $f->rght);

        $titles = $this->Items->find('menu', menuId: $main)->all()->extract('title')->toList();
        $this->assertSame(['A', 'A1', 'B'], $titles);

        $tree = $this->Items->find('menu', menuId: $main)->find('threaded')->toArray();
        $this->assertCount(2, $tree);
        $this->assertSame('A1', $tree[0]->children[0]->title);
    }

    public function testMoveStaysInsideMenu(): void
    {
        $main = $this->menu('main');
        $footer = $this->menu('footer');
        $this->item($main, 'A');
        $b = $this->item($main, 'B');
        $this->item($footer, 'F');

        $this->Items->tree($main)->moveUp($b);

        $this->assertSame(['B', 'A'], $this->Items->find('menu', menuId: $main)->all()->extract('title')->toList());
        $this->assertSame(1, $this->Items->find()->where(['title' => 'F'])->firstOrFail()->lft);
    }

    public function testParentMustBeInSameMenu(): void
    {
        $main = $this->menu('main');
        $footer = $this->menu('footer');
        $a = $this->item($main, 'A');

        $item = $this->Items->newEntity(['menu_id' => $footer, 'parent_id' => $a->id, 'title' => 'X', 'url' => '/x']);

        $this->assertFalse($this->Items->save($item));
        $this->assertArrayHasKey('parentInMenu', $item->getError('parent_id'));
    }

    public function testDeletingAParentDeletesItsChildren(): void
    {
        $main = $this->menu('main');
        $a = $this->item($main, 'A');
        $this->item($main, 'A1', $a->id);
        $this->item($main, 'B');

        $this->Items->deleteOrFail($this->Items->get($a->id));

        $this->assertSame(['B'], $this->Items->find()->all()->extract('title')->toList());
    }

    public function testValidationPerType(): void
    {
        $menu = $this->menu('main');

        $link = $this->Items->newEntity(['menu_id' => $menu, 'type' => 'link']);
        $this->assertNotEmpty($link->getError('title'));
        $this->assertNotEmpty($link->getError('url'));

        $divider = $this->Items->newEntity(['menu_id' => $menu, 'type' => 'divider']);
        $this->assertSame([], $divider->getErrors());

        $route = $this->Items->newEntity(['menu_id' => $menu, 'type' => 'route', 'title' => 'R', 'route' => ['controller' => 'Posts']]);
        $this->assertArrayHasKey('valid', $route->getError('route'));

        $source = $this->Items->newEntity(['menu_id' => $menu, 'type' => 'source']);
        $this->assertNotEmpty($source->getError('source'));

        $embed = $this->Items->newEntity(['menu_id' => $menu, 'type' => 'menu']);
        $this->assertNotEmpty($embed->getError('included_menu_id'));

        $bad = $this->Items->newEntity(['menu_id' => $menu, 'type' => 'nope']);
        $this->assertNotEmpty($bad->getError('type'));
    }

    public function testUnsafeUrlsAreRejected(): void
    {
        $this->assertTrue(ItemsTable::isSafeUrl('/about'));
        $this->assertTrue(ItemsTable::isSafeUrl('https://example.org/x?y=1'));
        $this->assertTrue(ItemsTable::isSafeUrl('mailto:info@example.org'));
        $this->assertTrue(ItemsTable::isSafeUrl('#top'));
        $this->assertFalse(ItemsTable::isSafeUrl('javascript:alert(1)'));
        $this->assertFalse(ItemsTable::isSafeUrl(' JavaScript:alert(1)'));
        $this->assertFalse(ItemsTable::isSafeUrl('data:text/html,x'));
        // Browsers drop tabs, line breaks and leading control characters.
        $this->assertFalse(ItemsTable::isSafeUrl("java\tscript:alert(1)"));
        $this->assertFalse(ItemsTable::isSafeUrl("java\nscript:alert(1)"));
        $this->assertFalse(ItemsTable::isSafeUrl("java\r\nscript:alert(1)"));
        $this->assertFalse(ItemsTable::isSafeUrl("javascript\t:alert(1)"));
        $this->assertFalse(ItemsTable::isSafeUrl("\x01javascript:alert(1)"));
        $this->assertFalse(ItemsTable::isSafeUrl("\x00 javascript:alert(1)"));
        $this->assertTrue(ItemsTable::isSafeUrl('about/team'));
        // "/\\host" is "//host" to browsers.
        $this->assertFalse(ItemsTable::isSafeUrl('/\\evil.example/x'));
    }

    public function testImagePath(): void
    {
        $this->assertTrue(ItemsTable::isImagePath('img/teaser.jpg'));
        $this->assertTrue(ItemsTable::isImagePath('/files/a b.jpg') === false, 'No spaces');
        $this->assertTrue(ItemsTable::isImagePath('/files/teaser.webp'));
        $this->assertTrue(ItemsTable::isImagePath('Croute.img/x.png'));
        $this->assertTrue(ItemsTable::isImagePath('https://cdn.example.org/x.jpg'));
        $this->assertFalse(ItemsTable::isImagePath('javascript:alert(1)'));
        $this->assertFalse(ItemsTable::isImagePath('data:image/png;base64,AAA'));
        $this->assertFalse(ItemsTable::isImagePath('x.jpg" onerror="alert(1)'));
        $this->assertFalse(ItemsTable::isImagePath(null));
    }

    public function testValidRoute(): void
    {
        $this->assertTrue(ItemsTable::isValidRoute(['controller' => 'Posts', 'action' => 'index']));
        $this->assertTrue(ItemsTable::isValidRoute([
            'prefix' => 'Admin', 'plugin' => null, 'controller' => 'Posts', 'action' => 'view', 'pass' => [3],
        ]));
        $this->assertFalse(ItemsTable::isValidRoute(['controller' => 'Posts', 'action' => 'index', '_full' => true]));
        $this->assertFalse(ItemsTable::isValidRoute(['controller' => 'Posts', 'action' => 'view', 'pass' => ['a' => 1]]));
        $this->assertFalse(ItemsTable::isValidRoute('Posts::index'));
    }

    public function testTimeWindow(): void
    {
        $menu = $this->menu('main');
        $item = $this->Items->newEntity([
            'menu_id' => $menu, 'type' => 'divider',
            'visible_from' => '2026-12-24 00:00:00', 'visible_until' => '2026-12-01 00:00:00',
        ]);

        $this->assertArrayHasKey('afterFrom', $item->getError('visible_until'));
    }

    public function testJsonColumnsRoundTrip(): void
    {
        $menu = $this->menu('main');
        $saved = $this->item($menu, 'Posts', null, [
            'type' => 'route',
            'url' => null,
            'route' => ['prefix' => 'Admin', 'controller' => 'Posts', 'action' => 'index'],
            'options' => ['description' => 'All posts', 'badge' => 3],
        ]);

        $item = $this->Items->get($saved->id);
        $this->assertSame(['prefix' => 'Admin', 'controller' => 'Posts', 'action' => 'index'], $item->route);
        $this->assertSame(['description' => 'All posts', 'badge' => 3], $item->options);
    }

    public function testTranslations(): void
    {
        $menu = $this->menu('main');
        $item = $this->item($menu, 'About us', null, ['url' => '/about']);
        $this->item($menu, 'Blog', null, ['url' => '/blog']);

        $item->translation('de_DE')->patch(['title' => 'Über uns', 'url' => '/ueber-uns'], ['guard' => false]);
        $this->Items->saveOrFail($item);

        I18n::setLocale('de_DE');
        $titles = $this->Items->find('menu', menuId: $menu)->all()->extract('title')->toList();
        $this->assertSame(['Über uns', 'Blog'], $titles, 'Missing translations fall back to the main language');
        $this->assertSame('/ueber-uns', $this->Items->get($item->id)->url);

        I18n::setLocale('en_US');
        $this->assertSame('About us', $this->Items->get($item->id)->title);

        $all = $this->Items->find('translations')->where(['Items.id' => $item->id])->firstOrFail();
        $this->assertSame('Über uns', $all->get('_translations')['de_DE']->title);

        $this->Items->deleteOrFail($this->Items->get($item->id));
        $this->assertSame(0, $this->getTableLocator()->get('Croute.ItemsTranslations')->find()->count());
    }
}
