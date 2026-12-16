<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt\Screen;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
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
 * Underline, a zone attribute in text: the delimiter that starts its zone, what ends it,
 * and SO and SI turning it off, with inverse video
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
final class UnderlineZonesTest extends TestCase
{
    /**
     * Inverse video and underline (separation, in mosaic) after SO and SI, which the Minitel
     * turns off: inverse and separation on SO and SI; an underlined zone ends at a mosaic cell
     * (MiniPavi's emulator, setCharType())
     *
     * @return iterable<string, array{string, int, bool, bool}>
     */
    public static function charsetResets(): iterable
    {
        $so = Videotex::MOSAIC_SET;
        $si = Videotex::TEXT_SET;
        yield 'inverse after SO and SI' => [Inversion::Inverse->code() . "A{$so}\x7F{$si}B", 3, false, false];
        yield 'inverse after SI alone' => [Inversion::Inverse->code() . "A{$si}B", 2, false, false];
        yield 'underline after SO and SI' => [Underlining::Underline->code() . " C{$so}\x7F{$si}D", 4, false, false];
        yield 'underline kept by SI alone' => [Underlining::Underline->code() . " C{$si}D", 3, false, true];
        yield 'separation after SO' => ["{$so}" . Underlining::Underline->code() . "\x7F{$so}\x7F", 2, false, false];
        yield 'separation after SI, then SO' => [
            "{$so}" . Underlining::Underline->code() . "\x7F{$si}{$so}\x7F",
            2,
            false,
            false,
        ];
        // Set again after SI: kept
        yield 'inverse set after SI' => [
            Inversion::Inverse->code() . "A{$si}" . Inversion::Inverse->code() . 'B',
            2,
            true,
            false,
        ];
    }

    /**
     * @param string $sent after positioning the cursor at row 10, column 1
     */
    #[DataProvider('charsetResets')]
    public function testSoAndSiTurnOffInverseAndUnderline(string $sent, int $col, bool $inverse, bool $underlined): void
    {
        $screen = Screen::of(Vdt::join(Vdt::position(new Position(row: 10)), new Vdt($sent)));

        $cell = $screen->cell(10, $col) ?? self::fail("Nothing at row 10, column {$col}");
        self::assertSame($inverse, $cell->attributes->isInverse(), "Inverse at column {$col}");
        self::assertSame($underlined, $cell->attributes->isUnderlined(), "Underlined at column {$col}");
    }

    /**
     * Underline in text, a zone attribute: ESC Z and ESC Y wait for a delimiter, a space drawn
     * while an attribute waits, which isn't underlined itself and starts a zone running along
     * its row up to the next delimiter, mosaic or empty cell (MiniPavi's emulator,
     * setUnderline(), printDelimiter(), drawRow())
     *
     * @return iterable<string, array{string, string}> what is sent, and each cell from
     *                                                 column 1: U underlined, . not, ' ' empty
     */
    public static function underlineZones(): iterable
    {
        $on = Underlining::Underline->code();
        $off = Underlining::NoUnderline->code();
        $so = Videotex::MOSAIC_SET;
        $si = Videotex::TEXT_SET;
        $blue = (new BackgroundColor(Color::Blue))->code();
        $mask = Masking::Mask->code();
        // Row 10, column 3, and column 1
        $col3 = "\x1F\x4A\x43";
        $col1 = "\x1F\x4A\x41";

        yield 'nothing waiting' => [' AB', '...'];
        yield 'waiting for a delimiter' => ["{$on}AB", '..'];
        yield 'from a delimiter' => ["{$on} AB", '.UU'];
        yield 'ESC Y waiting too' => ["{$on} AB{$off}CD", '.UUUU'];
        yield 'up to a delimiter' => ["{$on} A{$off} B", '.U..'];
        yield 'spaces in the zone' => ["{$on} A B", '.UUU'];
        // Both its columns a delimiter
        yield 'a double-width delimiter' => [CharacterSize::DoubleWidth->code() . "{$on} A", '..UU'];
        yield 'up to a mosaic cell' => ["{$on} A{$so}\x7F{$si}B", '.U..'];
        yield 'up to an empty cell' => ["{$on} A" . Videotex::CURSOR_RIGHT . 'B', '.U .'];
        yield 'waiting after SO' => ["{$on}{$so}{$si} B", '.U'];
        yield 'not waiting after a positioning' => ["{$on}\x1F\x4A\x41 B", '..'];
        yield 'ESC Z in mosaic not waiting' => ["{$so}{$on}{$si} B", '..'];
        yield 'a background delimiting the same zone' => ["{$on} A{$blue} B", '.U.U'];
        yield 'masking delimiting the same zone' => ["{$on} A{$mask} B", '.U.U'];
        yield 'unmasking delimiting the same zone' => ["{$on} A" . Masking::Unmask->code() . ' B', '.U.U'];
        // Nor does any other attribute
        yield 'inverse not waiting' => ["{$on} A" . Inversion::Inverse->code() . ' B', '.UUU'];
        yield 'a positioning ending the zone a background delimits' => ["{$on} A{$col3}{$blue} B", '.U..'];
        // SO and SI draw nothing: B is in the zone, and the space after it
        yield 'a background in mosaic not waiting' => ["{$on} A{$so}{$blue}{$si}B C", '.UUUU'];
        // The space a delimiter, of a zone SO ended
        yield 'masking waiting in mosaic' => ["{$on} A{$so}{$mask}{$si}B C", '.UU..'];
        yield 'SO ending the zone a background delimits' => ["{$on} A{$so}{$si}{$blue} B", '.U..'];
        // The background no longer waits: the space is in the zone
        yield 'SO applying the waiting background' => ["{$on} A{$blue}{$so}{$si} B", '.UUU'];
        yield 'SI keeping the background waiting' => ["{$on} A{$blue}{$si} B", '.U.U'];
        // The emulator only makes a text space a delimiter (print()): the mosaic space (column
        // 1) doesn't use up what waits, the text one (column 3) does
        yield 'a mosaic space not delimiting' => ["{$on}{$so}{$mask} \x7F{$si} A", '...U'];
        yield 'over what is already drawn' => ["ABCD{$col3}{$on} ", '...U'];
        yield 'a delimiter drawn over' => ["{$on} AB{$col1}X", '...'];
        yield 'with a background' => ["{$blue}{$on} A", '.U'];
    }

