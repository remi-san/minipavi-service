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
 * starting a zone, or another character. It is where it was drawn until the screen scrolls
 * (Screen\ScrollListener), which moves it with its rows (shownAfter()). Immutable.
 *
 * @internal
 */
final readonly class DrawnCharacter
{
    /**
     * @param ?Zone $delimiter the zone it starts as a delimiter, a space; null if it isn't one
     * @param int   $scrolled  how many rows the screen had scrolled up (down if negative) when
     *                         it was drawn, from the start of the content
     */
    public function __construct(
        private Position $position,
        private string $bytes,
        private Attributes $attributes,
        private ?Zone $delimiter,
        private int $scrolled,
    ) {}

    /**
     * Where it shows once the screen has scrolled up by scrolled rows (down if negative) from
     * the start of the content (cellAfter()). Only for a character the scrolls since it was
     * drawn left whole and on the screen (ShownCells)
     */
    public function shownAfter(int $scrolled): self
    {
        [$row, $col] = $this->cellAfter($scrolled);

        return new self(new Position($row, $col), $this->bytes, $this->attributes, $this->delimiter, $scrolled);
    }

    /**
     * The cell of its position once the screen has scrolled up by scrolled rows (down if
     * negative) from the start of the content: moved with its row, but on row 0, which doesn't
     * scroll. Its row may be off the screen, once it scrolled off it; that of a tall character
     * is the row of its bottom half
     *
     * @return array{int, int} the cell's row and column
     */
    public function cellAfter(int $scrolled): array
    {
        if ($this->position->row === 0) {
            return [0, $this->position->col];
        }

        return [$this->position->row - ($scrolled - $this->scrolled), $this->position->col];
    }

    /**
     * Whether a REP after it draws bytes again: those it was drawn with
     */
    public function repeats(string $bytes): bool
    {
        return $this->bytes === $bytes;
    }

    /**
     * Whether it is on two rows (Attributes::height()), the only characters a scroll can split
     */
    public function isTall(): bool
    {
        return $this->attributes->height() > 1;
    }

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
     * Writes it again where it was drawn, with writer, in zones (writeWith()), once the screen
     * is scrolled (ScrollRange::scrollTo()) from where the one written before it was drawn
     * (previous; null if none), as far as the screen went after that one only, to where it
     * was when this one was drawn. Row 0 doesn't scroll, so one on row 0 is written as the
     * screen is, and isn't one the next is scrolled from
     *
     * @return ?ScrollRange where this one was drawn, and how far the screen went after it
     *                      (Scrolls::rangeOf()), for the next one; previous for one on row 0
     */
    public function replayWith(
        Writer $writer,
        Zones $zones,
        Scrolls $scrolls,
        int $number,
        ?ScrollRange $previous,
    ): ?ScrollRange {
        if ($this->position->row === 0) {
            $this->writeWith($writer, $zones);
            return $previous;
        }
        $range = $scrolls->rangeOf($number, $this->scrolled);
        $previous?->scrollTo($range, $writer, $zones);
        $this->writeWith($writer, $zones);

        return $range;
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
