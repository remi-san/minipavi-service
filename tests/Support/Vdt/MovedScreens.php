<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Vdt;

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
     * The screen the content draws, moved by offset(x, y), is the original one moved x columns
     * right and y rows down, row 0 not moved, as the Minitel shows it: the halves at the edges
     * (MovedWideCells), the zones starting again (MovedZoneRestarts, GlyphsGivingTheirPlaceUp)
     * and the tall cells (MovedTallCells) as they show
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
