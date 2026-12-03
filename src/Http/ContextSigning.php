<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Core\Context\Signing\ContextSigner;
use Psr\Log\LoggerInterface;

/**
 * How the service chose to sign its context (KernelBuilder): with a key (KeyContextSigning),
 * or not at all (NoContextSigning)
 *
 * @internal
 */
interface ContextSigning
{
    /**
     * The signer signing the context as chosen, logging what the service should know of it
     */
    public function signer(LoggerInterface $logger): ContextSigner;
}
