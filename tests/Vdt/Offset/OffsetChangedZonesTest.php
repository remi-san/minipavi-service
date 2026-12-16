<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt\Offset;

use MiniPaviService\Tests\Support\Vdt\MovedScreens;
use MiniPaviService\Vdt\Offset;
use MiniPaviService\Vdt\Playing\ClearedSpaces;
use MiniPaviService\Vdt\Playing\EscapeSequence;
use MiniPaviService\Vdt\Playing\Parser;
use MiniPaviService\Vdt\Playing\Pen;
use MiniPaviService\Vdt\Playing\Player;
use MiniPaviService\Vdt\Playing\Token\Attribute;
use MiniPaviService\Vdt\Playing\Token\Charset;
use MiniPaviService\Vdt\Playing\Token\ClearLine;
use MiniPaviService\Vdt\Playing\Token\ClearScreen;
use MiniPaviService\Vdt\Playing\Token\CursorRight;
use MiniPaviService\Vdt\Playing\Token\ErasingNothing;
use MiniPaviService\Vdt\Playing\Token\Glyph;
use MiniPaviService\Vdt\Playing\Token\Repeat;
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
use MiniPaviService\Vdt\Screen\G0Characters;
use MiniPaviService\Vdt\Screen\G2Characters;
use MiniPaviService\Vdt\Screen\PageMode;
use MiniPaviService\Vdt\Screen\Part;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Screen\ScreenCells;
use MiniPaviService\Vdt\Screen\ShownScreen;
use MiniPaviService\Vdt\Screen\ShownScreens;
use MiniPaviService\Vdt\Screen\ShownText;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Screen\ZoneAttributes;
use MiniPaviService\Vdt\Screen\ZoneRestart;
use MiniPaviService\Vdt\Screen\Zones;
use MiniPaviService\Vdt\Vdt;
use MiniPaviService\Vdt\Videotex;
use MiniPaviService\Vdt\Writing\CharacterBytes;
use MiniPaviService\Vdt\Writing\Move;
use MiniPaviService\Vdt\Writing\MovedShownScreen;
use MiniPaviService\Vdt\Writing\MovedWriter;
use MiniPaviService\Vdt\Writing\OffsetWriter;
use MiniPaviService\Vdt\Writing\PriorCharacter;
use MiniPaviService\Vdt\Writing\RepeatingOutput;
use MiniPaviService\Vdt\Writing\Writer;
use MiniPaviService\Vdt\Writing\WrittenCharacter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Rows moved left whose zones a column changes after the cells after it are drawn: the cells
 * show the zone they end up in, whether that column goes off the screen or stays on it
 */
#[CoversClass(Offset::class)]
#[CoversClass(ClearedSpaces::class)]
#[CoversClass(Parser::class)]
#[CoversClass(EscapeSequence::class)]
#[CoversClass(Pen::class)]
#[CoversClass(Player::class)]
#[CoversClass(Attribute::class)]
#[CoversClass(Charset::class)]
#[CoversClass(ClearLine::class)]
#[CoversClass(ClearScreen::class)]
#[CoversClass(CursorRight::class)]
#[CoversClass(ErasingNothing::class)]
#[CoversClass(Glyph::class)]
#[CoversClass(\MiniPaviService\Vdt\Playing\Token\Position::class)]
#[CoversClass(Repeat::class)]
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
#[CoversClass(G0Characters::class)]
#[CoversClass(G2Characters::class)]
#[CoversClass(Part::class)]
#[CoversClass(Screen::class)]
#[CoversClass(ScreenCells::class)]
#[CoversClass(ShownScreen::class)]
#[CoversClass(ShownScreens::class)]
#[CoversClass(ShownText::class)]
#[CoversClass(Zone::class)]
#[CoversClass(ZoneAttributes::class)]
#[CoversClass(ZoneRestart::class)]
#[CoversClass(Zones::class)]
#[CoversClass(CoveredCells::class)]
#[CoversClass(Videotex::class)]
#[CoversClass(OffsetWriter::class)]
#[CoversClass(MovedShownScreen::class)]
#[CoversClass(MovedWriter::class)]
#[CoversClass(Move::class)]
#[CoversClass(CharacterBytes::class)]
#[CoversClass(PriorCharacter::class)]
#[CoversClass(Writer::class)]
#[CoversClass(RepeatingOutput::class)]
#[CoversClass(WrittenCharacter::class)]
final class OffsetChangedZonesTest extends TestCase
{
    /**
     * Rows 10 moved left, whose zones the columns going off the screen change after the cells
     * on the screen are drawn: those cells show the zone they are in once all is drawn, as in
     * MiniPavi's emulator, not the one they were drawn in
     *
     * @return iterable<string, array{string, int}> what is drawn from row 10, column 1, and x
     */
    public static function zonesChangedOffTheScreen(): iterable
    {
        // ESC R, CAN, its first space a green delimiter, then XY over it: the row is black
        yield 'a clear line, its delimiter drawn over' => ["\x1B\x52\x18XY", -2];
        yield 'a clear line after characters, its delimiter drawn over' => ["AB\x1B\x52\x18XY", -4];
        yield 'a clear line, its delimiter drawn over once positioned' => ["\x1B\x52\x18\x1F\x4A\x41X", -1];
        yield 'spaces, their delimiter drawn over' => ["\x1B\x52    \x1F\x4A\x41X", -1];
        // A, then the delimiter in column 2, the last one going off the screen, drawn over
        yield 'the last column going off the screen' => ["A\x1B\x52    \x1F\x4A\x42X", -2];
        // Spaces and ABC from column 2, then a green delimiter in column 1: they are green
        yield 'a delimiter drawn after the cells it colours' => ["\x1F\x4A\x42   ABC\x1F\x4A\x41\x1B\x52 ", -1];
        // Nothing drawn over: CAN's cells stay green, its delimiter gone off the screen
        yield 'a clear line, its delimiter kept' => ["\x1B\x52\x18", -2];
        // A green delimiter, then a clear screen: the spaces drawn after it are black
        yield 'a delimiter a clear screen erases' => ["\x1B\x52 \x0C\x1F\x4A\x42   ", -1];
        // CAN's delimiter goes off the screen, X then drawn in the column moved to column 1:
        // X gives its place up to a delimiter starting the zone again
        yield 'a clear line, drawn over in the column moved to column 1' => ["\x1B\x52\x18\x1F\x4A\x42X", -1];
        yield 'a clear line after a delimiter, drawn over' => ["\x1B\x52 \x18X", -1];
        // Spaces, the first one a green delimiter, then X over the second one
        yield 'spaces, drawn over in the column moved to column 1' => ["\x1B\x52    \x1F\x4A\x42X", -1];
        // The same, drawn over by the top half of a double-height X, from the row below
        yield 'a clear line, drawn over by a tall character' => [
            "\x1F\x49\x41\x1B\x52\x18\x1F\x4A\x42\x1B\x4DX",
            -1,
        ];
        yield 'spaces, drawn over by a tall character' => ["\x1B\x52     \x1F\x4B\x42\x1B\x4DX", -1];
    }

