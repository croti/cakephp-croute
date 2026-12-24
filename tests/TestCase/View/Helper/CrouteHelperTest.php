<?php
declare(strict_types=1);

namespace Croute\Test\TestCase\View\Helper;

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Database\Exception\DatabaseException;
use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Cake\TestSuite\TestCase;
use Cake\View\View;
use Croute\CroutePlugin;
use Croute\Integration\CronyxMenuProvider;
use Croute\View\Helper\CrouteHelper;

class CrouteHelperTest extends TestCase
{
    protected array $fixtures = [
        'plugin.Croute.Menus',
        'plugin.Croute.Items',
        'plugin.Croute.ItemsTranslations',
    ];

    public function setUp(): void
    {
        parent::setUp();
        Cache::clear('_croute_');
        Router::reload();
        Router::createRouteBuilder('/')->connect('/{controller}/{action}/*');

        $menus = $this->getTableLocator()->get('Croute.Menus');
        $items = $this->getTableLocator()->get('Croute.Items');
        $main = $menus->saveOrFail($menus->newEntity(['handle' => 'main', 'name' => 'Main']))->get('id');
        $items->saveOrFail($items->newEntity(['menu_id' => $main, 'type' => 'link', 'title' => 'Start', 'url' => '/']));
        $more = $items->saveOrFail($items->newEntity(['menu_id' => $main, 'type' => 'heading', 'title' => 'More']))->get('id');
        $items->saveOrFail($items->newEntity([
            'menu_id' => $main, 'parent_id' => $more, 'type' => 'link', 'title' => 'About <us>', 'url' => '/about',
            'icon' => 'info-circle', 'options' => ['badge' => 'new', 'tone' => 'success', 'description' => 'Who we are'],
        ]));
        $items->saveOrFail($items->newEntity(['menu_id' => $main, 'parent_id' => $more, 'type' => 'divider']));
        $items->saveOrFail($items->newEntity([
            'menu_id' => $main, 'parent_id' => $more, 'type' => 'link', 'title' => 'Docs', 'url' => 'https://book.cakephp.org',
            'target' => '_blank',
        ]));
    }

    public function tearDown(): void
    {
        Configure::delete('Croute');
        CroutePlugin::loadConfig();
        parent::tearDown();
    }

    protected function view(string $url = '/'): View
    {
        $request = new ServerRequest(['url' => $url]);
        Router::setRequest($request);

        return new View($request);
    }

    public function testRender(): void
    {
        $html = (new CrouteHelper($this->view('/about')))->render('main');

        $this->assertStringStartsWith('<ul class="croute-menu nav flex-column">', $html);
        $this->assertStringContainsString('<span class="croute-heading">More</span>', $html);
        $this->assertStringContainsString('<li class="croute-item active current">', $html);
        $this->assertStringContainsString('href="/about" aria-current="page"', $html);
        $this->assertStringContainsString('About &lt;us&gt;', $html);
        $this->assertStringContainsString('<li class="croute-divider" role="separator"><hr></li>', $html);
        $this->assertStringContainsString('target="_blank" rel="noopener"', $html);

        $flat = (new CrouteHelper($this->view()))->render('main', ['depth' => 1]);
        $this->assertStringNotContainsString('About', $flat);
        $this->assertSame('', (new CrouteHelper($this->view()))->render('nope'));
    }

    /**
     * A deeper menu: Shop (mega) > Clothes > Shirts > Polo, Shop > Sale.
     *
     * @return array<string, int>
     */
    protected function deepMenu(array $megaOptions = ['mega' => true, 'columns' => 3]): array
    {
        $menus = $this->getTableLocator()->get('Croute.Menus');
        $items = $this->getTableLocator()->get('Croute.Items');
        $menu = $menus->saveOrFail($menus->newEntity(['handle' => 'shop', 'name' => 'Shop']))->get('id');
        $add = function (string $title, ?int $parent, array $extra = []) use ($items, $menu): int {
            return $items->saveOrFail($items->newEntity([
                'menu_id' => $menu, 'parent_id' => $parent, 'type' => 'link', 'title' => $title,
                'url' => '/' . strtolower($title),
            ] + $extra))->get('id');
        };
        $ids = [];
        $ids['Home'] = $add('Home', null);
        $ids['Shop'] = $add('Shop', null, ['options' => $megaOptions]);
        $ids['Clothes'] = $add('Clothes', $ids['Shop']);
        $ids['Shirts'] = $add('Shirts', $ids['Clothes'], ['icon' => 'tag', 'options' => ['description' => 'All shirts']]);
        $ids['Polo'] = $add('Polo', $ids['Shirts']);
        $ids['Shoes'] = $add('Shoes', $ids['Clothes']);
        $ids['Sale'] = $add('Sale', $ids['Shop'], ['options' => ['badge' => '-20%', 'badgeVariant' => 'danger']]);
        $ids['Outlet'] = $add('Outlet', $ids['Shop']);

        return $ids;
    }

