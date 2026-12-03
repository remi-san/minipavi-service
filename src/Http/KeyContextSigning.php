<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Core\Context\Signing\ContextSigner;
use MiniPaviService\Core\Context\Signing\HmacContextSigner;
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
     * HmacContextSigner, with the key
     */
    public function signer(LoggerInterface $logger): ContextSigner
    {
        return new HmacContextSigner($this->key);
    }
}
