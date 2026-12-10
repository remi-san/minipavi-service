<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt;

use MiniPaviService\Vdt\ClearScreens;
use MiniPaviService\Vdt\Playing\EscapeSequence;
use MiniPaviService\Vdt\Playing\Parser;
use MiniPaviService\Vdt\Playing\Pen;
use MiniPaviService\Vdt\Playing\Player;
use MiniPaviService\Vdt\Playing\Token\Attribute;
use MiniPaviService\Vdt\Playing\Token\CarriageReturn;
use MiniPaviService\Vdt\Playing\Token\Charset;
use MiniPaviService\Vdt\Playing\Token\ClearLine;
use MiniPaviService\Vdt\Playing\Token\ClearScreen;
use MiniPaviService\Vdt\Playing\Token\CursorDown;
use MiniPaviService\Vdt\Playing\Token\CursorLeft;
use MiniPaviService\Vdt\Playing\Token\CursorRight;
use MiniPaviService\Vdt\Playing\Token\CursorUp;
use MiniPaviService\Vdt\Playing\Token\ErasingNothing;
use MiniPaviService\Vdt\Playing\Token\Glyph;
use MiniPaviService\Vdt\Playing\Token\Home;
use MiniPaviService\Vdt\Playing\Token\Position;
use MiniPaviService\Vdt\Playing\Token\Raw;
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
use MiniPaviService\Vdt\Screen\Part;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Screen\ScreenCells;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Screen\ZoneAttributes;
use MiniPaviService\Vdt\Screen\Zones;
use MiniPaviService\Vdt\Vdt;
use MiniPaviService\Vdt\Writing\DrawnCharacter;
use MiniPaviService\Vdt\Writing\StillShownWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(ClearScreens::class)]
#[CoversClass(Parser::class)]
#[CoversClass(EscapeSequence::class)]
#[CoversClass(Pen::class)]
#[CoversClass(Player::class)]
#[CoversClass(Attribute::class)]
#[CoversClass(CarriageReturn::class)]
#[CoversClass(Charset::class)]
#[CoversClass(ClearLine::class)]
#[CoversClass(ClearScreen::class)]
#[CoversClass(CursorDown::class)]
#[CoversClass(CursorLeft::class)]
#[CoversClass(CursorRight::class)]
#[CoversClass(CursorUp::class)]
#[CoversClass(ErasingNothing::class)]
#[CoversClass(Glyph::class)]
#[CoversClass(Home::class)]
#[CoversClass(Position::class)]
#[CoversClass(Raw::class)]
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
#[CoversClass(StillShownWriter::class)]
#[CoversClass(DrawnCharacter::class)]
final class ClearScreensTest extends TestCase
{
    public function testFromTheLastKeepsWhatShows(): void
    {
        $vdt = new Vdt("\x1F\x41\x41A\x0C\x1F\x41\x41B\x0C\x1F\x42\x41C");

        // Before it, the last character drawn, which it clears, off row 0 (RS)
        self::assertSame(
            "\x1EB\x0C\x1F\x42\x41C",
            (new ClearScreens())
                ->fromLast($vdt)
                ->toString(),
        );
        // Without a clear screen: all of it
        self::assertSame(
            "\x1F\x41\x41A",
            (new ClearScreens())
                ->fromLast(new Vdt("\x1F\x41\x41A"))
                ->toString(),
        );
    }

