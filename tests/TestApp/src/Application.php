<?php
declare(strict_types=1);

namespace TestApp;

use Cake\Http\BaseApplication;
use Cake\Http\Middleware\BodyParserMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\Routing\Middleware\RoutingMiddleware;
use Cake\Routing\RouteBuilder;
use Croute\CroutePlugin;

/**
 * Minimal application for the editor's integration tests.
 */
class Application extends BaseApplication
{
    public function bootstrap(): void
    {
        // The constructor replaced the global plugin collection.
        $this->addPlugin(new CroutePlugin(['path' => ROOT . DS]));
    }

    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        return $middlewareQueue
            ->add(new RoutingMiddleware($this))
            ->add(new BodyParserMiddleware());
    }

    public function routes(RouteBuilder $routes): void
    {
    }
}
