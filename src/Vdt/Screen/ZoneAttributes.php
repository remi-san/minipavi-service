<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Vdt\Screen\Attribute\Masking;
use MiniPaviService\Vdt\Screen\Attribute\Underlining;

/**
 * The zone attributes: the background colour, masking and underlining. In text, a delimiter
 * sets them for the cells after it on its row (Zone); the cursor's (Attributes) are the last
 * ones applied, in mosaic the background colour and the separation (underlining) at once.
 * Immutable.
 */
final readonly class ZoneAttributes
{
    public function __construct(
        public Color $background,
        public Masking $masking,
        public Underlining $underlining,
    ) {}

    /**
     * No zone: black, neither masked nor underlined, as the Minitel starts
     */
    public static function none(): self
    {
        return new self(Color::Black, Masking::Unmask, Underlining::NoUnderline);
    }

    /**
     * These attributes, with this background colour
     */
    public function withBackground(Color $background): self
    {
        return new self($background, $this->masking, $this->underlining);
    }

    /**
     * These attributes, masked or not
     */
    public function withMasking(Masking $masking): self
    {
        return new self($this->background, $masking, $this->underlining);
    }

    /**
     * These attributes, underlined or not
     */
    public function withUnderlining(Underlining $underlining): self
    {
        return new self($this->background, $this->masking, $underlining);
    }
}
