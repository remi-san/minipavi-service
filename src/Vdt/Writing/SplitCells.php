<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Screen\ScrolledRows;

/**
 * The cells of the screen showing half a tall character a scroll split, which can't be written
 * as they show (ShownCells): a tall character across a row the scroll keeps and a row it
 * loses, or across row 0, which stays, and row 1. Only a tall character can be split, so it
 * keeps the cells showing one, and a scroll costs only those on each side of these rows, not
 * the whole screen.
 *
 * @internal
 */
final class SplitCells
{
    /**
     * @var array<int, array<int, DrawnCharacter>> by row, then column, the tall character the
     *      cell shows, of those drawn since the last clear screen
     */
    private array $tall = [];

    /**
     * @var array<int, array<int, DrawnCharacter>> by row, then column, the tall character a
     *      scroll split that the cell shows half of
     */
    private array $split = [];

    /**
     * A character drawn in these cells, in place of what they showed
     *
     * @param list<array{int, int}> $cells each cell's row and column
     */
    public function draw(DrawnCharacter $character, array $cells): void
    {
        foreach ($cells as [$row, $col]) {
            unset($this->tall[$row][$col]);
            if ($character->isTall()) {
                $this->tall[$row][$col] = $character;
            }
            unset($this->split[$row][$col]);
        }
    }

    /**
     * The screen, scrolled up by scrolled rows (down if negative) from the start of the
     * content, scrolls up by more rows: marks the cells of the tall characters it splits
     * across row 0 and row 1, or across the last row it loses and the first one it moves (up)
     * or the last one it moves and the first one it loses (down), then moves the cells with
     * their rows (ScrolledRows)
     */
    public function scroll(int $scrolled, int $rows): void
    {
        $this->splitAcross(0, $scrolled);
        $this->splitAcross($rows >= 1 ? $rows : ScreenSize::ROWS + $rows, $scrolled);
        $this->tall = ScrolledRows::of($this->tall, $rows);
        $this->split = ScrolledRows::of($this->split, $rows);
    }

    /**
     * A clear screen: what row 0 still shows is written before it, from where it was drawn
     * (ShownCells::clear()), so no cell is split any longer, nor can one be
     */
    public function clear(): void
    {
        $this->tall = [];
        $this->split = [];
    }

    /**
     * Whether the screen shows no half of a tall character a scroll split
     */
    public function isEmpty(): bool
    {
        return array_filter($this->split) === [];
    }

    /**
     * Marks the cells showing a tall character across row above and the row below it, its
     * bottom half on that row below (DrawnCharacter::cellAfter()), which the scroll splits, as
     * their rows don't move alike; one already split stays so
     */
    private function splitAcross(int $above, int $scrolled): void
    {
        foreach ([$above, $above + 1] as $row) {
            foreach ($this->tall[$row] ?? [] as $col => $character) {
                if ($character->cellAfter($scrolled)[0] !== ($above + 1)) {
                    continue;
                }
                $this->split[$row][$col] = $character;
            }
        }
    }
}
