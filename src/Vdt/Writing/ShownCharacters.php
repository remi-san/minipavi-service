<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Vdt\Playing\StandInSpace;
use MiniPaviService\Vdt\Screen\Zones;

/**
 * Characters content drew that the screen still shows (StillShownWriter), each once, by the
 * number of their drawing, to be written again in that order. Immutable.
 *
 * @internal
 */
final readonly class ShownCharacters
{
    /**
     * @param array<int, DrawnCharacter> $characters by number
     */
    private function __construct(
        private array $characters,
    ) {}

    /**
     * The characters the cells show, each once
     *
     * @param array<int, array<int, array{int, DrawnCharacter}>> $cells by row, then column, the
     *                                                                  character the cell shows
     *                                                                  and its number
     */
    public static function of(array $cells): self
    {
        $characters = [];
        foreach ($cells as $row) {
            foreach ($row as [$number, $character]) {
                $characters[$number] = $character;
            }
        }

        return new self($characters);
    }

    /**
     * Those drawn from the number from, up to the number to (not included)
     */
    public function drawnBetween(int $from, int $to): self
    {
        return new self(array_filter(
            $this->characters,
            static fn(int $number) => $number >= $from && $number < $to,
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /**
     * These, where they show once the screen has scrolled up by scrolled rows from the start
     * of the content (DrawnCharacter::shownAfter())
     */
    public function shownAfter(int $scrolled): self
    {
        return new self(array_map(static fn(DrawnCharacter $character) => $character->shownAfter(
            $scrolled,
        ), $this->characters));
    }

    /**
     * These, and character, drawn as the number-th, whether shown or not
     */
    public function with(int $number, DrawnCharacter $character): self
    {
        $characters = $this->characters;
        $characters[$number] = $character;

        return new self($characters);
    }

    /**
     * Writes them with output where they were drawn, in the order drawn, in zones, with the
     * scrolls that moved them since (DrawnCharacter::replayWith()), then those that take the
     * screen to where it is (scrolls): each moves as it did, split or taken off the screen if
     * it was, so that they show as the screen does once it scrolled so. Only for characters
     * as drawn, not as shown after (shownAfter())
     */
    public function replayWith(Writer $output, Zones $zones, Scrolls $scrolls): void
    {
        $characters = $this->characters;
        ksort($characters);
        $previous = null;
        foreach ($characters as $number => $character) {
            $previous = $character->replayWith($output, $zones, $scrolls, $number, $previous);
        }
        // From where the screen is if none was written with a row that scrolls
        ($previous ?? $scrolls->range())->scrollTo($scrolls->range(), $output, $zones);
    }

    /**
     * Whether a REP after them, once written (writeWith()), draws bytes again: those of the
     * last one drawn, or, if none, the space that stands in for the character printed before
     * the content (StandInSpace), which a REP before any draws
     */
    public function repeats(string $bytes): bool
    {
        $characters = $this->characters;
        ksort($characters);
        $last = end($characters);
        if ($last === false) {
            return $bytes === StandInSpace::BYTES;
        }

        return $last->repeats($bytes);
    }

    /**
     * Writes them with output, in the order drawn, in zones (DrawnCharacter::writeWith())
     */
    public function writeWith(Writer $output, Zones $zones): void
    {
        $characters = $this->characters;
        ksort($characters);
        foreach ($characters as $character) {
            $character->writeWith($output, $zones);
        }
    }
}
