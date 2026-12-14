# Croute

Flexible navigation for CakePHP 5: menus built from your controllers, edited in an admin screen and filled with database records. Any depth, multilingual, independent of the theme.

> Work in progress.

## Requirements

- PHP 8.1+
- CakePHP 5.1+
- cakephp/migrations to create the tables

## Installation

```bash
composer require croti/cakephp-croute
bin/cake plugin load Croute
bin/cake migrations migrate -p Croute
```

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

## License

MIT
