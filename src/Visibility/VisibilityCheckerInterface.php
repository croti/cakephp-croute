<?php
declare(strict_types=1);

namespace Croute\Visibility;

use Cake\Http\ServerRequest;

/**
 * Extra visibility rules for menu items, e.g. roles and permissions of a
 * user management plugin. Configure the class under
 * `Croute.visibilityChecker`.
 *
 * Croute checks its own rules first (active, all/guests/users, time
 * window); the checker is asked only for items that passed them.
 */
interface VisibilityCheckerInterface
{
    /**
     * @param array<string, mixed> $item The stored item: id, type, title, permissions, options, ...
     * @param \Cake\Http\ServerRequest|null $request Current request (identity attribute etc.)
     * @return bool
     */
    public function isVisible(array $item, ?ServerRequest $request): bool;
}
