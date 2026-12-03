<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;

/**
 * What a screen content draws shows once drawn, up to the clear screen that erases it or the
 * end of the content (ShownScreens): its zones, and the text character each cell shows.
 *
 * @internal
 */
final class ShownScreen
{
    private Zones $zones;

    /**
     * @var array<int, array<int, ?ShownText>> by row, then column (from 1), the text character
     *                                         a cell shows; null if it shows a mosaic one
     */
    private array $text = [];

    // The screen the clear screen erasing this one starts, once there is one
    private ?self $next = null;

    public function __construct()
    {
        $this->zones = new Zones();
    }

    /**
     * Whether a text space drawn at position on this screen with these attributes shows in one
     * of its cells (CoveredCells) once drawn: otherwise, it is drawn over
     */
    public function shows(Position $position, Attributes $attributes): bool
    {
        $row = $position->row;
        foreach (CoveredCells::of($row, $position->col, $attributes) as [$cellRow, $cellCol]) {
            if (($this->text[$cellRow][$cellCol] ?? null)?->isSpaceOn($row) === true) {
                return true;
            }
        }

        return false;
    }

    /**
     * Where the zone the columns before first leave starts again on row, moved left so that
     * first is its column 1, with last its last row: the first text cell written as a space
     * (ShownText::isWrittenAsSpace()), or the character in first where the zone shows another
     * background or masking. Null if the zone needn't start again
     */
    public function restart(int $row, int $first, int $last): ?ZoneRestart
    {
        $zone = $this->zones->before($row, $first);
        $alone = Zone::none();
        for ($col = $first; $col <= ScreenSize::COLS; $col++) {
            $zone = $this->zones->after($zone, $row, $col);
            $alone = $this->zones->after($alone, $row, $col);
            $text = $this->text[$row][$col] ?? null;
            if (
                $text !== null
                && !$zone->showsAs($alone)
                && (
                    $text->isWrittenAsSpace($first, $last)
                    || $col === $first
                    && !$zone->showsBackgroundAndMaskAs($alone)
                )
            ) {
                return new ZoneRestart($text, $zone);
            }
        }

        return null;
    }

    /**
     * Draws a character at position, with these attributes (Zones::draw()): a tall one on the
     * row above too (CoveredCells)
     */
    public function glyph(Position $position, string $bytes, Attributes $attributes): void
    {
        $this->zones->draw($position, $attributes);
        $this->cover($position, $bytes, $attributes);
    }

    /**
     * Draws a delimiter starting zone at position (Zones::delimiter())
     */
    public function delimiter(Position $position, Attributes $attributes, Zone $zone): void
    {
        $this->glyph($position, ' ', $attributes);
        $this->zones->delimiter($position, $attributes, $zone);
    }

    /**
     * CAN at position (Zones::clearLine()): spaces with these attributes up to the last
     * column, on the row above too in double height
     */
    public function clearLine(Position $position, Attributes $attributes, ?Zone $delimiter): void
    {
        $this->zones->clearLine($position, $attributes, $delimiter);
        for ($cleared = $position->col; $cleared <= ScreenSize::COLS; $cleared++) {
            $this->cover(new Position($position->row, $cleared), ' ', $attributes);
        }
    }

    /**
     * Remembers, in each cell a character drawn at position covers (CoveredCells), whether
     * it shows a text character, drawn where, and whether it is a space
     */
    private function cover(Position $position, string $bytes, Attributes $attributes): void
    {
        $text = $attributes->isMosaic()
            ? null
            : new ShownText($position, $bytes === ' ', $attributes->width(), $attributes->height());
        foreach (CoveredCells::of($position->row, $position->col, $attributes) as [$cellRow, $cellCol]) {
            $this->text[$cellRow][$cellCol] = $text;
        }
    }

    /**
     * Whether the top half of the tall text character drawn at position (a space, or one whose
     * right half only stays, written as a space), on the row above, still shows, in zone: a
     * tall delimiter starting zone there shows what it does
     */
    public function showsOnTop(Position $position, Zone $zone): bool
    {
        $row = $position->row;
        $col = $position->col;
        $above = $row - 1;

        return (
            ($this->text[$above][$col] ?? null)?->isSameAs($this->text[$row][$col]) === true
            && $this->zones->before($above, $col)->showsAs($zone)
        );
    }

    /**
     * The screen the clear screen erasing this one starts, the same each time: this one's row
     * 0, the status row, until more is drawn on it
     */
    public function cleared(): self
    {
        return $this->next ??= $this->withStatusRowOnly();
    }

    /**
     * A screen with this one's row 0 only, as a clear screen leaves it
     */
    private function withStatusRowOnly(): self
    {
        $next = new self();
        $next->zones = clone $this->zones;
        $next->zones->clear();

        return $next;
    }
}
