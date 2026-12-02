<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Playing\Token;

/**
 * A token that erases nothing (any but a clear screen): its bytes are kept as read, after
 * content as over it
 *
 * A base class, rather than each token implementing appendTo() and drawnOver(): it holds the
 * one rule every token but ClearScreen follows (its bytes as read, after content and over it),
 * and the bytes it applies to. Each of the 13 tokens extending it only gives its bytes and how
 * it plays (playOn()); writing the rule in each would repeat it 13 times. ClearScreen, the
 * one token that erases, implements Token itself.
 *
 * @internal
 */
abstract readonly class ErasingNothing implements Token
{
    /**
     * @param string $source the bytes as read, to write the content back unchanged
     */
    public function __construct(
        private string $source,
    ) {}

    public function appendTo(string $content): string
    {
        return $content . $this->source;
    }

    public function drawnOver(): string
    {
        return $this->source;
    }
}
