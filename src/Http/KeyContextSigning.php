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
     * HmacContextSigner, with the key and the lifetime, on the system's clock, logging a
     * warning if the key is under HmacContextSigner::MIN_KEY_LENGTH bytes
     */
    public function signer(int $lifetime, LoggerInterface $logger): ContextSigner
    {
        if (\strlen($this->key) < HmacContextSigner::MIN_KEY_LENGTH) {
            $logger->warning(
                'The key signing the context is under '
                . HmacContextSigner::MIN_KEY_LENGTH
                . ' bytes: it can be guessed',
            );
        }

        return new HmacContextSigner(new SystemClock(), $this->key, $lifetime);
    }
}
