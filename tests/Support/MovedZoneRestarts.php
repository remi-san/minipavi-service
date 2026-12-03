<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support;

use MiniPaviService\Vdt\Screen\Attribute\Masking;
use MiniPaviService\Vdt\Screen\Attribute\Underlining;
use MiniPaviService\Vdt\Screen\Cell;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Screen\Zone;

/**
 * What the cells of a row moved left show, compared with those they come from (MovedScreens),
 * where a zone whose delimiter goes off the screen can only start again at a space (Writer):
 * on a row whose text space went off the screen, the cells before the first one left show what
 * they do without it (withoutZoneFromOffTheScreen()), and that space as its delimiter does: its
 * background, neither underlined nor masked (asADelimiter()); the right half of a wide
 * character in the column moved to column 1, written as a space, is that space (#170)
 */
final readonly class MovedZoneRestarts
{
    private function __construct() {}

    /**
     * The cells expected and actual, as they compare, for a cell of the screen moved left,
     * from the cell of screen moved
     *
     * @param array{?Cell, ?Cell} $compared the cells expected and actual
     * @param array<int, array<int, true>> $kept the cells written as a space no zone starts
     *                                           again in (GlyphsGivingTheirPlaceUp)
     *
     * @return array{?Cell, ?Cell}
     */
    public static function compared(array $compared, Screen $screen, array $kept, MovedCell $moved): array
    {
        [$row, $col, $start, $firstCol] = [$moved->fromRow, $moved->fromCol, $moved->start, $moved->firstCol()];
        if (
            !self::losesADelimiterOffTheScreen($screen, $row, $firstCol)
            || !self::isUpToTheRestart($screen, $kept, $row, $start, $firstCol)
        ) {
            return $compared;
        }
        $shown = self::isTheRestart($screen, $kept, $row, $col, $firstCol)
            ? self::asADelimiter(...)
            : self::withoutZoneFromOffTheScreen(...);

        return [$shown($compared[0]), $shown($compared[1])];
    }

    /**
     * Whether the row, moved left so that firstCol is its first column, has a text space (a
     * delimiter may be one) that goes off the screen
     */
    private static function losesADelimiterOffTheScreen(Screen $screen, int $row, int $firstCol): bool
    {
        for ($col = 1; $col < $firstCol; $col++) {
            if (self::isTextSpace($screen->cell($row, $col))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the cell at row, col comes before the first cell of its row a zone can start
     * again in, once moved left so that firstCol is its column 1, or is that cell
     * (isTheRestart())
     *
     * @param array<int, array<int, true>> $kept the cells written as a space no zone starts
     *                                           again in (GlyphsGivingTheirPlaceUp)
     */
    private static function isUpToTheRestart(Screen $screen, array $kept, int $row, int $col, int $firstCol): bool
    {
        for ($before = $firstCol; $before < $col; $before++) {
            if (self::isTheRestart($screen, $kept, $row, $before, $firstCol)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether a zone can start again in the cell at row, col, once moved left so that
     * firstCol is its column 1: a text space, or the right half of a double-width character
     * in firstCol, which Offset writes as a space (#170), but for a cell in kept
     *
     * @param array<int, array<int, true>> $kept the cells written as a space no zone starts
     *                                           again in (GlyphsGivingTheirPlaceUp)
     */
    private static function isTheRestart(Screen $screen, array $kept, int $row, int $col, int $firstCol): bool
    {
        if (($kept[$row][$col] ?? false) === true) {
            return false;
        }
        $cell = $screen->cell($row, $col);

        return self::isTextSpace($cell) || $col === $firstCol && $cell?->part->isRight() === true;
    }

    // Whether the cell shows a text space (a delimiter is one)
    private static function isTextSpace(?Cell $cell): bool
    {
        return $cell?->bytes === ' ' && !$cell->attributes->isMosaic();
    }

    /**
     * The cell as the delimiter starting its zone again shows: its background, but neither
     * underlined, as a delimiter isn't (Writer), nor masked, which shows nothing more on a
     * space (#170)
     */
    private static function asADelimiter(?Cell $cell): ?Cell
    {
        if ($cell === null) {
            return null;
        }
        $attributes = $cell->attributes->withUnderlining(Underlining::NoUnderline)->withMasking(Masking::Unmask);

        return new Cell($cell->bytes, $attributes, $cell->part);
    }

    /**
     * A cell without the zone attributes it may have from a zone started off the screen: its
     * masking, and in text its underline and background, unless a mosaic or empty cell
     * before it gives it (compared apart, as the cells around them are)
     */
    private static function withoutZoneFromOffTheScreen(?Cell $cell): ?Cell
    {
        if ($cell === null) {
            return null;
        }
        $zone = $cell->attributes->isMosaic() ? Zone::none()->on($cell->attributes->background()) : Zone::none();

        return $cell->inZone($zone);
    }
}
