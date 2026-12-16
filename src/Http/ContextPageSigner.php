<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Client\Html\PageSigner;
use MiniPaviService\Core\Context\Signing\ContextSigner;
use MiniPaviService\Core\Context\Signing\ExpiredContextException;
use MiniPaviService\Core\Context\Signing\ForgedContextException;

/**
 * Signs what the web client's page posts back (PageSigner) with the service's context signer,
 * as it signs the context: with its key and lifetime (HmacContextSigner), or not at all
 * (UnsignedContext: then the browser can change it, as it can change the context). Each value
 * is signed with a prefix, so that a value of the page isn't taken as a context, nor a context
 * as a value of the page.
 *
 * @internal
 */
final readonly class ContextPageSigner implements PageSigner
{
    // Before each value signed: a context, JSON, never starts with it
    private const PREFIX = 'page:';

    public function __construct(
        private ContextSigner $signer,
    ) {}

    public function sign(string $value): string
    {
        return $this->signer->sign(self::PREFIX . $value);
    }

    /**
     * @throws ForgedContextException if it isn't a value signed by sign()
     * @throws ExpiredContextException if it is past its lifetime
     */
    public function verify(string $signed): string
    {
        $value = $this->signer->verify($signed);
        if (!str_starts_with($value, self::PREFIX)) {
            throw new ForgedContextException('Value of the page without its prefix');
        }

        return substr($value, offset: \strlen(self::PREFIX));
    }
}