    public function testBranch(): void
    {
        $this->deepMenu();
        $helper = new CrouteHelper($this->view('/polo'));

        $this->assertSame(['Home', 'Shop'], array_column($helper->branch('shop'), 'title'));
        $this->assertSame(['Clothes', 'Sale', 'Outlet'], array_column($helper->branch('shop', 2), 'title'));
        $this->assertSame(['Shirts', 'Shoes'], array_column($helper->branch('shop', 3), 'title'));
        $this->assertSame(['Polo'], array_column($helper->branch('shop', 4), 'title'));
        $this->assertSame([], $helper->branch('shop', 5), 'The current page has no children');

        $this->assertSame([], (new CrouteHelper($this->view('/home')))->branch('shop', 2), 'Nothing active below Home');
    }

    public function testRenderFromTo(): void
    {
        $this->deepMenu();
        $helper = new CrouteHelper($this->view('/polo'));

        $top = $helper->render('shop', ['to' => 1]);
        $this->assertStringContainsString('>Shop</a>', $top);
        $this->assertStringNotContainsString('Clothes', $top);

        $sub = $helper->render('shop', ['from' => 2, 'to' => 3]);
        $this->assertStringStartsWith('<ul class="croute-menu nav flex-column">', $sub);
        $this->assertStringNotContainsString('>Shop<', $sub);
        $this->assertStringContainsString('>Clothes</a>', $sub);
        $this->assertStringContainsString(' Shirts</a>', $sub);
        $this->assertStringContainsString('>Outlet</a>', $sub);
        $this->assertStringNotContainsString('Polo', $sub);

        $this->assertSame($sub, $helper->render('shop', ['from' => 2, 'depth' => 2]), 'depth counts from `from`');
        $this->assertSame($sub, $helper->render('shop', ['from' => 2, 'depth' => 5, 'to' => 3]), 'the smaller limit wins');
        $this->assertSame('', $helper->render('shop', ['from' => 3, 'to' => 2]));
        $this->assertSame('', (new CrouteHelper($this->view('/home')))->render('shop', ['from' => 2]));
        $this->assertStringContainsString('>Polo</a>', $helper->render('shop', ['from' => 4]));
    }

    public function testRenderExpandActive(): void
    {
        $this->deepMenu();
        $all = (new CrouteHelper($this->view('/sale')))->render('shop');
        $this->assertStringContainsString('Polo', $all);

        $active = (new CrouteHelper($this->view('/sale')))->render('shop', ['expand' => 'active']);
        $this->assertStringContainsString('>Sale</a>', $active, 'The active branch opens');
        $this->assertStringContainsString('>Clothes</a>', $active);
        $this->assertStringNotContainsString('Shirts', $active, 'Branches beside the path stay closed');

        $home = (new CrouteHelper($this->view('/home')))->render('shop', ['expand' => 'active']);
        $this->assertStringContainsString('>Shop</a>', $home, 'The first level is always complete');
        $this->assertStringNotContainsString('Clothes', $home);
    }

    public function testNavbar(): void
    {
        $view = $this->view('/about');
        $html = (new CrouteHelper($view))->navbar('main');

        $this->assertStringStartsWith('<ul class="croute-navbar navbar-nav">', $html);
        $this->assertStringContainsString('<li class="nav-item croute-item"><a class="nav-link" href="/">Start</a></li>', $html);
        $this->assertStringContainsString('<li class="nav-item croute-item active dropdown">', $html);
        $this->assertStringContainsString(
            '<button type="button" class="nav-link dropdown-toggle active" data-bs-toggle="dropdown" aria-expanded="false">More</button>',
            $html,
        );
        $this->assertStringContainsString('<ul class="dropdown-menu">', $html);
        $this->assertStringContainsString(
            '<a class="dropdown-item active" href="/about" aria-current="page"><i class="bi bi-info-circle" aria-hidden="true"></i> About &lt;us&gt; '
            . '<span class="badge bg-primary-subtle text-primary-emphasis">new</span></a>',
            $html,
        );
        $this->assertStringContainsString('<li><hr class="dropdown-divider"></li>', $html);
        $this->assertStringContainsString('croute.css', (string)$view->fetch('css'));

        $flat = (new CrouteHelper($this->view()))->navbar('main', ['to' => 1, 'assets' => false, 'class' => 'navbar-nav me-auto']);
        $this->assertStringStartsWith('<ul class="navbar-nav me-auto">', $flat);
        $this->assertStringNotContainsString('dropdown', $flat);
        $this->assertStringContainsString('<span class="nav-link croute-heading">More</span>', $flat);
        $this->assertSame('', (new CrouteHelper($this->view()))->navbar('nope'));
    }

