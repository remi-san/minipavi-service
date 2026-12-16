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
     * the start of the content: moved with its row, but on row 0, which doesn't scroll. Only
     * for a character the scrolls since it was drawn left whole (staysWholeScrolling())
     */
    public function shownAfter(int $scrolled): self
    {
        if ($this->position->row === 0) {
            return $this;
        }
        $row = $this->position->row - ($scrolled - $this->scrolled);

        return new self(
            new Position($row, $this->position->col),
            $this->bytes,
            $this->attributes,
            $this->delimiter,
            $scrolled,
        );
    }

    /**
     * Whether it stays whole as the screen, scrolled up by scrolled rows from the start of the
     * content, scrolls up by more rows (down if negative): all its cells on row 0, which stays,
     * or all on rows the scroll moves to rows 1 to ROWS (ScrolledRows), none lost
     */
    public function staysWholeScrolling(int $scrolled, int $by): bool
    {
        $rows = array_column($this->shownAfter($scrolled)->cells(), 0);
        if (max($rows) === 0) {
            return true;
        }
        foreach ($rows as $row) {
            if ($row < 1 || ($row - $by) < 1 || !ScreenSize::hasRow($row - $by)) {
                return false;
            }
        }

        return true;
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
