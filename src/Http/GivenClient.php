<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Client\Client;
use MiniPaviService\Core\Context\Signing\ContextSigner;

/**
 * A client given as it is, whatever signs the context: e.g. the gateway's (MiniPaviClient),
 * or a service's own, for another terminal
 */
final readonly class GivenClient implements ClientWiring
{
    public function __construct(
        private Client $client,
    ) {}

    public function client(ContextSigner $signer): Client
    {
        return $this->client;
    }
}
