<?php
declare(strict_types=1);

/**
 * Croute defaults. Override any key in your application, e.g. in
 * config/app.php:
 *
 *     'Croute' => [
 *         'locales' => ['de_DE', 'en_US'],
 *         'sources' => [...],
 *     ],
 *
 * App values are merged over these defaults when the plugin boots.
 */
return [
    // Languages for menu titles and URLs. The first one is the language
    // stored in the main table; the others are translations. Empty: only
    // App.defaultLocale.
    'locales' => [],

    // Database connection of the menu tables.
    'connection' => 'default',

    // Cache config for built menus and the controller scan, or false.
    'cache' => '_croute_',

    // Data sources that menu items may insert, by handle. Only these are
    // offered in the menu editor, so tables such as users stay out.
    //
    //     'categories' => [
    //         'label' => 'Categories',                  // shown in the editor
    //         'table' => 'Categories',                  // table alias, plugin syntax allowed
    //         'title' => 'name',                        // field (or callable) for the item title
    //         'url' => ['controller' => 'Categories', 'action' => 'view', '{slug}'],
    //         'finder' => 'all',                        // optional custom finder
    //         'conditions' => ['active' => true],
    //         'order' => ['lft' => 'ASC'],
    //         'tree' => true,                           // keep the table's own tree (parent_id)
    //         'filterable' => ['featured'],             // fields the editor may filter on
    //         'sortable' => ['name', 'created'],        // fields the editor may sort by
    //     ],
    //
    // Or a class implementing \Croute\Source\SourceInterface:
    //
    //     'shops' => ['className' => \App\Navigation\ShopsSource::class],
    'sources' => [],

    // Controller discovery for the route picker and automatic menus.
    'discovery' => [
        // Plugins to scan besides the app; true = all loaded plugins.
        'plugins' => true,
        // Never scanned.
        'exclude' => ['DebugKit', 'Migrations', 'BootstrapUI', 'Bake'],
        // Controllers never scanned (names without "Controller", with prefix
        // or plugin where needed: 'Error', 'Admin/Settings', 'Shop.Carts').
        'excludeControllers' => ['App', 'Error', 'Pages'],
        // Routing prefixes of controllers that live in another folder:
        // plugin => [folder => prefix], e.g. ['Shop' => ['Manage' => 'Admin']]
        // when Shop's Controller/Manage classes answer to the prefix Admin.
        // Croute, Crowd and Crier add theirs themselves.
        'prefixes' => [],
    ],

    // Groups of automatic menus (#[Nav(group: ...)]), keyed by group path:
    //
    //     'Content' => ['label' => 'Content', 'icon' => 'folder', 'order' => 10],
    //     'Content/Media' => ['icon' => 'images'],
    'groups' => [],

    // Menu editor. (Older configs under the key 'admin' are still read.)
    'editor' => [
        // URL path of the editor, in any area or none: '/admin/croute',
        // '/backend/menus', '/croute'. false = no routes, connect your own.
        // Protect this path with your app's authentication/authorization.
        // null: /<prefix>/croute.
        'path' => '/admin/croute',
        // Routing prefix of the editor, e.g. 'Admin' or 'Admin/Menus'. The
        // controllers and templates stay in Manage. Default: 'Manage'.
        'prefix' => 'Manage',
        // Layout of the editor pages; null keeps the app's default.
        'layout' => null,
        // true if the layout shows the `title` and `actions` view blocks and
        // the breadcrumbs (as the Cronyx admin layout does); otherwise the
        // editor renders its own page header.
        'useBlocks' => false,
    ],

    // Checks the visibility of menu items beyond the built-in rules
    // (active, guests/users, time window). A class implementing
    // \Croute\Visibility\VisibilityCheckerInterface, e.g. from a user
    // management plugin for roles and permissions.
    'visibilityChecker' => null,
];
