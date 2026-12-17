<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Playing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Screen\Zones;

/**
 * The space that stands in for the character printed before the content, which can't be
 * known (ScreenListener::priorCharacter()): a delimiter while a zone attribute waits.
 * Immutable.
 *
 * @internal
 */
final readonly class StandInSpace
{
    // What it draws, unless it is a delimiter: a space, as a REP of it draws again (Pen::repeat())
    public const BYTES = ' ';

    /**
     * @param ?Zone $delimiter the zone it starts as a delimiter; null if it isn't one
     */
    public function __construct(
        private Position $position,
        private Attributes $attributes,
        private ?Zone $delimiter,
    ) {}

    /**
     * Tells it to listener as drawn: a delimiter, if it is one (ScreenListener::delimiter()),
     * a space otherwise (ScreenListener::glyph())
     */
    public function tellTo(ScreenListener $listener): void
    {
        if ($this->delimiter !== null) {
            $listener->delimiter($this->position, $this->attributes, $this->delimiter);
            return;
        }
        $listener->glyph($this->position, self::BYTES, $this->attributes);
    }

    /**
     * Draws it in zones: a delimiter starting its zone (Zones::delimiter()), or a character
     * (Zones::draw())
     */
    public function drawIn(Zones $zones): void
    {
        if ($this->delimiter !== null) {
            $zones->delimiter($this->position, $this->attributes, $this->delimiter);
            return;
        }
        $zones->draw($this->position, $this->attributes);
    }
}
