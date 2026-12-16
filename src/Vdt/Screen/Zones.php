<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;

/**
 * The zones of a screen, as the Minitel draws them (MiniPavi's emulator, vdu.js, drawRow()):
 * along each row, a delimiter starts its zone; a mosaic or empty cell ends its background and
 * underline, but not its masking. A tall character covers the row above too. Cells are rows
 * and columns, as they may be off the screen.
 *
 * @internal
 */
final class Zones
{
    /**
     * @var array<int, array<int, ?Zone>> the text cells, by row, then column (from 1): the zone
     *                                    a delimiter starts, null for another text cell
     */
    private array $text = [];

    /**
     * @var array<int, array<int, Color>> the background of the mosaic cells, by row, then
     *                                    column (from 1); one a text cell was drawn over may
     *                                    stay, as the text cells are read first
     */
    private array $mosaic = [];

    /**
     * Draws a delimiter starting zone at position, as wide and as high as these attributes
     * make it (CoveredCells): on the row above too, when it is tall
     */
    public function delimiter(Position $position, Attributes $attributes, Zone $zone): void
    {
        foreach (CoveredCells::of($position->row, $position->col, $attributes) as [$cellRow, $cellCol]) {
            $this->text[$cellRow][$cellCol] = $zone;
        }
    }

    /**
     * Draws a character at position, with these attributes: a text one, or a mosaic one, on
     * its background; a tall one (Attributes::height()) on the row above too (CoveredCells)
     */
    public function draw(Position $position, Attributes $attributes): void
    {
        $this->drawAt($position->row, $position->col, $attributes);
    }

    /**
     * CAN at position: spaces up to the last column, the first one a delimiter starting
     * delimiter, if not null (MiniPavi's emulator, decoder.js, clear("eol"))
     */
    public function clearLine(Position $position, Attributes $attributes, ?Zone $delimiter): void
    {
        for ($cleared = $position->col; $cleared <= ScreenSize::COLS; $cleared++) {
            $this->drawAt($position->row, $cleared, $attributes);
        }
        if ($delimiter !== null) {
            $this->delimiter($position, $attributes, $delimiter);
        }
    }

    /**
     * Clears rows 1 to ROWS (a clear screen: the status row stays)
     */
    public function clear(): void
    {
        for ($row = 1; $row <= ScreenSize::ROWS; $row++) {
            unset($this->text[$row], $this->mosaic[$row]);
        }
    }

    /**
     * Scrolls the screen up by rows, down if negative (ScrollListener::scrolled()): the zones
     * move with their rows (ScrolledRows)
     */
    public function scrolled(int $rows): void
    {
        $this->text = ScrolledRows::of($this->text, $rows);
        $this->mosaic = ScrolledRows::of($this->mosaic, $rows);
    }

    /**
     * The zone a text cell at row, col is in, if it isn't a delimiter: what the cells before it
     * on its row leave, from column 1 (drawRow())
     */
    public function before(int $row, int $col): Zone
    {
        return $this->beforeFrom(Zone::none(), $row, from: 1, col: $col);
    }

    /**
     * The zone a text cell at row, col is in, if it isn't a delimiter, when the cells before
     * column from leave zone: what the cells from that column to it leave (before())
     */
    public function beforeFrom(Zone $zone, int $row, int $from, int $col): Zone
    {
        for ($before = $from; $before < $col; $before++) {
            $zone = $this->after($zone, $row, $before);
        }

        return $zone;
    }

    /**
     * What each cell of row shows, by column from 1 to COLS (Zone::shownWith()): a text cell
     * the zone it is in, a delimiter, mosaic or empty cell its own background, with the
     * masking before it: what after() leaves, but for a delimiter, which doesn't show its
     * zone. The row is walked once, from column 1 (drawRow()).
     *
     * @return array<int, Zone>
     */
    public function ofRow(int $row): array
    {
        $shown = [];
        $zone = Zone::none();
        for ($col = 1; $col <= ScreenSize::COLS; $col++) {
            $delimiter = $this->text[$row][$col] ?? null;
            $after = $this->after($zone, $row, $col);
            $shown[$col] = $delimiter === null ? $after : $zone->on($delimiter->background());
            $zone = $after;
        }

        return $shown;
    }

    /**
     * Draws a character at row, col, with these attributes, in each cell it covers
     * (CoveredCells)
     */
    private function drawAt(int $row, int $col, Attributes $attributes): void
    {
        foreach (CoveredCells::of($row, $col, $attributes) as [$cellRow, $cellCol]) {
            $this->drawCell($cellRow, $cellCol, $attributes);
        }
    }

    /**
     * Draws a character in the cell at row, col, with these attributes: a text one, or a
     * mosaic one, on its background
     */
    private function drawCell(int $row, int $col, Attributes $attributes): void
    {
        if ($attributes->isMosaic()) {
            unset($this->text[$row][$col]);
            $this->mosaic[$row][$col] = $attributes->background();
            return;
        }
        $this->text[$row][$col] = null;
    }

    /**
     * The zone after the cell at row, col, from zone before it: the one a delimiter starts,
     * the same after another text cell, its background after a mosaic or empty one
     */
    public function after(Zone $zone, int $row, int $col): Zone
    {
        if (!\array_key_exists($col, $this->text[$row] ?? [])) {
            return $zone->on($this->mosaic[$row][$col] ?? Color::Black);
        }

        return $this->text[$row][$col] ?? $zone;
    }
}
