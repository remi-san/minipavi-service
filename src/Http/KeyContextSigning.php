<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Core\Context\Signing\ContextSigner;
use MiniPaviService\Core\Context\Signing\HmacContextSigner;
use MiniPaviService\Core\Context\Signing\SystemClock;
use Psr\Log\LoggerInterface;

/**
 * The context signed with a key (KernelBuilder::withContextKey())
 *
 * @internal
 */
final readonly class KeyContextSigning implements ContextSigning
{
    public function __construct(
        #[\SensitiveParameter]
        private string $key,
    ) {}

    /**
     * HmacContextSigner, with the key and the lifetime, on the system's clock
     */
    public function signer(int $lifetime, LoggerInterface $logger): ContextSigner
    {
        return new HmacContextSigner(new SystemClock(), $this->key, $lifetime);
    }
}
