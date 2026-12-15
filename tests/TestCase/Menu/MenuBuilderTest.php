<?php
declare(strict_types=1);

namespace Croute\Test\TestCase\Menu;

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Cake\I18n\DateTime;
use Cake\I18n\I18n;
use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;
use Cake\Routing\Router;
use Cake\TestSuite\TestCase;
use Croute\CroutePlugin;
use Croute\Editor\ItemForm;
use Croute\Menu\MenuBuilder;
use Croute\Model\Table\ItemsTable;
use Croute\Model\Table\MenusTable;
use Croute\Visibility\VisibilityCheckerInterface;

class MenuBuilderTest extends TestCase
{
    protected array $fixtures = [
        'plugin.Croute.Menus',
        'plugin.Croute.Items',
        'plugin.Croute.ItemsTranslations',
        'plugin.Croute.Categories',
    ];

    protected MenusTable $Menus;

    protected ItemsTable $Items;

    public function setUp(): void
    {
        parent::setUp();
        Configure::write('Croute.locales', ['en_US', 'de_DE']);
        Cache::clear('_croute_');
        $this->getTableLocator()->clear();
        /** @var \Croute\Model\Table\MenusTable $menus */
        $menus = $this->getTableLocator()->get('Croute.Menus');
        $this->Menus = $menus;
        /** @var \Croute\Model\Table\ItemsTable $items */
        $items = $this->getTableLocator()->get('Croute.Items');
        $this->Items = $items;

        Router::reload();
        $builder = Router::createRouteBuilder('/');
        $builder->setRouteClass(DashedRoute::class);
        $builder->scope('/', function (RouteBuilder $routes): void {
            $routes->fallbacks();
        });
        $builder->prefix('Admin', function (RouteBuilder $routes): void {
            $routes->fallbacks();
        });
    }

    public function tearDown(): void
    {
        I18n::setLocale('en_US');
        Configure::delete('Croute');
        CroutePlugin::loadConfig();
        parent::tearDown();
    }

