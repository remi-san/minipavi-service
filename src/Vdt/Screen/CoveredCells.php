<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

/**
 * The cells a character drawn at a row and a column covers: from the cursor's row up for a
 * tall one, as MiniPavi's emulator draws it (decoder.js, printG0Char()). They are rows and
 * columns, as a cell may be off the screen.
 *
 * @internal
 */
final readonly class CoveredCells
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
