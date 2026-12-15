<?php
/**
 * Panel of a mega menu, inside the navbar item `CrouteHelper::navbar()`
 * renders. Copy it to templates/plugin/Croute/element/croute/mega.php
 * in your app to change it.
 *
 * @var \Cake\View\View $this
 * @var \Croute\View\Helper\CrouteHelper $Croute
 * @var array<string, mixed> $node The top item (see MenuBuilder for the keys)
 * @var array<array{heading: array<string, mixed>|null, items: array<array<string, mixed>>}> $columns
 * @var array<string, mixed>|null $teaser Item shown as card beside the columns
 * @var int|null $last Last level shown (3: the links of a column)
 */
use function Cake\Core\h;

$Croute = $this->helpers()->has('Croute') ? $this->helpers()->get('Croute') : $this->loadHelper('Croute.Croute');
$count = (int)($node['options']['columns'] ?? 0);
$teaser ??= null;
$count = $count >= 2 && $count <= 4 ? $count : max(1, min(count($columns), $teaser ? 3 : 4));
$grid = 'row row-cols-1 g-3' . ($count > 1 ? ' row-cols-md-2' : '') . ($count > 2 ? ' row-cols-lg-' . $count : '');
$full = ($node['options']['megaWidth'] ?? null) === 'full';
$deep = $last === null || $last > 3;

// A link with icon, title and description.
$link = function (array $item, string $extra = '') use ($Croute): string {
    $text = '<span class="croute-mega-text"><span class="croute-mega-title">' . $Croute->label(['icon' => null] + $item) . '</span>'
        . ($item['description'] ? '<span class="croute-mega-description">' . h($item['description']) . '</span>' : '')
        . '</span>';
    $icon = $item['icon'] ? '<i class="bi bi-' . h($item['icon']) . ' croute-mega-icon" aria-hidden="true"></i>' : '';

    return $Croute->anchor($item, 'dropdown-item croute-mega-link' . $extra, $icon . $text);
};
?>
<div class="dropdown-menu croute-mega<?= $full ? ' croute-mega-full' : '' ?><?= $teaser ? ' croute-mega-has-teaser' : '' ?>">
    <?php if ($node['href'] !== null) : ?>
        <div class="croute-mega-intro">
            <?= $link($node, ' croute-mega-overview') ?>
        </div>
    <?php endif; ?>
    <div class="croute-mega-body">
        <div class="croute-mega-columns <?= h($grid) ?>">
            <?php foreach ($columns as $column) : ?>
                <div class="col">
                    <?php if ($column['heading'] !== null) : ?>
                        <?php $heading = $column['heading']; ?>
                        <p class="croute-mega-heading">
                            <?php if ($heading['href'] !== null) : ?>
                                <?= $Croute->anchor($heading, '', $Croute->label($heading)) ?>
                            <?php else : ?>
                                <?= $Croute->label($heading) ?>
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>
                    <ul class="list-unstyled croute-mega-links">
                        <?php foreach ($column['items'] as $item) : ?>
                            <li>
                                <?php if ($item['href'] !== null) : ?>
                                    <?= $link($item) ?>
                                <?php else : ?>
                                    <span class="dropdown-header"><?= $Croute->label($item) ?></span>
                                <?php endif; ?>
                                <?php if ($deep && $item['children']) : ?>
                                    <ul class="list-unstyled croute-mega-sub">
                                        <?php foreach ($item['children'] as $sub) : ?>
                                            <?php if ($sub['type'] === 'divider' || $sub['href'] === null) :
                                                continue;
                                            endif; ?>
                                            <li><?= $Croute->anchor($sub, 'dropdown-item', $Croute->label($sub)) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($teaser) : ?>
            <?php
            $image = $Croute->image($teaser);
            $card = ($image ? '<img class="croute-mega-teaser-image" src="' . h($image) . '" alt="" loading="lazy">' : '')
                . '<span class="croute-mega-teaser-body"><span class="croute-mega-teaser-title">'
                . $Croute->label(['icon' => null] + $teaser) . '</span>'
                . ($teaser['description'] ? '<span class="croute-mega-teaser-text">' . h($teaser['description']) . '</span>' : '')
                . '</span>';
            ?>
            <aside class="croute-mega-teaser">
                <?= $teaser['href'] !== null
                    ? $Croute->anchor($teaser, 'dropdown-item croute-mega-teaser-card', $card)
                    : '<div class="croute-mega-teaser-card">' . $card . '</div>' ?>
            </aside>
        <?php endif; ?>
    </div>
</div>
