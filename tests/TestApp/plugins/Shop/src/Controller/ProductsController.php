<?php
declare(strict_types=1);

namespace Shop\Controller;

use Cake\Controller\Controller;
use Croute\Attribute\Nav;

#[Nav(label: 'Products', group: 'Content/Shop', menu: ['admin', 'main'])]
class ProductsController extends Controller
{
    public function index(): void
    {
    }
}
