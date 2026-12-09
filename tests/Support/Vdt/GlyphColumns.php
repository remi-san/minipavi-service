<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Vdt;

use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Screen\Screen;

/**
 * For each cell of a screen a character takes: the first column of that character, and its
 * width (MovedScreens). A double-width text character takes two cells: the cell showing its
 * right half (Part) is in the column after its first one, even when its left half was drawn
 * over since.
 */
final readonly class GlyphColumns
{
    /** @var array<int, array<int, array{int, int}>> */
    private array $columns;

    public function __construct(Screen $screen)
    {
        $columns = [];
        for ($row = 0; $row <= ScreenSize::ROWS; $row++) {
            for ($col = 1; $col <= ScreenSize::COLS; $col++) {
                $cell = $screen->cell($row, $col);
                $columns[$row][$col] = [
                    $cell?->part->isRight() === true ? $col - 1 : $col,
                    $cell?->attributes->width() ?? 1,
                ];
            }
        }
        $this->columns = $columns;
    }

    /**
     * The first column and the width of the character in the cell at row, col; for a cell off
     * the screen, its own column, one column wide
     *
     * @return array{int, int}
     */
    public function of(int $row, int $col): array
    {
        return $this->columns[$row][$col] ?? [$col, 1];
    }
}
