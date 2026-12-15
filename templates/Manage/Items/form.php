<?php
/**
 * Item form (add and edit). Fieldsets carry the types (`data-croute-types`)
 * or the data source (`data-croute-source`) they belong to; the script
 * shows only the matching ones.
 *
 * @var \Cake\View\View $this
 * @var \Croute\Model\Entity\Menu $menu
 * @var \Croute\Model\Entity\Item $item
 * @var array<string, mixed> $formData
 * @var array<string, string> $types
 * @var array<string, array<string>> $fields
 * @var array<string, array<string, string>> $targets
 * @var array<string, array{label: string, options: array<string, mixed>}> $sources
 * @var array<int, string> $menus
 * @var array<int, string> $parents
 * @var array<string> $locales
 */
use Cake\I18n\I18n;
use function Cake\Core\h;
use function Cake\I18n\__d;

$title = $item->isNew() ? __d('croute', 'New item') : __d('croute', 'Edit item');
echo $this->element('Croute.croute/header', [
    'title' => $title,
    'crumbs' => [[$menu->name, ['controller' => 'Menus', 'action' => 'view', $menu->id]], [$title]],
]);
$this->Html->css('Croute.croute-admin', ['block' => true]);
$this->Html->script('Croute.croute-admin', ['block' => true, 'defer' => true]);

