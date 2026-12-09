<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Gateway\Command\CallMode;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Gateway\Responder;

/**
 * The calls HtmlClient makes to the service at once (ServiceCallCommand), as the gateway makes
 * them after the user's action, which it counts: five in a row at most. One per exchange.
 *
 * @internal
 */
final class HtmlServiceCalls
{
    // The calls at once the gateway makes in a row: past them, it waits for a key (MiniPavi
    // 1.6.1, MiniPavi::processResponseFromService(), directCallNum)
    private const MAX_IN_A_ROW = 5;

    private int $made = 0;

    /**
     * @param Responder $service the service called
     * @param GatewayRequest $request the user's: its lines typed, which the gateway still has,
     *                                go with each call
     */
    public function __construct(
        private readonly Responder $service,
        private readonly GatewayRequest $request,
    ) {}

    /**
     * The service's response to a call at once, as the gateway makes it: with the key of its
     * mode (CallMode::key()), the lines of the user's request, and context. Null past the
     * gateway's limit, which then waits for a key, or for no response
     */
    public function call(CallMode $mode, string $context): ?GatewayResponse
    {
        if ($this->made >= self::MAX_IN_A_ROW) {
            return null;
        }
        $this->made++;

        return $this->service->handle(
            new GatewayRequest($mode->key(), $this->request->content, $context, $this->request->terminal),
        );
    }
}
