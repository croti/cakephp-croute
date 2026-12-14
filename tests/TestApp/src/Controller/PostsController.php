<?php
declare(strict_types=1);

namespace TestApp\Controller;

use Cake\Event\EventInterface;
use Croute\Attribute\Nav;

#[Nav(label: 'Posts', icon: 'file-text', group: 'Content', menu: 'admin', order: 10, description: 'All posts')]
class PostsController extends AppController
{
    public function beforeFilter(EventInterface $event): void
    {
    }

    public function index(): void
    {
    }

    public function view(int $id): void
    {
    }

    #[Nav(label: 'New post', icon: 'plus-lg', order: 20)]
    public function add(): void
    {
    }

    #[Nav(hidden: true)]
    public function export(): void
    {
    }

    public static function make(): void
    {
    }

    protected function secret(): void
    {
    }
}
