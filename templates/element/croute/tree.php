<?php
/**
 * One level of the tree editor, recursively.
 *
 * @var \Cake\View\View $this
 * @var array<\Croute\Model\Entity\Item> $items Items of this level
 * @var int|null $parentId Parent of this level
 * @var array<string, string> $types Type labels
 * @var array<string, string> $sources Source labels
 * @var array<string, \Croute\Discovery\RouteTarget> $targets Discovered pages
 */
use Croute\Editor\ItemForm;
use Croute\Model\Entity\Item;
use function Cake\Core\h;
use function Cake\I18n\__d;

$count = count($items);
?>
<ol class="croute-tree-list" data-parent="<?= $parentId === null ? '' : (int)$parentId ?>">
    <?php foreach (array_values($items) as $index => $item) : ?>
        <?php
        $meta = [];
        switch ($item->type) {
            case Item::TYPE_LINK:
                $meta[] = '<span class="font-monospace">' . h($item->url) . '</span>';
                break;
            case Item::TYPE_ROUTE:
                $key = is_array($item->route) ? ItemForm::routeKey($item->route) : '';
                $pass = is_array($item->route) ? implode('/', (array)($item->route['pass'] ?? [])) : '';
                $meta[] = '<span class="font-monospace">' . h($key . ($pass !== '' ? ' /' . $pass : '')) . '</span>';
                if (!isset($targets[$key])) {
                    $meta[] = '<span class="badge text-bg-danger">' . h(__d('croute', 'page not found')) . '</span>';
                }
                break;
            case Item::TYPE_SOURCE:
                if ($item->title) {
                    $meta[] = h($sources[$item->source] ?? (string)$item->source);
                } else {
                    $meta[] = h(__d('croute', 'inserted without a group'));
                }
                break;
            case Item::TYPE_MENU:
                $meta[] = '<span class="font-monospace">' . h($item->included_menu?->handle ?? '?') . '</span>';
                break;
        }
        if (!$item->active) {
            $meta[] = '<span class="badge text-bg-secondary">' . h(__d('croute', 'inactive')) . '</span>';
        }
        if ($item->visibility !== Item::VISIBLE_ALL) {
            $meta[] = '<span class="badge text-bg-info">' . h($item->visibility === Item::VISIBLE_USERS
                ? __d('croute', 'signed-in users')
                : __d('croute', 'guests')) . '</span>';
        }
        if ($item->visible_from || $item->visible_until) {
            $meta[] = '<span class="badge text-bg-warning">' . h(__d('croute', 'time window')) . '</span>';
        }
        $title = $item->title;
        if ($title === null || $title === '') {
            $title = match ($item->type) {
                Item::TYPE_DIVIDER => __d('croute', 'Divider'),
                Item::TYPE_SOURCE => $sources[$item->source] ?? (string)$item->source,
                Item::TYPE_MENU => $item->included_menu?->name ?? $types[$item->type],
                default => $types[$item->type],
            };
        }
        ?>
        <li class="croute-tree-item croute-type-<?= h($item->type) ?><?= $item->active ? '' : ' croute-inactive' ?>"
            id="item-<?= (int)$item->id ?>" data-id="<?= (int)$item->id ?>">
            <div class="croute-tree-row">
                <span class="croute-handle" title="<?= h(__d('croute', 'Drag to move')) ?>" aria-hidden="true">
                    <i class="bi bi-grip-vertical"></i>
                </span>
                <?php if ($item->icon) : ?>
                    <i class="bi bi-<?= h($item->icon) ?> croute-tree-icon" aria-hidden="true"></i>
                <?php endif; ?>
                <div class="croute-tree-text">
                    <?= $this->Html->link(
                        $title,
                        ['controller' => 'Items', 'action' => 'edit', $item->id],
                        ['class' => 'croute-tree-title' . ($item->type === Item::TYPE_DIVIDER ? ' text-body-secondary' : '')],
                    ) ?>
                    <span class="croute-tree-type badge rounded-pill bg-secondary-subtle text-secondary-emphasis"><?= h($types[$item->type]) ?></span>
                    <?php if ($meta) : ?>
                        <div class="croute-tree-meta"><?= implode(' · ', $meta) ?></div>
                    <?php endif; ?>
                </div>
                <div class="croute-tree-actions">
                    <?php if ($index > 0) : ?>
                        <?= $this->element('Croute.croute/post_button', [
                            'title' => '<i class="bi bi-arrow-up" aria-hidden="true"></i><span class="visually-hidden">' . h(__d('croute', 'Move up')) . '</span>',
                            'url' => ['controller' => 'Items', 'action' => 'move', $item->id],
                            'data' => ['parent_id' => $parentId, 'position' => $index - 1],
                            'class' => 'btn btn-sm btn-link',
                            'label' => __d('croute', 'Move up'),
                        ]) ?>
                    <?php endif; ?>
                    <?php if ($index < $count - 1) : ?>
                        <?= $this->element('Croute.croute/post_button', [
                            'title' => '<i class="bi bi-arrow-down" aria-hidden="true"></i><span class="visually-hidden">' . h(__d('croute', 'Move down')) . '</span>',
                            'url' => ['controller' => 'Items', 'action' => 'move', $item->id],
                            'data' => ['parent_id' => $parentId, 'position' => $index + 1],
                            'class' => 'btn btn-sm btn-link',
                            'label' => __d('croute', 'Move down'),
                        ]) ?>
                    <?php endif; ?>
                    <?php if ($item->type !== Item::TYPE_DIVIDER) : ?>
                        <?= $this->Html->link(
                            '<i class="bi bi-plus-lg" aria-hidden="true"></i><span class="visually-hidden">' . h(__d('croute', 'Add a sub-item')) . '</span>',
                            ['controller' => 'Items', 'action' => 'add', $item->menu_id, '?' => ['parent' => $item->id]],
                            ['class' => 'btn btn-sm btn-link', 'escape' => false, 'title' => __d('croute', 'Add a sub-item')],
                        ) ?>
                    <?php endif; ?>
                    <?= $this->Html->link(
                        '<i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">' . h(__d('croute', 'Edit')) . '</span>',
                        ['controller' => 'Items', 'action' => 'edit', $item->id],
                        ['class' => 'btn btn-sm btn-link', 'escape' => false, 'title' => __d('croute', 'Edit')],
                    ) ?>
                    <?= $this->element('Croute.croute/post_button', [
                        'title' => '<i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">' . h(__d('croute', 'Delete')) . '</span>',
                        'url' => ['controller' => 'Items', 'action' => 'delete', $item->id],
                        'class' => 'btn btn-sm btn-link text-danger',
                        'label' => __d('croute', 'Delete'),
                        'confirm' => $item->children
                            ? __d('croute', 'Delete "{0}" and the items below it?', $title)
                            : __d('croute', 'Delete "{0}"?', $title),
                    ]) ?>
                </div>
            </div>
            <?= $this->element('Croute.croute/tree', [
                'items' => $item->children ?? [],
                'parentId' => $item->id,
                'types' => $types,
                'sources' => $sources,
                'targets' => $targets,
            ]) ?>
        </li>
    <?php endforeach; ?>
</ol>
