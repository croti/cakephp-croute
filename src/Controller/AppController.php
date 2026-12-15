<?php
declare(strict_types=1);

namespace Croute\Controller;

use App\Controller\AppController as BaseController;
use Cake\Core\Configure;
use Cake\Event\EventInterface;

/**
 * Base of the editor controllers. Extends the application's AppController,
 * so its authentication, authorization and theme apply to the editor too.
 */
class AppController extends BaseController
{
    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        if (!$this->components()->has('Flash')) {
            $this->loadComponent('Flash');
        }
        // The editor's templates live in Manage/ whatever the routing prefix.
        if (str_starts_with(static::class, 'Croute\\Controller\\Manage\\')) {
            $this->viewBuilder()->setTemplatePath('Manage/' . $this->getName());
        }
    }

    /**
     * Layout from `Croute.editor.layout`; whether the layout shows the title,
     * actions and breadcrumbs (`Croute.editor.useBlocks`).
     *
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event
     * @return void
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);

        $layout = Configure::read('Croute.editor.layout');
        if (is_string($layout) && $layout !== '') {
            $this->viewBuilder()->setLayout($layout);
        }
        $this->set('crouteUseBlocks', (bool)Configure::read('Croute.editor.useBlocks'));
    }
}
