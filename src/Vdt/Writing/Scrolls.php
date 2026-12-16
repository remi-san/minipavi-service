<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\ScreenSize;

/**
 * How the screen scrolled in roll mode, from the start of the content: how far it has
 * scrolled, and how far up and down it went after each character drawn (rangeOf()), from
 * which the characters drawn are written again with the scrolls that moved, split or took
 * them off (ShownCharacters::replayWith()).
 *
 * It keeps, for each scroll the screen reached, when it last reached it, and only for those
 * less than a screen (ScreenSize::ROWS rows) from where the screen is: one farther is kept as
 * a screen from it (kept()). No row stays on the screen over a screen of scrolls either way,
 * so this changes how far no character still showing went, and still takes all the others
 * off. So it keeps no more than twice the screen's rows, whatever the content scrolls.
 * Immutable.
 *
 * @internal
 */
final readonly class Scrolls
{
    // How far the screen has scrolled as content starts: only how far it scrolls from it counts
    private const START = 0;

    /**
     * @param int             $scrolled how many rows the screen has scrolled up (down if
     *                                  negative), from the start of the content
     * @param array<int, int> $reached  by scroll (kept()), how many characters were drawn
     *                                  when the screen last reached it
     */
    private function __construct(
        private int $scrolled,
        private array $reached,
    ) {}

    /**
     * The screen not scrolled, as content starts
     */
    public static function none(): self
    {
        return new self(self::START, []);
    }

    /**
     * Once the screen has scrolled up by rows (down if negative), drawn characters having been
     * drawn
     */
    public function after(int $rows, int $drawn): self
    {
        $scrolled = $this->scrolled + $rows;
        $reached = [$scrolled => $drawn];
        foreach ($this->reached as $at => $when) {
            $kept = self::kept($scrolled, $at);
            $reached[$kept] = max($when, $reached[$kept] ?? $when);
        }

        return new self($scrolled, $reached);
    }

    /**
     * How many rows the screen has scrolled up from the start of the content (down if
     * negative)
     */
    public function scrolled(): int
    {
        return $this->scrolled;
    }

    /**
     * Where the screen had scrolled when the number-th character was drawn (drawnAt), and how
     * far up and down it went after, each kept a screen from where it is at most (kept())
     */
    public function rangeOf(int $number, int $drawnAt): ScrollRange
    {
        $from = self::kept($this->scrolled, $drawnAt);
        $after = array_keys(array_filter($this->reached, static fn(int $when) => $when > $number));

        return new ScrollRange($from, max([$from, ...$after]), min([$from, ...$after]));
    }

    /**
     * Where the screen is, with nothing drawn after: what the last scrolls of a replay reach
     */
    public function range(): ScrollRange
    {
        return new ScrollRange($this->scrolled, $this->scrolled, $this->scrolled);
    }

    // The scroll at, as a screen from scrolled at most either way
    private static function kept(int $scrolled, int $at): int
    {
        return max($scrolled - ScreenSize::ROWS, min($scrolled + ScreenSize::ROWS, $at));
    }
}
