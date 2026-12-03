<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support;

use MiniPaviService\Vdt\Screen\Attribute\Underlining;
use MiniPaviService\Vdt\Screen\Cell;
use MiniPaviService\Vdt\Screen\Part;
use MiniPaviService\Vdt\Screen\Screen;

/**
 * How the tall characters of a screen moved show, compared with those they come from
 * (MovedScreens): a top half alone on the last row, and each half as it shows
 */
final readonly class MovedTallCells
{
    private function __construct() {}

    /**
     * The screen, the top halves of the tall cells on row, whose bottom row is moved off the
     * screen, below the last row, each as a space at normal height with its attributes: its
     * background (or its colour, inverted) and its zone's underline, without its glyph. The
     * Minitel can't show a top half alone on the last row, as it draws a tall character from
     * its bottom row: Offset writes such a space instead, in which a zone can start again
     * (#173)
     */
    public static function withTopHalvesAsSpaces(Screen $screen, int $row): Screen
    {
        $cells = $screen->cells;
        foreach ($cells[$row] ?? [] as $col => $cell) {
            if ($cell === null || $cell->attributes->height() === 1 || $cell->part->isBottom()) {
                continue;
            }
            $cells[$row][$col] = new Cell(' ', $cell->attributes->flattened(), $cell->part);
        }

        return new Screen($cells);
    }

    /**
     * The cell as it shows. The top half of a tall (text) cell shows no underline: the
     * Minitel draws it at the bottom of the character, in its bottom half only (MiniPavi's
     * emulator, font-sprite.js, writeChar()), so a tall delimiter's top half shows as an
     * underlined top half does (#168). Each half of a tall text space shows as a space at
     * normal height does, its background, and the bottom half its underline at the bottom of
     * the cell. Offset writes such a space where a zone starts again over a tall space's
     * bottom half, leaving its top half on the row above, or over its top half, leaving its
     * bottom half (#153)
     */
    public static function asShown(?Cell $cell): ?Cell
    {
        if ($cell === null || $cell->attributes->height() === 1) {
            return $cell;
        }
        $attributes = $cell->part->isBottom()
            ? $cell->attributes
            : $cell->attributes->withUnderlining(Underlining::NoUnderline);
        if ($cell->bytes !== ' ') {
            return new Cell($cell->bytes, $attributes, $cell->part);
        }

        return new Cell($cell->bytes, $attributes->flattened(), new Part($cell->part->isRight(), bottom: false));
    }
}
