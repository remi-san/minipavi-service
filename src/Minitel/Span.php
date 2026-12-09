<?php

declare(strict_types=1);

namespace MiniPaviService\Minitel;

use MiniPaviService\InvalidValueException;

/**
 * Cells of a row of the Minitel screen, from start, length columns long, without going past
 * the last column (ScreenSize::COLS)
 */
final readonly class Span
{
    public int $length;

    /**
     * @param ?int $length defaults to the end of the row
     *
     * @throws InvalidValueException for a span going past the last column
     */
    public function __construct(
        public Position $start,
        ?int $length = null,
    ) {
        $this->length = $length ?? (ScreenSize::COLS + 1 - $start->col);
        if ($this->length < 1 || $this->lastColumn() > ScreenSize::COLS) {
            throw new InvalidValueException(
                "Length {$this->length} from column {$start->col} goes past column " . ScreenSize::COLS,
            );
        }
    }

    /**
     * Whether it shares a cell with other: on the same row, their columns overlap
     */
    public function overlaps(self $other): bool
    {
        return (
            $this->start->row === $other->start->row
            && $this->start->col <= $other->lastColumn()
            && $other->start->col <= $this->lastColumn()
        );
    }

    /**
     * What of text fits in its cells: its first length characters (not bytes, as the gateway
     * counts what is typed: an accented letter is one)
     */
    public function cut(string $text): string
    {
        return mb_substr($text, start: 0, length: $this->length);
    }

    /**
     * Column of its last cell
     */
    public function lastColumn(): int
    {
        return $this->start->col + $this->length - 1;
    }
}
