<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Vdt\Screen\Attribute\Blinking;
use MiniPaviService\Vdt\Screen\Attribute\CharacterSize;
use MiniPaviService\Vdt\Screen\Attribute\Inversion;

/**
 * The character attributes, which apply to the next character drawn (Attributes): the text
 * (foreground) colour, the size, blinking and inverse video. Immutable.
 */
final readonly class CharacterAttributes
{
    public function __construct(
        public Color $foreground,
        public CharacterSize $size,
        public Blinking $blinking,
        public Inversion $inversion,
    ) {}

    /**
     * These attributes, with this text (foreground) colour
     */
    public function withForeground(Color $foreground): self
    {
        return new self($foreground, $this->size, $this->blinking, $this->inversion);
    }

    /**
     * These attributes, with this character size
     */
    public function withSize(CharacterSize $size): self
    {
        return new self($this->foreground, $size, $this->blinking, $this->inversion);
    }

    /**
     * These attributes, blinking or not
     */
    public function withBlinking(Blinking $blinking): self
    {
        return new self($this->foreground, $this->size, $blinking, $this->inversion);
    }

    /**
     * These attributes, in inverse video or not
     */
    public function withInversion(Inversion $inversion): self
    {
        return new self($this->foreground, $this->size, $this->blinking, $inversion);
    }
}
