<?php

declare(strict_types=1);

namespace MiniPaviService\Controller\Response;

use MiniPaviService\Controller\Flow;
use MiniPaviService\Controller\Parameters\Parameters;
use MiniPaviService\Controller\Response;
use MiniPaviService\Gateway\GatewayResponse;

/**
 * Switches to the controller of another route, which runs at once from its initial state,
 * with the given parameters (its own) and without the user's input. The controller left is
 * reset.
 *
 * @implements Response<never>
 */
final readonly class ChangePage implements Response
{
    /**
     * @param string $route route of the target controller
     * @param ?Parameters $parameters parameters of the target controller, of the class it
     *                                declares; null: their defaults
     */
    public function __construct(
        private string $route,
        private ?Parameters $parameters = null,
    ) {}

    public function continueWith(Flow $flow): GatewayResponse
    {
        return $flow->goTo($this->route, $this->parameters);
    }
}
