<?php

declare(strict_types=1);

namespace MiniPaviService\Core\Routing;

use MiniPaviService\MiniPaviServiceException;

/**
 * A route the router doesn't have (Router::route()): a context at such a route (e.g. removed in
 * a new version), which Service starts again at the default route, or a controller going to it
 * (ChangePage), an error of the service. Not an UnreadableContextException, nor a
 * \RuntimeException: such a context is valid, but out of date.
 */
final class UnknownRouteException extends \Exception implements MiniPaviServiceException
{
    /**
     * @param list<array-key> $routes the names of the routes the router has (one made of digits
     *                              as an int, as PHP makes an array key of it)
     */
    public function __construct(
        public readonly string $route,
        array $routes,
    ) {
        parent::__construct("Unknown route \"{$route}\" (routes: " . implode(', ', $routes) . ')');
    }
}
