<?php
/**
 * @var \Cake\View\View $this
 * @var \Croute\Model\Entity\Menu $menu
 */
use function Cake\I18n\__d;

$this->Html->css('Croute.croute-admin', ['block' => true]);
?>
<div class="card croute-form">
    <div class="card-body">
        <?= $this->Form->create($menu) ?>
        <?= $this->Form->control('name', [
            'label' => __d('croute', 'Name'),
            'class' => 'form-control',
        ]) ?>
        <?= $this->Form->control('handle', [
            'label' => __d('croute', 'Handle'),
            'class' => 'form-control font-monospace',
            'help' => __d('croute', 'Used in templates, e.g. $this->Croute->render(\'main\'). Lower-case letters, digits, "-" and "_".'),
            'pattern' => '[a-z0-9][a-z0-9_\-]*',
        ]) ?>
        <?= $this->Form->control('description', [
            'label' => __d('croute', 'Description'),
            'class' => 'form-control',
            'rows' => 2,
        ]) ?>
        <div class="d-flex gap-2 mt-3">
            <?= $this->Form->button(__d('croute', 'Save'), ['class' => 'btn btn-primary']) ?>
            <?= $this->Html->link(
                __d('croute', 'Cancel'),
                $menu->isNew() ? ['action' => 'index'] : ['action' => 'view', $menu->id],
                ['class' => 'btn btn-outline-secondary'],
            ) ?>
        </div>
        <?= $this->Form->end() ?>
    </div>
</div>
