<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Vdt\Playing\StandInSpace;
use MiniPaviService\Vdt\Screen\Zones;
use MiniPaviService\Vdt\Videotex;

/**
 * What a clear screen (FF) leaves for what is drawn after it, which StillShownWriter writes
 * before it: row 0, the status line, which it doesn't clear, and the last character drawn,
 * which a REP after it draws again. Immutable.
 *
 * @internal
 */
final readonly class ClearedScreen
{
    // The character a REP after the clear screen draws again: the last one drawn, or, if none
    // was, the space that stands in for the character printed before the content
    private string $last;

    /**
     * @param ShownCharacters $statusRow the characters still shown on row 0
     * @param ?string         $last      the last character drawn; null if none was
     */
    public function __construct(
        private ShownCharacters $statusRow,
        ?string $last,
    ) {
        $this->last = $last ?? StandInSpace::BYTES;
    }

    /**
     * Writes it with output, in zones, then the clear screen: row 0 (ShownCharacters::writeWith()),
     * then, off row 0 (RS), the last character drawn, which the FF clears, unless a REP after
     * row 0 written draws it again already (ShownCharacters::repeats())
     */
    public function writeWith(Writer $output, Zones $zones): void
    {
        $this->statusRow->writeWith($output, $zones);
        if (!$this->statusRow->repeats($this->last)) {
            $output->raw(Videotex::HOME . $this->last);
        }
        $output->clear();
        $zones->clear();
    }
}
