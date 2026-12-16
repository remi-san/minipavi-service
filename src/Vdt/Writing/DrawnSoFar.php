<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

/**
 * What content has drawn up to a point of it (ShownCells::soFar()): how many characters, the
 * last of them, and how the screen has scrolled, from which the characters drawn before the
 * point are written as they show at it (ShownCells::writeAt()). Immutable.
 *
 * @internal
 */
final readonly class DrawnSoFar
{
    /**
     * @param int             $count      how many characters were drawn
     * @param ?DrawnCharacter $last       the last of them since the last clear screen; null if
     *                                    none
     * @param Scrolls         $scrolls    how the screen had scrolled
     * @param bool            $whereShown whether they can be written where the screen shows
     *                                    them, without the scrolls that moved them
     */
    public function __construct(
        public int $count,
        public ?DrawnCharacter $last,
        public Scrolls $scrolls,
        public bool $whereShown,
    ) {}
}
