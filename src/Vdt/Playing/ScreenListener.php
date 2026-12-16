<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Playing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\ScrollListener;
use MiniPaviService\Vdt\Screen\Zone;

/**
 * Told by Player what Videotex content does on the screen, as it plays it. A character is
 * drawn at a position, the cursor's, with attributes, which give how many columns it takes
 * (Attributes::width()) and how many rows (Attributes::height()). In roll mode, it is told
 * the screen scrolling too (ScrollListener), which moves what was drawn
 *
 * @internal
 */
interface ScreenListener extends ScrollListener
{
    /**
     * A character drawn at position (each repetition of REP too)
     */
    public function glyph(Position $position, string $bytes, Attributes $attributes): void;

    /**
     * A delimiter drawn at position: a space starting zone, up to the next
     * delimiter, mosaic or empty cell of its row, and of the row above when it is tall
     * (Attributes::height(): Screen\Zones)
     */
    public function delimiter(Position $position, Attributes $attributes, Zone $zone): void;

    /**
     * A REP before any character, at position: it repeats the last character printed before
     * the content (MiniPavi's emulator, decoder.js), which can't be known here. A delimiter
     * starting delimiter, if not null
     */
    public function priorCharacter(Position $position, Attributes $attributes, ?Zone $delimiter): void;

    /**
     * CAN at position: the row cleared to its end with spaces (and the row above in double
     * height), the first one a delimiter starting delimiter, if not null. A CAN in double
     * width is told as the spaces it draws instead (Pen::clearLine())
     */
    public function clearLine(Position $position, Attributes $attributes, ?Zone $delimiter): void;

    /**
     * FF: the screen cleared but row 0, the status line, which stays; the cursor home. The
     * last character drawn before it stays too, as the one a REP after it draws again
     *
     * @param ?string $last the bytes of the last character drawn (Pen); null before the first
     *                      one, when a REP draws the character printed before the content
     */
    public function clear(?string $last): void;

    /**
     * Bytes sent as they are, which don't change what the screen shows (protocol, scrolling
     * set, cursor on or off, bell...)
     */
    public function raw(string $bytes): void;
}
