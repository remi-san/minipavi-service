<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Minitel\Span;

/**
 * An input of HtmlClient's page, over the cells of the screen where the user types (a line of
 * an input field, or a field of a form), the text it is prefilled with, and whether it is
 * masked (a password's)
 */
final readonly class HtmlField
{
    public function __construct(
        public Span $span,
        public string $text = '',
        public bool $masked = false,
    ) {}
}
