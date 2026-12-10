<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Display;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Vdt\Screen\Attribute\TextColor;
use MiniPaviService\Vdt\Vdt;

/**
 * Horizontal line made of a repeated character (<line> in the page XML format)
 */
final readonly class Line implements Element
{
    // Characters for char="top", "middle" and "bottom" in the configuration, which the
    // Minitel draws as a line: across the bottom of each cell (top, to go above what follows),
    // across its middle, and across its top (bottom, to go below what precedes)
    public const TOP = '_';
    public const MIDDLE = "\x60";
    public const BOTTOM = "\x7E";

    // The character, along the span
    private Vdt $characters;

    /**
     * @param string $char any character shown in one cell, encoded as text (Vdt::text()): a G2
     *                     one too (é, £, →...)
     *
     * @throws InvalidValueException for a character not shown in one cell (e.g. ß, shown as ss)
     */
    public function __construct(
        private Span $span,
        string $char,
        private Color $color,
    ) {
        $this->characters = Vdt::repeatedText($char, $span->length);
    }

    public function toVdt(Terminal $terminal): Vdt
    {
        return Vdt::join(
            Vdt::position($this->span->start),
            Vdt::attributes(new TextColor($this->color)),
            $this->characters,
        );
    }
}
