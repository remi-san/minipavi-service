<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Vdt;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Screen\Cell;
use MiniPaviService\Vdt\Screen\Screen;

/**
 * The text characters a screen moved left shows in column 1 that give their place up to a
 * delimiter, as MovedScreens compares them
 */
final readonly class GlyphsGivingTheirPlaceUp
{
    private function __construct() {}

    /**
     * The screen, the characters in firstCol shown on a background or masked, once moved to
     * column 1, each as the space Offset writes in their place; and, by row and column, the
     * cells of a half whose zone doesn't start again there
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