    /**
     * The zones a column left on the screen changes after the cells after it are drawn: the
     * cells are written as drawn, and the screen changes when that column is
     *
     * @return iterable<string, array{string, int, string}> what is drawn, x, and how it is
     *                                                      written
     */
    public static function zonesChangedOnTheScreen(): iterable
    {
        // Row 10: spaces from column 3, then a green delimiter in column 2, moved to column 1
        yield 'in the first column left' => [
            "\x1F\x4A\x43   \x1F\x4A\x42\x1B\x52 ",
            -1,
            "\x1F\x4A\x42   \x1F\x4A\x41\x1B\x52 ",
        ];
        // Row 0, the status row, isn't moved: its first column is left on the screen
        yield 'on the status row' => [
            "\x1F\x40\x42   \x1F\x40\x41\x1B\x52 ",
            -1,
            "\x1F\x40\x42   \x1F\x40\x41\x1B\x52 ",
        ];
        // Row 0 with a delimiter in its first column: nothing of it goes off the screen
        yield 'on the status row, from its first column' => [
            "\x1F\x40\x41\x1B\x52    ",
            -1,
            "\x1F\x40\x41\x1B\x52 \x12\x43",
        ];
        // A delimiter drawn over: written as a space, as nothing of its zone lasts
        yield 'a delimiter drawn over' => [
            "\x1F\x40\x41\x1B\x52   \x1F\x40\x41X",
            -1,
            "\x1F\x40\x41   \x1F\x40\x41X",
        ];
        // A clear line's delimiter drawn over by a double-height space, whose bottom half a tall
        // X from row 11 draws over: a clear line starting no zone. The screen would be the
        // same with the delimiter written, as the tall space draws over it: only the bytes
        // show that none is
        yield 'a clear line, its delimiter drawn over by a tall space' => [
            "\x1F\x4A\x41\x1B\x52\x18\x1F\x4A\x41\x1B\x4D \x1F\x4B\x41\x1B\x4DX",
            0,
            "\x1F\x4A\x41\x18\x1B\x4D \x1F\x4B\x41\x1B\x4DX",
        ];
        // A clear line's delimiter drawn over: a clear line starting no zone
        yield 'a clear line, its delimiter drawn over' => [
            "\x1F\x4A\x41\x1B\x52\x18X",
            0,
            "\x1F\x4A\x41\x18X",
        ];
    }

    #[DataProvider('zonesChangedOnTheScreen')]
    public function testOffsetWritesTheCellsAsDrawnWhenAColumnOnTheScreenChangesTheirZone(
        string $drawn,
        int $x,
        string $written,
    ): void {
        self::assertSame(
            $written,
            (new Offset($x, y: 0))
                ->apply(new Vdt($drawn))
                ->toString(),
        );
    }

    #[DataProvider('zonesChangedOffTheScreen')]
    public function testOffsetShowsTheZonesTheColumnsOffTheScreenFinallyLeave(string $drawn, int $x): void
    {
        MovedScreens::assertScreenMoved(new Vdt("\x1F\x4A\x41{$drawn}"), $x, y: 0);
    }
}
