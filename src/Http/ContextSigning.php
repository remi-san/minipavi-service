<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Core\Context\Signing\ContextSigner;
use MiniPaviService\InvalidValueException;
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
     *
     * @param int $lifetime seconds a context it signs is valid for, if it signs it
     *
     * @throws InvalidValueException for a lifetime under a second or over a year
     *                               (HmacContextSigner::MAX_LIFETIME), if it signs it
     */
    public function signer(int $lifetime, LoggerInterface $logger): ContextSigner;
}
