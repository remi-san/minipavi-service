<?php

declare(strict_types=1);

namespace MiniPaviService\Controller;

use MiniPaviService\Gateway\GatewayResponse;

/**
 * What a controller returns: what comes next (continueWith()), through a Flow. It doesn't
 * change the context: it asks the Flow to keep the controller's state and parameters
 * (KeepingResponse), then to respond to the gateway or run another controller.
 *
 * Each response class gives the state it usually keeps; $state and $parameters keep others.
 * TState is the controller's State enum, so that static analysis reports a response keeping
 * another enum's state; ChangePage keeps none (Response<never>).
 *
 * @template-covariant TState of State
 */
interface Response
{
    /**
     * What comes next: keep a state and parameters for this controller (Flow::keep()), then
     * respond to the gateway (Flow::respond()) or run another controller (Flow::goTo()); gives
     * the gateway response the request ends with
     *
     * @param Flow<TState> $flow
     */
    public function continueWith(Flow $flow): GatewayResponse;
}
