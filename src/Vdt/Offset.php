<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Writing\OffsetWriter;

/**
 * Moves Videotex content by x columns right and y rows down (negative: left, up). Text flows
 * and wraps, so the content is played and written again (OffsetWriter), rather than its
 * positions patched. What ends up off the screen is dropped; row 0, the status line, isn't
 * moved. Content that scrolls in roll mode can't be moved, and is refused.
 */
final readonly class Offset
{
    /**
     * @throws InvalidValueException for x beyond -40..40 or y beyond -24..24: moved a whole
     *     screen away, the content is already off it
     */
    public function __construct(
        private int $x,
        private int $y,
    ) {
        self::check('x', $x, ScreenSize::COLS);
        self::check('y', $y, ScreenSize::ROWS);
    }

    /**
     * The content, moved
     *
     * @throws InvalidValueException for content that scrolls (roll mode): a Minitel scrolls
     *     the whole screen, not the part the content is moved to
     */
    public function apply(Vdt $vdt): Vdt
    {
        return OffsetWriter::write($vdt, $this->x, $this->y);
    }

    /**
     * @throws InvalidValueException for a move beyond a whole screen (size) either way
     */
    private static function check(string $name, int $move, int $size): void
    {
        if ($move < -$size || $move > $size) {
            throw new InvalidValueException("{$name} must be from -{$size} to {$size}, not {$move}");
        }
    }
}
