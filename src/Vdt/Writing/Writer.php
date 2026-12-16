<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Minitel\Scroll;
use MiniPaviService\Vdt\Screen\Attribute\Attribute;
use MiniPaviService\Vdt\Screen\Attribute\BackgroundColor;
use MiniPaviService\Vdt\Screen\Attribute\Charset;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\Cursor;
use MiniPaviService\Vdt\Screen\CursorSnapshot;
use MiniPaviService\Vdt\Screen\CursorState;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Screen\Zones;
use MiniPaviService\Vdt\Videotex;

/**
 * Writes Videotex content cell by cell: positions the cursor only where needed, sends only
 * the attributes that changed, and repeats characters with REP.
 *
 * On the Minitel, a text zone's background, masking and underline wait for a delimiter, a
 * space: they are sent only before one. A space is written as a delimiter of its zone when
 * the cells before it are in another.
 *
 * It writes for a Minitel in page mode (a tall character on row 1 is written from the last
 * row, from which LF wraps to row 1), as a page is drawn (Setup); content written again in
 * roll mode sets it once the cursor is put back (StillShownWriter). Only its scrolls (scroll())
 * are written in roll mode, set for them.
 *
 * @internal
 */
final class Writer
{
    // What it wrote, characters repeated with REP
    private readonly RepeatingOutput $bytes;
    // The Minitel's cursor, as what was sent leaves it
    private Cursor $cursor;
    // Whether the cursor's position is known: not before the first positioning, nor past the
    // last column
    private bool $cursorKnown = false;
    private Zones $zones;

    public function __construct()
    {
        $this->bytes = new RepeatingOutput();
        $this->cursor = new Cursor();
        $this->zones = new Zones();
    }

    /**
     * A character at position: a text one in zone, a space as its delimiter if needed
     */
    public function glyph(Position $position, string $bytes, Attributes $attributes, Zone $zone): void
    {
        $this->placeFor($position, $attributes);
        if ($bytes === ' ' && $this->losesZone($position, $attributes, $zone)) {
            $this->delimit($position, new CharacterBytes(' '), $zone);
            return;
        }
        $this->draw($position, new CharacterBytes($bytes));
    }

    /**
     * A delimiter: a space starting zone, after its zone attributes (DelimiterAttributes)
     */
    public function delimiter(Position $position, Attributes $attributes, Zone $zone): void
    {
        $this->placeFor($position, $attributes);
        $this->delimit($position, new CharacterBytes(' '), $zone);
    }

    /**
     * The character printed before the content, which can't be known: written with REP, a
     * delimiter starting delimiter if not null
     */
    public function priorCharacter(Position $position, Attributes $attributes, ?Zone $delimiter): void
    {
        $this->placeFor($position, $attributes);
        if ($delimiter === null) {
            $this->draw($position, new PriorCharacter());
            return;
        }
        $this->delimit($position, new PriorCharacter(), $delimiter);
    }

    /**
     * CAN at position, clearing to the end of the row in zone: its first space a delimiter
     * starting delimiter if not null, or zone where the cells would lose it otherwise
     */
    public function clearLine(Position $position, Attributes $attributes, Zone $zone, ?Zone $delimiter): void
    {
        $this->placeFor($position, $attributes);
        $cleared = $delimiter ?? $zone;
        $delimits = $delimiter !== null || $this->losesZone($position, $attributes, $cleared);
        if ($delimits) {
            $this->sendZone($cleared);
            $this->cursor->delimit();
        }
        $this->send(Videotex::CLEAR_LINE);
        $this->zones->clearLine($position, $this->cursor->attributes(), $delimits ? $this->cursor->zone() : null);
    }

    /**
     * A clear screen (FF): the cursor home, with the default attributes, and no zone left
     */
    public function clear(): void
    {
        $this->send(Videotex::CLEAR_SCREEN);
        $this->cursor = new Cursor();
        $this->cursorKnown = true;
        $this->zones->clear();
    }

    /**
     * Puts the cursor back as it is in snapshot, drawing nothing: positioned, which leaves its
     * zone plain, then its attributes and the zone attributes waiting set again. On row 0, it
     * is first put back as it was before the positioning that brought it there, which the
     * next one keeps for leaving the row. The cursor must be restorable
     * (CursorSnapshot::isRestorable()): only a delimiter, which draws, masks or underlines a
     * zone
     */
    public function restoreCursor(CursorSnapshot $snapshot): void
    {
        $state = $snapshot->state;
        if ($state->row !== 0) {
            $this->restore($state);
            return;
        }
        $this->restore($snapshot->beforeStatusRow);
        $this->position(new Position(0, $state->col));
        $this->setUp($state);
    }

    /**
     * Scrolls the screen by each of moves in turn, rows up (down if negative), in roll mode,
     * set for them only: up with LF from the last row, down with VT from row 1, each
     * positioned, in the default attributes, where the cursor is left
     *
     * @param list<int> $moves
     */
    public function scroll(array $moves): void
    {
        if ($moves === []) {
            return;
        }
        $this->send(Scroll::On->sequence());
        foreach ($moves as $rows) {
            // Up if positive (never 0)
            $up = abs($rows) === $rows;
            $this->position(new Position($up ? ScreenSize::ROWS : 1, 1));
            $this->send(str_repeat($up ? Videotex::CURSOR_DOWN : Videotex::CURSOR_UP, abs($rows)));
            $this->zones->scrolled($rows);
        }
        $this->send(Scroll::Off->sequence());
    }

    /**
     * Bytes sent as they are, which don't change what the screen shows (ScreenListener::raw())
     */
    public function raw(string $bytes): void
    {
        $this->send($bytes);
    }

