<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt\Screen;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Tests\Support\Vdt\ScreenRows;
use MiniPaviService\Vdt\Playing\EscapeSequence;
use MiniPaviService\Vdt\Playing\Parser;
use MiniPaviService\Vdt\Playing\Pen;
use MiniPaviService\Vdt\Playing\Player;
use MiniPaviService\Vdt\Playing\Token\Attribute;
use MiniPaviService\Vdt\Playing\Token\Charset;
use MiniPaviService\Vdt\Playing\Token\ClearLine;
use MiniPaviService\Vdt\Playing\Token\ClearScreen;
use MiniPaviService\Vdt\Playing\Token\CursorDown;
use MiniPaviService\Vdt\Playing\Token\CursorRight;
use MiniPaviService\Vdt\Playing\Token\ErasingNothing;
use MiniPaviService\Vdt\Playing\Token\Glyph;
use MiniPaviService\Vdt\Screen\Attribute\AttributeReader;
use MiniPaviService\Vdt\Screen\Attribute\BackgroundColor;
use MiniPaviService\Vdt\Screen\Attribute\Blinking;
use MiniPaviService\Vdt\Screen\Attribute\CharacterSize;
use MiniPaviService\Vdt\Screen\Attribute\Inversion;
use MiniPaviService\Vdt\Screen\Attribute\Masking;
use MiniPaviService\Vdt\Screen\Attribute\TextColor;
use MiniPaviService\Vdt\Screen\Attribute\Underlining;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\Cell;
use MiniPaviService\Vdt\Screen\CharacterAttributes;
use MiniPaviService\Vdt\Screen\CoveredCells;
use MiniPaviService\Vdt\Screen\Cursor;
use MiniPaviService\Vdt\Screen\CursorState;
use MiniPaviService\Vdt\Screen\PageMode;
use MiniPaviService\Vdt\Screen\Part;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Screen\ScreenCells;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Screen\ZoneAttributes;
use MiniPaviService\Vdt\Screen\Zones;
use MiniPaviService\Vdt\Vdt;
use MiniPaviService\Vdt\Videotex;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The background colour and masking, zone attributes: the delimiter that starts their zone,
 * what ends it, and the zones a delimiter after a mosaic cell starts
 */
#[CoversClass(Parser::class)]
#[CoversClass(EscapeSequence::class)]
#[CoversClass(Pen::class)]
#[CoversClass(Player::class)]
#[CoversClass(Attribute::class)]
#[CoversClass(Charset::class)]
#[CoversClass(ClearLine::class)]
#[CoversClass(ClearScreen::class)]
#[CoversClass(CursorDown::class)]
#[CoversClass(CursorRight::class)]
#[CoversClass(ErasingNothing::class)]
#[CoversClass(Glyph::class)]
#[CoversClass(\MiniPaviService\Vdt\Playing\Token\Position::class)]
#[CoversClass(AttributeReader::class)]
#[CoversClass(BackgroundColor::class)]
#[CoversClass(Blinking::class)]
#[CoversClass(CharacterSize::class)]
#[CoversClass(\MiniPaviService\Vdt\Screen\Attribute\Charset::class)]
#[CoversClass(Inversion::class)]
#[CoversClass(Masking::class)]
#[CoversClass(TextColor::class)]
#[CoversClass(Underlining::class)]
#[CoversClass(Attributes::class)]
#[CoversClass(CharacterAttributes::class)]
#[CoversClass(Cell::class)]
#[CoversClass(Cursor::class)]
#[CoversClass(PageMode::class)]
#[CoversClass(CursorState::class)]
#[CoversClass(Part::class)]
#[CoversClass(Screen::class)]
#[CoversClass(ScreenCells::class)]
#[CoversClass(Zone::class)]
#[CoversClass(ZoneAttributes::class)]
#[CoversClass(Zones::class)]
#[CoversClass(CoveredCells::class)]
#[CoversClass(Videotex::class)]
final class BackgroundAndMaskingZonesTest extends TestCase
{
    /**
     * The background colour, a zone attribute in text, waiting for a delimiter; in mosaic, it
     * applies at once (MiniPavi's emulator, setBgColor(), drawRow(): each case checked on its
     * screen)
     *
     * @return iterable<string, array{string, string}> what is sent, and the background of
     *                                                 each cell from column 1: B blue, R red,
     *                                                 G green, . black, ' ' empty
     */
    public static function backgroundZones(): iterable
    {
        $so = Videotex::MOSAIC_SET;
        $si = Videotex::TEXT_SET;
        $can = Videotex::CLEAR_LINE;
        $blue = (new BackgroundColor(Color::Blue))->code();
        $red = (new BackgroundColor(Color::Red))->code();
        $green = (new BackgroundColor(Color::Green))->code();
        $underline = Underlining::Underline->code();
        // Row 10, column 1
        $col1 = "\x1F\x4A\x41";

        yield 'background waiting for a delimiter' => ["{$blue}AB", '..'];
        yield 'background from a delimiter' => ["{$blue} AB", 'BBB'];
        yield 'background over what is already drawn' => ["ABC{$col1}{$blue} ", 'BBB'];
        yield 'background waiting over text' => ["{$blue} AB{$green}CD E", 'BBBBBGG'];
        yield 'background up to a mosaic cell' => ["{$blue} A{$so}{$red}\x21{$si}B", 'BBRR'];
        // The mosaic cell on the background the delimiter applied
        yield 'background of the zone on a mosaic cell' => ["{$blue} A{$so}\x21{$si}B", 'BBBB'];
        yield 'background text after a mosaic cell' => ["{$so}{$red}\x21{$si}AB", 'RRR'];
        yield 'background up to an empty cell' => ["{$blue} A" . Videotex::CURSOR_RIGHT . 'B', 'BB .'];
        yield 'background SO applying the waiting background' => ["{$blue}A{$so}\x21", '.B'];
        yield 'background not waiting after SO' => ["{$blue}{$so}{$si} A", '..'];
        yield 'background not waiting after a positioning' => ["{$blue}{$col1} A", '..'];
        yield 'background of a double-width delimiter' => [CharacterSize::DoubleWidth->code() . "{$blue} A", 'BBBB'];
        // Set in mosaic, applied at once: the next delimiter takes it, not the text before it
        yield 'background set in mosaic, taken by a delimiter' => ["{$so}{$red}{$si}{$underline} A", 'RR'];
        yield 'background set in mosaic, not shown on text' => ["{$so}{$blue}{$si}A{$underline} C", '.BB'];
        // CAN draws spaces, its first a delimiter while something waits (clear())
        yield 'background CAN colouring the row' => ["{$blue}{$can}", 'BBBB'];
        yield 'background CAN in a zone' => ["{$blue} AB{$can}", 'BBBB'];
        yield 'background CAN after text' => ["{$blue}Hello{$can}", '.....BB'];
        // A overwrites CAN's delimiter, so nothing starts a zone
        yield 'background CAN delimiter drawn over' => ["{$blue}{$can}AB", '....'];
    }

