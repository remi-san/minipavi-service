<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Playing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Screen\Cursor;
use MiniPaviService\Vdt\Screen\Zone;

/**
 * Draws at the cursor what the tokens of Videotex content draw, and tells it to a
 * ScreenListener. It remembers the last character drawn, which REP repeats, a CAN's spaces
 * too (MiniPavi's emulator, decoder.js, print()). It draws one content only: Player::play()
 * builds it.
 *
 * @internal
 */
final class Pen
{
    // The last character drawn, which REP repeats; null before the first one, when REP
    // repeats the character printed before the content
    private ?string $last = null;

    public function __construct(
        private readonly ScreenListener $listener,
    ) {}

    /**
     * Draws a character at the cursor, or a delimiter (Cursor::delimits()), and moves past it
     */
    public function draw(Cursor $cursor, string $bytes): void
    {
        $this->last = $bytes;
        $width = $cursor->attributes()->width();
        if (!$cursor->delimits($bytes)) {
            $this->listener->glyph(self::positionOf($cursor), $bytes, $cursor->attributes());
            $cursor->advance($width);
            return;
        }
        $cursor->delimit();
        $this->listener->delimiter(self::positionOf($cursor), $cursor->attributes(), $cursor->zone());
        $cursor->advance($width);
    }

    /**
     * REP: draws the last character again, count times; before the first one, the character
     * printed before the content (drawPrior())
     */
    public function repeat(Cursor $cursor, int $count): void
    {
        $last = $this->last;
        for ($n = 0; $n < $count; $n++) {
            if ($last === null) {
                $this->drawPrior($cursor);
                continue;
            }
            $this->draw($cursor, $last);
        }
    }

    /**
     * Draws at the cursor the character printed before the content, which can't be known
     * (ScreenListener::priorCharacter()), and moves past it
     */
    private function drawPrior(Cursor $cursor): void
    {
        $width = $cursor->attributes()->width();
        $delimiter = $this->spaceStartsZone($cursor);
        $this->listener->priorCharacter(self::positionOf($cursor), $cursor->attributes(), $delimiter);
        $cursor->advance($width);
    }

    /**
     * CAN at the cursor: clears to the end of its row with spaces; the cursor stays. In
     * double width, its spaces run on over the next row, each told as drawn (ClearedSpaces)
     */
    public function clearLine(Cursor $cursor): void
    {
        $this->last = ' ';
        $delimiter = $this->spaceStartsZone($cursor);
        $attributes = $cursor->attributes();
        if ($attributes->width() > 1) {
            (new ClearedSpaces(self::positionOf($cursor), $attributes, $delimiter))->tellTo($this->listener);
            return;
        }
        $this->listener->clearLine(self::positionOf($cursor), $attributes, $delimiter);
    }

    /**
     * Where the cursor is: always on the screen (Cursor::position() ignores a position off it)
     */
    private static function positionOf(Cursor $cursor): Position
    {
        return new Position($cursor->row(), $cursor->col());
    }

    /**
     * The zone a space drawn at the cursor starts, as a delimiter while a zone attribute waits
     * (Cursor::delimits(), Cursor::delimit()); null if it isn't one
     */
    private function spaceStartsZone(Cursor $cursor): ?Zone
    {
        if (!$cursor->delimits(' ')) {
            return null;
        }
        $cursor->delimit();

        return $cursor->zone();
    }

    /**
     * FF: the screen cleared (ScreenListener::clear())
     */
    public function clearScreen(): void
    {
        $this->listener->clear();
    }

    /**
     * Bytes sent as they are (ScreenListener::raw())
     */
    public function raw(string $bytes): void
    {
        $this->listener->raw($bytes);
    }
}
