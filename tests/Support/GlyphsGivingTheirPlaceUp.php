<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Screen\Cell;
use MiniPaviService\Vdt\Screen\Screen;

/**
 * The text characters a screen moved left shows in column 1 that give their place up to a
 * delimiter (#198), as MovedScreens compares them
 */
final readonly class GlyphsGivingTheirPlaceUp
{
    private function __construct() {}

    /**
     * The screen, the text characters other than a space drawn from firstCol, which a row
     * moved left so that firstCol is its column 1 shows on a background or masked, each as a
     * space with its attributes, in each of its cells: there, Offset writes a delimiter of
     * that zone in their place, as wide and as high as the character, or on a tall one's
     * rows in different zones, a space with a delimiter at normal height over each half
     * shown on a background or masked (#198). A character shown only underlined is kept.
     * Each cell of a half shown neither on a background nor masked, on a row whose zone
     * doesn't start again there, is in the second list, by row and column
     *
     * @return array{Screen, array<int, array<int, true>>}
     */
    public static function in(Screen $screen, int $firstCol): array
    {
        $cells = $screen->cells;
        $kept = [];
        for ($row = 1; $row <= ScreenSize::ROWS; $row++) {
            $cell = $screen->cell($row, $firstCol);
            if ($cell === null || !self::givesItsPlaceUp($cell)) {
                continue;
            }
            $bottom = $cell->attributes->height() === 1 || $cell->part->isBottom() ? $row : $row + 1;
            for ($glyphRow = $bottom - $cell->attributes->height() + 1; $glyphRow <= $bottom; $glyphRow++) {
                for ($col = $firstCol; $col < ($firstCol + $cell->attributes->width()); $col++) {
                    $glyph = $screen->cell($glyphRow, $col);
                    if ($glyph === null) {
                        continue;
                    }
                    $cells[$glyphRow][$col] = new Cell(' ', $glyph->attributes, $glyph->part);
                    if (self::isPlain($glyph)) {
                        $kept[$glyphRow][$col] = true;
                    }
                }
            }
        }

        return [new Screen($cells), $kept];
    }

    /**
     * Whether a cell in the first column is (the left half of) a text character other than a
     * space, shown on a background or masked
     */
    private static function givesItsPlaceUp(Cell $cell): bool
    {
        return (
            !$cell->attributes->isMosaic()
            && $cell->bytes !== ' '
            && !$cell->part->isRight()
            && !self::isPlain($cell)
        );
    }

    /**
     * Whether a cell is shown neither on a background nor masked
     */
    private static function isPlain(Cell $cell): bool
    {
        return $cell->attributes->background() === Color::Black && !$cell->attributes->isMasked();
    }
}
