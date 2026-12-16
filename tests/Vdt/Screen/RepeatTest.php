<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt\Screen;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Vdt\Playing\ClearedSpaces;
use MiniPaviService\Vdt\Playing\EscapeSequence;
use MiniPaviService\Vdt\Playing\Parser;
use MiniPaviService\Vdt\Playing\Pen;
use MiniPaviService\Vdt\Playing\Player;
use MiniPaviService\Vdt\Playing\StandInSpace;
use MiniPaviService\Vdt\Playing\Token\Attribute;
use MiniPaviService\Vdt\Playing\Token\Charset;
use MiniPaviService\Vdt\Playing\Token\ClearLine;
use MiniPaviService\Vdt\Playing\Token\ClearScreen;
use MiniPaviService\Vdt\Playing\Token\CursorLeft;
use MiniPaviService\Vdt\Playing\Token\ErasingNothing;
use MiniPaviService\Vdt\Playing\Token\Glyph;
use MiniPaviService\Vdt\Playing\Token\Position;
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
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Screen\ZoneAttributes;
use MiniPaviService\Vdt\Screen\Zones;
use MiniPaviService\Vdt\Vdt;
use MiniPaviService\Vdt\Videotex;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What a repetition (REP) draws
 */
#[CoversClass(ClearedSpaces::class)]
#[CoversClass(Parser::class)]
#[CoversClass(EscapeSequence::class)]
#[CoversClass(Pen::class)]
#[CoversClass(Player::class)]
#[CoversClass(StandInSpace::class)]
#[CoversClass(Attribute::class)]
#[CoversClass(Charset::class)]
#[CoversClass(ClearLine::class)]
#[CoversClass(ClearScreen::class)]
#[CoversClass(CursorLeft::class)]
#[CoversClass(ErasingNothing::class)]
#[CoversClass(Glyph::class)]
#[CoversClass(Position::class)]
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
#[CoversClass(Zone::class)]
#[CoversClass(ZoneAttributes::class)]
#[CoversClass(Zones::class)]
#[CoversClass(CoveredCells::class)]
#[CoversClass(Videotex::class)]
final class RepeatTest extends TestCase
{
    /**
     * REP right after a CAN repeats a space, the last character CAN printed, in the cursor's
     * attributes, from where CAN left the cursor (MiniPavi's emulator, decoder.js: print()
     * remembers the spaces of clear("eol") as the last character drawn)
     *
     * @return iterable<string, array{string, array<int, string>}> what is sent after a clear
     *                                                              screen, and the text of rows
     */
    public static function repeatsAfterClearLine(): iterable
    {
        /** @param non-negative-int $count */
        $back = static fn(int $count): string => str_repeat("\x08", $count);
        $spaces = str_repeat(' ', times: 40);

        // From column 3, where CAN leaves the cursor
        yield 'at normal size' => [
            "\x1F\x42\x41AB" . Videotex::CLEAR_LINE . Videotex::REPEAT . "\x43",
            [2 => 'AB' . str_repeat(' ', times: 38)],
        ];
        yield 'over the text before' => [
            "\x1F\x42\x41AB" . Videotex::CLEAR_LINE . $back(2) . Videotex::REPEAT . "\x42",
            [2 => $spaces],
        ];
        // Two spaces two columns wide over AB, also two columns wide
        yield 'in double width' => [
            "\x1F\x42\x41"
                . CharacterSize::DoubleWidth->code()
                . 'AB'
                . Videotex::CLEAR_LINE
                . $back(4)
                . Videotex::REPEAT
                . "\x42",
            [2 => $spaces, 3 => $spaces],
        ];
        // Two spaces in double size over AB, on rows 4 and 5
        yield 'in double size' => [
            "\x1F\x45\x41"
                . CharacterSize::Double->code()
                . 'AB'
                . Videotex::CLEAR_LINE
                . $back(4)
                . Videotex::REPEAT
                . "\x42",
            [4 => $spaces, 5 => $spaces],
        ];
        // An empty mosaic cell over the full one
        yield 'in mosaic' => [
            "\x1F\x42\x41"
                . Videotex::MOSAIC_SET
                . "\x7F"
                . Videotex::CLEAR_LINE
                . $back(1)
                . Videotex::REPEAT
                . "\x41",
            [2 => $spaces],
        ];
    }

