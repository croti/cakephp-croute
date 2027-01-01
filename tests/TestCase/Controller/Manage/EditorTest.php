<?php
declare(strict_types=1);

namespace Croute\Test\TestCase\Controller\Manage;

use Cake\Core\Configure;
use Cake\Http\Exception\MethodNotAllowedException;
use Cake\I18n\I18n;
use Cake\Routing\Exception\MissingRouteException;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Croute\Controller\Manage\MenusController;
use Croute\CroutePlugin;
use Croute\Model\Entity\Item;
use Croute\Model\Table\ItemsTable;
use Croute\Model\Table\MenusTable;

/**
 * The menu editor below /admin/croute.
 */
class EditorTest extends TestCase
{
    use IntegrationTestTrait;

    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Croute.Menus',
        'plugin.Croute.Items',
        'plugin.Croute.ItemsTranslations',
    ];

    protected MenusTable $Menus;

    protected ItemsTable $Items;

    protected int $menuId;

    /**
     * @var array<string, int>
     */
    protected array $ids = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->disableErrorHandlerMiddleware();
        Configure::write('Croute.locales', ['en_US', 'de_DE']);
        $this->getTableLocator()->clear();
        /** @var \Croute\Model\Table\MenusTable $menus */
        $menus = $this->getTableLocator()->get('Croute.Menus');
        $this->Menus = $menus;
        /** @var \Croute\Model\Table\ItemsTable $items */
        $items = $this->getTableLocator()->get('Croute.Items');
        $this->Items = $items;

        $this->menuId = (int)$this->Menus->saveOrFail($this->Menus->newEntity(['handle' => 'main', 'name' => 'Main']))->id;
        foreach (['Home' => null, 'Blog' => null, 'News' => 'Blog', 'Contact' => null] as $title => $parent) {
            $this->ids[$title] = (int)$this->Items->saveOrFail($this->Items->newEntity([
                'menu_id' => $this->menuId,
                'parent_id' => $parent === null ? null : $this->ids[$parent],
                'type' => 'link',
                'title' => $title,
                'url' => '/' . strtolower($title),
            ]))->id;
        }
    }

    public function testEditorAtAnotherPath(): void
    {
        Configure::write('Croute.editor.path', '/backend/menus');

        $this->get('/backend/menus');

        $this->assertResponseOk();
        $this->assertResponseContains('/backend/menus/menus/view/' . $this->menuId);
    }

    /**
     * `Croute.editor.prefix`: the request carries it, the controllers and
     * templates stay in Manage, a null path follows the prefix.
     */
    public function testEditorUnderOtherPrefix(): void
    {
        $this->assertSame('Manage', CroutePlugin::prefix());
        Configure::write('Croute.editor.prefix', 'admin/site_tools');
        Configure::write('Croute.editor.path', null);
        $this->assertSame('Admin/SiteTools', CroutePlugin::prefix());
        $this->assertSame('/admin/site-tools/croute', CroutePlugin::path());
        $this->assertSame(
            ['prefix' => 'Admin/SiteTools', 'plugin' => 'Croute', 'controller' => 'Menus'],
            CroutePlugin::url(['controller' => 'Menus']),
        );

        $this->get('/admin/site-tools/croute/menus/view/' . $this->menuId);

        $this->assertResponseOk();
        $this->assertSame('Admin/SiteTools', $this->_controller?->getRequest()->getParam('prefix'));
        $this->assertInstanceOf(MenusController::class, $this->_controller);
        $this->assertResponseContains('/admin/site-tools/croute/items/move/__ID__');
    }

    public function testEditorWithoutArea(): void
    {
        Configure::write('Croute.editor.path', '/croute');

        $this->get('/croute/menus/view/' . $this->menuId);

        $this->assertResponseOk();
        $this->assertResponseContains('/croute/items/move/__ID__');
    }

    public function testNoRoutesWithoutPath(): void
    {
        Configure::write('Croute.editor.path', false);
        $this->expectException(MissingRouteException::class);

        $this->get('/admin/croute');
    }

    public function testOlderAdminConfigIsRead(): void
    {
        $saved = Configure::read('Croute');
        Configure::write('Croute', ['admin' => ['prefix' => 'Backend', 'useBlocks' => true]]);
        CroutePlugin::loadConfig();
        $editor = Configure::read('Croute.editor');
        Configure::write('Croute', $saved);

        $this->assertSame('/backend/croute', $editor['path']);
        $this->assertSame('Backend', $editor['prefix']);
        $this->assertTrue($editor['useBlocks']);
    }

    public function tearDown(): void
    {
        Configure::delete('Croute');
        CroutePlugin::loadConfig();
        I18n::setLocale('en_US');
        parent::tearDown();
    }

    /**
     * Titles of one level, in order.
     *
     * @return array<string>
     */
    protected function titles(?int $parentId = null): array
    {
        return $this->Items->find()
            ->where(['menu_id' => $this->menuId, 'parent_id' . ($parentId === null ? ' IS' : '') => $parentId])
            ->orderBy(['lft' => 'ASC'])
            ->all()
            ->extract('title')
            ->toList();
    }

    public function testMenuList(): void
    {
        $this->get('/admin/croute');

        $this->assertResponseOk();
        $this->assertResponseContains('<title>Menus</title>');
        $this->assertResponseContains('Main');
        $this->assertResponseContains('<code>main</code>');
    }

    public function testAddMenu(): void
    {
        $this->post('/admin/croute/menus/add', ['handle' => 'footer', 'name' => 'Footer', 'id' => 99]);

        $menu = $this->Menus->find('handle', handle: 'footer')->firstOrFail();
        $this->assertNotSame(99, $menu->id, 'Only the form fields are taken');
        $this->assertRedirect('/admin/croute/menus/view/' . $menu->id);
    }

    public function testAddMenuValidation(): void
    {
        $this->post('/admin/croute/menus/add', ['handle' => 'Main Menu!', 'name' => 'Main']);

        $this->assertResponseOk();
        $this->assertResponseContains('could not be saved');
        $this->assertSame(1, $this->Menus->find()->count());
    }

    public function testTree(): void
    {
        $this->get('/admin/croute/menus/view/' . $this->menuId);

        $this->assertResponseOk();
        $this->assertResponseContains('<title>Main</title>');
        $this->assertResponseContains('data-croute-tree');
        $this->assertResponseContains('/admin/croute/items/move/__ID__');
        $this->assertResponseContains('id="item-' . $this->ids['News'] . '"');
        $this->assertResponseContains('data-parent="' . $this->ids['Blog'] . '"');
    }

    public function testButtonsWorkWithoutInlineScripts(): void
    {
        $this->get('/admin/croute/menus/view/' . $this->menuId);

        $this->assertResponseOk();
        $body = (string)$this->_response->getBody();
        // real forms instead of postLink(): no onclick, no inline script
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+=/i', $body);
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\bsrc=)[^>]*>/', $body);
        $this->assertResponseContains(
            '<form method="post" accept-charset="utf-8" class="croute-post-form" '
            . 'data-croute-confirm="Delete &quot;News&quot;?" action="/admin/croute/items/delete/' . $this->ids['News'] . '">',
        );
        $this->assertResponseContains('data-croute-confirm="Delete &quot;Blog&quot; and the items below it?"');
        $this->assertMatchesRegularExpression(
            '#<form method="post" accept-charset="utf-8" class="croute-post-form" action="/admin/croute/items/move/'
            . $this->ids['Home'] . '">.*?name="position" value="1".*?</form>#s',
            $body,
        );
        $this->assertResponseContains('<button type="submit" class="btn btn-sm btn-link" title="Move down">');
        // the icon is HTML, not escaped text
        $this->assertResponseContains('title="Delete"><i class="bi bi-trash" aria-hidden="true"></i>');
        $this->assertResponseContains('<i class="bi bi-arrow-down" aria-hidden="true"></i>');
        $this->assertResponseNotContains('&lt;i class=&quot;bi');
        // the buttons sit inside those forms: the stylesheet must not hide them
        $css = (string)file_get_contents(dirname(__DIR__, 4) . '/webroot/css/croute-admin.css');
        $this->assertDoesNotMatchRegularExpression('/\.croute-tree-actions\s+form\s*\{[^}]*display:\s*none/', $css);

        $this->get('/admin/croute');
        $this->assertResponseContains('data-croute-confirm="Delete the menu &quot;Main&quot; with all its items?"');
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+=/i', (string)$this->_response->getBody());
    }

    public function testMenuNamesAreEscapedInTheBreadcrumbs(): void
    {
        $this->Menus->updateAll(['name' => '<svg onload=alert(1)>'], ['id' => $this->menuId]);

        foreach (['/admin/croute/menus/view/', '/admin/croute/menus/edit/', '/admin/croute/items/add/'] as $url) {
            $this->get($url . $this->menuId);
            $this->assertResponseOk($url);
            $this->assertResponseNotContains('<svg onload', $url);
            $this->assertResponseContains('&lt;svg onload=alert(1)&gt;', $url);
        }
    }

    public function testAddLinkWithTranslation(): void
    {
        $this->post('/admin/croute/items/add/' . $this->menuId, [
            'type' => 'link',
            'parent_id' => $this->ids['Blog'],
            'title' => 'Archive',
            'url' => '/archive',
            'route_target' => 'Posts::index',
            'options' => ['badge' => ' new ', 'tone' => '', 'unknown' => 'x'],
            '_translations' => ['de_DE' => ['title' => 'Archiv', 'url' => '/archiv']],
            'active' => '1',
            'visibility' => 'all',
        ]);

        $this->assertRedirect('/admin/croute/menus/view/' . $this->menuId);
        $item = $this->Items->find('translations')->where(['Items.title' => 'Archive'])->firstOrFail();
        $this->assertSame($this->ids['Blog'], $item->parent_id);
        $this->assertNull($item->route, 'A link keeps no route');
        $this->assertSame(['badge' => 'new'], $item->options);
        $this->assertSame('Archiv', $item->_translations['de_DE']->title);
        $this->assertSame('/archiv', $item->_translations['de_DE']->url);
    }

    public function testMegaMenuOptions(): void
    {
        $this->get('/admin/croute/items/edit/' . $this->ids['Blog']);
        $this->assertResponseOk();
        $this->assertResponseContains('name="options[mega]"');
        $this->assertResponseContains('name="options[columns]"');
        $this->assertResponseContains('name="options[megaWidth]"');

        $data = [
            'type' => 'heading',
            'title' => 'Products',
            'options' => ['mega' => '1', 'columns' => '3', 'megaWidth' => 'full'],
            'active' => '1',
            'visibility' => 'all',
        ];
        $this->post('/admin/croute/items/add/' . $this->menuId, $data);
        $item = $this->Items->find()->where(['title' => 'Products'])->firstOrFail();
        $this->assertSame(['columns' => 3, 'megaWidth' => 'full', 'mega' => true], $item->options);

        $data['title'] = 'Odd';
        $data['options'] = ['mega' => '1', 'columns' => '7', 'megaWidth' => 'huge'];
        $this->post('/admin/croute/items/add/' . $this->menuId, $data);
        $item = $this->Items->find()->where(['title' => 'Odd'])->firstOrFail();
        $this->assertSame(['mega' => true], $item->options, 'Unknown values are dropped');

        $data['title'] = 'Plain';
        $data['options'] = ['mega' => '0', 'columns' => '3', 'megaWidth' => 'full'];
        $this->post('/admin/croute/items/add/' . $this->menuId, $data);
        $item = $this->Items->find()->where(['title' => 'Plain'])->firstOrFail();
        $this->assertNull($item->options, 'Without mega menu no mega options');
    }

    public function testTeaserOptions(): void
    {
        $this->get('/admin/croute/items/edit/' . $this->ids['Blog']);
        $this->assertResponseContains('name="options[teaser]"');
        $this->assertResponseContains('name="options[image]"');

        $data = [
            'type' => 'link',
            'title' => 'Summer',
            'url' => '/summer',
            'options' => ['teaser' => '1', 'image' => 'img/summer.jpg'],
            'active' => '1',
            'visibility' => 'all',
        ];
        $this->post('/admin/croute/items/add/' . $this->menuId, $data);
        $item = $this->Items->find()->where(['title' => 'Summer'])->firstOrFail();
        $this->assertSame(['teaser' => true, 'image' => 'img/summer.jpg'], $item->options);

        $data['title'] = 'Bad';
        $data['options']['image'] = 'javascript:alert(1)';
        $this->post('/admin/croute/items/add/' . $this->menuId, $data);
        $this->assertResponseOk();
        $this->assertResponseContains('Enter a web address or a path such as img/teaser.jpg.');
        $this->assertSame(0, $this->Items->find()->where(['title' => 'Bad'])->count());

        $data['title'] = 'Off';
        $data['options'] = ['teaser' => '0', 'image' => 'img/x.jpg'];
        $this->post('/admin/croute/items/add/' . $this->menuId, $data);
        $item = $this->Items->find()->where(['title' => 'Off'])->firstOrFail();
        $this->assertSame(['image' => 'img/x.jpg'], $item->options, 'The image stays without teaser');
    }

    public function testMainLanguageIsSavedWhateverTheCurrentLocale(): void
    {
        I18n::setLocale('de_DE');
        $this->post('/admin/croute/items/edit/' . $this->ids['Home'], [
            'type' => 'link',
            'title' => 'Start page',
            'url' => '/',
        ]);

        $this->assertRedirect();
        I18n::setLocale('en_US');
        $this->getTableLocator()->clear();
        $item = $this->getTableLocator()->get('Croute.Items')->get($this->ids['Home'], finder: 'translations');
        $this->assertSame('Start page', $item->get('title'), 'The main title changed');
        $this->assertArrayNotHasKey('de_DE', (array)$item->get('_translations'), 'No German translation was made');
    }

    public function testAddPageFromPicker(): void
    {
        $this->post('/admin/croute/items/add/' . $this->menuId, [
            'type' => 'route',
            'title' => '',
            'route_target' => 'Admin/Users::edit',
            'route_pass' => ' 5 / ',
            'url' => '/stale',
        ]);

        $this->assertRedirect();
        $item = $this->Items->find()->where(['type' => 'route'])->firstOrFail();
        $this->assertSame(
            ['plugin' => null, 'prefix' => 'Admin', 'controller' => 'Users', 'action' => 'edit', 'pass' => ['5']],
            $item->route,
        );
        $this->assertSame('Users: Edit', $item->title, 'The title comes from the action');
        $this->assertNull($item->url);
    }

    public function testUnknownPageIsRejected(): void
    {
        $this->post('/admin/croute/items/add/' . $this->menuId, [
            'type' => 'route',
            'title' => 'Secret',
            'route_target' => 'Posts::export',
        ]);

        $this->assertResponseOk();
        $this->assertResponseContains('Please choose a page.');
        $this->assertSame(0, $this->Items->find()->where(['type' => 'route'])->count());
    }

    public function testDataSourceOptionsOfTheChosenSourceOnly(): void
    {
        Configure::write('Croute.sources.categories', ['table' => 'Categories', 'title' => 'name', 'url' => '/c/{slug}']);

        $this->post('/admin/croute/items/add/' . $this->menuId, [
            'type' => 'source',
            'title' => '',
            'source' => 'automatic',
            'source_options_by' => [
                'automatic' => ['menu' => 'admin'],
                'categories' => ['limit' => '5'],
            ],
        ]);

        $this->assertRedirect();
        $item = $this->Items->find()->where(['type' => 'source'])->firstOrFail();
        $this->assertSame('automatic', $item->source);
        $this->assertSame(['menu' => 'admin'], $item->source_options);
        $this->assertNull($item->title);
    }

    public function testFormShowsSourcesAndPages(): void
    {
        Configure::write('Croute.sources.categories', [
            'label' => 'Categories',
            'table' => 'Categories',
            'title' => 'name',
            'url' => '/c/{slug}',
            'tree' => true,
            'sortable' => ['name'],
        ]);

        $this->get('/admin/croute/items/add/' . $this->menuId . '?type=source&parent=' . $this->ids['Blog']);

        $this->assertResponseOk();
        $this->assertResponseContains('<option value="source" selected="selected">');
        $this->assertResponseContains('<option value="' . $this->ids['Blog'] . '" selected="selected">');
        $this->assertResponseContains('data-croute-source="categories"');
        $this->assertResponseContains('name="source_options_by[categories][sort]"');
        $this->assertResponseContains('name="source_options_by[categories][depth]"');
        $this->assertResponseContains('name="source_options_by[automatic][menu]"');
        $this->assertResponseContains('value="Admin/Users::edit"');
        $this->assertResponseContains('needs parameters');
        $this->assertResponseContains('name="_translations[de_DE][title]"');
    }

    public function testEditFormShowsStoredValues(): void
    {
        $item = $this->Items->get($this->ids['Contact']);
        $item = $this->Items->patchEntity($item, [
            'type' => 'route',
            'route' => ['plugin' => null, 'prefix' => null, 'controller' => 'Posts', 'action' => 'view', 'pass' => [3]],
        ]);
        $this->Items->saveOrFail($item);

        $this->get('/admin/croute/items/edit/' . $this->ids['Contact']);

        $this->assertResponseOk();
        $this->assertResponseContains('<option value="Posts::view" selected="selected">');
        $this->assertResponseRegExp('/name="route_pass"[^>]*value="3"/');
    }

    public function testTypeChangeClearsUnusedFields(): void
    {
        $this->post('/admin/croute/items/edit/' . $this->ids['Contact'], [
            'type' => 'heading',
            'title' => 'More',
            'url' => '/contact',
            'target' => '_blank',
        ]);

        $this->assertRedirect();
        $item = $this->Items->get($this->ids['Contact']);
        $this->assertSame(Item::TYPE_HEADING, $item->type);
        $this->assertNull($item->url);
        $this->assertNull($item->target);
    }

    public function testUnsafeAddressIsRejected(): void
    {
        $this->post('/admin/croute/items/edit/' . $this->ids['Contact'], [
            'type' => 'link',
            'title' => 'Contact',
            'url' => '/contact',
            '_translations' => ['de_DE' => ['url' => 'javascript:alert(1)']],
        ]);

        $this->assertResponseOk();
        $this->assertResponseContains('Only web, e-mail and phone links are allowed.');
        $this->assertSame(0, $this->getTableLocator()->get('Croute.ItemsTranslations')->find()->count());
    }

    public function testMoveByDragAndDrop(): void
    {
        $this->configRequest(['headers' => ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']]);
        $this->post('/admin/croute/items/move/' . $this->ids['Contact'], [
            'parent_id' => $this->ids['Blog'],
            'position' => 0,
        ]);

        $this->assertResponseOk();
        $this->assertContentType('application/json');
        $this->assertSame(['Contact', 'News'], $this->titles($this->ids['Blog']));
        $this->assertSame(['Home', 'Blog'], $this->titles());
    }

    public function testMoveIntoOwnChildIsRefused(): void
    {
        $this->configRequest(['headers' => ['X-Requested-With' => 'XMLHttpRequest']]);
        $this->post('/admin/croute/items/move/' . $this->ids['Blog'], [
            'parent_id' => $this->ids['News'],
            'position' => 0,
        ]);

        $this->assertResponseCode(422);
        $this->assertSame(['Home', 'Blog', 'Contact'], $this->titles());
    }

    public function testParentBelowItselfInTheFormIsRefused(): void
    {
        foreach ([$this->ids['Blog'], $this->ids['News']] as $parent) {
            $this->post('/admin/croute/items/edit/' . $this->ids['Blog'], [
                'type' => 'link', 'title' => 'Blog', 'url' => '/blog', 'parent_id' => $parent,
            ]);

            $this->assertResponseOk();
            $this->assertResponseContains('An item cannot be placed below itself.');
        }
        $this->assertSame(['Home', 'Blog', 'Contact'], $this->titles());
    }

    public function testAutoMenuHintIsText(): void
    {
        $this->get('/admin/croute');

        $this->assertResponseContains('auto:&lt;name&gt;');
    }

    public function testMoveIntoAnotherMenuIsRefused(): void
    {
        $other = $this->Menus->saveOrFail($this->Menus->newEntity(['handle' => 'footer', 'name' => 'Footer']));
        $foreign = $this->Items->saveOrFail($this->Items->newEntity([
            'menu_id' => $other->id, 'type' => 'heading', 'title' => 'Legal',
        ]));

        $this->assertFalse($this->Items->moveItem($this->Items->get($this->ids['Home']), (int)$foreign->id, 0));
        $this->assertFalse($this->Items->moveItem($this->Items->get($this->ids['Home']), $this->ids['Home'], 0));
        $this->assertFalse($this->Items->moveItem($this->Items->get($this->ids['Home']), 999, 0));
        $this->assertSame(['Home', 'Blog', 'Contact'], $this->titles());
    }

    public function testMoveButtonsRedirect(): void
    {
        $this->post('/admin/croute/items/move/' . $this->ids['Contact'], ['parent_id' => '', 'position' => 0]);

        $this->assertRedirect('/admin/croute/menus/view/' . $this->menuId . '#item-' . $this->ids['Contact']);
        $this->assertSame(['Contact', 'Home', 'Blog'], $this->titles());
    }

    public function testMoveNeedsPost(): void
    {
        $this->expectException(MethodNotAllowedException::class);
        $this->get('/admin/croute/items/move/' . $this->ids['Contact']);
    }

    public function testDeleteItemWithChildren(): void
    {
        $this->post('/admin/croute/items/delete/' . $this->ids['Blog']);

        $this->assertRedirect('/admin/croute/menus/view/' . $this->menuId);
        $this->assertSame(['Home', 'Contact'], $this->titles());
        $this->assertSame(2, $this->Items->find()->count());
    }

    public function testDeleteMenu(): void
    {
        $this->post('/admin/croute/menus/delete/' . $this->menuId);

        $this->assertRedirect('/admin/croute');
        $this->assertSame(0, $this->Menus->find()->count());
        $this->assertSame(0, $this->Items->find()->count());
    }
}
