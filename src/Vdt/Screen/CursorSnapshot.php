<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

/**
 * The cursor at a point of Videotex content (Cursor::snapshot()): its state, and the state it
 * goes back to when it leaves row 0 (Cursor::down()), which the positioning that brought it
 * there kept. Immutable.
 *
 * @internal
 */
final readonly class CursorSnapshot
{
    /**
     * @param CursorState $beforeStatusRow the state a cursor on row 0 goes back to; a cursor
     *                                     on another row gets to row 0 only by a positioning,
     *                                     which replaces it
     */
    public function __construct(
        public CursorState $state,
        public CursorState $beforeStatusRow,
    ) {}

    /**
     * Whether a positioning and attributes, drawing nothing, can put a cursor back as it is
     * (Writing\Writer::restoreCursor()): its zone, and on row 0 the one it goes back to, plain
     * (Zone::isPlain()), as only a delimiter masks or underlines a zone
     */
    public function isRestorable(): bool
    {
        return $this->state->zone->isPlain() && ($this->state->row !== 0 || $this->beforeStatusRow->zone->isPlain());
    }
}
