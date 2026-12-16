<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\ScrolledRows;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Screen\Zones;

/**
 * The cells of the screen as content draws them, each with the character it shows
 * (DrawnCharacter) and its number, in the order drawn, for StillShownWriter to write them
 * again: no more than the screen's cells, whatever the content draws. In roll mode, the
 * characters move with their rows as the screen scrolls (Screen\ScrollListener); a scroll
 * splitting one (a tall character across a row it keeps and a row it loses, or across row 0,
 * which stays, and row 1), or taking off the screen the last character drawn, which a REP
 * draws again, leaves what was drawn unwritable where the screen shows it: it is then written
 * where it was drawn, with the scrolls since (writeAt(), Scrolls). A scroll costs only what it
 * can split (SplitCells), the last character's cell and the scrolls kept (Scrolls), not the
 * whole screen.
 *
 * @internal
 */
final class ShownCells
{
    // How many characters were drawn: the next one's number, in the order drawn
    private int $drawn = 0;

    /**
     * @var array<int, array<int, array{int, DrawnCharacter}>> by row, then column, the
     *      character the cell shows and its number
     */
    private array $shown = [];

    // The last character drawn since the last clear screen; null before one is
    private ?DrawnCharacter $last = null;

    // Whether the last character drawn is still shown: a scroll may take it off the screen
    private bool $lastShown = false;

    // How many characters were drawn before the last clear screen
    private int $drawnBeforeClear = 0;

    // How the screen has scrolled so far
    private Scrolls $scrolls;

    // The cells showing half a tall character a scroll split
    private readonly SplitCells $split;

    public function __construct()
    {
        $this->split = new SplitCells();
        $this->scrolls = Scrolls::none();
    }

    /**
     * Keeps a character drawn at position, a delimiter starting delimiter if not null, as the
     * one the cells it covers show, in place of the one they showed
     */
    public function draw(Position $position, string $bytes, Attributes $attributes, ?Zone $delimiter): void
    {
        $character = new DrawnCharacter($position, $bytes, $attributes, $delimiter, $this->scrolls->scrolled());
        $number = $this->drawn++;
        $cells = $character->cells();
        foreach ($cells as [$row, $col]) {
            $this->shown[$row][$col] = [$number, $character];
        }
        $this->split->draw($character, $cells);
        $this->last = $character;
        $this->lastShown = true;
    }

    /**
     * Moves the characters shown with their rows, as the screen scrolls up by rows (down if
     * negative; ScrolledRows), keeping the cells of those it splits (SplitCells)
     */
    public function scroll(int $rows): void
    {
        $this->split->scroll($this->scrolls->scrolled(), $rows);
        $this->scrolls = $this->scrolls->after($rows, $this->drawn);
        $this->shown = ScrolledRows::of($this->shown, $rows);
        $this->lastShown = $this->last !== null && $this->lastShown && $this->shows($this->last);
    }

    /**
     * A clear screen: rows 1 to ROWS cleared, row 0 staying
     *
     * @return ShownCharacters the characters still shown on row 0, which are written before
     *                         the clear screen, from where they were drawn
     */
    public function clear(): ShownCharacters
    {
        $statusRow = $this->shown[0] ?? [];
        $this->drawnBeforeClear = $this->drawn;
        $this->shown = [0 => $statusRow];
        $this->last = null;
        $this->split->clear();

        return ShownCharacters::of([$statusRow]);
    }

    /**
     * What was drawn so far, to write later what was drawn up to now (writeAt()): whether it
     * can be written where the screen shows it, with no character a scroll split shown, and
     * the last character drawn, which a REP draws again, not scrolled off the screen
     */
    public function soFar(): DrawnSoFar
    {
        return new DrawnSoFar(
            $this->drawn,
            $this->last,
            $this->scrolls,
            $this->split->isEmpty() && ($this->last === null || $this->lastShown),
        );
    }

    /**
     * Writes with output, in zones, what was drawn up to point: the characters drawn before
     * it since the last clear screen that the screen still shows, then the last of them,
     * which a REP after it draws again, even if what is drawn after then draws over it. Each
     * where it shows at that point (DrawnCharacter::shownAfter()), if it can be written so
     * (DrawnSoFar::$whereShown); else where it was drawn, with the scrolls since
     * (ShownCharacters::replayWith())
     */
    public function writeAt(DrawnSoFar $point, Writer $output, Zones $zones): void
    {
        $characters = ShownCharacters::of($this->shown)->drawnBetween($this->drawnBeforeClear, $point->count);
        if ($point->last !== null) {
            $characters = $characters->with($point->count - 1, $point->last);
        }
        if ($point->whereShown) {
            $characters->shownAfter($point->scrolls->scrolled())->writeWith($output, $zones);
            return;
        }
        $characters->replayWith($output, $zones, $point->scrolls);
    }

    /**
     * Whether the screen still shows the last character drawn, last, in the cell of its
     * position: a scroll takes all its cells off the screen at once, but those of a tall
     * character it splits, already unwritable where it shows (SplitCells)
     */
    private function shows(DrawnCharacter $last): bool
    {
        [$row, $col] = $last->cellAfter($this->scrolls->scrolled());

        return ($this->shown[$row][$col][0] ?? null) === ($this->drawn - 1);
    }
}
