<?php

declare(strict_types=1);

namespace MiniPaviService\Client\MiniPavi;

use MiniPaviService\Client\Client;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\RefusedRequestException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Client of the MiniPavi gateway, through its MiniPaviGateway (MiniPaviCliGateway, the static
 * MiniPaviCli), which reads the gateway's request and sends it the response itself: the
 * exchange (MiniPaviExchange) and the commands (MiniPaviCommandWriter) go through it. The
 * gateway reads the request itself, not from the PSR-7 request exchange() is given:
 * MiniPaviCliGateway reads it from PHP's globals, as MiniPaviCli does.
 */
final readonly class MiniPaviClient implements Client
{
    /**
     * @param MiniPaviGateway $gateway reads the gateway's request and sends it the response
     */
    public function __construct(
        private MiniPaviGateway $gateway = new MiniPaviCliGateway(),
    ) {}

    /**
     * The request the gateway reads (MiniPaviGateway::read()), a background call included.
     * The request given is not read: the gateway reads its own (MiniPaviCliGateway, from PHP's
     * globals)
     *
     * @throws RefusedRequestException for a request the gateway can't read
     *     (MiniPaviGateway::read())
     */
    public function exchange(ServerRequestInterface $request, string $serviceUrl): MiniPaviExchange
    {
        return new MiniPaviExchange($this->gateway, $this->gateway->read(), $serviceUrl);
    }

    public function unreadable(string $serviceUrl): MiniPaviExchange
    {
        return new MiniPaviExchange($this->gateway, new GatewayRequest(null), $serviceUrl);
    }
}
