<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt\Screen;

use MiniPaviService\Minitel\Color;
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
 * The zones of the row above a tall character, which is on that row too: those a tall
 * delimiter starts, those tall text carries on or ends, and those of the status row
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
final class TallZonesTest extends TestCase
{
    /**
     * A tall delimiter (ESC M, ESC O) is a delimiter on the row above too, where its top half
     * is: it starts its zone there, for the cells after it on that row (MiniPavi's emulator,
     * printDelimiter(), drawRow(): each case checked on its screen). Screen keeps a tall
     * character in its bottom cell only: the cells of the row above it are what was drawn
     * there before
     *
     * @return iterable<string, array{string, int, string}> what is sent, the row looked at,
     *                                                      and each of its cells from column 1:
     *                                                      M masked, U underlined, or its
     *                                                      background: B blue, R red, G green,
     *                                                      . black; ' ' empty
     */
    public static function zonesOnTheRowAbove(): iterable
    {
        $tall = CharacterSize::DoubleHeight->code();
        $blue = (new BackgroundColor(Color::Blue))->code();
        $red = (new BackgroundColor(Color::Red))->code();
        $green = (new BackgroundColor(Color::Green))->code();
        $mask = Masking::Mask->code();
        // Row 9, then row 10, at column n
        $row9 = static fn(int $col): string => Videotex::position(9, $col);
        $row10 = static fn(int $col): string => Videotex::position(10, $col);

        yield 'a background' => ["{$row9(5)}XYZ{$row10(4)}{$tall}{$blue} ", 9, '   BBBB'];
        yield 'masking' => ["{$row9(5)}MNO{$row10(4)}{$mask}{$tall} ", 9, '   .MMM'];
        yield 'underline' => ["{$row9(5)}UND{$row10(4)}{$tall}" . Underlining::Underline->code() . ' ', 9, '   .UUU'];
        // Empty cells end the background, not the masking
        yield 'a background up to empty cells' => [
            "{$row9(5)}AB{$row9(10)}CD{$row10(4)}{$tall}{$blue} ",
            9,
            '   BBB   ..',
        ];
        yield 'masking across empty cells' => ["{$row9(5)}EF{$row9(10)}GH{$row10(4)}{$tall}{$mask} ", 9, '   .MM   MM'];
        // Columns 4 and 5 of rows 9 and 10: P, drawn over by its top half, is in the zone
        yield 'a double-size delimiter' => [
            "{$row9(5)}PQRSTU{$row10(4)}" . CharacterSize::Double->code() . "{$blue} ",
            9,
            '   BBBBBBB',
        ];
        // A space written on the row above afterwards is in the zone, as V after it
        yield 'a space written after it' => [
            "{$row9(5)}U{$row10(4)}{$tall}" . Underlining::Underline->code() . " {$row9(6)} V",
            9,
            '   .UUU',
        ];
        // c, drawn over by its top half, is in the zone
        yield 'a zone already on the row above' => [
            "{$row9(2)}{$red} abcdefgh{$row10(5)}{$tall}{$blue} ",
            9,
            ' RRRBBBBBB',
        ];
        // Its masking is what the cursor's zone leaves: none, after a positioning. The
        // delimiter is masked as what is before it
        yield 'unmasking a masked zone above' => [
            "{$row9(2)}{$mask} abcdefgh{$row10(5)}{$tall}{$blue} ",
            9,
            ' .MMMBBBBB',
        ];
        yield 'up to a delimiter on the row above' => [
            "{$row9(5)}ijkl{$green} nop{$row10(4)}{$tall}{$blue} ",
            9,
            '   BBBBBGGGG',
        ];
        yield 'up to the end of the row above' => [
            "{$row9(30)}ABCDEFGHIJK{$row10(29)}{$tall}{$blue} ",
            9,
            str_repeat(' ', times: 28) . str_repeat('B', times: 12),
        ];
        // Its top half is on row 8: row 10 is below it
        yield 'not below' => ["{$row10(5)}XYZ{$row9(4)}{$tall}{$blue} ", 10, '    ...'];
        // At normal size, CAN's delimiter is a cell high (a tall one is two:
        // ClearingTest::testTallClearLineStartsItsZoneOnTheRowAboveToo())
        yield 'not above a CAN delimiter' => ["{$row9(5)}XYZ{$row10(4)}{$blue}" . Videotex::CLEAR_LINE, 9, '    ...'];
        // Its own row, as before
        yield 'the delimiter row' => [
            "{$row10(4)}{$tall}{$blue} tall" . CharacterSize::Normal->code() . 'zz',
            10,
            '   BBBBBBB',
        ];
    }

