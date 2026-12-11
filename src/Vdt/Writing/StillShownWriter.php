<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Playing\ClearedSpaces;
use MiniPaviService\Vdt\Playing\CursorListener;
use MiniPaviService\Vdt\Playing\Player;
use MiniPaviService\Vdt\Playing\StandInSpace;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\CursorSnapshot;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Screen\Zones;
use MiniPaviService\Vdt\Vdt;
use MiniPaviService\Vdt\Videotex;

/**
 * Writes content again from what it still shows, leaving the Minitel as the content does, so
 * that what is drawn after it shows the same: the screen written from the characters still
 * shown on it (Writer), each once, in the order drawn; then the cursor put back as the content
 * leaves it (Writer::restoreCursor()), and the modes bytes sent as they are set (KeptModes:
 * the cursor's visibility, scrolling). A clear screen (FF) is written
 * once, after row 0, the status line, which it doesn't clear, and the last character drawn,
 * which a REP after the FF draws again, drawn where the FF clears it.
 *
 * Its size is bounded by the screen, not by what the content draws, but for one case: the
 * cursor can only be put back by drawing when its zone is masked or underlined
 * (CursorSnapshot::isRestorable()), so the content after the last point where it isn't is kept
 * as it is, written after the cursor put back as it was at that point. That lasts until the
 * next positioning, which a page makes at each key. A sequence the end of the content cuts is
 * kept so too, for what is drawn after it to complete it.
 *
 * The other bytes sent as they are (PRO sequences but scrolling, whole screen or row
 * attributes, redefined characters...) are left out: it draws the same screen as the content in
 * the screen model (Screen), not on a Minitel that would show them.
 *
 * It keeps only the characters the screen shows, so its memory is bounded by the screen too.
 * It listens to one content only, so only write() builds it.
 *
 * @internal
 */
final class StillShownWriter implements CursorListener
{
    // How many characters were drawn: the next one's number, in the order drawn
    private int $drawn = 0;

    /**
     * @var array<int, array<int, array{int, DrawnCharacter}>> by row, then column, the
     *      character the cell shows and its number: no more than the screen's cells, whatever
     *      the content draws
     */
    private array $shown = [];

    // The last character drawn since the last clear screen; null before one is
    private ?DrawnCharacter $last = null;

    // What the last clear screen leaves of row 0, written once the content is played, so that
    // an FF costs no writing; null before one
    private ?ShownCharacters $statusRowCleared = null;

    // The last character drawn at the last clear screen, which a REP after it draws again; null
    // before one, or if none was
    private ?string $lastCleared = null;

    // How many characters were drawn before the last clear screen: those row 0 shows then are
    // written before it
    private int $drawnBeforeClear = 0;

    // The modes bytes sent as they are set so far
    private KeptModes $modes;

    // The last point where the cursor is restorable: set by cursorAt() at the start of the
    // content at least, where the cursor, as the Minitel starts, is
    private RestorablePoint $restorable;

    private function __construct()
    {
        $this->modes = new KeptModes();
    }

    /**
     * The content written again from what it still shows (see the class)
     */
    public static function write(Vdt $vdt): Vdt
    {
        $writer = new self();
        (new Player())->playFollowingCursor($vdt, $writer);
        $point = $writer->restorable;
        $output = new Writer();
        $zones = new Zones();
        if ($writer->statusRowCleared !== null) {
            $writer->statusRowCleared->writeWith($output, $zones);
            if ($writer->lastCleared !== null) {
                $output->raw(Videotex::HOME . $writer->lastCleared);
            }
            $output->clear();
            $zones->clear();
        }
        // Drawn since the last clear screen, before that point; the last one too, which a REP
        // after it draws again, even if the content after that point then draws over it
        $characters = ShownCharacters::of($writer->shown)->drawnBetween($writer->drawnBeforeClear, $point->drawn);
        if ($point->last !== null) {
            $characters = $characters->with($point->drawn - 1, $point->last);
        }
        $characters->writeWith($output, $zones);
        // After the cursor, as setting scrolling first would make its LF scroll
        $output->restoreCursor($point->cursor);
        $output->raw($point->modes->toString());

        return new Vdt($output->vdt() . substr($vdt->toString(), $point->length));
    }

    public function glyph(Position $position, string $bytes, Attributes $attributes): void
    {
        $this->draw(new DrawnCharacter($position, $bytes, $attributes, delimiter: null));
    }

    public function delimiter(Position $position, Attributes $attributes, Zone $zone): void
    {
        $this->draw(new DrawnCharacter($position, ' ', $attributes, $zone));
    }

    /**
     * The character printed before the content, as the space that stands in for it
     * (StandInSpace), as the screen shows it
     */
    public function priorCharacter(Position $position, Attributes $attributes, ?Zone $delimiter): void
    {
        (new StandInSpace($position, $attributes, $delimiter))->tellTo($this);
    }

    /**
     * CAN at position: as the spaces it draws (ClearedSpaces)
     */
    public function clearLine(Position $position, Attributes $attributes, ?Zone $delimiter): void
    {
        (new ClearedSpaces($position, $attributes, $delimiter))->tellTo($this);
    }

    /**
     * What this clear screen leaves, kept to be written by write(): the characters still
     * shown on row 0, then, off row 0 (RS), the last character drawn, which the FF clears but
     * a REP after it draws again. The other rows are cleared
     */
    public function clear(?string $last): void
    {
        $statusRow = $this->shown[0] ?? [];
        $this->statusRowCleared = ShownCharacters::of([$statusRow]);
        $this->lastCleared = $last;
        $this->drawnBeforeClear = $this->drawn;
        $this->shown = [0 => $statusRow];
        $this->last = null;
    }

    /**
     * Bytes sent as they are: of them, only the modes they set are kept (KeptModes), the rest
     * changing nothing the screen shows
     */
    public function raw(string $bytes): void
    {
        $this->modes = $this->modes->after($bytes);
    }

    /**
     * Keeps the point as the last one where the cursor is restorable, if it is
     */
    public function cursorAt(int $length, CursorSnapshot $cursor): void
    {
        if (!$cursor->isRestorable()) {
            return;
        }
        $this->restorable = new RestorablePoint($length, $cursor, $this->drawn, $this->last, $this->modes);
    }

    /**
     * Keeps a character drawn as the one the cells it covers show, in place of the one they
     * showed
     */
    private function draw(DrawnCharacter $character): void
    {
        $number = $this->drawn++;
        foreach ($character->cells() as [$row, $col]) {
            $this->shown[$row][$col] = [$number, $character];
        }
        $this->last = $character;
    }
}
