<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

/**
 * The part of its character a cell shows, as MiniPavi's emulator keeps it (decoder.js,
 * printG0Char()): a half, or a quarter, of a character bigger than a cell, or the whole.
 */
final readonly class Part
{
    /**
     * @param bool $right whether the cell shows the right half of a double-width character
     * @param bool $bottom whether the cell shows the bottom half of a double-height character
     */
    public function __construct(
        private bool $right,
        private bool $bottom,
    ) {}

    /**
     * Whether the cell shows the right half of a double-width character
     */
    public function isRight(): bool
    {
        return $this->right;
    }

    /**
     * Whether the cell shows the bottom half of a double-height character
     */
    public function isBottom(): bool
    {
        return $this->bottom;
    }
}
