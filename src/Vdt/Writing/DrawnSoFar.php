<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

/**
 * What content has drawn up to a point of it (ShownCells::soFar()): how many characters, the
 * last of them, and how far the screen has scrolled, from which the characters drawn before
 * the point are written where they show at it (ShownCells::charactersAt()). Immutable.
 *
 * @internal
 */
final readonly class DrawnSoFar
{
    /**
     * @param int             $count    how many characters were drawn
     * @param ?DrawnCharacter $last     the last of them since the last clear screen; null if none
     * @param int             $scrolled how many rows the screen had scrolled up (down if
     *                                  negative), from the start of the content
     */
    public function __construct(
        public int $count,
        public ?DrawnCharacter $last,
        public int $scrolled,
    ) {}
}
