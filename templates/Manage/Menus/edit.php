<?php
/**
 * @var \Cake\View\View $this
 * @var \Croute\Model\Entity\Menu $menu
 */
use function Cake\I18n\__d;

echo $this->element('Croute.croute/header', [
    'title' => __d('croute', 'Menu settings'),
    'crumbs' => [
        [(string)$menu->getOriginal('name'), ['action' => 'view', $menu->id]],
        [__d('croute', 'Settings')],
    ],
]);
echo $this->element('Croute.croute/menu_form', ['menu' => $menu]);
