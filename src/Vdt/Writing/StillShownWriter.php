<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Playing\ClearedSpaces;
use MiniPaviService\Vdt\Playing\CursorListener;
use MiniPaviService\Vdt\Playing\Player;
use MiniPaviService\Vdt\Playing\StandInSpace;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\Cursor;
use MiniPaviService\Vdt\Screen\CursorSnapshot;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Screen\Zones;
use MiniPaviService\Vdt\Vdt;
use MiniPaviService\Vdt\Videotex;

/**
 * Writes content again from what it still shows, leaving the Minitel as the content does, so
 * that what is drawn after it shows the same: the screen written from the characters still
 * shown on it (Writer), each once, in the order drawn; then the cursor put back as the content
 * leaves it (CursorWriter), with its visibility (CON or COF). A clear screen (FF) is written
 * once, after row 0, the status line, which it doesn't clear, and the last character drawn,
 * which a REP after the FF draws again, drawn where the FF clears it.
 *
 * Its size is bounded by the screen, not by what the content draws, but for one case: the
 * cursor can only be put back by drawing when its zone is masked or underlined
 * (CursorSnapshot::isRestorable()), so the content after the last point where it isn't is kept
 * as it is, written after the cursor put back as it was at that point. That lasts until the
 * next positioning, which a page makes at each key.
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

    /**
     * @var ?array{array<int, array{int, DrawnCharacter}>, ?string} what the last clear screen
     *      leaves, as row 0 of shown and the last character drawn at that FF, written once the
     *      content is played, so that an FF costs no writing; null before one
     */
    private ?array $cleared = null;

    // How many characters were drawn before the last clear screen: those row 0 shows then are
    // written before it
    private int $drawnBeforeClear = 0;

    // The last cursor visibility code (CON or COF) sent; '' before one is
    private string $visibility = '';

    /**
     * @var array{int, CursorSnapshot, int, ?DrawnCharacter, string} at the last point where the
     *      cursor is restorable: the length of the content played, the cursor, how many
     *      characters were drawn, the last one since the last clear screen, the cursor's
     *      visibility
     */
    private array $restorable;

    private function __construct()
    {
        $this->restorable = [0, (new Cursor())->snapshot(), 0, null, ''];
    }

    /**
     * The content written again from what it still shows (see the class)
     */
    public static function write(Vdt $vdt): Vdt
    {
        $writer = new self();
        (new Player())->playFollowingCursor($vdt, $writer);
        [$length, $cursor, $drawn, $last, $visibility] = $writer->restorable;
        $output = new Writer();
        $zones = new Zones();
        if ($writer->cleared !== null) {
            [$statusRow, $lastCleared] = $writer->cleared;
            ShownCharacters::of([$statusRow])->writeWith($output, $zones);
            if ($lastCleared !== null) {
                $output->raw(Videotex::HOME . $lastCleared);
            }
            $output->clear();
            $zones->clear();
        }
        // Drawn since the last clear screen, before that point; the last one too, which a REP
        // after it draws again, even if the content after that point then draws over it
        $characters = ShownCharacters::of($writer->shown)->drawnBetween($writer->drawnBeforeClear, $drawn);
        if ($last !== null) {
            $characters = $characters->with($drawn - 1, $last);
        }
        $characters->writeWith($output, $zones);

        return new Vdt($output->vdt() . CursorWriter::write($cursor) . $visibility . substr($vdt->toString(), $length));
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
        $this->cleared = [$statusRow, $last];
        $this->drawnBeforeClear = $this->drawn;
        $this->shown = [0 => $statusRow];
        $this->last = null;
    }

    /**
     * Bytes sent as they are: of them, only the cursor's visibility is kept, the rest
     * changing nothing the screen shows
     */
    public function raw(string $bytes): void
    {
        if ($bytes !== Videotex::CURSOR_ON && $bytes !== Videotex::CURSOR_OFF) {
            return;
        }
        $this->visibility = $bytes;
    }

    /**
     * Keeps the point as the last one where the cursor is restorable, if it is
     */
    public function cursorAt(int $length, CursorSnapshot $cursor): void
    {
        if (!$cursor->isRestorable()) {
            return;
        }
        $this->restorable = [$length, $cursor, $this->drawn, $this->last, $this->visibility];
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
