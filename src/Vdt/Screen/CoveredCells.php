<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

/**
 * The cells a character drawn at a row and a column covers, as wide and as high as its
 * attributes make it (Attributes::width(), Attributes::height()): its bottom row is the
 * cursor's, the row above its top half's (row 0, the status row, above row 1), as MiniPavi's
 * emulator draws it (decoder.js, printG0Char(), printDelimiter()). They are rows and columns,
 * as a cell may be off the screen: one past the last column (the right half of a
 * double-width character in it) is kept, but never read.
 *
 * @internal
 */
final class CoveredCells
{
    /**
     * The cells a character drawn at row, col with these attributes covers
     *
     * @return list<array{int, int}> each cell's row and column
     */
    public static function of(int $row, int $col, Attributes $attributes): array
    {
        $width = $attributes->width();
        $height = $attributes->height();
        $cells = [];
        for ($above = 0; $above < $height; $above++) {
            for ($i = 0; $i < $width; $i++) {
                $cells[] = [$row - $above, $col + $i];
            }
        }

        return $cells;
    }
}
