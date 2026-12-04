<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

/**
 * The state of a cursor: where it is, and what it draws with (its attributes and its zone).
 * Cursor sets itself from one (as a positioning leaves it, positioned()), and keeps one when a
 * positioning brings it onto row 0, the status row, to go back to when it leaves the row.
 * Immutable.
 *
 * @internal
 */
final readonly class CursorState
{
    /**
     * @param int        $row        row of the cursor: 0 (the status row) to ScreenSize::ROWS
     * @param int        $col        column of the cursor, from 1
     * @param Attributes $attributes attributes of what the cursor draws next
     * @param Zone       $zone       zone attributes: the zone the last delimiter started, and what
     *                               waits for the next one
     */
    public function __construct(
        public int $row,
        public int $col,
        public Attributes $attributes,
        public Zone $zone,
    ) {}

    /**
     * Where a positioning at row, col (US, RS, FF) leaves a cursor: there, with the default
     * attributes, and no zone attributes
     */
    public static function positioned(int $row, int $col): self
    {
        return new self($row, $col, Attributes::defaults(), Zone::none());
    }
}
