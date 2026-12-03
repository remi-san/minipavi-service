<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Screen\Attributes;

/**
 * Moves what the content draws by x columns right and y rows down (negative: left, up). Row
 * 0, the status line, isn't moved. Immutable.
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
     * Where a character drawn at position is written, with which bytes and attributes, as the
     * Minitel shows it there (MiniPavi's emulator, decoder.js, printG0Char()); null if off the
     * screen. Row and column are ints, as moved they may be off the screen
     */
    public function character(Position $position, string $bytes, Attributes $attributes): ?WrittenCharacter
    {
        $row = $position->row;
        $col = $position->col;
        if ($row !== 0) {
            $shown = $this->asShown($position, $bytes, $attributes);
            $bytes = $shown->bytes;
            $attributes = $shown->attributes;
            // A space past the last column shows its left half only: written one column wide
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
        // A right half can't be drawn alone: a space one column wide shows its background
        if (self::keepsRightHalfOnly($col, $attributes)) {
            return new WrittenCharacter(new Position($row, 1), ' ', $attributes->narrowed());
        }
        if (!ScreenSize::hasColumn($col)) {
            return null;
        }

        return new WrittenCharacter(new Position($row, $col), $bytes, $attributes);
    }

    /**
     * What of a character drawn at position shows once moved, at that position, not moved
     * yet. The Minitel
     * draws a tall character from its bottom row (MiniPavi's emulator, decoder.js,
     * printG0Char()), so a top half left alone on the last row is a space at normal height
     */
    public function asShown(Position $position, string $bytes, Attributes $attributes): WrittenCharacter
    {
        if (!$this->leavesTopHalfAlone($position, $attributes)) {
            return new WrittenCharacter($position, $bytes, $attributes);
        }

        return new WrittenCharacter(new Position($position->row - 1, $position->col), ' ', $attributes->flattened());
    }

    /**
     * Where a CAN at position, off row 0 and not moved left, clears from once moved; null if
     * off the screen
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
