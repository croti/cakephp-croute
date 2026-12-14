<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Croute tables: menus, their items (a tree per menu) and the item
 * translations (ShadowTable strategy of the Translate behavior).
 */
class CreateCrouteTables extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('croute_menus')
            ->addColumn('handle', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('name', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('description', 'text', ['null' => true, 'default' => null])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['handle'], ['unique' => true])
            ->create();

        $this->table('croute_items')
            ->addColumn('menu_id', 'integer', ['null' => false])
            ->addColumn('parent_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('lft', 'integer', ['null' => true, 'default' => null])
            ->addColumn('rght', 'integer', ['null' => true, 'default' => null])
            // link, route, source, menu, heading, divider
            ->addColumn('type', 'string', ['limit' => 20, 'null' => false, 'default' => 'link'])
            ->addColumn('title', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('url', 'string', ['limit' => 2048, 'null' => true, 'default' => null])
            // Route array for type=route: plugin, prefix, controller, action, pass
            ->addColumn('route', 'json', ['null' => true, 'default' => null])
            // Source handle and editor options for type=source
            ->addColumn('source', 'string', ['limit' => 100, 'null' => true, 'default' => null])
            ->addColumn('source_options', 'json', ['null' => true, 'default' => null])
            // Embedded menu for type=menu
            ->addColumn('included_menu_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('icon', 'string', ['limit' => 100, 'null' => true, 'default' => null])
            ->addColumn('target', 'string', ['limit' => 20, 'null' => true, 'default' => null])
            ->addColumn('css_class', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            // Extras for themes: description, badge, badgeVariant, tone, match, ...
            ->addColumn('options', 'json', ['null' => true, 'default' => null])
            ->addColumn('active', 'boolean', ['null' => false, 'default' => true])
            // all, guests, users
            ->addColumn('visibility', 'string', ['limit' => 10, 'null' => false, 'default' => 'all'])
            ->addColumn('visible_from', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('visible_until', 'datetime', ['null' => true, 'default' => null])
            // Free rules for a visibility checker, e.g. roles of a user plugin
            ->addColumn('permissions', 'json', ['null' => true, 'default' => null])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['menu_id', 'lft'])
            ->addIndex(['parent_id'])
            ->addForeignKey('menu_id', 'croute_menus', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
            ->create();

        $this->table('croute_items_translations', ['id' => false, 'primary_key' => ['id', 'locale']])
            ->addColumn('id', 'integer', ['null' => false])
            ->addColumn('locale', 'string', ['limit' => 10, 'null' => false])
            ->addColumn('title', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('url', 'string', ['limit' => 2048, 'null' => true, 'default' => null])
            ->addForeignKey('id', 'croute_items', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
            ->create();
    }
}
