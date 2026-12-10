<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Screen\Attribute\Attribute;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\Cursor;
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
 * row, from which LF wraps to row 1), as Screen models it, and as a page is drawn (Setup).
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

    // Positions the cursor at position if needed, then sends the attributes that changed. Row 1
    // refuses a tall size (Attributes::isWritableOn()): a tall character there, unless the
    // cursor is already at position with its size, gets it on the last row, from which LF wraps
    // to row 1, keeping it. Positioning resets the size, so it goes straight to the last row
    private function placeFor(Position $position, Attributes $attributes): void
    {
        if (
            $attributes->isWritableOn($position->row)
            || $this->isAt($position) && $this->cursor->attributes()->isSizedAs($attributes)
        ) {
            $this->moveTo($position);
            $this->sendChangesTo($attributes);
            return;
        }
        $this->moveTo(new Position(ScreenSize::ROWS, $position->col));
        $this->sendChangesTo($attributes);
        $this->send(Videotex::CURSOR_DOWN);
        $this->cursor->down();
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
            $this->cursor->switchCharset($attributes->charset());
            $this->send($attributes->charset()->code());
        }
        $this->sendAttributes(AttributeChanges::ofCharacters($current, $attributes)->attributes());
    }

    private function send(string $bytes): void
    {
        $this->bytes->send($bytes);
    }
}