    /**
     * The content written so far, including the repetitions that were still pending
     */
    public function vdt(): string
    {
        return $this->bytes->toString();
    }

    // Whether a text space at position loses zone: the cells before it are in another
    private function losesZone(Position $position, Attributes $attributes, Zone $zone): bool
    {
        return !$attributes->isMosaic() && !$this->zones->before($position->row, $position->col)->showsAs($zone);
    }

    // Draws character at position (at the cursor, its attributes sent), then moves past it
    private function draw(Position $position, OutputCharacter $character): void
    {
        $character->putIn($this->bytes);
        $this->zones->draw($position, $this->cursor->attributes());
        $this->movePast();
    }

    // Writes character, a space, at position as a delimiter starting zone
    private function delimit(Position $position, OutputCharacter $character, Zone $zone): void
    {
        $this->sendZone($zone);
        $character->putIn($this->bytes);
        $this->cursor->delimit();
        $this->zones->delimiter($position, $this->cursor->attributes(), $this->cursor->zone());
        $this->movePast();
    }

    // Sends the zone attributes making the next space a delimiter starting zone
    private function sendZone(Zone $zone): void
    {
        $this->sendAttributes(
            (new DelimiterAttributes($this->cursor->zone(), $this->cursor->attributes(), $zone))->attributes(),
        );
    }

    // Sends attributes, the cursor following them as the Minitel does
    /** @param list<Attribute> $attributes */
    private function sendAttributes(array $attributes): void
    {
        foreach ($attributes as $attribute) {
            $this->cursor->receive($attribute);
            $this->send($attribute->code());
        }
    }

    // Moves the cursor past the character just written at it
    private function movePast(): void
    {
        $width = $this->cursor->attributes()->width();
        $this->cursorKnown = ($this->cursor->position()->col + $width) <= ScreenSize::COLS;
        $this->cursor->advance($width);
    }

    // Positions the cursor at position if needed, then sends the attributes that changed. A
    // size its row refuses is set from another row (settingPosition()), unless the cursor is
    // already at position with its size
    private function placeFor(Position $position, Attributes $attributes): void
    {
        if ($this->isAt($position) && $this->cursor->attributes()->isSizedAs($attributes)) {
            $this->sendChangesTo($attributes);
            return;
        }
        $this->moveTo(self::settingPosition($position, $attributes));
        $this->sendChangesTo($attributes);
        $this->wrapTo($position);
    }

    // Puts the cursor in state: positioned (even where it is already, to set its zone and its
    // attributes back), then set up (setUp())
    private function restore(CursorState $state): void
    {
        $position = new Position($state->row, $state->col);
        $this->position(self::settingPosition($position, $state->attributes));
        $this->setUp($state);
        $this->wrapTo($position);
    }

    // Where to position the cursor to set attributes for position. Row 1 refuses a tall size
    // (Attributes::isWritableOn()): it is set on the last row, from which LF wraps to row 1
    // keeping it (wrapTo()). Positioning resets the size, so it goes straight to the last row
    private static function settingPosition(Position $position, Attributes $attributes): Position
    {
        if ($attributes->isWritableOn($position->row)) {
            return $position;
        }

        return new Position(ScreenSize::ROWS, $position->col);
    }

    // From the last row, where a tall size was set for position on row 1, LF to it
    private function wrapTo(Position $position): void
    {
        if ($this->cursor->position()->row === $position->row) {
            return;
        }
        $this->send(Videotex::CURSOR_DOWN);
        $this->cursor->down();
    }

    // Sets the attributes and the zone attributes waiting of state, the cursor just positioned
    // (with the default attributes, and nothing waiting). In mosaic, what waits is sent before
    // SO, in text, as underlining waits only there. In text, a background colour, which would
    // wait for a delimiter, is set in mosaic, then kept by the SI sendChangesTo() sends
    private function setUp(CursorState $state): void
    {
        $attributes = $state->attributes;
        $waiting = $state->zone->waitingAttributes();
        if ($attributes->isMosaic()) {
            $this->sendAttributes($waiting);
            $this->sendChangesTo($attributes);
            return;
        }
        if ($attributes->background() !== $this->cursor->attributes()->background()) {
            $this->switchTo(Charset::Mosaic);
            $this->sendAttributes([new BackgroundColor($attributes->background())]);
        }
        $this->sendChangesTo($attributes);
        $this->sendAttributes($waiting);
    }

    // Whether the Minitel's cursor is known to be at position
    private function isAt(Position $position): bool
    {
        return $this->cursorKnown && $position->equals($this->cursor->position());
    }

    // Positions the cursor if needed, which resets the attributes
    private function moveTo(Position $position): void
    {
        if ($this->isAt($position)) {
            return;
        }
        $this->position($position);
    }

    // Positions the cursor (US), which resets the attributes and the zone
    private function position(Position $position): void
    {
        $this->send(Videotex::position($position->row, $position->col));
        $this->cursor->reset($position->row, $position->col);
        $this->cursorKnown = true;
    }

    // Sends the character attributes that changed; a text background is its zone's (delimit())
    private function sendChangesTo(Attributes $attributes): void
    {
        $current = $this->cursor->attributes();
        if (!$attributes->isMosaic()) {
            $attributes = $attributes->withBackground($current->background());
        }
        if ($attributes->charset() !== $current->charset()) {
            $this->switchTo($attributes->charset());
        }
        $this->sendAttributes(AttributeChanges::ofCharacters($current, $attributes)->attributes());
    }

    // Switches to charset (SO or SI), the cursor following it
    private function switchTo(Charset $charset): void
    {
        $this->cursor->switchCharset($charset);
        $this->send($charset->code());
    }

    private function send(string $bytes): void
    {
        $this->bytes->send($bytes);
    }
}
