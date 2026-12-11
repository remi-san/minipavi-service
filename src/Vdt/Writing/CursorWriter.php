<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Screen\Attribute\Attribute;
use MiniPaviService\Vdt\Screen\Attribute\BackgroundColor;
use MiniPaviService\Vdt\Screen\Attribute\Charset;
use MiniPaviService\Vdt\Screen\Cursor;
use MiniPaviService\Vdt\Screen\CursorSnapshot;
use MiniPaviService\Vdt\Screen\CursorState;
use MiniPaviService\Vdt\Videotex;

/**
 * Writes what puts the Minitel's cursor back as it was at a point of content
 * (CursorSnapshot), from wherever it is, drawing nothing: a positioning, the attributes, and
 * the zone attributes waiting for a delimiter. On row 0, it first puts the cursor back as it
 * was before the positioning that brought it there, which the next one keeps for leaving the
 * row. The cursor must be restorable (CursorSnapshot::isRestorable()): a positioning leaves
 * its zone plain, and only a delimiter, which draws, would mask or underline it. It writes one
 * cursor only, so only write() builds it.
 *
 * @internal
 */
final class CursorWriter
{
    private string $bytes = '';

    // The Minitel's cursor, as what was sent leaves it
    private readonly Cursor $cursor;

    private function __construct()
    {
        $this->cursor = new Cursor();
    }

    /**
     * What puts the cursor back as it is in snapshot
     */
    public static function write(CursorSnapshot $snapshot): string
    {
        $writer = new self();
        $state = $snapshot->state;
        if ($state->row !== 0) {
            $writer->restore($state);
            return $writer->bytes;
        }
        $writer->restore($snapshot->beforeStatusRow);
        // Onto row 0, keeping the cursor as it was for leaving the row, then set up there
        $writer->position(0, $state->col);
        $writer->setUp($state);

        return $writer->bytes;
    }

    /**
     * Puts the cursor in state: positioned, then set up (setUp()). A size its row refuses
     * (Attributes::isWritableOn(), a tall one on row 1) is set on the last row, from which LF
     * wraps to row 1 keeping it, as Writer does
     */
    private function restore(CursorState $state): void
    {
        $writable = $state->attributes->isWritableOn($state->row);
        $this->position($writable ? $state->row : ScreenSize::ROWS, $state->col);
        $this->setUp($state);
        if (!$writable) {
            // Last: the cursor isn't followed further
            $this->bytes .= Videotex::CURSOR_DOWN;
        }
    }

    /**
     * Sets the attributes and the zone attributes waiting of state, the cursor just
     * positioned (with the default attributes, and nothing waiting). In mosaic (SO), what
     * waits is sent before SO, in text, as underlining waits only there; in text, a
     * background colour is set in mosaic, then kept by SI, as in text it would wait for a
     * delimiter
     */
    private function setUp(CursorState $state): void
    {
        $attributes = $state->attributes;
        $waiting = $state->zone->waitingAttributes();
        if ($attributes->isMosaic()) {
            $this->send($waiting);
            $this->switchTo(Charset::Mosaic);
            $this->send(AttributeChanges::ofCharacters($this->cursor->attributes(), $attributes)->attributes());
            return;
        }
        if ($attributes->background() !== $this->cursor->attributes()->background()) {
            $this->switchTo(Charset::Mosaic);
            $this->send([new BackgroundColor($attributes->background())]);
            $this->switchTo(Charset::Text);
        }
        $this->send(AttributeChanges::ofCharacters($this->cursor->attributes(), $attributes)->attributes());
        $this->send($waiting);
    }

    // Positions the cursor (US), which sets the attributes back to their defaults
    private function position(int $row, int $col): void
    {
        $this->bytes .= Videotex::position($row, $col);
        $this->cursor->moveTo($row, $col);
    }

    // Switches to charset (SO or SI)
    private function switchTo(Charset $charset): void
    {
        $this->bytes .= $charset->code();
        $this->cursor->switchCharset($charset);
    }

    // Sends attributes, the cursor following them as the Minitel does
    /** @param list<Attribute> $attributes */
    private function send(array $attributes): void
    {
        foreach ($attributes as $attribute) {
            $this->bytes .= $attribute->code();
            $this->cursor->receive($attribute);
        }
    }
}
