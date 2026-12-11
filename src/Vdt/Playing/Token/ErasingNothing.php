<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Playing\Token;

/**
 * A token that erases nothing (any but a clear screen): its bytes are kept as read over other
 * content. The base of every token but ClearScreen, so that the rule is written once.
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

    public function drawnOver(): string
    {
        return $this->source;
    }
}
