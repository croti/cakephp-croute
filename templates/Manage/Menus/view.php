<?php
/**
 * Tree editor of one menu.
 *
 * @var \Cake\View\View $this
 * @var \Croute\Model\Entity\Menu $menu
 * @var array<\Croute\Model\Entity\Item> $tree
 * @var array<string, string> $types
 * @var array<string, string> $sources
 * @var array<string, \Croute\Discovery\RouteTarget> $targets
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

echo $this->element('Croute.croute/header', [
    'title' => $menu->name,
    'crumbs' => [[$menu->name]],
    'actions' => $this->Html->link(
        '<i class="bi bi-gear" aria-hidden="true"></i> ' . h(__d('croute', 'Settings')),
        ['action' => 'edit', $menu->id],
        ['class' => 'btn btn-outline-secondary', 'escape' => false],
    ) . $this->Html->link(
        '<i class="bi bi-plus-lg" aria-hidden="true"></i> ' . h(__d('croute', 'New item')),
        ['controller' => 'Items', 'action' => 'add', $menu->id],
        ['class' => 'btn btn-primary', 'escape' => false],
    ),
]);
$this->Html->css('Croute.croute-admin', ['block' => true]);
$this->Html->script(['Croute.sortable.min', 'Croute.croute-admin'], ['block' => true, 'defer' => true]);
?>
<p class="text-body-secondary small mb-3">
    <?= __d('croute', 'Handle: {0}. Drag items by the handle to sort or nest them; the arrows move them within their level.', '<code>' . h($menu->handle) . '</code>') ?>
</p>

<div class="card">
    <div class="card-body">
        <?php if ($tree === []) : ?>
            <div class="text-center py-4">
                <p class="text-body-secondary mb-3"><?= __d('croute', 'This menu has no items yet.') ?></p>
                <?= $this->Html->link(
                    __d('croute', 'Add the first item'),
                    ['controller' => 'Items', 'action' => 'add', $menu->id],
                    ['class' => 'btn btn-primary'],
                ) ?>
            </div>
        <?php else : ?>
            <div class="croute-tree"
                data-croute-tree
                data-move-url="<?= h($this->Url->build(['controller' => 'Items', 'action' => 'move', '__ID__'])) ?>"
                data-csrf-token="<?= h((string)$this->getRequest()->getAttribute('csrfToken')) ?>"
                data-error="<?= h(__d('croute', 'The item could not be moved there. The page is reloaded.')) ?>">
                <?= $this->element('Croute.croute/tree', [
                    'items' => $tree,
                    'parentId' => null,
                    'types' => $types,
                    'sources' => $sources,
                    'targets' => $targets,
                ]) ?>
            </div>
        <?php endif; ?>
    </div>
</div>
