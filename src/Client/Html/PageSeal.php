<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Gateway\RefusedRequestException;

/**
 * Seals what HtmlForm's page posts back that the browser mustn't change (its input, the lines
 * kept without one) to the page's context: signed (PageSigner) with a hash of that context, so
 * that it is read back only with it. The context picks the route, so the controller reading
 * the input: an input signed for another page, posted with this page's context, would give
 * its controller keys and lines it never asked for.
 */
final readonly class PageSeal
{
    // Between the hash of the context and the value
    private const SEPARATOR = '.';

    public function __construct(
        private PageSigner $signer,
    ) {}

    /**
     * The value, signed for the page of this context
     */
    public function seal(string $value, string $context): string
    {
        return $this->signer->sign(self::hash($context) . self::SEPARATOR . $value);
    }

    /**
     * The value sealed by seal() for the page of this context
     *
     * @throws RefusedRequestException if the signer didn't sign it, or it is past its lifetime
     *                                 (PageSigner::verify())
     * @throws RefusedPageException if it was sealed for another context
     */
    public function open(string $sealed, string $context): string
    {
        $parts = explode(self::SEPARATOR, $this->signer->verify($sealed), limit: 2);
        if (\count($parts) !== 2 || !hash_equals(self::hash($context), $parts[0])) {
            throw new RefusedPageException('Posted a value of the page signed for another context');
        }

        return $parts[1];
    }

    private static function hash(string $context): string
    {
        return hash('sha256', $context);
    }
}