    /**
     * @param string $sent after positioning the cursor at row 10, column 1
     */
    #[DataProvider('backgroundZones')]
    public function testBackgroundIsAZoneStartedByADelimiter(string $sent, string $expected): void
    {
        $screen = Screen::of(Vdt::join(Vdt::position(new Position(row: 10)), new Vdt($sent)));

        self::assertSame($expected, ScreenRows::cells(
            $screen,
            row: 10,
            length: \strlen($expected),
            shown: static fn(Attributes $a): string => match ($a->background()) {
                Color::Blue => 'B',
                Color::Red => 'R',
                Color::Green => 'G',
                Color::Black => '.',
                default => '?',
            },
        ));
    }

    /**
     * Masking, a zone attribute in text and in mosaic: ESC X and ESC _ wait for a delimiter,
     * and masking runs from it to the next delimiter that sets it, across mosaic and empty
     * cells, the delimiters themselves masked as what is before them (MiniPavi's emulator,
     * setMask(), printDelimiter(), drawRow(): each case checked on its screen)
     *
     * @return iterable<string, array{string, string}> what is sent, and each cell from
     *                                                 column 1: M masked, . not, ' ' empty
     */
    public static function maskZones(): iterable
    {
        $so = Videotex::MOSAIC_SET;
        $si = Videotex::TEXT_SET;
        $mask = Masking::Mask->code();

        yield 'masking waiting for a delimiter' => ["{$mask}AB", '..'];
        yield 'masking across a mosaic cell' => ["{$mask} A{$so}\x21{$si}B", '.MMM'];
        yield 'masking up to a delimiter unmasking' => ["{$mask} A" . Masking::Unmask->code() . ' B', '.MM.'];
        yield 'masking kept by a delimiter of another attribute' => [
            "{$mask} A" . (new BackgroundColor(Color::Blue))->code() . ' B',
            '.MMM',
        ];
        yield 'masking with a background' => [(new BackgroundColor(Color::Blue))->code() . "{$mask} A", '.M'];
        yield 'masking across an empty cell' => ["{$mask} A" . Videotex::CURSOR_RIGHT . 'B', '.M M'];
        // Waiting in mosaic, for a text space
        yield 'masking waiting in mosaic for a text space' => ["{$mask}{$so}\x21{$si} A{$so}\x21", '..MM'];
    }

    /**
     * @param string $sent after positioning the cursor at row 10, column 1
     */
    #[DataProvider('maskZones')]
    public function testMaskingIsAZoneStartedByADelimiter(string $sent, string $expected): void
    {
        $screen = Screen::of(Vdt::join(Vdt::position(new Position(row: 10)), new Vdt($sent)));

        self::assertSame($expected, ScreenRows::cells(
            $screen,
            row: 10,
            length: \strlen($expected),
            shown: static fn(Attributes $a): string => $a->isMasked() ? 'M' : '.',
        ));
    }

