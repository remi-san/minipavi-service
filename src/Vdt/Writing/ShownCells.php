<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\Zone;

/**
 * The cells of the screen as content draws them, each with the character it shows
 * (DrawnCharacter) and its number, in the order drawn, for StillShownWriter to write them
 * again: no more than the screen's cells, whatever the content draws.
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

    // How many characters were drawn before the last clear screen
    private int $drawnBeforeClear = 0;

    /**
     * Keeps a character drawn at position, a delimiter starting delimiter if not null, as the
     * one the cells it covers show, in place of the one they showed
     */
    public function draw(Position $position, string $bytes, Attributes $attributes, ?Zone $delimiter): void
    {
        $character = new DrawnCharacter($position, $bytes, $attributes, $delimiter);
        $number = $this->drawn++;
        foreach ($character->cells() as [$row, $col]) {
            $this->shown[$row][$col] = [$number, $character];
        }
        $this->last = $character;
    }

    /**
     * A clear screen: rows 1 to ROWS cleared, row 0 staying
     *
     * @return ShownCharacters the characters still shown on row 0, which are written before
     *                         the clear screen
     */
    public function clear(): ShownCharacters
    {
        $statusRow = $this->shown[0] ?? [];
        $this->drawnBeforeClear = $this->drawn;
        $this->shown = [0 => $statusRow];
        $this->last = null;

        return ShownCharacters::of([$statusRow]);
    }

    /**
     * What was drawn so far, to write later what was drawn up to now (charactersAt())
     */
    public function soFar(): DrawnSoFar
    {
        return new DrawnSoFar($this->drawn, $this->last);
    }

    /**
     * The characters to write for what was drawn at a point: those drawn before it since the
     * last clear screen that the screen still shows, and the last of them, which a REP after
     * it draws again, even if what is drawn after then draws over it
     */
    public function charactersAt(DrawnSoFar $point): ShownCharacters
    {
        $characters = ShownCharacters::of($this->shown)->drawnBetween($this->drawnBeforeClear, $point->count);
        if ($point->last === null) {
            return $characters;
        }

        return $characters->with($point->count - 1, $point->last);
    }
}
