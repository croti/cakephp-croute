<?php
declare(strict_types=1);

namespace TestApp\Controller\Admin;

use Croute\Attribute\Nav;
use TestApp\Controller\AppController;

#[Nav(label: 'Dashboard', icon: 'speedometer', menu: 'admin', order: 1)]
class DashboardController extends AppController
{
    public function index(): void
    {
    }
}
