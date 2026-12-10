<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt\Screen;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Screen\Attribute\Charset;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Screen\Zones;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The zones as the writers keep them: the zone a cell is in (Zones::before()), and a CAN
 * (Zones::clearLine()): text spaces from its column to the last one, the first one a
 * delimiter if it starts a zone
 */
#[CoversClass(Zones::class)]
#[CoversClass(Zone::class)]
final class ZonesTest extends TestCase
{
    public function testACellIsInTheZoneTheCellsBeforeItLeave(): void
    {
        $zones = self::mosaicRow(3);

        // Column 5, the first red one, is in the zone column 4 leaves, not in its own
        self::assertSame(Color::Blue, $zones->before(3, 5)->background());
        self::assertSame(Color::Red, $zones->before(3, 6)->background());
    }

    public function testACanDrawsTextSpacesUpToTheLastColumn(): void
    {
        $zones = self::mosaicRow(3);

        $zones->clearLine(new Position(3, 5), Attributes::defaults(), delimiter: null);

        // Text cells keep the zone the mosaic cell before the CAN leaves, to the last column
        self::assertSame(Color::Blue, $zones->ofRow(3)[ScreenSize::COLS]->background());
    }

    public function testTheFirstSpaceOfACanStartsItsDelimiterZone(): void
    {
        $zones = self::mosaicRow(3);
        $delimiter = Zone::none()->withBackgroundWaiting(Color::Green)->delimited(Attributes::defaults());

        $zones->clearLine(new Position(3, 5), Attributes::defaults(), $delimiter);

        self::assertSame(Color::Green, $zones->ofRow(3)[ScreenSize::COLS]->background());
    }

    /**
     * Zones with row drawn in mosaic: blue in columns 1 to 4, red in the others
     */
    private static function mosaicRow(int $row): Zones
    {
        $zones = new Zones();
        $mosaic = Attributes::defaults()->withCharset(Charset::Mosaic);
        for ($col = 1; $col <= ScreenSize::COLS; $col++) {
            $zones->draw(new Position($row, $col), $mosaic->withBackground($col < 5 ? Color::Blue : Color::Red));
        }

        return $zones;
    }
}
