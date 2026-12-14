<?php
declare(strict_types=1);

namespace Croute\Model\Entity;

use Cake\ORM\Entity;

/**
 * A menu (navigation), addressed by its handle.
 *
 * @property int $id
 * @property string $handle
 * @property string $name
 * @property string|null $description
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property array<\Croute\Model\Entity\Item> $items
 */
class Menu extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => true,
        'id' => false,
        'created' => false,
        'modified' => false,
    ];
}
