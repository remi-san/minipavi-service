<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Minitel\InputDisplay;
use MiniPaviService\Minitel\Mask;
use MiniPaviService\Minitel\Span;

/**
 * An input of HtmlClient's page, over the cells of the screen where the user types (a line of
 * an input field, or a field of a form), the text it is prefilled with, its mask (a
 * password's), and the character the gateway draws in its empty cells
 */
final readonly class HtmlField
{
    /**
     * @param ?Mask $mask shown for each character typed; null: what is typed
     * @param string $spaceChar drawn in its empty cells (InputDisplay)
     */
    public function __construct(
        public Span $span,
        public string $text = '',
        public ?Mask $mask = null,
        public string $spaceChar = InputDisplay::SPACE_CHAR,
    ) {}

    /**
     * Whether it is masked (a password's)
     */
    public function isMasked(): bool
    {
        return $this->mask !== null;
    }
}
