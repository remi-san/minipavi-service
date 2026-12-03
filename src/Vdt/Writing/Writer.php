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
 * Writes Videotex content cell by cell: positions the cursor only where the next character
 * isn't already, sends only the attributes that changed, and repeats characters with REP.
 * It writes the character printed before the content (ScreenListener::priorCharacter()) with
 * REP too, which repeats it as long as nothing was printed before.
 *
 * It keeps the zones of the text it writes (Zone): their background, masking and underline
 * are sent only before a delimiter, as on the Minitel they wait for one (a text character's
 * background isn't sent with it). A space it is given is written as a delimiter of its zone
 * when the zone the cells before it are in isn't its own (its delimiter wasn't written). Such
 * a space isn't underlined itself, as a delimiter isn't, but the text after it is in its zone
 * again.
 */
final class Writer
{
    // What it wrote, characters repeated with REP
    private readonly RepeatingOutput $bytes;
    // Where the next character would go, the attributes and the zone attributes, as what was
    // sent leaves them (the Minitel's cursor), and the zones of what was written
    private Cursor $cursor;
    // Whether the next character would go where the cursor is: not before the first
    // positioning, nor past the last column, where the screen wraps but the next character
    // may be elsewhere (it is positioned again)
    private bool $cursorKnown = false;
    private Zones $zones;

    public function __construct()
    {
        $this->bytes = new RepeatingOutput();
        $this->cursor = new Cursor();
        $this->zones = new Zones();
    }

    /**
     * A character at position, with these attributes, which give its width: a text one in
     * zone, the zone of the cells before it (a space may be written as its delimiter, see
     * above)
     */
    public function glyph(Position $position, string $bytes, Attributes $attributes, Zone $zone): void
    {
        $this->moveTo($position);
        $this->sendChangesTo($attributes);
        if ($bytes === ' ' && $this->losesZone($position, $attributes, $zone)) {
            $this->delimit($position, new CharacterBytes(' '), $zone);
            return;
        }
        $this->draw($position, new CharacterBytes($bytes));
    }

    /**
     * A delimiter: a space starting zone, made one by the zone attributes sent just before it
     * (DelimiterAttributes)
     */
    public function delimiter(Position $position, Attributes $attributes, Zone $zone): void
    {
        $this->moveTo($position);
        $this->sendChangesTo($attributes);
        $this->delimit($position, new CharacterBytes(' '), $zone);
    }

    /**
     * The character printed before the content at position, which can't be known
     * (ScreenListener::priorCharacter()): written with REP, which repeats it if nothing was
     * printed before it, a delimiter starting delimiter, if not null, made one by the zone
     * attributes sent just before it (DelimiterAttributes), as a space would be
     */
    public function priorCharacter(Position $position, Attributes $attributes, ?Zone $delimiter): void
    {
        $this->moveTo($position);
        $this->sendChangesTo($attributes);
        if ($delimiter === null) {
            $this->draw($position, new PriorCharacter());
            return;
        }
        $this->delimit($position, new PriorCharacter(), $delimiter);
    }

    /**
     * CAN at position: clears to the end of the row, the cells in zone, the zone before them,
     * or the first a delimiter starting zone delimiter, if not null, made one by the zone
     * attributes sent just before it (DelimiterAttributes). As with a space, the
     * first is a delimiter of zone when the cells would lose it otherwise (glyph())
     */
    public function clearLine(Position $position, Attributes $attributes, Zone $zone, ?Zone $delimiter): void
    {
        $this->moveTo($position);
        $this->sendChangesTo($attributes);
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

    // Whether a text space at position (at the cursor, its attributes sent) loses zone: the
    // cells before it are in another zone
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

    // Writes character, a space, at position (at the cursor, its attributes sent) as a
    // delimiter starting zone, then moves past it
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

    // Sends attributes (AttributeChanges, DelimiterAttributes), the
    // cursor following them as the Minitel does
    /** @param list<Attribute> $attributes */
    private function sendAttributes(array $attributes): void
    {
        foreach ($attributes as $attribute) {
            $this->cursor->receive($attribute);
            $this->send($attribute->code());
        }
    }

    // Moves the cursor past the character just written at it, as wide as the attributes sent
    // make it
    private function movePast(): void
    {
        $width = $this->cursor->attributes()->width();
        $this->cursorKnown = ($this->cursor->col() + $width) <= ScreenSize::COLS;
        $this->cursor->advance($width);
    }

    // Positions the cursor if needed, which resets the attributes
    private function moveTo(Position $position): void
    {
        if ($this->cursorKnown && $position->equals(new Position($this->cursor->row(), $this->cursor->col()))) {
            return;
        }
        $this->send(Videotex::position($position->row, $position->col));
        $this->cursor->reset($position->row, $position->col);
        $this->cursorKnown = true;
    }

    // Sends the character attributes that differ from the current ones: in text, the
    // background isn't the character's, but its zone's, sent with its delimiter (delimit())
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
