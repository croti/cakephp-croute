<?php
declare(strict_types=1);

namespace Croute\Test\TestCase\Discovery;

use Cake\Core\BasePlugin;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\TestSuite\TestCase;
use Croute\CroutePlugin;
use Croute\Discovery\AutoMenu;
use Croute\Discovery\ControllerScanner;
use Croute\Discovery\RouteTarget;

class DiscoveryTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();
        Plugin::getCollection()->add(new BasePlugin([
            'name' => 'Shop',
            'path' => dirname(__DIR__, 2) . DS . 'TestApp' . DS . 'plugins' . DS . 'Shop' . DS,
        ]));
    }

    public function tearDown(): void
    {
        Plugin::getCollection()->remove('Shop');
        Configure::delete('Croute');
        CroutePlugin::loadConfig();
        parent::tearDown();
    }

    public function testScanFindsActionsOfAppPrefixesAndPlugins(): void
    {
        $keys = array_keys((new ControllerScanner())->scan(false));

        $this->assertSame([
            'Posts::index',
            'Posts::add',
            'Posts::view',
            'Admin/Dashboard::index',
            'Admin/Users::index',
            'Admin/Users::edit',
            // The menu editor; its other actions are #[Nav(hidden: true)].
            'Croute.Manage/Menus::index',
            'Croute.Manage/Menus::add',
            'Shop.Products::index',
        ], $keys);
    }

    /**
     * A plugin's controller folder answers to the prefix in
     * `Croute.discovery.prefixes`; the editor announces its own.
     */
    public function testScanUsesAnnouncedPrefixes(): void
    {
        Configure::write('Croute.editor.prefix', 'Admin');
        CroutePlugin::announcePrefix();
        $this->assertSame('Admin', Configure::read('Croute.discovery.prefixes.Croute.Manage'));
        Configure::write('Croute.discovery.prefixes.Shop', ['Other' => 'Admin']);

        $targets = (new ControllerScanner())->scan(false);

        $this->assertArrayHasKey('Croute.Admin/Menus::index', $targets);
        $this->assertArrayNotHasKey('Croute.Manage/Menus::index', $targets);
        $this->assertSame('Admin', $targets['Croute.Admin/Menus::index']->prefix);
        $this->assertArrayHasKey('Shop.Products::index', $targets);
        $this->assertSame('Admin', ControllerScanner::routingPrefix('Croute', 'Manage'));
        $this->assertSame('Admin', ControllerScanner::routingPrefix(null, 'Admin'));

        Configure::write('Croute.editor.prefix', 'Manage');
        CroutePlugin::announcePrefix();
        $this->assertNull(Configure::read('Croute.discovery.prefixes.Croute.Manage'));
    }

    public function testScanSkipsNonActions(): void
    {
        $keys = array_keys((new ControllerScanner())->scan(false));

        foreach (['beforeFilter', 'make', 'secret', 'sharedHelper', 'export'] as $method) {
            $this->assertNotContains('Posts::' . $method, $keys);
        }
        $this->assertNotContains('Error::index', $keys);
    }

    public function testExcludes(): void
    {
        Configure::write('Croute.discovery.exclude', ['Shop', 'Croute']);
        Configure::write('Croute.discovery.excludeControllers', ['App', 'Error', 'Admin/Users']);

        $keys = array_keys((new ControllerScanner())->scan(false));

        $this->assertSame(['Posts::index', 'Posts::add', 'Posts::view', 'Admin/Dashboard::index'], $keys);
    }

    public function testAttributesAndDefaults(): void
    {
        $targets = (new ControllerScanner())->scan(false);

        $index = $targets['Posts::index'];
        $this->assertSame('Posts', $index->title());
        $this->assertSame('file-text', $index->icon);
        $this->assertSame('Content', $index->group);
        $this->assertSame(['admin'], $index->menus);
        $this->assertSame('All posts', $index->description);
        $this->assertTrue($index->attributed);

        $add = $targets['Posts::add'];
        $this->assertSame('New post', $add->title());
        $this->assertSame('plus-lg', $add->icon);
        $this->assertSame('Content', $add->group, 'Group comes from the class');
        $this->assertNull($add->description, 'Description belongs to the class index only');

        $view = $targets['Posts::view'];
        $this->assertSame(1, $view->requiredParams);
        $this->assertFalse($view->attributed);
        $this->assertSame('Posts: View', $view->title());

        $edit = $targets['Admin/Users::edit'];
        $this->assertSame(0, $edit->requiredParams);
        $this->assertSame('Admin', $edit->prefix);
        $this->assertSame(
            ['plugin' => null, 'prefix' => 'Admin', 'controller' => 'Users', 'action' => 'edit'],
            $edit->route(),
        );

        $products = $targets['Shop.Products::index'];
        $this->assertSame('Shop', $products->plugin);
        $this->assertSame('shop', $products->domain);
        $this->assertSame(['admin', 'main'], $products->menus);
    }

    public function testTargetsSurviveTheCache(): void
    {
        $target = (new ControllerScanner())->scan(false)['Posts::add'];

        $this->assertEquals($target, RouteTarget::fromArray($target->toArray()));
    }

    public function testAutoMenu(): void
    {
        Configure::write('Croute.groups', ['Content' => ['label' => 'Contents', 'icon' => 'folder']]);
        $auto = new AutoMenu();

        $this->assertSame(['admin', 'main'], $auto->handles());

        $menu = $auto->build('admin');
        $this->assertSame(['Dashboard', 'Contents'], array_column($menu, 'title'));
        $this->assertSame('route', $menu[0]['type']);
        $this->assertSame(
            ['plugin' => null, 'prefix' => 'Admin', 'controller' => 'Dashboard', 'action' => 'index'],
            $menu[0]['url'],
        );

        $content = $menu[1];
        $this->assertSame('group', $content['type']);
        $this->assertSame('folder', $content['icon']);
        $this->assertNull($content['url']);
        $this->assertSame(['Posts', 'New post', 'Shop'], array_column($content['children'], 'title'));
        $this->assertSame('All posts', $content['children'][0]['description']);
        $this->assertSame(['Products'], array_column($content['children'][2]['children'], 'title'));
        $this->assertArrayNotHasKey('order', $content);

        $this->assertSame(['Contents'], array_column($auto->build('main'), 'title'));
        $this->assertSame([], $auto->build('nope'));
    }
}
