<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Vdt\Screen\Zones;

/**
 * Where the screen had scrolled when a character was drawn, and the farthest up and down it
 * scrolled after it, as Scrolls keeps them: what a replay of the scrolls must do after
 * drawing it again (ShownCharacters::replayWith()), for its cells to scroll as they did:
 * scrolls from and to the same place, going as far up and down, do the same to what the screen
 * shows, whatever their order, as a row is lost once it goes off the screen. Immutable.
 *
 * @internal
 */
final readonly class ScrollRange
{
    /**
     * @param int $from    how many rows the screen had scrolled up when it was drawn (down if
     *                     negative), from the start of the content
     * @param int $highest the farthest up it scrolled after, from the start of the content
     * @param int $lowest  the farthest down
     */
    public function __construct(
        public int $from,
        public int $highest,
        public int $lowest,
    ) {}

    /**
     * Scrolls the screen with writer, and zones with it, from where this one was drawn to
     * where next is drawn (movesTo())
     */
    public function scrollTo(self $next, Writer $writer, Zones $zones): void
    {
        $moves = $this->movesTo($next);
        $writer->scroll($moves);
        foreach ($moves as $rows) {
            $zones->scrolled($rows);
        }
    }

    /**
     * The scrolls (rows up; down if negative) from where this one was drawn to where next is
     * drawn, which go as far as this one did after it, where next doesn't: the farther from
     * next first, which costs the fewest rows
     *
     * @return list<int>
     */
    private function movesTo(self $next): array
    {
        $highest = $this->highest > $next->highest ? [$this->highest] : [];
        $lowest = $this->lowest < $next->lowest ? [$this->lowest] : [];
        $stops = $next->from < $this->from ? [...$highest, ...$lowest] : [...$lowest, ...$highest];
        $moves = [];
        $at = $this->from;
        foreach ([...$stops, $next->from] as $stop) {
            if ($stop === $at) {
                continue;
            }
            $moves[] = $stop - $at;
            $at = $stop;
        }

        return $moves;
    }
}
