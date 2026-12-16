<?php

declare(strict_types=1);

namespace MiniPaviService\Core\Context;

use MiniPaviService\Controller\Parameters\Parameters;
use MiniPaviService\Controller\Response;
use MiniPaviService\Controller\State;
use MiniPaviService\Core\Routing\RouteContext;
use MiniPaviService\Core\Routing\Router;
use MiniPaviService\Core\Routing\UnknownRouteException;
use MiniPaviService\Minitel\Key;
use MiniPaviService\Minitel\Terminal;

/**
 * User context, sent to the gateway with each response (ContextSerializer) and given back with
 * the next request: the current route, and the state and parameters each route keeps, typed
 * as its controller declares them (a RouteContext per route). A route without any has its controller's initial
 * state and the defaults of its parameters.
 */
final class Context
{
    /**
     * @param array<array-key, RouteContext<State, Parameters>> $routes what each route keeps, by
     *                                                              route (a name made of digits,
     *                                                              such as '1', as an int key, as
     *                                                              PHP makes it)
     */
    public function __construct(
        private Router $router,
        private string $route,
        private array $routes = [],
    ) {}

    /**
     * Context of a new session: at the router's default route, keeping nothing
     */
    public static function newSession(Router $router): self
    {
        return new self($router, $router->defaultRoute());
    }

    /**
     * What each route keeps (the current one once used, and those restored), by route: its
     * state and parameters, typed by its controller, as snapshots the caller can't change the
     * context with. A route named by digits ('1') is an int key, as PHP makes it.
     *
     * @return array<array-key, KeptRoute<State, Parameters>>
     */
    public function kept(): array
    {
        return array_map(
            static fn(RouteContext $route) => new KeptRoute($route->state(), $route->parameters()),
            $this->routes,
        );
    }

    /**
     * Name of the current route
     */
    public function route(): string
    {
        return $this->route;
    }

    /**
     * Leaves the current route for another (ChangePage): the controller left starts
     * again next time (it keeps nothing), and the one of route starts again now, at its initial
     * state, with parameters (null: their defaults), whatever either kept before
     *
     * @param ?Parameters $parameters of the class route's controller declares
     *
     * @throws UnknownRouteException for an unknown route
     * @throws \LogicException for parameters of another class than its controller's: in both
     *                         cases, the context stays as it was
     */
    public function leaveFor(string $route, ?Parameters $parameters = null): void
    {
        // The target first: if it can't be entered, nothing changes
        $target = $this->start($route);
        $target->keep(state: null, parameters: $parameters);
        // The route left keeps nothing: its controller starts again, as with no entry
        unset($this->routes[$this->route]);
        $this->route = $route;
        $this->routes[$route] = $target;
    }

    /**
     * State of the current route: the one kept, or its controller's initial state. The first
     * call starts the current route if it kept nothing, and keeps it (in kept(), and so in the
     * serialized context)
     */
    public function state(): State
    {
        return $this->current()->state();
    }

    /**
     * Parameters of the current route: the ones kept, or the defaults of its controller's. The
     * first call starts the current route if it kept nothing, and keeps it (in kept(), and so in
     * the serialized context)
     */
    public function parameters(): Parameters
    {
        return $this->current()->parameters();
    }

    /**
     * Keeps the state and parameters of the current route (RouteContext::keep())
     *
     * @param ?State $state a case of the enum of its controller's states; null: the initial one
     * @param ?Parameters $parameters of the class its controller declares; null: the defaults
     *
     * @throws \LogicException for a state or parameters of other types than the controller's:
     *                         the context then stays as it was
     */
    public function keep(?State $state, ?Parameters $parameters): void
    {
        // keep() replaces both the state and the parameters: what the route kept before doesn't
        // matter. Kept only once keep() succeeds: if it throws, the route keeps what it did
        $route = $this->start($this->route);
        $route->keep($state, $parameters);
        $this->routes[$this->route] = $route;
    }

    /**
     * Runs the controller of the current route on its state and parameters, and the input of
     * the gateway
     *
     * @param list<string> $content
     */
    public function run(?Key $key, array $content, Terminal $terminal): Response
    {
        return $this->current()->run($key, $content, $terminal);
    }

    /**
     * What the current route keeps: started on first use if it kept nothing, then kept, so
     * that state(), parameters(), keep() and run() all work on the same one
     *
     * @return RouteContext<State, Parameters>
     */
    private function current(): RouteContext
    {
        return $this->routes[$this->route] ??= $this->start($this->route);
    }

    /**
     * What route keeps as it starts: its controller's initial state, the defaults of its
     * parameters (Route::start())
     *
     * @return RouteContext<State, Parameters>
     *
     * @throws UnknownRouteException for an unknown route
     */
    private function start(string $route): RouteContext
    {
        return $this->router->route($route)->start();
    }
}
