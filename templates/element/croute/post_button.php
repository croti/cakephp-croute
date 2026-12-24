<?php
/**
 * A button that posts: a small form with the CSRF token, no inline script
 * (unlike FormHelper::postLink()), so it also works under a Content
 * Security Policy with `script-src 'self'`. croute-admin.js asks first.
 *
 * @var \Cake\View\View $this
 * @var string $title Button content, HTML
 * @var array|string $url Target
 * @var array<string, mixed> $data Hidden fields
 * @var string $class Button classes
 * @var string|null $label Title and accessible name
 * @var string|null $confirm Question before posting
 */
$data ??= [];
$label ??= null;
$confirm ??= null;
$formOptions = ['url' => $url, 'class' => 'croute-post-form'];
if ($confirm) {
    $formOptions['data-croute-confirm'] = $confirm;
}
?>
<?= $this->Form->create(null, $formOptions) ?>
<?php foreach ($data as $name => $value) : ?>
    <?= $this->Form->hidden((string)$name, ['value' => (string)$value, 'id' => false]) ?>
<?php endforeach; ?>
<?= $this->Form->button($title, array_filter([
    'type' => 'submit',
    'class' => $class,
    'escapeTitle' => false,
    'title' => $label,
])) ?>
<?php
echo $this->Form->end();
