<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

use MiniPaviService\Minitel\Position;

/**
 * The text character a cell shows once drawn (ShownScreen): where it is drawn, its bottom row
 * the cursor's (a tall one shows on the row above too, Zones::cells()), whether it is a
 * space (a delimiter is one), and how many columns wide and rows high it is. Immutable.
 *
 * @internal
 */
final readonly class ShownText
{
    /**
     * @param bool $space  whether it is a space
     * @param int  $width  how many columns wide it is drawn (Attributes::width())
     * @param int  $height how many rows high it is drawn (Attributes::height())
     */
    public function __construct(
        public Position $position,
        private bool $space,
        private int $width,
        private int $height,
    ) {}

    /**
     * Whether it is a space drawn on row: its bottom row (a tall one shows on the row above
     * too)
     */
    public function isSpaceOn(int $row): bool
    {
        return $this->space && $this->position->row === $row;
    }

    /**
     * Whether a row moved left so that first is its column 1, with last its last row on the
     * screen, writes it as a space where it shows: a space, the right half in first of a
     * double-width character drawn in the column before (#170), or the top half of a tall one
     * drawn from below last (#173)
     */
    public function isWrittenAsSpace(int $first, int $last): bool
    {
        return $this->space || $this->position->col < $first || $this->position->row > $last;
    }

    /**
     * Whether other is the same text character: drawn at the same position, a space or not as
     * this one is
     */
    public function isSameAs(?self $other): bool
    {
        return (
            $other !== null
            && $other->position->row === $this->position->row
            && $other->position->col === $this->position->col
            && $other->space === $this->space
        );
    }

    /**
     * Whether it may be the character drawn at position with these attributes, written with
     * bytes (OffsetWriter::moved()): a space where it is one, so that another character drawn
     * there before it isn't taken for it; another character of its size where it isn't one,
     * so that one of another size drawn there before it, which still shows where this one
     * doesn't cover it, isn't either. One of its size drawn there before it is covered by it
     */
    public function isDrawnAs(Position $position, string $bytes, Attributes $attributes): bool
    {
        if ($position->row !== $this->position->row || $position->col !== $this->position->col) {
            return false;
        }
        if ($this->space) {
            return $bytes === ' ';
        }

        return $attributes->width() === $this->width && $attributes->height() === $this->height;
    }
}
