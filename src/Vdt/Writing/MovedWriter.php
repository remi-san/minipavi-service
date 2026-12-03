<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Playing\StandInSpace;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Screen\Zones;

/**
 * Writes (Writer) what the content draws where Move moves it, dropping what ends up off the
 * screen. Each text cell is written in the zone the cells written before it on its moved row
 * leave (zoneBefore()), so that the Writer starts no other. It writes one content only.
 *
 * @internal
 */
final class MovedWriter
{
    private readonly Writer $out;
    // The zones of what is written, where the content draws it (not moved)
    private readonly Zones $zones;

    public function __construct(
        private readonly Move $move,
    ) {
        $this->out = new Writer();
        $this->zones = new Zones();
    }

    /**
     * Writes a character drawn at position, moved, in the zone the cells written before it
     * leave
     */
    public function glyph(Position $position, string $bytes, Attributes $attributes): void
    {
        $zone = $this->zoneBefore($this->move->asShown($position, $bytes, $attributes)->position->row, $position->col);
        $this->zones->draw($position, $attributes);
        $moved = $this->move->character($position, $bytes, $attributes);
        if ($moved !== null) {
            $this->out->glyph($moved->position, $moved->bytes, $moved->attributes, $zone);
        }
    }

    /**
     * Writes a delimiter starting zone at position, moved
     */
    public function delimiter(Position $position, Attributes $attributes, Zone $zone): void
    {
        $this->zones->delimiter($position, $attributes, $zone);
        $moved = $this->move->character($position, ' ', $attributes);
        if ($moved !== null) {
            $this->out->delimiter($moved->position, $moved->attributes, $zone);
        }
    }

    /**
     * Writes the character printed before the content with REP, moved as the space that
     * stands in for it (StandInSpace): a delimiter starting delimiter, if not null
     */
    public function priorCharacter(Position $position, Attributes $attributes, ?Zone $delimiter): void
    {
        (new StandInSpace($position, $attributes, $delimiter))->drawIn($this->zones);
        $moved = $this->move->character($position, ' ', $attributes);
        if ($moved !== null) {
            $this->out->priorCharacter($moved->position, $moved->attributes, $delimiter);
        }
    }

    /**
     * Writes a CAN at position, moved, on row 0 or on a row not moved left
     */
    public function clearLine(Position $position, Attributes $attributes, ?Zone $delimiter): void
    {
        $shown = $this->move->asShown($position, ' ', $attributes);
        $zone = $this->zoneBefore($shown->position->row, $position->col);
        $this->zones->clearLine($position, $attributes, $delimiter);
        if ($position->row === 0) {
            $this->out->clearLine($position, $attributes, $zone, $delimiter);
            return;
        }
        $cleared = $this->move->clearedFrom($shown->position);
        if ($cleared !== null) {
            $this->out->clearLine($cleared, $shown->attributes, $zone, $delimiter);
        }
    }

    /**
     * Writes a clear screen, which erases the zones but those of row 0
     */
    public function clear(): void
    {
        $this->zones->clear();
        $this->out->clear();
    }

    /**
     * Writes bytes as they are (ScreenListener::raw())
     */
    public function raw(string $bytes): void
    {
        $this->out->raw($bytes);
    }

    /**
     * The content written so far (Writer::vdt())
     */
    public function vdt(): string
    {
        return $this->out->vdt();
    }

    /**
     * The zone a text cell drawn at row, col is in as written: what the cells before it leave
     * from the column moved to column 1. Its columns may be off the screen, so it takes ints
     */
    private function zoneBefore(int $row, int $col): Zone
    {
        if ($row === 0) {
            // Not moved
            return $this->zones->before($row, $col);
        }

        return $this->zones->beforeFrom(Zone::none(), $row, $this->move->firstCol(), $col);
    }
}
