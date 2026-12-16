<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

/**
 * Told that the screen scrolled, as a cursor in roll mode scrolls it (RollMode)
 *
 * @internal
 */
interface ScrollListener
{
    /**
     * The screen scrolled up by rows (down if negative): rows 1 to Minitel\ScreenSize::ROWS
     * moved with what they show, those moved off them lost, those coming in empty, and row 0,
     * the status row, stayed (ScrolledRows)
     */
    public function scrolled(int $rows): void;
}
