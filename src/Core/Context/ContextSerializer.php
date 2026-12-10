<?php

declare(strict_types=1);

namespace MiniPaviService\Core\Context;

use MiniPaviService\Controller\Parameters\Values;
use MiniPaviService\Core\Context\Signing\ContextSigner;
use MiniPaviService\Core\Context\Signing\ExpiredContextException;
use MiniPaviService\Core\Context\Signing\ForgedContextException;
use MiniPaviService\Core\Context\Signing\UnsignedContext;
use MiniPaviService\Core\Routing\Router;
use MiniPaviService\Core\Routing\UnknownRouteException;
use MiniPaviService\InvalidValueException;

/**
 * The context as it goes to the gateway and comes back, as JSON, read back typed by the
 * router's routes. It is signed, so that a context the service didn't send isn't restored;
 * but one it sent can be sent again, and read (see ContextSigner): it holds navigation state
 * only, what a user mustn't undo or see belonging in the service's own storage.
 */
final readonly class ContextSerializer
{
    /**
     * @param ContextSigner $signer signs the context sent, and checks the one given back;
     *                              UnsignedContext not to sign it
     */
    public function __construct(
        private Router $router,
        private ContextSigner $signer = new UnsignedContext(),
    ) {}

    /**
     * @throws InvalidValueException if a parameter can't be JSON (e.g. text that isn't UTF-8)
     */
    public function serialize(Context $context): string
    {
        // The format, which SerializedContext reads back: each kept state by its value, each
        // kept parameters by theirs
        $states = [];
        $parameters = [];
        foreach ($context->kept() as $route => $kept) {
            $states[$route] = $kept->state->value;
            // An object, even empty: {} rather than []
            $parameters[$route] = (object) $kept->parameters->toArray();
        }
        try {
            return $this->signer->sign(json_encode(
                [
                    'route' => $context->route(),
                    'states' => (object) $states,
                    'parameters' => (object) $parameters,
                ],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ));
        } catch (\JsonException $e) {
            throw new InvalidValueException('Cannot serialize context: ' . $e->getMessage(), previous: $e);
        }
    }

    /**
     * The context of a new session of the router (Context::newSession()), serialized: at its
     * default route, keeping nothing
     */
    public function serializeNewSession(): string
    {
        return $this->serialize(Context::newSession($this->router));
    }

    /**
     * The context serialize() gave, typed by the router's routes: a state their enum doesn't
     * have is the initial one, invalid parameters get their defaults, and kept routes the
     * router doesn't have are dropped. A context without route (e.g. sent by another version
     * of the service) starts at the default route.
     *
     * @throws UnknownRouteException for a context at a route the router doesn't have
     * @throws ForgedContextException if the signer didn't sign it
     * @throws ExpiredContextException if it is past its lifetime
     * @throws UnreadableContextException if it isn't a JSON object
     */
    public function unserialize(string $serialized): Context
    {
        $context = SerializedContext::decode($this->signer->verify($serialized));
        $current = $context->route() ?? $this->router->defaultRoute();
        // Throws UnknownRouteException if the router doesn't have it
        $this->router->route($current);

        $routes = [];
        foreach ($context->routes() as $route) {
            if (!$this->router->has($route)) {
                continue;
            }

            $routes[$route] = $this->router->route($route)->restore(
                $context->state($route),
                new Values($context->values($route)),
            );
        }

        return new Context($this->router, $current, $routes);
    }
}
