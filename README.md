# Croute

[![CI](https://github.com/croti/cakephp-croute/actions/workflows/ci.yml/badge.svg)](https://github.com/croti/cakephp-croute/actions/workflows/ci.yml)

Flexible navigation for CakePHP 5: menus built from your controllers, edited in an admin screen and filled with database records. Any depth, multilingual, independent of the theme.

> Work in progress.

## Requirements

- PHP 8.2+
- CakePHP 5.2+
- cakephp/migrations to create the tables

## Installation

```bash
composer require croti/cakephp-croute
bin/cake plugin load Croute
bin/cake croute install
```

`bin/cake croute install` asks for the languages of menu titles and the editor's address and routing prefix, then runs the migrations and creates a first menu (`main`) when there is none and writes them to `config/croute.php` of your app, which the plugin reads by itself (`config/app.php` still wins over it). Options answer the questions (`bin/cake croute install --help`); `--yes` asks nothing and keeps the current values. Run it again at any time, e.g. after an update.

## Configuration

Defaults and all options: [config/croute.php](config/croute.php). Override them in your app's `config/app.php` under the `Croute` key, e.g. the languages of menu titles:

```php
'Croute' => [
    'locales' => ['de_DE', 'en_US'], // the first one is stored in the main table
],
```

## Data model

- `croute_menus`: one row per navigation (`main`, `footer`, ...), addressed by its handle
- `croute_items`: the items, a tree per menu. Types: `link`, `route`, `source` (database records), `menu` (embed another menu), `heading`, `divider`. Visibility: active flag, all/guests/users, time window
- `croute_items_translations`: translated titles and URLs

Tree methods work per menu:

```php
$items = $this->fetchTable('Croute.Items');
$items->tree($menuId)->moveUp($item);
$nested = $items->find('menu', menuId: $menuId)->find('threaded')->toArray();
```

## Menus from your controllers

Croute finds the actions of your app and all plugins, including prefixes such as `Admin`. The menu editor offers them as link targets; with the `#[Nav]` attribute they also build automatic menus:

```php
use Croute\Attribute\Nav;

#[Nav(label: 'Posts', icon: 'file-text', group: 'Content', menu: 'admin', order: 10)]
class PostsController extends AppController
{
    public function index() {}            // in the "admin" menu (from the class attribute)

    #[Nav(label: 'New post', icon: 'plus-lg', order: 20)]
    public function add() {}              // in the menu too, same group

    public function view(int $id) {}      // link target only (needs a parameter)

    #[Nav(hidden: true)]
    public function export() {}           // never offered
}
```

```php
$targets = (new \Croute\Discovery\ControllerScanner())->scan();   // all actions
$admin = (new \Croute\Discovery\AutoMenu())->build('admin');       // nested by group
```

Groups nest with `/` (`'Content/Media'`); their label, icon and order come from `Croute.groups`. Labels are translated with `__d()` (domain: the plugin, or `default` for the app).

The prefix of an action is its controller's folder (`Controller/Admin` gives `Admin`). A plugin whose controllers answer to another prefix than their folder name says so in `Croute.discovery.prefixes`, plugin => [folder => prefix], e.g. `['Shop' => ['Manage' => 'Admin']]`. Croute, Crowd and Crier add their own entries when their prefix is set. Menu items saved with a route keep working: their stored prefix (`Manage`) is read through the same mapping.

## Database records in menus

Release the tables a menu may draw from; editors can then insert them anywhere in a menu (item type `source`). Users and similar tables stay out because only configured sources are offered.

```php
'Croute' => [
    'sources' => [
        'categories' => [
            'label' => 'Categories',
            'table' => 'Categories',
            'title' => 'name',
            'url' => ['controller' => 'Categories', 'action' => 'view', '{slug}'], // or '/category/{slug}'
            'conditions' => ['active' => true],
            'order' => ['lft' => 'ASC'],
            'tree' => true,                    // keep parent/child (parent_id)
            'filterable' => ['featured'],      // the editor may filter on these
            'sortable' => ['name', 'created'], // and sort by these
        ],
        'shops' => ['className' => \App\Navigation\ShopsSource::class], // implements SourceInterface
    ],
],
```

A source item with a title becomes a parent entry ("Categories" with the categories below); without a title the records take its place. The built-in source `automatic` inserts an automatic menu from the `#[Nav]` attributes.

## Building a menu

```php
$builder = new \Croute\Menu\MenuBuilder($this->request);
$nodes = $builder->build('main');        // a stored menu, or 'auto:admin'
$crumbs = $builder->trail('main');       // path to the current page
```

Every node has `type`, `title`, `href`, `icon`, `description`, `target`, `class`, `options` (badge, tone, ...), `active` (on the path to the current page), `current` and `children`. The builder

- hides inactive items, items for guests or signed-in users only (identity request attribute) and items outside their time window,
- asks `Croute.visibilityChecker` (`VisibilityCheckerInterface`) about everything else, e.g. for roles; entries of data sources and automatic menus too (as items with `generated` true). [Crowd](https://github.com/croti/cakephp-crowd) brings one,
- drops dividers left at the start, at the end or twice in a row, and headings whose items are all hidden,
- expands data sources and embedded menus (never in a loop),
- drops links to routes that do not exist,
- caches the stored trees per language; saving a menu or item refreshes them. Tree moves (`tree()->moveUp()` etc.) do not fire save events: call `MenuCache::bump()` afterwards.

## In templates

Load the helper (`$this->addHelper('Croute.Croute')` in `AppView`), then:

```php
echo $this->Croute->render('footer', ['class' => 'nav flex-column', 'depth' => 1]); // nested <ul>
$this->Croute->crumbs('main');            // adds the path to the Breadcrumbs helper (titles escaped)
echo $this->Breadcrumbs->render();
$nodes = $this->Croute->menu('main');     // the nodes, to render yourself
```

### From and to a level

`render()` can show part of a menu. Levels count from 1 (the top level):

```php
// Header: only the top level
echo $this->Croute->render('main', ['to' => 1]);
// Sidebar: below the active top item, two levels deep
echo $this->Croute->render('main', ['from' => 2, 'to' => 3]);
// Only the branches on the path to the current page are opened
echo $this->Croute->render('main', ['from' => 2, 'expand' => 'active']);
```

- `from`: the first level shown. From 2 on these are the children of the active item on the level above, so the result is empty when nothing there is active (a sub navigation simply disappears).
- `to`: the last level shown. `depth` still works and counts the levels from `from` on; with both, the smaller limit wins.
- `expand`: `'all'` (default) or `'active'`.

`$this->Croute->branch('main', 2)` returns the nodes of such a level to render yourself.

### Navbar and mega menus

`navbar()` renders the items of a Bootstrap 5 navbar. Items with children open a dropdown (deeper levels follow indented), items marked as mega menu a wide panel with columns. The `<nav>`, brand and toggler stay in your layout; Bootstrap's CSS and JavaScript are needed:

```php
<nav class="navbar navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand" href="/">Acme</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav">…</button>
        <div class="collapse navbar-collapse" id="nav">
            <?= $this->Croute->navbar('main', ['class' => 'navbar-nav me-auto']) ?>
        </div>
    </div>
</nav>
```

Options: `class`, `to` (last level, default 3) and `assets` (adds `croute.css` to the `css` block, default true).

A mega menu is switched on per top-level item in the editor (*Show as mega menu*), with the number of columns (2–4, else as many as found, up to 4) and the width (as needed, centred below the navbar, or the full navbar). Its structure:

- **Level 1**: the item in the navbar. If it has an address, the panel starts with a link to it.
- **Level 2**: the columns. An item with children becomes a column headed by its title (linked if it has an address). Items without children are gathered in a column without heading. A data source item with a title works as a column too, e.g. the categories of a blog.
- **Level 3**: the links of a column, with icon, badge and description. With `'to' => 4` their children follow as small links.
- **Teaser**: a level 2 item with *Show as teaser* is not a column but a card beside them (below them on small screens): its image, title, badge and description, linked to its address. The image is a web address or a path from the webroot (`img/teaser.jpg`, also `Plugin.img/file.jpg`); about 16:9, it is cropped to fit. Without a set column count, a panel with teaser has up to 3 columns.

The panel comes from the element `Croute.croute/mega`; copy it to `templates/plugin/Croute/element/croute/mega.php` to change it. `CrouteHelper::megaColumns($node)` returns the columns, `megaTeaser($node)` the teaser and `image($node)` the address of its image, and `label()` and `anchor()` render titles and links as the helper does. On small screens the columns are stacked.

## With the Cronyx theme

[Cronyx](https://github.com/croti/cakephp-cronyx) draws its navbar and admin header from Croute menus through its `menuProvider` option, mapping Cronyx menu names to Croute handles:

```php
// config/app.php
'Cronyx' => [
    'menuProvider' => new \Croute\Integration\CronyxMenuProvider(['frontend' => 'main', 'admin' => 'admin']),
],
```

If a menu is empty or the Croute tables do not exist yet, Cronyx uses its configured menus. Mega menus set in the editor appear in the Cronyx navbar too.

## Menu editor

The editor lives at `/admin/croute` by default. The path is free: put it into any area of your app, such as `/backend/menus`, or into none, such as `/croute` (`Croute.editor.path`). It lists the menus and edits each one as a tree:

- drag items by their handle to sort and nest them (SortableJS, bundled), or use the arrow buttons,
- one form for every item type: link, page of the app (picked from the discovered actions, with parameters), data source (with the options the source allows), another menu, heading, divider,
- titles and addresses per language (`Croute.locales`); the first language is the main one,
- active flag, visibility for guests or signed-in users, time window, badge, colours.

The editor controllers extend your `App\Controller\AppController`, so your authentication and authorization apply. **Protect the editor's path**; Croute has no access control of its own. The routing prefix is `Manage` unless you set `Croute.editor.prefix`: with `'prefix' => 'Admin'` the requests carry `prefix: Admin`, so rules for your app's `Admin` prefix cover the editor too. The controllers exist only once, in `Croute\Controller\Manage`; an autoloader answers `Croute\Controller\Admin\MenusController` with an alias of the real class, and the templates stay in `Manage/`.

```php
'Croute' => [
    'editor' => [
        'path' => '/admin/croute',  // any path; null: /<prefix>/croute; false: no routes, connect your own
        'prefix' => 'Manage',       // routing prefix, e.g. 'Admin' or 'Admin/Menus'
        'layout' => null,           // e.g. 'admin'
        'useBlocks' => false,       // true if the layout shows the `title` and `actions` blocks and breadcrumbs
    ],
],
```

To link to the editor, for example from a menu, use `CroutePlugin::url(['controller' => 'Menus', 'action' => 'index'])`, which adds plugin and prefix; it follows the path you set. Older configs with `'admin' => ['prefix' => 'Admin']` still work: they become the prefix `Admin` and the path `/admin/croute`.

With Cronyx use `'useBlocks' => true`: the title, buttons and breadcrumbs then appear in its admin toolbar.

The editor needs no inline scripts: its buttons that post are small forms with the CSRF token, and `croute-admin.js` asks before deleting (with Cronyx's dialog when loaded). It works under a Content Security Policy with `script-src 'self'`.

The editor puts its page title into the `title` block as plain text (menu names are typed by editors): your layout should print it with `h()`, as Cronyx's layouts do.

## Translations

All texts of the plugin are in English and run through `__d('croute', …)`. A German translation is bundled (`resources/locales/de_DE/croute.po`); it is used when the app's locale is `de_DE`.

To translate into another language, translate a copy of `resources/locales/croute.pot` and save it as `resources/locales/<locale>/croute.po` in your app. A file there takes precedence over the plugin's own, so the same way replaces the German texts. Menu titles you enter in the editor are not part of these files: they are stored per language in `croute_items_translations`.

## Testing your app

Croute ships fixtures for its tables (`tests/Fixture`, part of the Composer package and autoloaded), so your integration tests can build a menu. Create the tables with the plugin's migrations in `tests/bootstrap.php`. Menus are cached in `tmp/cache/croute`, which your running app uses as well; give the tests a cache that keeps nothing, so they neither see the app's menus nor leave their own behind:

```php
(new Migrator())->runMany([[], ['plugin' => 'Croute']]);

Cache::setConfig('_croute_', ['className' => NullEngine::class]);
```

Then list the fixtures and save the menu your page needs:

```php
protected array $fixtures = ['plugin.Croute.Menus', 'plugin.Croute.Items', 'plugin.Croute.ItemsTranslations'];

public function testBreadcrumbs(): void
{
    $menus = $this->getTableLocator()->get('Croute.Menus');
    $menu = $menus->saveOrFail($menus->newEntity(['handle' => 'main', 'name' => 'Main']));
    $items = $this->getTableLocator()->get('Croute.Items');
    $items->saveOrFail($items->newEntity([
        'menu_id' => $menu->id, 'type' => 'route', 'title' => 'Blog',
        'route' => ['controller' => 'Blog', 'action' => 'index'],
    ]));

    $this->get('/blog');
    $this->assertResponseContains('Blog');
}
```

The fixtures use the plugin's table classes, so they also work in apps that turn off fallback table classes (the CakePHP 5 default).

## Development

```bash
composer install
composer check      # coding standard, PHPStan and PHPUnit
```

GitHub Actions runs the tests on PHP 8.2 to 8.4, once with the lowest allowed dependencies, and checks the coding standard and PHPStan (level 8).

## License

MIT

Bundled: [SortableJS](https://github.com/SortableJS/Sortable) 1.15.7, MIT (`webroot/js/sortable.LICENSE`).
