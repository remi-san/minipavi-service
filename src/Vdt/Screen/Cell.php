<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Vdt\Videotex;

/**
 * Character shown in a cell of the Screen, with its attributes (see Attributes), and the part
 * of it the cell shows (Part: a half, or a quarter, of a character bigger than a cell)
 */
final readonly class Cell
{
    public function __construct(
        public string $bytes,
        public Attributes $attributes,
        public Part $part,
    ) {}

    /**
     * This cell as shown in zone (ScreenCells, Zones::ofRow()): on its background, masked if it
     * is, and in text underlined if it is (Zone::shownWith())
     */
    public function inZone(Zone $zone): self
    {
        return new self($this->bytes, $zone->shownWith($this->attributes), $this->part);
    }

    /**
     * The character as text (UTF-8), as the Minitel shows it (G0Characters, G2Characters); a
     * mosaic cell as # when it has pixels or a background colour, a space otherwise
     */
    public function text(): string
    {
        if ($this->attributes->isMosaic()) {
            return $this->bytes === ' ' && $this->attributes->background() === Color::Black ? ' ' : '#';
        }
        $bytes = $this->shownBytes();

        return G2Characters::starts($bytes[0]) ? G2Characters::text($bytes) : G0Characters::text($bytes);
    }

    /**
     * The bytes of the character the Minitel shows: the error character (SUB) as 0x7F, a full
     * block, as MiniPavi's emulator prints it
     */
    public function shownBytes(): string
    {
        return $this->bytes === Videotex::SUB ? G0Characters::FULL_BLOCK : $this->bytes;
    }
}
