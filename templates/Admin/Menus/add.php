<?php
/**
 * @var \Cake\View\View $this
 * @var \Croute\Model\Entity\Menu $menu
 */
use function Cake\I18n\__d;

echo $this->element('Croute.croute/header', [
    'title' => __d('croute', 'New menu'),
    'crumbs' => [[__d('croute', 'New menu')]],
]);
echo $this->element('Croute.croute/menu_form', ['menu' => $menu]);
