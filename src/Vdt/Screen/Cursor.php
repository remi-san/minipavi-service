<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Screen\Attribute\Attribute;
use MiniPaviService\Vdt\Screen\Attribute\Charset;

/**
 * Cursor and attributes of a Minitel screen in page mode, as Videotex content moves them: the
 * attributes of the characters, and the zone attributes (Zone). As the Minitel does
 * (MiniPavi's emulator, decoder.js, locate() and moveCursor()), a positioning onto the status
 * row (row 0) keeps where the cursor was, with its attributes, for leaving the row (LF, or HT
 * from its last column)
 */
final class Cursor
{
    private int $row;
    private int $col;
    private Attributes $attributes;
    private Zone $zone;
    // The cursor when a positioning brought it onto row 0; before one did, a new cursor's
    private CursorState $beforeStatusRow;

    /**
     * A cursor at row 1, column 1, as a positioning there leaves it (CursorState::positioned())
     */
    public function __construct()
    {
        $this->beforeStatusRow = CursorState::positioned(1, col: 1);
        $this->restore($this->beforeStatusRow);
    }

    /**
     * A cursor at position, drawing with these attributes: to follow where what is drawn from
     * there goes (advance())
     */
    public static function at(Position $position, Attributes $attributes): self
    {
        $cursor = new self();
        $cursor->restore(new CursorState($position->row, $position->col, $attributes, Zone::none()));

        return $cursor;
    }

    /**
     * Where the cursor is: always on the screen, as each move keeps it there (moveTo()
     * ignores a position off it)
     */
    public function position(): Position
    {
        return new Position($this->row, $this->col);
    }

    /**
     * The cursor as it is now: its state, and the one it goes back to from row 0 (down())
     */
    public function snapshot(): CursorSnapshot
    {
        return new CursorSnapshot(
            new CursorState($this->row, $this->col, $this->attributes, $this->zone),
            $this->beforeStatusRow,
        );
    }

    /**
     * Attributes of what the cursor draws next
     */
    public function attributes(): Attributes
    {
        return $this->attributes;
    }

    /**
     * Zone attributes: the zone the last delimiter started, and what waits for the next one
     */
    public function zone(): Zone
    {
        return $this->zone;
    }

    /**
     * Receives an attribute sent (ESC and its byte) as the Minitel does: discarded where it
     * doesn't apply (discards()), waiting for a delimiter if a zone attribute, otherwise
     * applied to what the cursor draws next
     */
    public function receive(Attribute $attribute): void
    {
        if ($this->discards($attribute)) {
            return;
        }
        if ($attribute->waitsIn($this->attributes)) {
            $this->zone = $attribute->waitingIn($this->zone);
            return;
        }
        $this->attributes = $this->attributes->with($attribute);
    }

    /**
     * Switches to this character set, text (SI) or mosaic (SO) (Attributes::withCharset()),
     * for what the cursor draws next and for the zone; SO applies the background colour
     * waiting (Zone::attributesAfter())
     */
    public function switchCharset(Charset $charset): void
    {
        $this->attributes = $this->zone->attributesAfter($charset, $this->attributes->withCharset($charset));
        $this->zone = $this->zone->withCharset($charset);
    }

    /**
     * Whether drawing bytes now draws a delimiter: a space, in text, while a zone attribute
     * waits (Zone)
     */
    public function delimits(string $bytes): bool
    {
        return $bytes === ' ' && !$this->attributes->isMosaic() && $this->zone->isWaiting();
    }

    /**
     * Draws a delimiter (delimits()): starts the zone of what waited, whose background colour
     * is then the last one applied
     */
    public function delimit(): void
    {
        $this->zone = $this->zone->delimited($this->attributes);
        $this->attributes = $this->attributes->withBackground($this->zone->background());
    }

    /**
     * Positions the cursor (US) at row, col, as reset() does; the Minitel ignores a position
     * off the screen (MiniPavi's emulator, locate()). Onto row 0, it keeps where the cursor
     * was for leaving the row (down())
     */
    public function moveTo(int $row, int $col): void
    {
        if (!ScreenSize::hasRow($row) || !ScreenSize::hasColumn($col)) {
            return;
        }
        if ($row === 0) {
            $this->beforeStatusRow = new CursorState($this->row, $this->col, $this->attributes, $this->zone);
        }
        $this->reset($row, $col);
    }

    /**
     * Positions the cursor (US on the screen, or RS / FF at row 1, column 1), which sets the
     * attributes back to their defaults, and drops the zone attributes
     */
    public function reset(int $row, int $col): void
    {
        $this->restore(CursorState::positioned($row, $col));
    }

    /**
     * Moves right after a character: wraps to the next row of text, as many rows down as the
     * character is tall (Attributes::height()), as the Minitel does; row 0 stays on its last
     * column
     *
     * @param int $columns the width of the character
     */
    public function advance(int $columns): void
    {
        $this->col += $columns;
        if ($this->col <= ScreenSize::COLS) {
            return;
        }
        if ($this->row === 0) {
            $this->col = ScreenSize::COLS;
            return;
        }
        $this->col = 1;
        $this->row = self::wrapped($this->row + $this->attributes->height());
    }

    /**
     * Moves 1 column left (BS), from the first column to the last one of the row above
     * (up())
     */
    public function left(): void
    {
        $this->col--;
        if ($this->col < 1) {
            $this->col = ScreenSize::COLS;
            $this->up();
        }
    }

    /**
     * Moves 1 column right (HT), from the last column to the first one of the row below
     * (down()), even in double height
     */
    public function right(): void
    {
        $this->col++;
        if ($this->col > ScreenSize::COLS) {
            $this->col = 1;
            $this->down();
        }
    }

    /**
     * Moves 1 row down (LF), to row 1 from the last row; from row 0, back to where the cursor
     * was, with its attributes, when a positioning brought it there (moveTo())
     */
    public function down(): void
    {
        if ($this->row === 0) {
            $this->restore($this->beforeStatusRow);
            return;
        }
        $this->row = self::wrapped($this->row + 1);
    }

    /**
     * Moves 1 row up (VT), to the last row from row 1; ignored on row 0
     */
    public function up(): void
    {
        if ($this->row === 0) {
            return;
        }
        $this->row = self::wrapped($this->row - 1);
    }

    /**
     * Moves to the first column of the row (CR)
     */
    public function carriageReturn(): void
    {
        $this->col = 1;
    }

    /**
     * Puts the cursor back as it was in state
     */
    private function restore(CursorState $state): void
    {
        $this->row = $state->row;
        $this->col = $state->col;
        $this->attributes = $state->attributes;
        $this->zone = $state->zone;
    }

    /**
     * Whether the Minitel discards an attribute sent at the cursor: on its row
     * (Attribute::appliesOn()), or in mosaic (Attribute::appliesInMosaic())
     */
    private function discards(Attribute $attribute): bool
    {
        return !$attribute->appliesOn($this->row) || $this->attributes->isMosaic() && !$attribute->appliesInMosaic();
    }

    /**
     * The row of rows 1 to ROWS a row counted past them wraps to, as the Minitel's do: row 1
     * after the last row, the last row before row 1
     */
    private static function wrapped(int $row): int
    {
        return (((($row - 1) % ScreenSize::ROWS) + ScreenSize::ROWS) % ScreenSize::ROWS) + 1;
    }
}
