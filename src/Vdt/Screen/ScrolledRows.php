<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

use MiniPaviService\Minitel\ScreenSize;

/**
 * What a scroll does to the rows of a screen (ScrollListener), as MiniPavi's emulator does
 * (vram.js, scroll()): rows 1 to Minitel\ScreenSize::ROWS move with what they hold, those moved
 * off them are lost, and row 0, the status row, stays
 *
 * @internal
 */
final readonly class ScrolledRows
{
    private function __construct() {}

    /**
     * What each row holds once the screen has scrolled up by rows (down if negative): a
     * row coming in has no key, as an empty one
     *
     * @template T
     *
     * @param array<int, T> $cells what each row holds, by row
     *
     * @return array<int, T>
     */
    public static function of(array $cells, int $rows): array
    {
        $scrolled = [];
        foreach ($cells as $row => $held) {
            $moved = $row === 0 ? 0 : $row - $rows;
            if ($row !== 0 && ($moved < 1 || !ScreenSize::hasRow($moved))) {
                continue;
            }
            $scrolled[$moved] = $held;
        }

        return $scrolled;
    }
}
