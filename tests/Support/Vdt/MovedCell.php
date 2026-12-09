<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Vdt;

/**
 * Where a cell of a screen moved x columns right comes from (MovedScreens): the row and the
 * column of the cell it shows before the move, and the first column and the width of that
 * cell's character (GlyphColumns)
 */
final readonly class MovedCell
{
    public function __construct(
        public int $fromRow,
        public int $fromCol,
        public int $start,
        public int $width,
        public int $x,
    ) {}

    /**
     * The column moved to column 1, moved left
     */
    public function firstCol(): int
    {
        return 1 - $this->x;
    }
}
