<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Vdt;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;

/**
 * The rows of a screen, as the screen tests compare them
 */
final class ScreenRows
{
    /**
     * Each cell of row, from column 1 to length, as TallZonesTest::zonesOnTheRowAbove() gives them
     */
    public static function zones(Screen $screen, int $row, int $length): string
    {
        return self::cells($screen, $row, $length, static fn(Attributes $a): string => match (true) {
            $a->isMasked() => 'M',
            $a->isUnderlined() => 'U',
            default => match ($a->background()) {
                Color::Blue => 'B',
                Color::Red => 'R',
                Color::Green => 'G',
                Color::Black => '.',
                default => '?',
            },
        });
    }

    /**
     * Each cell of row, from column 1 to length, as shown: ' ' if empty
     *
     * @param \Closure(Attributes): string $shown
     */
    public static function cells(Screen $screen, int $row, int $length, \Closure $shown): string
    {
        $cells = '';
        for ($col = 1; $col <= $length; $col++) {
            $cell = $screen->cell($row, $col);
            $cells .= $cell === null ? ' ' : $shown($cell->attributes);
        }

        return $cells;
    }

    /**
     * Each cell of the screen drawn by Videotex content, by row then column: its row, its
     * column, then all it holds (var_export(): its bytes, every attribute, its part), or null
     * if empty. Two contents draw the same screen if and only if these are the same: what
     * assertEquals() compares of two Screens, but some 15 times faster, which the tests drawing
     * hundreds of screens need (#351)
     *
     * @return list<string>
     */
    public static function cellsDrawn(Vdt $vdt): array
    {
        $cells = [];
        foreach (Screen::of($vdt)->cells as $row => $columns) {
            foreach ($columns as $col => $cell) {
                $cells[] = "{$row},{$col}: " . var_export($cell, return: true);
            }
        }

        return $cells;
    }

    /**
     * Rows of the screen drawn by Videotex content that are not empty, as in Screen::preview()
     *
     * @return list<string>
     */
    public static function drawn(Vdt $vdt): array
    {
        $rows = explode("\n", rtrim(Screen::of($vdt)->preview(), characters: "\n"));

        return array_values(array_filter(
            $rows,
            static fn(string $row) => trim(substr($row, offset: 3), characters: ' |') !== '',
        ));
    }
}
