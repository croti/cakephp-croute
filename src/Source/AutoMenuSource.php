<?php
declare(strict_types=1);

namespace Croute\Source;

use Croute\Discovery\AutoMenu;
use function Cake\I18n\__d;

/**
 * Built-in source `automatic`: inserts an automatic menu built from the
 * #[Nav] attributes. Editor option: `menu` (the handle).
 */
class AutoMenuSource implements SourceInterface
{
    /**
     * @param \Croute\Discovery\AutoMenu $autoMenu Builder
     */
    public function __construct(protected AutoMenu $autoMenu = new AutoMenu())
    {
    }

    /**
     * @inheritDoc
     */
    public function label(): string
    {
        return __d('croute', 'Automatic menu (from the controllers)');
    }

    /**
     * @inheritDoc
     */
    public function editorOptions(): array
    {
        return ['menu' => $this->autoMenu->handles()];
    }

    /**
     * @inheritDoc
     */
    public function nodes(array $options = []): array
    {
        $menu = $options['menu'] ?? null;

        return is_string($menu) && $menu !== '' ? $this->autoMenu->build($menu) : [];
    }
}
