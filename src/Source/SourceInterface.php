<?php
declare(strict_types=1);

namespace Croute\Source;

/**
 * A data source: inserts records (categories, shops, ...) into a menu.
 *
 * Register sources under `Croute.sources`; menu items of type `source`
 * name one by its handle and may pass editor options.
 */
interface SourceInterface
{
    /**
     * Name shown in the menu editor.
     *
     * @return string
     */
    public function label(): string;

    /**
     * Options the editor may set for this source, e.g.
     * `['filter' => ['featured'], 'order' => ['name', 'created'], 'limit' => true, 'depth' => true]`.
     *
     * @return array<string, mixed>
     */
    public function editorOptions(): array;

    /**
     * The nodes to insert (Croute node format, see MenuBuilder), possibly
     * nested. Must only use options listed in editorOptions().
     *
     * @param array<string, mixed> $options Options from the menu item
     * @return array<array<string, mixed>>
     */
    public function nodes(array $options = []): array;
}
