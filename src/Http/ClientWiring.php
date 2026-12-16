<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Client\Client;
use MiniPaviService\Core\Context\Signing\ContextSigner;

/**
 * What the client of a ServiceClient is wired from, once the service's context signer is
 * chosen (KernelBuilder::build()), so that the client can sign what it hands the user with it:
 * a client given as it is (GivenClient), or the browsers' (WebClientWiring)
 */
interface ClientWiring
{
    /**
     * The client, for a service signing its context with signer
     */
    public function client(ContextSigner $signer): Client;
}