    protected function menu(string $handle): int
    {
        return $this->Menus->saveOrFail($this->Menus->newEntity(['handle' => $handle, 'name' => $handle]))->id;
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function item(int $menuId, array $data, ?int $parentId = null): int
    {
        return $this->Items->saveOrFail($this->Items->newEntity($data + [
            'menu_id' => $menuId,
            'parent_id' => $parentId,
        ]))->id;
    }

    protected function builder(string $url = '/', mixed $identity = null, ?VisibilityCheckerInterface $checker = null): MenuBuilder
    {
        $request = new ServerRequest(['url' => $url]);
        if ($identity !== null) {
            $request = $request->withAttribute('identity', $identity);
        }

        return new MenuBuilder($request, checker: $checker);
    }

    /**
     * A small main menu: Start, Posts (route), More > About, divider.
     */
    protected function mainMenu(): int
    {
        $main = $this->menu('main');
        $this->item($main, ['type' => 'link', 'title' => 'Start', 'url' => '/']);
        $this->item($main, [
            'type' => 'route', 'title' => 'Posts', 'icon' => 'file-text',
            'route' => ['controller' => 'Posts', 'action' => 'index'],
            'options' => ['description' => 'All posts', 'badge' => 'new'],
        ]);
        $more = $this->item($main, ['type' => 'heading', 'title' => 'More']);
        $this->item($main, ['type' => 'link', 'title' => 'About', 'url' => '/about', 'target' => '_blank'], $more);
        $this->item($main, ['type' => 'divider'], $more);

        return $main;
    }

    public function testBuildsNodes(): void
    {
        $this->mainMenu();

        $nodes = $this->builder()->build('main');

        $this->assertSame(['Start', 'Posts', 'More'], array_column($nodes, 'title'));
        $this->assertSame(['link', 'route', 'heading'], array_column($nodes, 'type'));
        $this->assertSame(['/', '/posts', null], array_column($nodes, 'href'));

        $posts = $nodes[1];
        $this->assertSame('file-text', $posts['icon']);
        $this->assertSame('All posts', $posts['description']);
        $this->assertSame(['badge' => 'new'], $posts['options']);

        $children = $nodes[2]['children'];
        // The trailing divider has nothing to separate and is dropped.
        $this->assertSame(['About'], array_column($children, 'title'));
        $this->assertSame('_blank', $children[0]['target']);

        $this->assertSame([], $this->builder()->build('nope'));
    }

    public function testRoutesDoNotInheritTheCurrentPrefix(): void
    {
        $this->mainMenu();

        $request = (new ServerRequest(['url' => '/admin/users']))->withParam('prefix', 'Admin');
        Router::setRequest($request);

        $this->assertSame('/posts', (new MenuBuilder($request))->build('main')[1]['href']);
    }

    public function testVisibilityRules(): void
    {
        $main = $this->menu('main');
        $this->item($main, ['type' => 'link', 'title' => 'Hidden', 'url' => '/h', 'active' => false]);
        $this->item($main, ['type' => 'link', 'title' => 'Login', 'url' => '/login', 'visibility' => 'guests']);
        $this->item($main, ['type' => 'link', 'title' => 'Account', 'url' => '/account', 'visibility' => 'users']);
        $this->item($main, ['type' => 'link', 'title' => 'Past', 'url' => '/p', 'visible_until' => DateTime::now()->subDays(1)]);
        $this->item($main, ['type' => 'link', 'title' => 'Future', 'url' => '/f', 'visible_from' => DateTime::now()->addDays(1)]);
        $this->item($main, [
            'type' => 'link', 'title' => 'Now', 'url' => '/n',
            'visible_from' => DateTime::now()->subDays(1), 'visible_until' => DateTime::now()->addDays(1),
        ]);
        $this->item($main, ['type' => 'link', 'title' => 'Admins', 'url' => '/x', 'permissions' => ['role' => 'admin']]);

        $this->assertSame(['Login', 'Now', 'Admins'], array_column($this->builder()->build('main'), 'title'));
        $this->assertSame(
            ['Account', 'Now', 'Admins'],
            array_column($this->builder('/', ['id' => 1])->build('main'), 'title'),
        );

        $checker = new class implements VisibilityCheckerInterface {
            public function isVisible(array $item, ?ServerRequest $request): bool
            {
                $role = $item['permissions']['role'] ?? null;

                return $role === null || ($request?->getAttribute('identity')['role'] ?? null) === $role;
            }
        };
        $this->assertSame(['Account', 'Now'], array_column(
            $this->builder('/', ['role' => 'editor'], $checker)->build('main'),
            'title',
        ));
        $this->assertSame(['Account', 'Now', 'Admins'], array_column(
            $this->builder('/', ['role' => 'admin'], $checker)->build('main'),
            'title',
        ));
    }

    public function testHiddenParentHidesChildren(): void
    {
        $main = $this->menu('main');
        $parent = $this->item($main, ['type' => 'heading', 'title' => 'Parent', 'active' => false]);
        $this->item($main, ['type' => 'link', 'title' => 'Child', 'url' => '/c'], $parent);

        $this->assertSame([], $this->builder()->build('main'));
    }

    public function testLeftoverDividersAndEmptyHeadingsGo(): void
    {
        $main = $this->menu('main');
        $this->item($main, ['type' => 'divider']);
        $this->item($main, ['type' => 'link', 'title' => 'A', 'url' => '/a']);
        $this->item($main, ['type' => 'divider']);
        $this->item($main, ['type' => 'link', 'title' => 'Gone', 'url' => '/g', 'active' => false]);
        $this->item($main, ['type' => 'divider']);
        $this->item($main, ['type' => 'link', 'title' => 'B', 'url' => '/b']);
        $this->item($main, ['type' => 'divider']);
        $section = $this->item($main, ['type' => 'heading', 'title' => 'Section']);
        $this->item($main, ['type' => 'link', 'title' => 'Hidden', 'url' => '/h', 'active' => false], $section);
        $this->item($main, ['type' => 'heading', 'title' => 'Plain heading']);

        $nodes = $this->builder()->build('main');

        $this->assertSame(['link', 'divider', 'link', 'divider', 'heading'], array_column($nodes, 'type'));
        $this->assertSame('Plain heading', $nodes[4]['title']);
    }

    public function testActivePath(): void
    {
        $this->mainMenu();

        $nodes = $this->builder('/about')->build('main');
        $this->assertFalse($nodes[0]['active'], 'The start page only matches exactly');
        $this->assertTrue($nodes[2]['active']);
        $this->assertFalse($nodes[2]['current']);
        $this->assertTrue($nodes[2]['children'][0]['current']);

        $trail = $this->builder('/about')->trail('main');
        $this->assertSame(['More', 'About'], array_column($trail, 'title'));
        $this->assertArrayNotHasKey('children', $trail[0]);

        $nodes = $this->builder('/posts/view/3')->build('main');
        $this->assertTrue($nodes[1]['active'], 'A sub page keeps its section active');
        $this->assertFalse($nodes[1]['current']);

        $this->assertTrue($this->builder('/')->build('main')[0]['current']);
        $this->assertSame([], $this->builder('/elsewhere')->trail('main'));
    }

    public function testSources(): void
    {
        Configure::write('Croute.sources.categories', [
            'label' => 'Categories', 'table' => 'Categories', 'title' => 'name', 'url' => '/category/{slug}',
            'conditions' => ['active' => true], 'order' => ['position' => 'ASC'], 'tree' => true,
            'filterable' => ['featured'],
        ]);
        $main = $this->menu('main');
        $this->item($main, ['type' => 'source', 'title' => 'Categories', 'source' => 'categories']);
        $this->item($main, ['type' => 'source', 'source' => 'categories', 'source_options' => ['filter' => ['featured' => true], 'depth' => 1]]);
        $this->item($main, ['type' => 'source', 'title' => 'Gone', 'source' => 'removed']);

        $nodes = $this->builder('/category/sport')->build('main');

        $this->assertSame(['Categories', 'News', 'Gone'], array_column($nodes, 'title'));
        $this->assertSame('group', $nodes[0]['type']);
        $this->assertSame(['Tech', 'News'], array_column($nodes[0]['children'], 'title'));
        $this->assertSame('/category/sport', $nodes[0]['children'][1]['children'][0]['href']);
        $this->assertTrue($nodes[0]['active']);
        $this->assertTrue($nodes[0]['children'][1]['children'][0]['current']);
        $this->assertSame([], $nodes[1]['children'], 'depth 1');
        $this->assertSame([], $nodes[2]['children'], 'Unknown sources insert nothing');
    }

    public function testEmbeddedMenusAndLoops(): void
    {
        $main = $this->menu('main');
        $legal = $this->menu('legal');
        $this->item($main, ['type' => 'link', 'title' => 'Start', 'url' => '/']);
        $this->item($main, ['type' => 'menu', 'included_menu_id' => $legal]);
        $this->item($main, ['type' => 'menu', 'title' => 'Legal', 'included_menu_id' => $legal]);
        $this->item($legal, ['type' => 'link', 'title' => 'Imprint', 'url' => '/imprint']);
        $this->item($legal, ['type' => 'menu', 'title' => 'Back', 'included_menu_id' => $main]);

        $nodes = $this->builder()->build('main');

        $this->assertSame(['Start', 'Imprint', 'Back', 'Legal'], array_column($nodes, 'title'));
        $this->assertSame([], $nodes[2]['children'], 'A menu never embeds itself again');
        $this->assertSame(['Imprint', 'Back'], array_column($nodes[3]['children'], 'title'));
    }

    public function testMissingRoutesAreDropped(): void
    {
        $main = $this->menu('main');
        $this->item($main, ['type' => 'route', 'title' => 'Ghost', 'route' => ['plugin' => 'Ghost', 'controller' => 'X', 'action' => 'index']]);
        $parent = $this->item($main, ['type' => 'route', 'title' => 'Parent', 'route' => ['plugin' => 'Ghost', 'controller' => 'X', 'action' => 'index']]);
        $this->item($main, ['type' => 'link', 'title' => 'Child', 'url' => '/child'], $parent);

        $nodes = $this->builder()->build('main');

        $this->assertSame(['Parent'], array_column($nodes, 'title'));
        $this->assertNull($nodes[0]['href']);
    }

    /**
     * A stored route follows the prefix its plugin announces now; the
     * checker sees it too.
     */
    public function testStoredRoutesFollowAnnouncedPrefixes(): void
    {
        Router::createRouteBuilder('/')->scope('/admin/shop', ['plugin' => 'Shop', 'prefix' => 'Admin'], function (RouteBuilder $routes): void {
            $routes->setRouteClass(DashedRoute::class);
            $routes->fallbacks();
        });
        Configure::write('Croute.discovery.prefixes', ['Shop' => ['Manage' => 'Admin']]);
        $main = $this->menu('main');
        $this->item($main, [
            'type' => 'route', 'title' => 'Products',
            'route' => ['plugin' => 'Shop', 'prefix' => 'Manage', 'controller' => 'Products', 'action' => 'index'],
        ]);
        $checker = new class implements VisibilityCheckerInterface {
            /**
             * @var list<mixed>
             */
            public array $prefixes = [];

            public function isVisible(array $item, ?ServerRequest $request): bool
            {
                $this->prefixes[] = $item['route']['prefix'] ?? null;

                return true;
            }
        };

        $nodes = $this->builder(checker: $checker)->build('main');

        $this->assertSame('/admin/shop/products', $nodes[0]['href']);
        $this->assertSame(['Admin'], $checker->prefixes);
        $this->assertSame('Shop.Admin/Products::index', ItemForm::routeKey(['plugin' => 'Shop', 'prefix' => 'Manage', 'controller' => 'Products', 'action' => 'index']));
    }

    public function testAutomaticMenus(): void
    {
        $nodes = $this->builder('/admin/dashboard')->build('auto:admin');

        $this->assertSame(['Dashboard', 'Content'], array_column($nodes, 'title'));
        $this->assertSame('/admin/dashboard', $nodes[0]['href']);
        $this->assertTrue($nodes[0]['current']);
        $this->assertSame('/posts/add', $nodes[1]['children'][1]['href']);

        $main = $this->menu('main');
        $this->item($main, ['type' => 'source', 'title' => 'Admin', 'source' => 'automatic', 'source_options' => ['menu' => 'admin']]);
        $this->assertSame(['Dashboard', 'Content'], array_column($this->builder()->build('main')[0]['children'], 'title'));
    }

    public function testGeneratedEntriesAskTheChecker(): void
    {
        $asked = [];
        $checker = new class ($asked) implements VisibilityCheckerInterface {
            /**
             * @param list<array<string, mixed>> $asked
             */
            public function __construct(public array &$asked)
            {
            }

            public function isVisible(array $item, ?ServerRequest $request): bool
            {
                if (!empty($item['generated'])) {
                    $this->asked[] = $item;
                }

                return ($item['route']['action'] ?? null) !== 'add';
            }
        };

        $nodes = $this->builder('/', null, $checker)->build('auto:admin');
        $this->assertSame(['Dashboard', 'Content'], array_column($nodes, 'title'));
        $this->assertNotContains('/posts/add', array_column($nodes[1]['children'], 'href'));
        $this->assertSame('route', $checker->asked[0]['type']);
        $this->assertNull($checker->asked[0]['id']);

        $main = $this->menu('main');
        $this->item($main, ['type' => 'source', 'title' => 'Admin', 'source' => 'automatic', 'source_options' => ['menu' => 'admin']]);
        $children = $this->builder('/', null, $checker)->build('main')[0]['children'];
        $this->assertNotContains('/posts/add', array_column($children[1]['children'], 'href'));
    }

    public function testTranslatedAndCached(): void
    {
        $main = $this->mainMenu();
        $start = $this->Items->find()->where(['title' => 'Start'])->firstOrFail();
        $start->translation('de_DE')->patch(['title' => 'Startseite'], ['guard' => false]);
        $this->Items->saveOrFail($start);

        I18n::setLocale('de_DE');
        $this->assertSame('Startseite', $this->builder()->build('main')[0]['title']);
        I18n::setLocale('en_US');
        $this->assertSame('Start', $this->builder()->build('main')[0]['title']);

        $this->Items->getConnection()->update('croute_items', ['title' => 'Changed behind the back'], ['id' => $start->id]);
        $this->assertSame('Start', $this->builder()->build('main')[0]['title'], 'Served from the cache');

        $posts = $this->Items->find()->where(['title' => 'Posts', 'menu_id' => $main])->firstOrFail();
        $posts->set('title', 'Articles');
        $this->Items->saveOrFail($posts);
        $this->assertSame(
            ['Changed behind the back', 'Articles'],
            array_slice(array_column($this->builder()->build('main'), 'title'), 0, 2),
            'Saving retires the cache',
        );
    }
}
