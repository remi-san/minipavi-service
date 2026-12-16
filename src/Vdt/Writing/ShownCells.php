<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\ScrolledRows;
use MiniPaviService\Vdt\Screen\Zone;

/**
 * The cells of the screen as content draws them, each with the character it shows
 * (DrawnCharacter) and its number, in the order drawn, for StillShownWriter to write them
 * again: no more than the screen's cells, whatever the content draws. In roll mode, the
 * characters move with their rows as the screen scrolls (Screen\ScrollListener); a scroll
 * splitting one (DrawnCharacter::staysWholeScrolling()), or taking off the screen the last
 * character drawn, which a REP draws again, leaves what was drawn unwritable as the screen
 * shows it (isWritable()).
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

    // How many rows the screen has scrolled up so far (down if negative)
    private int $scrolled = 0;

    /**
     * @var array<int, array<int, true>> by row, then column, the cells showing part of a
     *      character a scroll split
     */
    private array $split = [];

    /**
     * Keeps a character drawn at position, a delimiter starting delimiter if not null, as the
     * one the cells it covers show, in place of the one they showed
     */
    public function draw(Position $position, string $bytes, Attributes $attributes, ?Zone $delimiter): void
    {
        $character = new DrawnCharacter($position, $bytes, $attributes, $delimiter, $this->scrolled);
        $number = $this->drawn++;
        foreach ($character->cells() as [$row, $col]) {
            $this->shown[$row][$col] = [$number, $character];
            unset($this->split[$row][$col]);
        }
        $this->last = $character;
        $this->lastShown = true;
    }

    /**
     * Moves the characters shown with their rows, as the screen scrolls up by rows (down if
     * negative; ScrolledRows), marking the cells of those it splits
     */
    public function scroll(int $rows): void
    {
        foreach ($this->shown as $row => $cells) {
            foreach ($cells as $col => [$number, $character]) {
                if ($this->staysWritable($row, $col, $number, $character, $rows)) {
                    continue;
                }
                $this->split[$row][$col] = true;
            }
        }
        $this->scrolled += $rows;
        $this->shown = ScrolledRows::of($this->shown, $rows);
        $this->split = ScrolledRows::of($this->split, $rows);
        $this->lastShown = $this->shows($this->drawn - 1);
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
        $this->split = [];

        return ShownCharacters::of([$statusRow]);
    }

    /**
     * Whether what was drawn so far can be written as the screen shows it: no character a
     * scroll split shown, and the last character drawn, which a REP draws again, not scrolled
     * off the screen
     */
    public function isWritable(): bool
    {
        return array_filter($this->split) === [] && ($this->last === null || $this->lastShown);
    }

    /**
     * What was drawn so far, to write later what was drawn up to now (charactersAt())
     */
    public function soFar(): DrawnSoFar
    {
        return new DrawnSoFar($this->drawn, $this->last, $this->scrolled);
    }

    /**
     * The characters to write for what was drawn at a point where it was writable
     * (isWritable()): those drawn before it since the last clear screen that the screen still
     * shows, and the last of them, which a REP after it draws again, even if what is drawn
     * after then draws over it; each where it shows at that point (DrawnCharacter::shownAfter())
     */
    public function charactersAt(DrawnSoFar $point): ShownCharacters
    {
        $characters = ShownCharacters::of($this->shown)->drawnBetween(
            $this->drawnBeforeClear,
            $point->count,
        )->shownAfter($point->scrolled);
        if ($point->last === null) {
            return $characters;
        }

        return $characters->with($point->count - 1, $point->last->shownAfter($point->scrolled));
    }

    /**
     * Whether the cell at row, col, showing character, drawn as the number-th, can still be
     * written as it shows once the screen scrolls up by rows (down if negative): a character
     * on row 0 drawn before the last clear screen is written before it (clear()), from where
     * it was drawn; another one must stay whole (DrawnCharacter::staysWholeScrolling()). Once
     * split, a character stays split, as the screen may then move it off the screen
     */
    private function staysWritable(int $row, int $col, int $number, DrawnCharacter $character, int $rows): bool
    {
        if ($number < $this->drawnBeforeClear) {
            return true;
        }

        return !($this->split[$row][$col] ?? false) && $character->staysWholeScrolling($this->scrolled, $rows);
    }

    /**
     * Whether the screen shows the number-th character drawn
     */
    private function shows(int $number): bool
    {
        foreach ($this->shown as $cells) {
            foreach ($cells as [$shown]) {
                if ($shown === $number) {
                    return true;
                }
            }
        }

        return false;
    }
}