    public function testNavbarDropdownLevels(): void
    {
        $this->deepMenu([]);
        $html = (new CrouteHelper($this->view('/polo')))->navbar('shop', ['assets' => false]);

        $this->assertStringNotContainsString('croute-mega', $html);
        $this->assertStringContainsString('<li><a class="dropdown-item active" href="/shop">Shop</a></li><li><hr class="dropdown-divider"></li>', $html, 'A parent link comes first');
        $this->assertStringContainsString('<a class="dropdown-item croute-level croute-level-1 active" href="/shirts">', $html);
        $this->assertStringNotContainsString('Polo', $html, 'Level 4 is beyond the default `to`');
        $this->assertStringContainsString('href="/polo"', (new CrouteHelper($this->view('/polo')))->navbar('shop', ['to' => null]));
    }

    public function testMegaMenu(): void
    {
        $this->deepMenu();
        $html = (new CrouteHelper($this->view('/polo')))->navbar('shop', ['assets' => false]);

        $this->assertStringContainsString('<li class="nav-item croute-item active dropdown croute-mega-item position-static">', $html);
        $this->assertStringContainsString('data-bs-auto-close="outside"', $html);
        $this->assertStringContainsString('<div class="dropdown-menu croute-mega">', $html);
        $this->assertStringContainsString('row row-cols-1 g-3 row-cols-md-2 row-cols-lg-3', $html);
        $this->assertStringContainsString('croute-mega-overview', $html, 'The top item links to itself');
        // Clothes is a column; Sale and Outlet share one without heading.
        $this->assertStringContainsString('<p class="croute-mega-heading">', $html);
        $this->assertStringContainsString('<a class="active" href="/clothes">Clothes</a>', $html);
        $this->assertSame(1, substr_count($html, 'croute-mega-heading'));
        $this->assertStringContainsString(
            '<i class="bi bi-tag croute-mega-icon" aria-hidden="true"></i><span class="croute-mega-text"><span class="croute-mega-title">Shirts</span>'
            . '<span class="croute-mega-description">All shirts</span></span>',
            $html,
        );
        $this->assertStringContainsString('Sale <span class="badge bg-danger-subtle text-danger-emphasis">-20%</span>', $html);
        $this->assertStringNotContainsString('Polo', $html, 'Level 4 only with a larger `to`');
        $deep = (new CrouteHelper($this->view('/polo')))->navbar('shop', ['assets' => false, 'to' => 4]);
        $deep = (string)preg_replace('/>\s+</', '><', $deep);
        $this->assertStringContainsString('<ul class="list-unstyled croute-mega-sub"><li><a class="dropdown-item active" href="/polo" aria-current="page">Polo</a></li></ul>', $deep);

        $columns = CrouteHelper::megaColumns((new CrouteHelper($this->view('/polo')))->menu('shop')[1]);
        $this->assertSame(['Clothes', null], array_map(fn($column) => $column['heading']['title'] ?? null, $columns));
        $this->assertSame(['Sale', 'Outlet'], array_column($columns[1]['items'], 'title'));
    }

    public function testMegaMenuFullWidth(): void
    {
        $this->deepMenu(['mega' => true, 'megaWidth' => 'full']);
        $html = (new CrouteHelper($this->view('/home')))->navbar('shop', ['assets' => false]);

        $this->assertStringContainsString('<li class="nav-item croute-item dropdown croute-mega-item position-static">', $html);
        $this->assertStringContainsString('<div class="dropdown-menu croute-mega croute-mega-full">', $html);
        $this->assertStringContainsString('row row-cols-1 g-3 row-cols-md-2"', $html, 'Two columns found, none configured');
    }

    public function testMegaMenuTeaser(): void
    {
        $ids = $this->deepMenu();
        $items = $this->getTableLocator()->get('Croute.Items');
        $items->saveOrFail($items->newEntity([
            'menu_id' => $items->get($ids['Shop'])->menu_id, 'parent_id' => $ids['Shop'], 'type' => 'link',
            'title' => 'Summer', 'url' => '/summer',
            'options' => ['teaser' => true, 'image' => 'img/summer.jpg', 'description' => 'New <colours>'],
        ]));
        $request = new ServerRequest(['url' => '/home', 'base' => '/app', 'webroot' => '/app/']);
        Router::setRequest($request);
        $helper = new CrouteHelper(new View($request));
        $html = (string)preg_replace('/>\s+</', '><', $helper->navbar('shop', ['assets' => false]));

        $this->assertStringContainsString('<div class="dropdown-menu croute-mega croute-mega-has-teaser">', $html);
        $this->assertStringContainsString(
            '<aside class="croute-mega-teaser"><a class="dropdown-item croute-mega-teaser-card" href="/app/summer">'
            . '<img class="croute-mega-teaser-image" src="/app/img/summer.jpg" alt="" loading="lazy">'
            . '<span class="croute-mega-teaser-body"><span class="croute-mega-teaser-title">Summer</span>'
            . '<span class="croute-mega-teaser-text">New &lt;colours&gt;</span></span></a></aside>',
            $html,
        );
        $this->assertSame(1, substr_count($html, 'Summer</span>'), 'The teaser is not a column link');

        $shop = $helper->menu('shop')[1];
        $this->assertSame('Summer', CrouteHelper::megaTeaser($shop)['title'] ?? null);
        $this->assertSame(['Sale', 'Outlet'], array_column(CrouteHelper::megaColumns($shop)[1]['items'], 'title'));
        $this->assertNull(CrouteHelper::megaTeaser($helper->menu('shop')[0]));

        $this->assertSame('https://cdn.example.org/a.jpg', $helper->image(['options' => ['image' => 'https://cdn.example.org/a.jpg']]));
        $this->assertNull($helper->image(['options' => ['image' => 'javascript:alert(1)']]));
        $this->assertNull($helper->image(['options' => []]));
    }