    /**
     * A delimiter after a mosaic cell: SI keeps the background colour the mosaic cell was
     * drawn on, which the delimiter takes, if no other waits, and it starts the zone of what
     * waits, underline included, as after a text cell (MiniPavi's emulator, setCharType(),
     * printDelimiter(), drawRow(): each case checked on its screen, zoomed, the text
     * underlined in its own colour)
     *
     * @return iterable<string, array{string, string, string}> what is sent, and each cell from
     *                                                         column 1: its background (B
     *                                                         blue, R red, . black), and
     *                                                         whether it is masked (M),
     *                                                         underlined (U) or neither (.)
     */
    public static function zonesAfterAMosaicCell(): iterable
    {
        $so = Videotex::MOSAIC_SET;
        $si = Videotex::TEXT_SET;
        $underline = Underlining::Underline->code();
        $red = (new BackgroundColor(Color::Red))->code();
        $blue = (new BackgroundColor(Color::Blue))->code();
        $mask = Masking::Mask->code();

        yield 'underline after a mosaic cell' => ["{$so}{$red}\x7F{$si}{$underline} A", 'RRR', '..U'];
        yield 'underline after a mosaic cell, along the zone' => [
            "{$so}{$red}\x7F{$si}{$underline} AAAA",
            'RRRRRR',
            '..UUUU',
        ];
        yield 'underline with no mosaic cell' => ["{$underline} AAAA", '.....', '.UUUU'];
        yield 'underline after a red background set in mosaic, no mosaic cell' => [
            "{$so}{$red}{$si}{$underline} AAAA",
            'RRRRR',
            '.UUUU',
        ];
        yield 'underline after a red mosaic cell on black' => [
            "{$so}" . (new TextColor(Color::Red))->code() . "\x7F{$si}{$underline} AAAA",
            '......',
            '..UUUU',
        ];
        yield 'background waiting after a mosaic cell' => ["{$so}{$red}\x7F{$si}{$blue} AAAA", 'RBBBBB', '......'];
        yield 'masking waiting after a mosaic cell' => ["{$so}{$red}\x7F{$si}{$mask} AAAA", 'RRRRRR', '..MMMM'];
        yield 'background and underline waiting after a mosaic cell' => [
            "{$so}{$red}\x7F{$si}{$blue}{$underline} AAAA",
            'RBBBBB',
            '..UUUU',
        ];
        yield 'underline after a text cell after a mosaic cell' => [
            "{$so}{$red}\x7F{$si}B{$underline} AAAA",
            'RRRRRRR',
            '...UUUU',
        ];
    }

    /**
     * @param string $sent after positioning the cursor at row 10, column 1
     */
    #[DataProvider('zonesAfterAMosaicCell')]
    public function testDelimiterAfterAMosaicCellStartsItsZone(string $sent, string $backgrounds, string $shown): void
    {
        $screen = Screen::of(Vdt::join(Vdt::position(new Position(row: 10)), new Vdt($sent)));

        self::assertSame($backgrounds, ScreenRows::cells(
            $screen,
            row: 10,
            length: \strlen($backgrounds),
            shown: static fn(Attributes $a): string => match ($a->background()) {
                Color::Blue => 'B',
                Color::Red => 'R',
                Color::Black => '.',
                default => '?',
            },
        ));
        self::assertSame($shown, ScreenRows::cells(
            $screen,
            row: 10,
            length: \strlen($shown),
            shown: self::maskedOrUnderlined(...),
        ));
    }

    /**
     * M if a cell with these attributes is masked, U if it is underlined, . if neither
     */
    private static function maskedOrUnderlined(Attributes $attributes): string
    {
        if ($attributes->isMasked()) {
            return 'M';
        }

        return $attributes->isUnderlined() ? 'U' : '.';
    }

    public function testZonesOfBackgroundAndMaskingEndWithTheirRow(): void
    {
        // Row 10, column 39: blue, masking, a space, A, then B wrapped to row 11
        $screen = Screen::of(Vdt::join(
            Vdt::position(new Position(row: 10, col: 39)),
            new Vdt((new BackgroundColor(Color::Blue))->code() . Masking::Mask->code() . ' AB'),
        ));

        $a = $screen->cell(10, col: 40) ?? self::fail('Nothing at row 10, column 40');
        self::assertSame(Color::Blue, $a->attributes->background());
        self::assertTrue($a->attributes->isMasked());
        $b = $screen->cell(11, col: 1) ?? self::fail('Nothing at row 11, column 1');
        self::assertSame(Color::Black, $b->attributes->background());
        self::assertFalse($b->attributes->isMasked());
    }
}
