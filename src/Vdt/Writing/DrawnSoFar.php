<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

/**
 * What content has drawn up to a point of it (ShownCells::soFar()): how many characters, and
 * the last of them, from which the characters drawn before the point are written
 * (ShownCells::charactersAt()). Immutable.
 *
 * @internal
 */
final readonly class DrawnSoFar
{
    /**
     * @param int             $count how many characters were drawn
     * @param ?DrawnCharacter $last  the last of them since the last clear screen; null if none
     */
    public function __construct(
        public int $count,
        public ?DrawnCharacter $last,
    ) {}
}
