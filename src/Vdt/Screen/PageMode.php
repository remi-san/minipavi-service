<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

use MiniPaviService\Minitel\ScreenSize;

/**
 * Page mode, in which a Minitel starts (Minitel\Scroll::Off): the cursor wraps, to row 1 past
 * the last row, to the last row before row 1, the status row skipped. Immutable.
 *
 * @internal
 */
final readonly class PageMode implements ScreenMode
{
    public function down(int $row, int $rows): int
    {
        return self::wrapped($row + $rows);
    }

    public function up(int $row): int
    {
        return self::wrapped($row - 1);
    }

    /**
     * The row of rows 1 to ROWS a row counted past them wraps to, as the Minitel's do: row 1
     * after the last row, the last row before row 1
     */
    private static function wrapped(int $row): int
    {
        return (((($row - 1) % ScreenSize::ROWS) + ScreenSize::ROWS) % ScreenSize::ROWS) + 1;
    }
}
