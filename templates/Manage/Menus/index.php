<?php
/**
 * @var \Cake\View\View $this
 * @var \Cake\Datasource\ResultSetInterface<\Croute\Model\Entity\Menu> $menus
 * @var array<int, int> $counts
 * @var array<string> $automatic
 */
use Croute\Source\AutoMenuSource;
use function Cake\Core\h;
use function Cake\I18n\__d;

echo $this->element('Croute.croute/header', [
    'title' => __d('croute', 'Menus'),
    'crumbs' => [],
    'actions' => $this->Html->link(
        '<i class="bi bi-plus-lg" aria-hidden="true"></i> ' . h(__d('croute', 'New menu')),
        ['action' => 'add'],
        ['class' => 'btn btn-primary', 'escape' => false],
    ),
]);
$this->Html->css('Croute.croute-admin', ['block' => true]);
$this->Html->script('Croute.croute-admin', ['block' => true, 'defer' => true]);
?>
<div class="card mb-4">
    <?php if ($menus->isEmpty()) : ?>
        <div class="card-body text-center py-5">
            <p class="mb-3 text-body-secondary"><?= __d('croute', 'There are no menus yet.') ?></p>
            <?= $this->Html->link(__d('croute', 'Create the first menu'), ['action' => 'add'], ['class' => 'btn btn-primary']) ?>
        </div>
    <?php else : ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col"><?= __d('croute', 'Name') ?></th>
                        <th scope="col"><?= __d('croute', 'Handle') ?></th>
                        <th scope="col" class="text-end"><?= __d('croute', 'Items') ?></th>
                        <th scope="col" class="text-end"><span class="visually-hidden"><?= __d('croute', 'Actions') ?></span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($menus as $menu) : ?>
                        <tr>
                            <td>
                                <?= $this->Html->link($menu->name, ['action' => 'view', $menu->id], ['class' => 'fw-semibold']) ?>
                                <?php if ($menu->description) : ?>
                                    <div class="small text-body-secondary"><?= h($menu->description) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><code><?= h($menu->handle) ?></code></td>
                            <td class="text-end"><?= (int)($counts[$menu->id] ?? 0) ?></td>
                            <td class="text-end text-nowrap">
                                <?= $this->Html->link(__d('croute', 'Items'), ['action' => 'view', $menu->id], ['class' => 'btn btn-sm btn-outline-primary']) ?>
                                <?= $this->Html->link(__d('croute', 'Settings'), ['action' => 'edit', $menu->id], ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                                <?= $this->element('Croute.croute/post_button', [
                                    'title' => h(__d('croute', 'Delete')),
                                    'url' => ['action' => 'delete', $menu->id],
                                    'class' => 'btn btn-sm btn-outline-danger',
                                    'confirm' => __d('croute', 'Delete the menu "{0}" with all its items?', $menu->name),
                                ]) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-body">
        <h2 class="h6"><?= __d('croute', 'Automatic menus') ?></h2>
        <p class="small text-body-secondary mb-2">
            <?= h(__d('croute', 'Built from the #[Nav] attributes of your controllers. Show one directly with the handle "auto:<name>", or insert it into a menu with the data source "{0}".', (new AutoMenuSource())->label())) ?>
        </p>
        <?php if ($automatic === []) : ?>
            <p class="small mb-0"><?= __d('croute', 'No controller is assigned to an automatic menu yet.') ?></p>
        <?php else : ?>
            <ul class="list-inline mb-0">
                <?php foreach ($automatic as $handle) : ?>
                    <li class="list-inline-item"><code>auto:<?= h($handle) ?></code></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
