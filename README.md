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

## License

MIT
