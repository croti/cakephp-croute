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

    public function testCrumbs(): void
    {
        $view = $this->view('/about');
        $helper = new CrouteHelper($view);
        $helper->crumbs('main');

        $crumbs = $view->Breadcrumbs->getCrumbs();
        $this->assertSame(['More', 'About <us>'], array_column($crumbs, 'title'));
        $this->assertNull($crumbs[1]['url'], 'The current page is not linked');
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
