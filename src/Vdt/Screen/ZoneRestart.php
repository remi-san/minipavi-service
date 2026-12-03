<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

use MiniPaviService\Minitel\Position;

/**
 * Where the zone the columns going off the screen leave starts again on a row moved left
 * (ShownScreen::restart()): the text character a delimiter is written in, and its zone.
 * Immutable.
 *
 * @internal
 */
final readonly class ZoneRestart
{
    public function __construct(
        private ShownText $text,
        public Zone $zone,
    ) {}

    /**
     * Whether it is in the character drawn at position with these attributes, written with
     * bytes (ShownText::isDrawnAs())
     */
    public function isAt(Position $position, string $bytes, Attributes $attributes): bool
    {
        return $this->text->isDrawnAs($position, $bytes, $attributes);
    }
}
