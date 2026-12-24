<?php
/**
 * Page header of the editor pages.
 *
 * With `Croute.editor.useBlocks` the title, breadcrumbs and actions go to the
 * layout (blocks `title`, `actions` and the Breadcrumbs helper), otherwise
 * they are rendered here.
 *
 * @var \Cake\View\View $this
 * @var string $title Page title
 * @var array<array{0: string, 1?: array<string, mixed>|string|null}> $crumbs Breadcrumbs (title, url)
 * @var string $actions Buttons (HTML)
 * @var bool $crouteUseBlocks
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

$crumbs = array_merge([[__d('croute', 'Menus'), ['controller' => 'Menus', 'action' => 'index']]], $crumbs ?? []);
$actions ??= '';
foreach ($crumbs as $crumb) {
    // The Breadcrumbs helper does not escape titles.
    $this->Breadcrumbs->add(h($crumb[0]), $crumb[1] ?? null);
}

$this->assign('title', $title);
if (!empty($crouteUseBlocks)) {
    $this->append('actions', $actions);

    return;
}
?>
<div class="croute-page-header d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
    <div>
        <?= $this->Breadcrumbs->render(['class' => 'breadcrumb mb-1']) ?>
        <h1 class="h3 mb-0"><?= h($title) ?></h1>
    </div>
    <?php if ($actions !== '') : ?>
        <div class="d-flex flex-wrap gap-2"><?= $actions ?></div>
    <?php endif; ?>
</div>
