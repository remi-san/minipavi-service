<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Core\Context\Signing\ContextSigner;
use MiniPaviService\Core\Context\Signing\UnsignedContext;
use Psr\Log\LoggerInterface;

/**
 * The context not signed (KernelBuilder::withUnsignedContext()): a user can forge it
 *
 * @internal
 */
final readonly class NoContextSigning implements ContextSigning
{
    /**
     * UnsignedContext, logging a warning
     */
    public function signer(LoggerInterface $logger): ContextSigner
    {
        $logger->warning('The context is not signed: it can be forged');

        return new UnsignedContext();
    }
}