    /**
     * Tall text is text on the row above too, with or without a tall delimiter (as
     * zonesOnTheRowAbove()), carrying the zone of that row on or ending the one of a delimiter
     * it is drawn over (MiniPavi's emulator, printG0Char(), drawRow(): each case checked
     * on its screen)
     *
     * @return iterable<string, array{string, int, string}> what is sent, the row looked at,
     *                                                      and each of its cells from column 1
     *                                                      (as zonesOnTheRowAbove())
     */
    public static function tallTextOnTheRowAbove(): iterable
    {
        $tall = CharacterSize::DoubleHeight->code();
        $blue = (new BackgroundColor(Color::Blue))->code();
        $red = (new BackgroundColor(Color::Red))->code();
        $green = (new BackgroundColor(Color::Green))->code();
        // Row 9, then row 10, at column n
        $row9 = static fn(int $col): string => Videotex::position(9, $col);
        $row10 = static fn(int $col): string => Videotex::position(10, $col);

        // Q, R and S are text on row 9 too: the zone carries on over them to c, d and e
        yield 'tall text after the delimiter' => ["{$row9(7)}cde{$row10(3)}{$tall}{$blue} QRS", 9, '  BBBBBBB'];
        // Tall text, with no tall delimiter, is text on the row above too: x's top half
        // (column 5) carries the zone of row 9 on, over an empty cell, a mosaic cell (on green)
        // and an underlined zone's gap, and ends the zone of the delimiter it draws over
        yield 'tall text over an empty cell' => ["{$row9(2)}{$blue} AB{$row9(6)}CD{$row10(5)}{$tall}x", 9, ' BBBBBB'];
        yield 'tall text over a mosaic cell' => [
            "{$row9(2)}{$red} AB"
                . Videotex::MOSAIC_SET
                . "{$green}\x7F"
                . Videotex::TEXT_SET
                . "CD{$row10(5)}{$tall}x",
            9,
            ' RRRRRR',
        ];
        yield 'tall text over an underlined gap' => [
            "{$row9(2)}" . Underlining::Underline->code() . " AB{$row9(6)}CD{$row10(5)}{$tall}x",
            9,
            ' .UUUUU',
        ];
        // The delimiter's space, in column 4, is shown out of a zone too
        yield 'tall text over a delimiter' => ["{$row9(2)}ab{$blue} cd{$row10(4)}{$tall}x", 9, ' .....'];
        // In a zone, the one before the delimiter carries on (checked in MiniPavi's emulator)
        yield 'tall text over a delimiter in a zone' => [
            "{$row9(1)}{$red} ab{$green} cdef{$row10(4)}{$tall}x",
            9,
            'RRRRRRRR',
        ];
    }

    #[DataProvider('zonesOnTheRowAbove')]
    #[DataProvider('tallTextOnTheRowAbove')]
    public function testTallCharacterIsOnTheRowAboveToo(string $sent, int $row, string $expected): void
    {
        self::assertSame($expected, ScreenRows::zones(Screen::of(new Vdt($sent)), $row, \strlen($expected)));
    }

    /**
     * The row above row 1 is the status row (checked in MiniPavi's emulator): a tall
     * delimiter on row 1 starts its zone there too; ESC M sent on row 1 is discarded, so a
     * delimiter drawn after it is a cell high
     *
     * @return iterable<string, array{string, string}> what is sent after the status row and
     *                                                 row 1 are written, and each cell of the
     *                                                 status row (as zonesOnTheRowAbove())
     */
    public static function zonesOnTheStatusRow(): iterable
    {
        $tall = CharacterSize::DoubleHeight->code();
        $blue = (new BackgroundColor(Color::Blue))->code();

        yield 'not above row 1' => ["\x1F\x41\x44{$tall}{$blue} ", str_repeat('.', times: 20)];
        // Row 24, column 10: ESC M, L, a line feed to row 1, which keeps double height
        yield 'brought onto row 1' => [
            "\x1F\x58\x4A{$tall}L\x0A{$blue} ",
            str_repeat('.', times: 10) . str_repeat('B', times: 10),
        ];
    }

    #[DataProvider('zonesOnTheStatusRow')]
    public function testTallDelimiterOnRow1StartsItsZoneOnTheStatusRow(string $sent, string $expected): void
    {
        $screen = Screen::of(new Vdt("\x1F\x40\x41STATUS ROW TEXT 0123\x1F\x41\x41ROW ONE TEXT 0123456{$sent}"));

        self::assertSame($expected, ScreenRows::zones($screen, row: 0, length: \strlen($expected)));
    }
}
