<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt;

use MiniPaviService\Vdt\Writing\OffsetWriter;

/**
 * Moves Videotex content by x columns right and y rows down (negative: left, up). Text flows
 * and wraps, so the content is played and written again (OffsetWriter), rather than its
 * positions patched. What ends up off the screen is dropped; row 0, the status line, isn't
 * moved.
 */
final readonly class Offset
{
    public function __construct(
        private int $x,
        private int $y,
    ) {}

    /**
     * The content, moved
     */
    public function apply(Vdt $vdt): Vdt
    {
        return OffsetWriter::write($vdt, $this->x, $this->y);
    }
}