    /**
     * Underline zones (as underlineZones()) a clearing changes: CAN draws spaces, its first a
     * delimiter while something waits, and a clear screen (FF) ends the zones
     *
     * @return iterable<string, array{string, string}> what is sent, and each cell from
     *                                                 column 1: U underlined, . not, ' ' empty
     */
    public static function clearedUnderlineZones(): iterable
    {
        $on = Underlining::Underline->code();
        $so = Videotex::MOSAIC_SET;
        $si = Videotex::TEXT_SET;
        $can = Videotex::CLEAR_LINE;
        $ht = Videotex::CURSOR_RIGHT;
        $col1 = Videotex::position(10, 1);

        yield 'CAN drawing a delimiter' => ["A{$on}{$can}{$ht}BC", '..UUU'];
        yield 'CAN using up what waits' => ["{$on}{$can}{$ht}A B", '.UUU'];
        // The delimiter isn't underlined, the cleared spaces after it are
        yield 'CAN delimiting the same zone' => ["{$on} A{$on}{$can}", '.U.U'];
        // The cleared spaces are text in the zone, the mosaic cells they replace gone
        yield 'CAN over mosaic cells' => ["{$so}\x7F\x7F{$si}{$col1}{$on}{$can}{$ht}{$ht} A", '.UUU'];
        // Back on row 10, column 4: the cells before are empty, so the space is in no zone
        yield 'a clear screen ending the zone' => ["{$on} AB\x0C" . Videotex::position(10, 4) . ' B', '   ..'];
    }

    /**
     * @param string $sent after positioning the cursor at row 10, column 1
     */
    #[DataProvider('underlineZones')]
    #[DataProvider('clearedUnderlineZones')]
    public function testUnderlineIsAZoneStartedByADelimiter(string $sent, string $expected): void
    {
        $screen = Screen::of(Vdt::join(Vdt::position(new Position(row: 10)), new Vdt($sent)));

        $cells = '';
        for ($col = 1; $col <= \strlen($expected); $col++) {
            $cells .= match ($screen->cell(10, $col)?->attributes->isUnderlined()) {
                null => ' ',
                true => 'U',
                false => '.',
            };
        }
        self::assertSame($expected, $cells);
    }

    public function testUnderlinedZoneEndsWithItsRow(): void
    {
        // Row 10, column 38: ESC Z, a space, A, B, then C wrapped to row 11
        $screen = Screen::of(Vdt::join(
            Vdt::position(new Position(row: 10, col: 38)),
            new Vdt(Underlining::Underline->code() . ' ABC'),
        ));

        self::assertTrue($screen->cell(10, col: 40)?->attributes->isUnderlined());
        $c = $screen->cell(11, col: 1) ?? self::fail('Nothing at row 11, column 1');
        self::assertSame('C', $c->bytes);
        self::assertFalse($c->attributes->isUnderlined());
    }
}
