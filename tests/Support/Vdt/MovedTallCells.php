<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Vdt;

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
     * screen, each as a space at normal height with its attributes, as Offset writes them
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
     * The cell as it shows: a tall cell's top half without underline, which the Minitel draws
     * in the bottom half only (MiniPavi's emulator, font-sprite.js, writeChar()), and each
     * half of a tall space as a space at normal height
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
