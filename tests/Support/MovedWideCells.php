<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support;

use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Screen\Cell;
use MiniPaviService\Vdt\Screen\Part;

/**
 * What a cell of a screen moved shows, compared with the cell it comes from (MovedScreens), for
 * the halves of the double-width characters at the edges of the screen. A double-width
 * character moved partly off the screen on the right shows its left half in the last column, as
 * the Minitel shows one written there (MiniPavi's emulator, decoder.js, printG0Char()); moved
 * partly off on the left, its right half shows as a space one column wide (narrowed()) does: a
 * space's right half as it is, another character's without its glyph (its background, or its
 * colour when inverted), as the Minitel can't show a right half alone.
 */
final readonly class MovedWideCells
{
    private function __construct() {}

    /**
     * The cell expected, the source one if it is moved onto the screen, and the actual one, as
     * they compare: both narrowed for the left half of a double-width space in the last column
     * moved left, or the right half of a character alone in column 1
     *
     * @param MovedCell $moved where the actual cell comes from: the source cell
     *
     * @return array{?Cell, ?Cell}
     */
    public static function compared(?Cell $source, ?Cell $actual, MovedCell $moved): array
    {
        [$x, $fromRow, $fromCol, $start, $width] = [
            $moved->x,
            $moved->fromRow,
            $moved->fromCol,
            $moved->start,
            $moved->width,
        ];
        $onScreen = $fromRow >= 1 && $fromRow <= ScreenSize::ROWS && ($start + $x) >= 1;
        $expected = $onScreen ? $source : null;
        if ($x < 0 && $fromCol === ScreenSize::COLS && ($start + $width - 1) > ScreenSize::COLS) {
            // The left half of a double-width character in the last column, moved left
            if ($source?->bytes === ' ') {
                [$expected, $actual] = [self::narrowed($source), self::narrowed($actual)];
            }
        }
        if ($fromRow >= 1 && $fromRow <= ScreenSize::ROWS && ($start + $x) < 1) {
            // The right half of a character, which the Minitel can't show alone: as a
            // space one column wide, with its attributes
            $space = $source === null ? null : new Cell(' ', $source->attributes, $source->part);
            [$expected, $actual] = [self::narrowed($space), self::narrowed($actual)];
        }

        return [$expected, $actual];
    }

    /**
     * The cell as a space one column wide shows: the right half of a double-width space shows
     * as a space at normal width does, its background, and its underline across the cell
     * (MiniPavi's emulator, font-sprite.js, writeChar()). Offset writes such a space where only
     * the right half of a double-width one stays on the screen
     */
    private static function narrowed(?Cell $cell): ?Cell
    {
        if ($cell === null) {
            return null;
        }

        return new Cell(
            $cell->bytes,
            $cell->attributes->narrowed(),
            new Part(right: false, bottom: $cell->part->isBottom()),
        );
    }
}