    public function testCrumbs(): void
    {
        $view = $this->view('/about');
        $helper = new CrouteHelper($view);
        $helper->crumbs('main');

        $crumbs = $view->Breadcrumbs->getCrumbs();
        // Escaped: the Breadcrumbs helper puts titles in as they are.
        $this->assertSame(['More', 'About &lt;us&gt;'], array_column($crumbs, 'title'));
        $this->assertNull($crumbs[1]['url'], 'The current page is not linked');
        $html = $view->Breadcrumbs->render();
        $this->assertStringContainsString('About &lt;us&gt;', $html);
        $this->assertStringNotContainsString('<us>', $html);
    }

    public function testUnsafeUrlsFromTheDatabaseAreNotLinked(): void
    {
        $items = $this->getTableLocator()->get('Croute.Items');
        $menuId = $this->getTableLocator()->get('Croute.Menus')->find()->where(['handle' => 'main'])->firstOrFail()->get('id');
        // An old row from before the filter knew tabs.
        $items->saveOrFail($items->newEntity([
            'menu_id' => $menuId, 'type' => 'link', 'title' => 'Trap', 'url' => "java\tscript:alert(1)",
        ], ['validate' => false]));

        $html = (new CrouteHelper($this->view()))->render('main');

        $this->assertStringContainsString('Trap', $html);
        $this->assertStringNotContainsString('script:alert', $html);
    }

    public function testCrumbUrlsLoseTheBase(): void
    {
        $request = new ServerRequest(['url' => '/about', 'base' => '/app', 'webroot' => '/app/']);
        Router::setRequest($request);
        $helper = new class (new View($request)) extends CrouteHelper {
            public function strip(?string $href): ?string
            {
                return $this->unbased($href);
            }
        };

        $this->assertSame('/blog', $helper->strip('/app/blog'));
        $this->assertSame('/', $helper->strip('/app'));
        $this->assertSame('/application', $helper->strip('/application'));
        $this->assertSame('https://example.org/app/x', $helper->strip('https://example.org/app/x'));
        $this->assertNull($helper->strip(null));
    }

    public function testCronyxProvider(): void
    {
        $provider = new CronyxMenuProvider(['frontend' => 'main', 'footer' => 'missing']);
        $view = $this->view('/about');

        $items = $provider('frontend', $view);
        $this->assertNotNull($items);
        $this->assertSame(['Start', 'More'], array_column($items, 'label'));
        $this->assertSame('/', $items[0]['href']);
        $this->assertFalse($items[0]['active']);
        $this->assertTrue($items[1]['active']);
        $this->assertFalse($items[1]['header'], 'A heading with children is a dropdown');

        $about = $items[1]['children'][0];
        $this->assertSame('/about', $about['href']);
        $this->assertSame('info-circle', $about['icon']);
        $this->assertSame('Who we are', $about['description']);
        $this->assertSame('new', $about['badge']);
        $this->assertSame('success', $about['tone']);
        $this->assertSame(['divider' => true], $items[1]['children'][1]);
        $this->assertFalse($items[1]['mega']);
        $this->assertNull($items[1]['columns']);
        $this->assertFalse($about['teaser']);
        $this->assertNull($about['image']);

        $this->assertNull($provider('footer', $view), 'Empty menus keep the configured one');
        $this->assertNull($provider('admin', $view), 'Unmapped menus too');
    }

    public function testProviderSurvivesMissingTables(): void
    {
        $provider = new class (['frontend' => 'main']) extends CronyxMenuProvider {
            public function __invoke(string $menu, View $view): ?array
            {
                try {
                    throw new DatabaseException('no such table: croute_menus');
                } catch (DatabaseException) {
                    return null;
                }
            }
        };

        $this->assertNull($provider('frontend', $this->view()));
    }
}
