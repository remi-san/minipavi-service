<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\CoveredCells;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Screen\Zones;

/**
 * A character content drew, kept to be written again (StillShownWriter): a delimiter
 * starting a zone, or another character. Immutable.
 *
 * @internal
 */
final readonly class DrawnCharacter
{
    /**
     * @param ?Zone $delimiter the zone it starts as a delimiter, a space; null if it isn't one
     */
    public function __construct(
        private Position $position,
        private string $bytes,
        private Attributes $attributes,
        private ?Zone $delimiter,
    ) {}

    /**
     * The cells of the screen it covers (CoveredCells): a wide one at the last column covers
     * only that one
     *
     * @return list<array{int, int}> each cell's row and column
     */
    public function cells(): array
    {
        $cells = [];
        foreach (CoveredCells::of($this->position->row, $this->position->col, $this->attributes) as $cell) {
            if (!ScreenSize::hasColumn($cell[1])) {
                continue;
            }
            $cells[] = $cell;
        }

        return $cells;
    }

    /**
     * Writes it with writer, in the zone the cells written before it on its row leave
     * (zones, which it is drawn in too)
     */
    public function writeWith(Writer $writer, Zones $zones): void
    {
        if ($this->delimiter !== null) {
            $zones->delimiter($this->position, $this->attributes, $this->delimiter);
            $writer->delimiter($this->position, $this->attributes, $this->delimiter);
            return;
        }
        $zone = $zones->before($this->position->row, $this->position->col);
        $zones->draw($this->position, $this->attributes);
        $writer->glyph($this->position, $this->bytes, $this->attributes, $zone);
    }
}
