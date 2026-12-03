<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Screen\Attributes;

/**
 * Where OffsetWriter writes what the content draws, moved by x columns right and y rows down
 * (negative: left, up): row 0, the status line, isn't moved, and what ends up off the screen
 * isn't written. Immutable.
 *
 * @internal
 */
final readonly class Move
{
    public function __construct(
        public int $x,
        public int $y,
    ) {}

    /**
     * Whether it moves the rows left, so that columns go off the screen
     */
    public function isLeft(): bool
    {
        return $this->x < 0;
    }

    /**
     * The column moved to column 1: the columns before it go off the screen, moved left
     */
    public function firstCol(): int
    {
        return 1 - $this->x;
    }

    /**
     * The row moved to the last row: the rows after it go off the screen, moved up
     */
    public function lastRow(): int
    {
        return ScreenSize::ROWS - $this->y;
    }

    /**
     * Where a character drawn at position goes, and the bytes and attributes it is written
     * with; null if off the screen. Row 0 stays where it is; the other rows stay within rows 1 to ROWS, the
     * character written with a size the Minitel accepts on the row it is moved to (no ESC M or
     * ESC O on row 1). A double-width one moved into the last column is written there: the
     * Minitel shows its left half (MiniPavi's emulator, decoder.js, printG0Char()). One moved
     * left so that only its right half stays can't be shown (a character is drawn from its
     * left half, and the Minitel ignores a positioning in column 0): a space is written in
     * column 1 instead, one column wide (Attributes::narrowed()), with its attributes, which
     * shows a space's right half as it is, and another character's background (or colour,
     * inverted) without its glyph. A space drawn in the last column, of which the Minitel
     * shows the left half only, moved left is written one column wide too: what it shows of
     * it. Another character there is written whole. The top half of a tall one left alone on
     * the last row, its bottom row moved off the screen, is written there as a space at
     * normal height (asShown()), with its attributes, which shows the same way.
     *
     * The row and column are moved as ints: moved, they may be off the screen, which a
     * Position isn't
     */
    public function character(Position $position, string $bytes, Attributes $attributes): ?WrittenCharacter
    {
        $row = $position->row;
        $col = $position->col;
        if ($row !== 0) {
            $shown = $this->asShown($position, $bytes, $attributes);
            $bytes = $shown->bytes;
            $attributes = $shown->attributes;
            if ($bytes === ' ' && $this->isLeft() && ($col + $attributes->width() - 1) > ScreenSize::COLS) {
                $attributes = $attributes->narrowed();
            }
            $row = $shown->position->row + $this->y;
            $col += $this->x;
            if (!self::staysOnScreen($row)) {
                return null;
            }
            $attributes = $attributes->writableOn($row);
        }
        if (self::keepsRightHalfOnly($col, $attributes)) {
            return new WrittenCharacter(new Position($row, 1), ' ', $attributes->narrowed());
        }
        if (!ScreenSize::hasColumn($col)) {
            return null;
        }

        return new WrittenCharacter(new Position($row, $col), $bytes, $attributes);
    }

    /**
     * What of a character drawn at position (not moved) with these bytes and attributes shows
     * once moved: the position (not moved) it shows at, and the bytes and attributes it is
     * written with there. It is the character as it is, unless it is a tall one whose bottom row is moved
     * off the screen, below the last row, leaving its top half alone on it: the Minitel draws
     * a tall character from its bottom row (MiniPavi's emulator, decoder.js, printG0Char()),
     * so that top half is written on the row above as a space at normal height, with its
     * attributes (#173)
     */
    public function asShown(Position $position, string $bytes, Attributes $attributes): WrittenCharacter
    {
        if (!$this->leavesTopHalfAlone($position, $attributes)) {
            return new WrittenCharacter($position, $bytes, $attributes);
        }

        return new WrittenCharacter(new Position($position->row - 1, $position->col), ' ', $attributes->flattened());
    }

    /**
     * Where a CAN at position (not moved) of a row other than row 0, moved right or not
     * moved across, clears from: null where its row goes off the screen, or the cells it
     * clears do. Its cleared cells stop at the screen's last column.
     */
    public function clearedFrom(Position $position): ?Position
    {
        $row = $position->row + $this->y;
        $col = $position->col + $this->x;
        if (!self::staysOnScreen($row) || $col > ScreenSize::COLS) {
            return null;
        }

        return new Position($row, $col);
    }

    /**
     * Whether a tall character drawn at position has its bottom row moved off the screen,
     * leaving its top half alone on the last row (row 0 has no tall character)
     */
    private function leavesTopHalfAlone(Position $position, Attributes $attributes): bool
    {
        return ($position->row + $this->y) === (ScreenSize::ROWS + 1) && $attributes->height() > 1;
    }

    /**
     * Whether a character moved to col keeps only its right half on the screen, in column 1
     */
    private static function keepsRightHalfOnly(int $col, Attributes $attributes): bool
    {
        return $col < 1 && ($col + $attributes->width()) > 1;
    }

    /**
     * Whether a row other than row 0 stays on the screen once moved: on rows 1 to ROWS (no row
     * is moved onto row 0)
     */
    private static function staysOnScreen(int $row): bool
    {
        return $row >= 1 && $row <= ScreenSize::ROWS;
    }
}
