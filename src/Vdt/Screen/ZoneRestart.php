<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

use MiniPaviService\Minitel\Position;

/**
 * Where the zone the columns going off the screen leave starts again on a row moved left
 * (ShownScreen::restart()): the position (not moved) of the text character a delimiter is
 * written in, whether that character shows a space (a delimiter is one), and the zone it
 * starts. A character other than a space gives its place up to the delimiter (#170, #173,
 * #198). Immutable.
 *
 * @internal
 */
final readonly class ZoneRestart
{
    public function __construct(
        public Position $position,
        public bool $space,
        public Zone $zone,
    ) {}

    /**
     * Whether it is in the character drawn at position, written with bytes: a space, where
     * the cell shows one, so that another character drawn there before it isn't a delimiter,
     * or any character, where the cell shows another, which gives its place up
     */
    public function isAt(Position $position, string $bytes): bool
    {
        return (
            $this->position->row === $position->row
            && $this->position->col === $position->col
            && ($bytes === ' ' || !$this->space)
        );
    }
}
