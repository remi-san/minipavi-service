<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support;

use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Offset;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Assert;

/**
 * Assertions that a screen shows another one, moved, as the Minitel shows what Offset
 * writes
 */
final class MovedScreens
{
    /**
     * The screen drawn by the original content, moved by offset(x, y), is the original one, moved:
     * every cell is found x columns right and y rows down, with the same character and attributes,
     * except on row 0 (the status row), which stays as it is; nothing else is drawn. A double-width
     * character moved partly off the screen on the right shows its left half in the last column, as
     * the Minitel shows one written there (MiniPavi's emulator, decoder.js, printG0Char()); moved
     * partly off on the left, its right half shows as a space one column wide (narrowed()) does: a
     * space's right half as it is, another character's without its glyph (its background, or its
     * colour when inverted), as the Minitel can't show a right half alone (MovedWideCells). The
     * right half the Minitel doesn't show of a character other than a space in the last column,
     * moved left, isn't compared: it is written whole (isCutRightHalf()). On a row moved left, a
     * zone whose delimiter goes off the screen can only start again at a space (Writer): on a row
     * whose text space went off the screen, the cells before the first one left show what they do
     * without it, and that space as its delimiter does (MovedZoneRestarts); the right half of a
     * wide character in the column moved to column 1, written as a space, is that space (#170).
     * Each cell is compared as it shows (MovedTallCells::asShown()): a tall character's top half
     * without its underline, which the Minitel draws in the bottom half only, and each half of a
     * tall space as the space at normal height it shows as
     */
    public static function assertScreenMoved(Vdt $original, int $x, int $y): void
    {
        self::assertShowsMoved(Screen::of($original), Screen::of((new Offset($x, $y))->apply($original)), $x, $y);
    }

    /**
     * The after screen shows the before one, moved by x columns right and y rows down, as
     * assertScreenMoved() says
     */
    public static function assertShowsMoved(Screen $before, Screen $after, int $x, int $y): void
    {
        $before = MovedTallCells::withTopHalvesAsSpaces($before, ScreenSize::ROWS - $y);
        $kept = [];
        if ($x < 0) {
            [$before, $kept] = GlyphsGivingTheirPlaceUp::in($before, firstCol: 1 - $x);
        }
        $glyphs = new GlyphColumns($before);

        for ($row = 0; $row <= ScreenSize::ROWS; $row++) {
            for ($col = 1; $col <= ScreenSize::COLS; $col++) {
                if ($row === 0) {
                    // The status line isn't moved
                    Assert::assertEquals($before->cell(0, $col), $after->cell(0, $col), "row 0, column {$col}");
                    continue;
                }
                [$fromRow, $fromCol] = [$row - $y, $col - $x];
                if ($x < 0 && self::isCutRightHalf($before, $fromRow, $fromCol)) {
                    // The right half the Minitel doesn't show of a character in the last column
                    continue;
                }
                [$start, $width] = $glyphs->of($fromRow, $fromCol);
                $moved = new MovedCell($fromRow, $fromCol, $start, $width, $x);
                [$expected, $actual] = MovedWideCells::compared(
                    $before->cell($fromRow, $fromCol),
                    $after->cell($row, $col),
                    $moved,
                );
                if ($x < 0) {
                    [$expected, $actual] = MovedZoneRestarts::compared([$expected, $actual], $before, $kept, $moved);
                }
                Assert::assertEquals(
                    MovedTallCells::asShown($expected),
                    MovedTallCells::asShown($actual),
                    "row {$row}, column {$col}",
                );
            }
        }
    }

    /**
     * Whether the cell at row, col is the right half, past the last column, of a character
     * other than a space in the last column, which the Minitel doesn't show
     */
    private static function isCutRightHalf(Screen $screen, int $row, int $col): bool
    {
        if ($col !== (ScreenSize::COLS + 1)) {
            return false;
        }
        $cut = $screen->cell($row, ScreenSize::COLS);

        return $cut !== null && $cut->bytes !== ' ' && $cut->attributes->width() === 2 && !$cut->part->isRight();
    }
}
