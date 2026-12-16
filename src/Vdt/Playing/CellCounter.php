<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Playing;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\Zone;

/**
 * Counts the cells content draws as it is played, and stops it past maxCells
 * (DrawingLimit): each character, delimiter and repetition of REP, the character printed
 * before the content that a REP draws again, and each space of a CAN. It listens to one
 * content only.
 *
 * @internal
 */
final class CellCounter implements ScreenListener
{
    // The cells drawn so far
    private int $cells = 0;

    /**
     * @param int $maxCells the most cells the content may draw
     */
    public function __construct(
        private readonly int $maxCells,
    ) {}

    /**
     * @throws InvalidValueException past maxCells
     */
    public function glyph(Position $position, string $bytes, Attributes $attributes): void
    {
        $this->count();
    }

    /**
     * @throws InvalidValueException past maxCells
     */
    public function delimiter(Position $position, Attributes $attributes, Zone $zone): void
    {
        $this->count();
    }

    /**
     * The character printed before the content, as the space that stands in for it
     * (StandInSpace)
     *
     * @throws InvalidValueException past maxCells
     */
    public function priorCharacter(Position $position, Attributes $attributes, ?Zone $delimiter): void
    {
        (new StandInSpace($position, $attributes, $delimiter))->tellTo($this);
    }

    /**
     * CAN at position: as the spaces it draws (ClearedSpaces)
     *
     * @throws InvalidValueException past maxCells
     */
    public function clearLine(Position $position, Attributes $attributes, ?Zone $delimiter): void
    {
        (new ClearedSpaces($position, $attributes, $delimiter))->tellTo($this);
    }

    public function clear(?string $last): void
    {
        // Draws no cell: the screen cleared
    }

    public function raw(string $bytes): void
    {
        // Draws no cell
    }

    public function scrolled(int $rows): void
    {
        // Draws no cell: moves those drawn
    }

    /**
     * @throws InvalidValueException past maxCells, which stops the content played
     */
    private function count(): void
    {
        $this->cells++;
        if ($this->cells > $this->maxCells) {
            throw new InvalidValueException("Videotex drawing over {$this->maxCells} cells");
        }
    }
}
