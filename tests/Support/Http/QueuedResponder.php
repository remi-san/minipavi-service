<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Http;

use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Gateway\Responder;

/**
 * A service that responds to each request with the next of the responses it is given, and
 * keeps the requests, for a client that calls it again (HtmlClient, a direct call). Called
 * once more than it has responses, it fails
 */
final class QueuedResponder implements Responder
{
    /** @var list<GatewayRequest> the requests it was sent, in order */
    public array $requests = [];

    /** @var list<?GatewayResponse> */
    private array $responses;

    public function __construct(?GatewayResponse ...$responses)
    {
        $this->responses = array_values($responses);
    }

    public function handle(GatewayRequest $request): ?GatewayResponse
    {
        $this->requests[] = $request;
        if ($this->responses === []) {
            throw new \LogicException('No response left for the request');
        }

        return array_shift($this->responses);
    }
}
