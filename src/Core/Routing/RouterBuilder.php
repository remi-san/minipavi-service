<?php

declare(strict_types=1);

namespace MiniPaviService\Core\Routing;

use MiniPaviService\Controller;
use MiniPaviService\Controller\Parameters\Parameters;
use MiniPaviService\Controller\State;

/**
 * Builds the Router of a service: its default route, then its routes, one by one (e.g. by a
 * container, with lazy controllers); build() fails if the default route isn't one of them.
 *
 * Unlike KernelBuilder, which gives a copy for each change, it changes itself (addRoute()):
 * a container calling addRoute() on it (PHP-DI's method()) ignores what the call returns.
 */
final class RouterBuilder
{
    /** @var array<array-key, Route<State, Parameters>> by name (a name of digits as an int key, as PHP makes it) */
    private array $routes = [];

    /**
     * @param string $defaultRoute route of new connections, one of the routes added
     */
    public function __construct(
        private readonly string $defaultRoute,
    ) {}

    /**
     * Adds a route, binding its controller with the types of what it keeps (Route)
     *
     * @template TState of State
     * @template TParameters of Parameters
     *
     * @param Controller<TState, TParameters> $controller
     *
     * @throws \LogicException for a route already added: two routes of the same name (e.g. a
     *                         typo in the wiring) would leave one of the controllers out
     */
    public function addRoute(string $name, Controller $controller): self
    {
        if (array_key_exists($name, $this->routes)) {
            throw new \LogicException("Route \"{$name}\" is added twice");
        }
        $this->routes[$name] = new Route($controller);

        return $this;
    }

    /**
     * @throws \LogicException if the default route isn't one of the routes added
     */
    public function build(): Router
    {
        return new Router($this->defaultRoute, $this->routes);
    }
}