    public function testKeepsTheOtherSequencesAsTheyAre(): void
    {
        // A position in digits (row 7), 1, 2, A, B, a repetition of B, SEP and SS3 each
        // with their byte, then a clear screen
        $kept = "\x1F0712AB\x12\x43\x13\x49\x1D\x49";

        self::assertSame(
            "{$kept}\x1E\x1F\x41\x41C",
            (new ClearScreens())
                ->removed(new Vdt("{$kept}\x0C\x1F\x41\x41C"))
                ->toString(),
        );
        self::assertSame(
            $kept,
            (new ClearScreens())
                ->fromLast(new Vdt($kept))
                ->toString(),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function sequences(): iterable
    {
        yield 'cursor left (BS)' => ["\x08"];
        yield 'cursor right (HT)' => ["\x09"];
        yield 'cursor down (LF)' => ["\x0A"];
        yield 'cursor up (VT)' => ["\x0B"];
        yield 'carriage return (CR)' => ["\x0D"];
        yield 'home (RS)' => ["\x1E"];
        yield 'clear line (CAN)' => ["\x18"];
        yield 'mosaic (SO)' => ["\x0E"];
        yield 'text (SI)' => ["\x0F"];
        yield 'an attribute' => ["\x1BA"];
        yield 'another escape sequence' => ["\x1B\x3A\x69\x43"];
        yield 'a G2 character' => ["\x19\x42e"];
        // SYN starts a G2 character too: its code, here FF, is not a clear screen
        yield 'a G2 character after SYN' => ["\x16\x0C"];
        yield 'an error character (SUB)' => ["\x1A"];
        yield 'cursor off' => ["\x14"];
    }

    #[DataProvider('sequences')]
    public function testKeepsEachSequenceAsItIs(string $sequence): void
    {
        self::assertSame(
            "A{$sequence}B",
            (new ClearScreens())
                ->fromLast(new Vdt("A{$sequence}B"))
                ->toString(),
        );
        self::assertSame(
            "\x1EA\x0C{$sequence}",
            (new ClearScreens())
                ->fromLast(new Vdt("A\x0C{$sequence}"))
                ->toString(),
        );
        self::assertSame(
            "{$sequence}\x1E",
            (new ClearScreens())
                ->removed(new Vdt("{$sequence}\x0C"))
                ->toString(),
        );
    }

    /**
     * Content whose screen fromLast() keeps: what a clear screen (FF) leaves of it, row 0 and
     * the last character, which a repetition (REP) after it draws again
     *
     * @return iterable<string, array{Vdt}>
     */
    public static function screens(): iterable
    {
        yield 'a line-0 message, then a clear screen' => [
            Vdt::line0('Hello')->append(new Vdt("\x0CPage")),
        ];
        yield 'a character, then a clear screen and a repetition' => [new Vdt("X\x0C\x12\x43")];
        yield 'a line-0 message and a character drawn after it, then clear screens' => [
            new Vdt("\x1F\x40\x41\x1BBStatus\x18\x0A\x0EA\x0C\x1F\x40\x48x\x0A\x0C\x12\x42"),
        ];
        // Double height set on the last row, then LF to row 1: its top half on row 0
        yield 'a tall character on row 1, then a clear screen' => [new Vdt("\x1F\x58\x41\x1B\x4D\x0AAB\x0C")];
        // Double size: its top half over 2 columns of row 0, the first then drawn over
        yield 'a double-size character on row 1, drawn over on row 0' => [
            new Vdt("\x1F\x58\x41\x1B\x4F\x0AA\x1F\x40\x41x\x0A\x0C"),
        ];
        yield 'a repetition of the character printed before, then a clear screen' => [new Vdt("\x12\x42\x0C\x12\x42")];
        yield 'without a clear screen' => [new Vdt("\x1F\x40\x41top\x1F\x41\x41A\x12\x42")];
    }

    #[DataProvider('screens')]
    public function testFromTheLastDrawsTheSameScreen(Vdt $vdt): void
    {
        // Screens are values: equal when each cell shows the same character, attributes and part
        self::assertEquals(Screen::of($vdt), Screen::of((new ClearScreens())->fromLast($vdt)));
    }

    public function testFromTheLastKeepsRowZero(): void
    {
        $screen = Screen::of((new ClearScreens())->fromLast(Vdt::line0('Hello')->append(new Vdt("\x0CPage"))));

        self::assertSame('Hello', rtrim($screen->line(0)));
        self::assertSame('Page', rtrim($screen->line(1)));
    }

    public function testFromTheLastKeepsTheCharacterARepetitionDraws(): void
    {
        $screen = Screen::of((new ClearScreens())->fromLast(new Vdt("X\x0C\x12\x43")));

        self::assertSame('XXX', rtrim($screen->line(1)));
    }

    public function testFromTheLastDrawsTheSameScreenWithWhatFollows(): void
    {
        // The web view appends the next response to the content kept: a repetition of the
        // last character, and more on row 0
        $vdt = new Vdt("\x1F\x40\x41X\x0C");
        $then = new Vdt("\x12\x42\x1F\x40\x45!");

        $screen = Screen::of(
            (new ClearScreens())
                ->fromLast($vdt)
                ->append($then),
        );

        self::assertSame(['X   !', 'XX'], [rtrim($screen->line(0)), rtrim($screen->line(1))]);
        self::assertEquals(Screen::of($vdt->append($then)), $screen);
    }

    /**
     * Each character still showing on row 0 is written once, in the order drawn: a double-size
     * one on row 1 (from the last row, as row 1 refuses its size, and LF), over two columns,
     * then the one drawn over its left half
     */
    public function testFromTheLastWritesWhatRow0ShowsOnceInTheOrderDrawn(): void
    {
        self::assertSame(
            "\x1F\x58\x41\x1B\x4F\x0AA\x1F\x40\x41x\x1Ex\x0C",
            (new ClearScreens())
                ->fromLast(new Vdt("\x1F\x58\x41\x1B\x4F\x0AA\x1F\x40\x41x\x0A\x0C"))
                ->toString(),
        );
        // Shown in both columns, written once
        self::assertSame(
            "\x1F\x58\x41\x1B\x4F\x0AA\x1EA\x0C",
            (new ClearScreens())
                ->fromLast(new Vdt("\x1F\x58\x41\x1B\x4F\x0AA\x0C"))
                ->toString(),
        );
    }

    public function testFromTheLastDoesntGrowWithWhatRow0Shows(): void
    {
        // As the web view keeps its screen: each response appended, then trimmed
        $response = Vdt::clearScreen()->append(Vdt::line0('Message'), Vdt::text('Page'));
        $screen = (new ClearScreens())->fromLast($response);
        $once = \strlen($screen->toString());
        for ($page = 0; $page < 3; $page++) {
            $screen = (new ClearScreens())->fromLast($screen->append($response));
        }

        self::assertSame($once, \strlen($screen->toString()));
        self::assertSame('Message', rtrim(Screen::of($screen)->line(0)));
    }

    /**
     * What it keeps of what is drawn is bounded by row 0, not by the content: 8 KB of
     * repetitions, drawing 63 characters each, cost no more memory than 8 KB of text, on
     * row 0 too
     */
    public function testFromTheLastKeepsNoMoreThanTheScreenOfWhatIsDrawn(): void
    {
        // The peak memory of 8 KB of the sequence repeated
        $peak = static function (string $sequence): int {
            $vdt = new Vdt(substr(str_repeat($sequence, 8 * 1024), offset: 0, length: 8 * 1024));
            // Without the garbage of the tests before, which collecting it while measuring
            // would take off the peak
            gc_collect_cycles();
            $before = memory_get_usage();
            memory_reset_peak_usage();
            (new ClearScreens())->fromLast($vdt);

            return memory_get_peak_usage() - $before;
        };
        // Once first, so that the classes it loads, depending on the tests run before, don't
        // count in the text's
        $peak('A');
        $text = $peak('A');

        self::assertLessThan(2 * $text, $peak("A\x12\x7F"));
        self::assertLessThan(2 * $text, $peak("\x1F\x40\x41A\x12\x7F"));
    }

    /**
     * Random content, of the codes that draw or move: the same each run (seeded), so that a
     * failure can be replayed
     *
     * @return iterable<string, array{Vdt, Vdt}>
     */
    public static function randomContents(): iterable
    {
        $random = new Randomizer(new Mt19937(seed: 287));
        $codes = [
            'A',
            'b',
            ' ',
            '0',
            '~',
            "\x60",
            "\x7F",
            "\x1A",
            "\x19\x42e",
            "\x19\x23",
            "\x0C",
            "\x0C",
            "\x12\x42",
            "\x12\x45",
            "\x18",
            "\x0E",
            "\x0F",
            "\x08",
            "\x09",
            "\x0A",
            "\x0B",
            "\x0D",
            "\x1E",
            "\x1F\x40\x41",
            "\x1F\x40\x46",
            "\x1F\x41\x41",
            "\x1F\x43\x45",
            "\x1F\x58\x66",
            "\x1F\x40\x68",
            "\x1BA",
            "\x1BB",
            "\x1BG",
            "\x1BH",
            "\x1BI",
            "\x1BL",
            "\x1BM",
            "\x1BN",
            "\x1BO",
            "\x1BQ",
            "\x1BT",
            "\x1BX",
            "\x1B_",
            "\x1BZ",
            "\x1BY",
            "\x1B]",
            "\x1B\\",
        ];
        for ($n = 0; $n < 200; $n++) {
            $content = static fn(int $length) => new Vdt(implode('', array_map(
                static fn(int $code) => $codes[$code],
                array_map(static fn() => $random->getInt(0, \count($codes) - 1), range(1, $length)),
            )));
            yield "content {$n}" => [$content($random->getInt(1, 40)), $content($random->getInt(1, 10))];
        }
    }

    #[DataProvider('randomContents')]
    public function testFromTheLastNeverChangesTheScreen(Vdt $vdt, Vdt $then): void
    {
        $fromLast = (new ClearScreens())->fromLast($vdt);

        self::assertEquals(Screen::of($vdt), Screen::of($fromLast));
        self::assertEquals(Screen::of($vdt->append($then)), Screen::of($fromLast->append($then)));
    }

    public function testRemovedDrawsOverWhatIsShown(): void
    {
        $screen = Screen::of((new Vdt("\x1F\x43\x41shown"))->append((new ClearScreens())->removed(new Vdt("\x0CAB"))));

        self::assertSame('shown', rtrim($screen->line(3)));
        // From the top left corner, as after a clear screen
        self::assertSame('AB', rtrim($screen->line(1)));
    }
}
