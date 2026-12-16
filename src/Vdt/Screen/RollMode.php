<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

use MiniPaviService\Minitel\ScreenSize;

/**
 * Roll mode (Minitel\Scroll::On): the cursor stays on the last row as the screen scrolls up
 * under it, a row for each row it moves past it, and on row 1 as it scrolls down, telling a
 * ScrollListener. Immutable.
 *
 * @internal
 */
final readonly class RollMode implements ScreenMode
{
    public function __construct(
        private ScrollListener $listener,
    ) {}

    public function down(int $row, int $rows): int
    {
        $moved = $row + $rows;
        if ($moved <= ScreenSize::ROWS) {
            return $moved;
        }
        $this->listener->scrolled($moved - ScreenSize::ROWS);

        return ScreenSize::ROWS;
    }

    public function up(int $row): int
    {
        if ($row > 1) {
            return $row - 1;
        }
        $this->listener->scrolled(-1);

        return 1;
    }
}
