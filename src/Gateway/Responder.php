<?php

declare(strict_types=1);

namespace MiniPaviService\Gateway;

/**
 * Responds to the gateway's requests: the service (Core\Service). A client calls it again
 * where it does what the gateway would (e.g. HtmlClient, a direct call)
 */
interface Responder
{
    /**
     * Response to a request of the gateway, null for none (e.g. a disconnection)
     */
    public function handle(GatewayRequest $request): ?GatewayResponse;
}