    /**
     * @param array<int, string> $lines
     */
    #[DataProvider('repeatsAfterClearLine')]
    public function testRepeatAfterClearLineRepeatsASpace(string $sent, array $lines): void
    {
        $screen = Screen::of(new Vdt(Videotex::CLEAR_SCREEN . $sent));

        foreach ($lines as $row => $line) {
            self::assertSame($line, $screen->line($row), "Row {$row}");
        }
    }

    /**
     * REP before any character repeats the character printed before the content (the
     * gateway's PIN, the previous page's last character), which can't be known: a space
     * stands in for it, in the cursor's attributes
     *
     * @return iterable<string, array{string, array<int, string>}> what is sent after a clear
     *                                                              screen, and the text of rows
     */
    public static function repeatsBeforeAnyCharacter(): iterable
    {
        // Three spaces, then X in column 4
        yield 'at normal size' => [
            "\x1F\x42\x41" . Videotex::REPEAT . "\x43X",
            [2 => '   X' . str_repeat(' ', times: 36)],
        ];
        // Two spaces two columns wide, then X in columns 5 and 6
        yield 'in double width' => [
            "\x1F\x42\x41" . CharacterSize::DoubleWidth->code() . Videotex::REPEAT . "\x42X",
            [2 => '    XX' . str_repeat(' ', times: 34)],
        ];
    }

    /**
     * @param array<int, string> $lines
     */
    #[DataProvider('repeatsBeforeAnyCharacter')]
    public function testRepeatBeforeAnyCharacterRepeatsASpace(string $sent, array $lines): void
    {
        $screen = Screen::of(new Vdt(Videotex::CLEAR_SCREEN . $sent));

        foreach ($lines as $row => $line) {
            self::assertSame($line, $screen->line($row), "Row {$row}");
        }
    }

    public function testRepeatBeforeAnyCharacterDrawsADelimiterWhileAZoneAttributeWaits(): void
    {
        // Blue background waiting, REP: the first space standing in for the character
        // printed before is a delimiter, which colours the text after it blue, as a space
        // drawn there does
        $screen = Screen::of(
            new Vdt(
                Videotex::CLEAR_SCREEN
                . "\x1F\x42\x41"
                . (new BackgroundColor(Color::Blue))->code()
                . Videotex::REPEAT
                . "\x42X",
            ),
        );

        self::assertSame('  X', rtrim($screen->line(2)));
        self::assertSame(Color::Blue, $screen->cell(row: 2, col: 3)?->attributes->background());
    }

    public function testRepeatAfterClearLineDrawsOverItsDelimiter(): void
    {
        // Blue background waiting, CAN: its first space, in column 3, a delimiter colouring
        // the rest of the row blue; REP: three spaces from column 3, the first one over the
        // delimiter, which uses up nothing waiting any more, so the row is black, as when
        // text is written there
        $screen = Screen::of(
            new Vdt(
                Videotex::CLEAR_SCREEN
                . "\x1F\x42\x41AB"
                . (new BackgroundColor(Color::Blue))->code()
                . Videotex::CLEAR_LINE
                . Videotex::REPEAT
                . "\x43",
            ),
        );

        self::assertSame('AB' . str_repeat(' ', times: 38), $screen->line(2));
        self::assertSame(Color::Black, $screen->cell(row: 2, col: 4)?->attributes->background());
        self::assertSame(Color::Black, $screen->cell(row: 2, col: 40)?->attributes->background());
    }
}