// Types using a field, for data-croute-types.
$typesWith = function (string $field) use ($fields): string {
    return implode(' ', array_keys(array_filter($fields, fn(array $list) => in_array($field, $list, true))));
};
$language = fn(string $locale): string => (string)(locale_get_display_language($locale, I18n::getLocale()) ?: $locale);
$translations = array_slice($locales, 1);
$tones = [
    'primary' => 'primary',
    'secondary' => 'secondary',
    'success' => 'success',
    'info' => 'info',
    'warning' => 'warning',
    'danger' => 'danger',
];
$sourceValue = fn(string $handle, string ...$path) => array_reduce(
    $path,
    fn($carry, $key) => is_array($carry) ? ($carry[$key] ?? null) : null,
    $formData['source_options_by'][$handle] ?? null,
);
$optionLabels = [
    'limit' => __d('croute', 'Maximum number'),
    'depth' => __d('croute', 'Levels'),
    'root' => __d('croute', 'Only below the record with the ID'),
    'menu' => __d('croute', 'Automatic menu'),
];
?>
<?= $this->Form->create($item, ['class' => 'croute-form']) ?>
<div class="row g-4">
    <div class="col-lg-8">
        <div class="card mb-4">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <?= $this->Form->control('type', [
                            'label' => __d('croute', 'Type'),
                            'options' => $types,
                            'class' => 'form-select',
                            'data-croute-type-select' => true,
                        ]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('parent_id', [
                            'label' => __d('croute', 'Below'),
                            'options' => $parents,
                            'empty' => __d('croute', '(top level)'),
                            'class' => 'form-select',
                        ]) ?>
                    </div>
                </div>

                <fieldset data-croute-types="<?= h($typesWith('title')) ?>" class="mt-3">
                    <?= $this->Form->control('title', [
                        'label' => __d('croute', 'Title'),
                        'class' => 'form-control',
                        'required' => false,
                        'help' => __d('croute', 'Pages take the title of the action if left empty; a data source without a title is inserted without a group.'),
                    ]) ?>
                    <?php foreach ($translations as $locale) : ?>
                        <?= $this->Form->control("_translations.{$locale}.title", [
                            'label' => __d('croute', 'Title ({0})', $language($locale)),
                            'class' => 'form-control',
                            'required' => false,
                        ]) ?>
                    <?php endforeach; ?>
                </fieldset>

                <fieldset data-croute-types="<?= h($typesWith('url')) ?>" class="mt-3">
                    <?= $this->Form->control('url', [
                        'label' => __d('croute', 'Address'),
                        'class' => 'form-control',
                        'required' => false,
                        'placeholder' => 'https://… /path mailto:… tel:…',
                    ]) ?>
                    <?php foreach ($translations as $locale) : ?>
                        <?= $this->Form->control("_translations.{$locale}.url", [
                            'label' => __d('croute', 'Address ({0})', $language($locale)),
                            'class' => 'form-control',
                            'required' => false,
                            'help' => __d('croute', 'Only if it differs.'),
                        ]) ?>
                    <?php endforeach; ?>
                </fieldset>

                <fieldset data-croute-types="<?= h($typesWith('route')) ?>" class="mt-3">
                    <?= $this->Form->control('route_target', [
                        'label' => __d('croute', 'Page'),
                        'options' => $targets,
                        'empty' => __d('croute', '(choose a page)'),
                        'value' => $formData['route_target'] ?? null,
                        'class' => 'form-select',
                        'error' => false,
                    ]) ?>
                    <?= $this->Form->error('route') ?>
                    <?= $this->Form->control('route_pass', [
                        'label' => __d('croute', 'Parameters'),
                        'value' => $formData['route_pass'] ?? '',
                        'class' => 'form-control',
                        'placeholder' => 'e.g. 12 or about/team',
                        'help' => __d('croute', 'For actions with parameters, separated by "/".'),
                    ]) ?>
                </fieldset>

                <fieldset data-croute-types="<?= h($typesWith('source')) ?>" class="mt-3">
                    <?= $this->Form->control('source', [
                        'label' => __d('croute', 'Data source'),
                        'options' => array_map(fn(array $source) => $source['label'], $sources),
                        'empty' => __d('croute', '(choose a data source)'),
                        'class' => 'form-select',
                        'data-croute-source-select' => true,
                    ]) ?>
                    <?php foreach ($sources as $handle => $source) : ?>
                        <fieldset data-croute-source="<?= h($handle) ?>" class="croute-source-options">
                            <?php foreach ($source['options'] as $option => $spec) : ?>
                                <?php $name = "source_options_by.{$handle}"; ?>
                                <?php if ($option === 'filter' && is_array($spec)) : ?>
                                    <?php foreach ($spec as $field) : ?>
                                        <?= $this->Form->control("{$name}.filter.{$field}", [
                                            'label' => __d('croute', 'Only where {0} is', $field),
                                            'value' => $sourceValue($handle, 'filter', (string)$field),
                                            'class' => 'form-control',
                                        ]) ?>
                                    <?php endforeach; ?>
                                <?php elseif ($option === 'order' && is_array($spec) && $spec !== []) : ?>
                                    <div class="row g-3">
                                        <div class="col-sm-8">
                                            <?= $this->Form->control("{$name}.sort", [
                                                'label' => __d('croute', 'Sort by'),
                                                'options' => array_combine($spec, $spec),
                                                'empty' => __d('croute', '(default order)'),
                                                'value' => $sourceValue($handle, 'sort'),
                                                'class' => 'form-select',
                                            ]) ?>
                                        </div>
                                        <div class="col-sm-4">
                                            <?= $this->Form->control("{$name}.direction", [
                                                'label' => __d('croute', 'Direction'),
                                                'options' => ['asc' => __d('croute', 'ascending'), 'desc' => __d('croute', 'descending')],
                                                'value' => $sourceValue($handle, 'direction'),
                                                'class' => 'form-select',
                                            ]) ?>
                                        </div>
                                    </div>
                                <?php elseif ($spec === true) : ?>
                                    <?= $this->Form->control("{$name}.{$option}", [
                                        'label' => $optionLabels[$option] ?? $option,
                                        'type' => 'number',
                                        'min' => 1,
                                        'value' => $sourceValue($handle, (string)$option),
                                        'class' => 'form-control',
                                    ]) ?>
                                <?php elseif (is_array($spec) && $spec !== []) : ?>
                                    <?= $this->Form->control("{$name}.{$option}", [
                                        'label' => $optionLabels[$option] ?? $option,
                                        'options' => array_combine($spec, $spec),
                                        'value' => $sourceValue($handle, (string)$option),
                                        'class' => 'form-select',
                                    ]) ?>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </fieldset>
                    <?php endforeach; ?>
                </fieldset>

                <fieldset data-croute-types="<?= h($typesWith('included_menu_id')) ?>" class="mt-3">
                    <?= $this->Form->control('included_menu_id', [
                        'label' => __d('croute', 'Menu'),
                        'options' => $menus,
                        'empty' => __d('croute', '(choose a menu)'),
                        'class' => 'form-select',
                        'help' => __d('croute', 'Its items are inserted here.'),
                    ]) ?>
                </fieldset>
            </div>
        </div>

        <div class="card mb-4" data-croute-types="<?= h($typesWith('icon')) ?>">
            <div class="card-body">
                <h2 class="h6 mb-3"><?= __d('croute', 'Display') ?></h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <?= $this->Form->control('icon', [
                            'label' => __d('croute', 'Icon'),
                            'class' => 'form-control',
                            'placeholder' => 'e.g. house',
                            'help' => __d('croute', 'Bootstrap Icons name without "bi-".'),
                        ]) ?>
                    </div>
                    <div class="col-md-6" data-croute-types="<?= h($typesWith('target')) ?>">
                        <?= $this->Form->control('target', [
                            'label' => __d('croute', 'Opens'),
                            'options' => ['_self' => __d('croute', 'in the same window'), '_blank' => __d('croute', 'in a new window')],
                            'empty' => __d('croute', '(default)'),
                            'class' => 'form-select',
                        ]) ?>
                    </div>
                </div>
                <div data-croute-types="<?= h($typesWith('options')) ?>">
                    <?= $this->Form->control('options.description', [
                        'label' => __d('croute', 'Description'),
                        'class' => 'form-control',
                        'help' => __d('croute', 'Short text below the title, where the theme shows one.'),
                    ]) ?>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <?= $this->Form->control('options.badge', [
                                'label' => __d('croute', 'Badge'),
                                'class' => 'form-control',
                                'placeholder' => 'e.g. new',
                            ]) ?>
                        </div>
                        <div class="col-md-4">
                            <?= $this->Form->control('options.badgeVariant', [
                                'label' => __d('croute', 'Badge colour'),
                                'options' => $tones,
                                'empty' => __d('croute', '(default)'),
                                'class' => 'form-select',
                            ]) ?>
                        </div>
                        <div class="col-md-4">
                            <?= $this->Form->control('options.tone', [
                                'label' => __d('croute', 'Icon colour'),
                                'options' => $tones,
                                'empty' => __d('croute', '(default)'),
                                'class' => 'form-select',
                            ]) ?>
                        </div>
                    </div>
                    <fieldset class="croute-mega-options mt-3">
                        <?= $this->Form->control('options.mega', [
                            'label' => __d('croute', 'Show as mega menu'),
                            'type' => 'checkbox',
                            'switch' => true,
                            'help' => __d('croute', 'For items on the top level of a navbar: the items below become columns, their items the links of a column.'),
                        ]) ?>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <?= $this->Form->control('options.columns', [
                                    'label' => __d('croute', 'Columns'),
                                    'options' => ['2' => '2', '3' => '3', '4' => '4'],
                                    'empty' => __d('croute', '(automatic)'),
                                    'class' => 'form-select',
                                ]) ?>
                            </div>
                            <div class="col-md-6">
                                <?= $this->Form->control('options.megaWidth', [
                                    'label' => __d('croute', 'Width'),
                                    'options' => ['full' => __d('croute', 'full width of the navbar')],
                                    'empty' => __d('croute', '(as wide as needed)'),
                                    'class' => 'form-select',
                                ]) ?>
                            </div>
                        </div>
                    </fieldset>
                    <fieldset class="croute-teaser-options mt-3">
                        <?= $this->Form->control('options.teaser', [
                            'label' => __d('croute', 'Show as teaser'),
                            'type' => 'checkbox',
                            'switch' => true,
                            'help' => __d('croute', 'For items directly below a mega menu: a card with image, title and description beside the columns.'),
                        ]) ?>
                        <?= $this->Form->control('options.image', [
                            'label' => __d('croute', 'Image'),
                            'class' => 'form-control',
                            'placeholder' => 'e.g. img/teaser.jpg',
                            'help' => __d('croute', 'Web address or path from the webroot. About 16:9; it is cropped to fit.'),
                        ]) ?>
                    </fieldset>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card mb-4">
            <div class="card-body">
                <h2 class="h6 mb-3"><?= __d('croute', 'Visibility') ?></h2>
                <?= $this->Form->control('active', [
                    'label' => __d('croute', 'Active'),
                    'type' => 'checkbox',
                    'switch' => true,
                ]) ?>
                <?= $this->Form->control('visibility', [
                    'label' => __d('croute', 'Shown to'),
                    'options' => [
                        'all' => __d('croute', 'everyone'),
                        'guests' => __d('croute', 'guests only'),
                        'users' => __d('croute', 'signed-in users only'),
                    ],
                    'class' => 'form-select',
                ]) ?>
                <?= $this->Form->control('visible_from', [
                    'label' => __d('croute', 'Visible from'),
                    'type' => 'datetime',
                    'empty' => true,
                    'class' => 'form-control',
                ]) ?>
                <?= $this->Form->control('visible_until', [
                    'label' => __d('croute', 'Visible until'),
                    'type' => 'datetime',
                    'empty' => true,
                    'class' => 'form-control',
                ]) ?>
                <?= $this->Form->control('css_class', [
                    'label' => __d('croute', 'CSS classes'),
                    'class' => 'form-control',
                ]) ?>
            </div>
        </div>
        <div class="d-flex gap-2">
            <?= $this->Form->button(__d('croute', 'Save'), ['class' => 'btn btn-primary']) ?>
            <?= $this->Html->link(
                __d('croute', 'Cancel'),
                ['controller' => 'Menus', 'action' => 'view', $menu->id],
                ['class' => 'btn btn-outline-secondary'],
            ) ?>
        </div>
    </div>
</div>
<?= $this->Form->end() ?>
