<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

/**
 * How a cursor moves down past the last row, or up before row 1, as the Minitel's mode makes
 * it (MiniPavi's emulator, decoder.js, moveCursor()): in page mode it wraps (PageMode), in
 * roll mode the screen scrolls (RollMode). Row 0, the status row, isn't moved through it
 * (Cursor)
 *
 * @internal
 */
interface ScreenMode
{
    /**
     * The row a cursor on row (1 to Minitel\ScreenSize::ROWS) moves to, rows down
     */
    public function down(int $row, int $rows): int;

    /**
     * The row a cursor on row (1 to Minitel\ScreenSize::ROWS) moves to, one row up
     */
    public function up(int $row): int;
}
