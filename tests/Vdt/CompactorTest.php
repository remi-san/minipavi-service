<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt;

use MiniPaviService\Minitel\Scroll;
use MiniPaviService\Tests\Support\Vdt\ScreenRows;
use MiniPaviService\Tests\Support\Vdt\VdtFixtures;
use MiniPaviService\Vdt\Compactor;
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
use MiniPaviService\Vdt\Playing\Token\ScrollSetting;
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
use MiniPaviService\Vdt\Screen\CursorSnapshot;
use MiniPaviService\Vdt\Screen\CursorState;
use MiniPaviService\Vdt\Screen\G0Characters;
use MiniPaviService\Vdt\Screen\G2Characters;
use MiniPaviService\Vdt\Screen\PageMode;
use MiniPaviService\Vdt\Screen\Part;
use MiniPaviService\Vdt\Screen\RollMode;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Screen\ScreenCells;
use MiniPaviService\Vdt\Screen\ScrolledRows;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Screen\ZoneAttributes;
use MiniPaviService\Vdt\Screen\Zones;
use MiniPaviService\Vdt\Vdt;
use MiniPaviService\Vdt\Videotex;
use MiniPaviService\Vdt\Writing\AttributeChanges;
use MiniPaviService\Vdt\Writing\DrawnCharacter;
use MiniPaviService\Vdt\Writing\DrawnSoFar;
use MiniPaviService\Vdt\Writing\KeptModes;
use MiniPaviService\Vdt\Writing\RestorablePoint;
use MiniPaviService\Vdt\Writing\ScrollRange;
use MiniPaviService\Vdt\Writing\Scrolls;
use MiniPaviService\Vdt\Writing\ShownCells;
use MiniPaviService\Vdt\Writing\ShownCharacters;
use MiniPaviService\Vdt\Writing\SplitCells;
use MiniPaviService\Vdt\Writing\StillShownWriter;
use MiniPaviService\Vdt\Writing\Writer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * The compact rewrite of content, as the web view posts its screen back: it must draw the
 * same screen, and so must what is drawn after it, the next response
 */
#[CoversClass(Compactor::class)]
#[CoversClass(StillShownWriter::class)]
#[CoversClass(DrawnCharacter::class)]
#[CoversClass(DrawnSoFar::class)]
#[CoversClass(Scrolls::class)]
#[CoversClass(ScrollRange::class)]
#[CoversClass(ShownCells::class)]
#[CoversClass(SplitCells::class)]
#[CoversClass(ShownCharacters::class)]
#[CoversClass(RestorablePoint::class)]
#[CoversClass(KeptModes::class)]
#[CoversClass(Writer::class)]
#[CoversClass(AttributeChanges::class)]
#[CoversClass(CursorSnapshot::class)]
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
#[CoversClass(ScrollSetting::class)]
#[CoversClass(PageMode::class)]
#[CoversClass(RollMode::class)]
#[CoversClass(ScrolledRows::class)]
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
final class CompactorTest extends TestCase
{
    /**
     * What it writes: the screen from the last clear screen (FF), each character once, then
     * the cursor put back where the content leaves it
     */
    public function testWritesWhatTheScreenShowsThenTheCursor(): void
    {
        // Before the FF, the last character drawn, which it clears, off row 0 (RS); after it,
        // what shows, and the cursor after C
        self::assertSame(
            "\x1EB\x0C\x1F\x42\x41C\x1F\x42\x42",
            (new Compactor())
                ->compact(new Vdt("\x1F\x41\x41A\x0C\x1F\x41\x41B\x0C\x1F\x42\x41C"))
                ->toString(),
        );
        // Drawn 50 times in the same cell, written once
        self::assertSame(
            "\x1F\x43\x41X\x1F\x43\x41",
            (new Compactor())
                ->compact(new Vdt("\x1F\x43\x41" . str_repeat("X\x08", times: 50)))
                ->toString(),
        );
        // A double-width character on the last column, its right half off the screen: once
        // drawn over, no longer written
        self::assertSame(
            "\x1F\x43\x68B\x1F\x44\x41",
            (new Compactor())
                ->compact(new Vdt("\x1F\x43\x68\x1BNA\x1F\x43\x68B"))
                ->toString(),
        );
        // Nothing drawn: only the cursor, home, as the Minitel starts
        self::assertSame(
            "\x1F\x41\x41",
            (new Compactor())
                ->compact(new Vdt())
                ->toString(),
        );
    }

    /**
     * Each character still showing is written once, in the order drawn: a double-size one on
     * row 1 (from the last row, as row 1 refuses its size, and LF), over two columns of rows 0
     * and 1, then the one drawn over its top left quarter. The cursor is put back on row 0,
     * after the cursor it leaves the row to, after the double-size character (from the last
     * row too)
     */
    public function testWritesWhatTheScreenShowsOnceInTheOrderDrawn(): void
    {
        self::assertSame(
            "\x1F\x58\x41\x1B\x4F\x0AA\x1F\x40\x41x\x1F\x58\x43\x1B\x4F\x0A\x1F\x40\x42",
            (new Compactor())
                ->compact(new Vdt("\x1F\x58\x41\x1B\x4F\x0AA\x1F\x40\x41x"))
                ->toString(),
        );
        // Before a clear screen, on row 0 only: shown in both columns, written once
        self::assertSame(
            "\x1F\x58\x41\x1B\x4F\x0AA\x1EA\x0C\x1F\x41\x41",
            (new Compactor())
                ->compact(new Vdt("\x1F\x58\x41\x1B\x4F\x0AA\x0C"))
                ->toString(),
        );
    }

    /**
     * Content whose screen it keeps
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
        yield 'a double-size character on row 1, drawn over on row 0' => [
            new Vdt("\x1F\x58\x41\x1B\x4F\x0AA\x1F\x40\x41x\x0A\x0C"),
        ];
        yield 'a repetition of the character printed before, then a clear screen' => [new Vdt("\x12\x42\x0C\x12\x42")];
        yield 'without a clear screen' => [new Vdt("\x1F\x40\x41top\x1F\x41\x41A\x12\x42")];
        // Its right half off the screen, its bottom left quarter drawn over
        yield 'a double-size character on the last column, drawn over' => [
            new Vdt("\x1F\x43\x68\x1BOA\x1F\x43\x68B"),
        ];
        yield 'zones, drawn over' => [
            new Vdt("\x1F\x43\x41\x1BQ\x1BZ Red\x1BY\x1BT Blue\x1F\x43\x43\x1BB\x1B]x\x0Emosaic"),
        ];
        // Its top half stays on row 0, its zone too, not the one it starts on row 1
        yield 'a tall delimiter on row 1, then a clear screen and a space' => [
            new Vdt("\x1F\x58\x41\x1BM\x1BQ\x0A \x0C\x1F\x41\x42 "),
        ];
        yield 'rows cleared (CAN) in a zone' => [new Vdt("\x1F\x45\x46\x1BS \x18\x0A\x1BN\x18")];
        yield 'a page drawn with backgrounds, in mosaic' => [VdtFixtures::content('background')];
        yield 'a page of each feature' => [VdtFixtures::content('features')];
        // Roll mode: what was drawn moves with the rows it is on
        yield 'rows scrolled up' => [new Vdt(
            Scroll::On->sequence() . "\x1F\x40\x41S\x1F\x41\x41A\x1F\x58\x41Z\x0D\x0Ax",
        )];
        yield 'rows scrolled down' => [new Vdt(Scroll::On->sequence() . "\x1F\x41\x41A\x1F\x58\x41Z\x1F\x41\x41\x0Bx")];
        yield 'a zone scrolled up' => [new Vdt(Scroll::On->sequence() . "\x1F\x58\x41\x1BQ\x1BZ red\x0D\x0Ax")];
        yield 'scrolled, then drawn over' => [new Vdt(Scroll::On->sequence() . "\x1F\x58\x41AB\x0AC\x1F\x57\x42x")];
        // Its top half scrolled off row 1, which can't be written: kept as drawn
        yield 'a tall character split by scrolling' => [
            new Vdt("\x1F\x42\x41\x1BMA" . Scroll::On->sequence() . "\x1F\x58\x41\x0A"),
        ];
        // Its top half on row 0 stays, its bottom half scrolled off
        yield 'a tall character on row 1, split by scrolling' => [
            new Vdt("\x1F\x58\x41\x1BM\x0AA" . Scroll::On->sequence() . "\x1F\x41\x41\x0B"),
        ];
        yield 'a tall character on row 1, split by scrolling, then a clear screen' => [
            new Vdt("\x1F\x58\x41\x1BM\x0AA" . Scroll::On->sequence() . "\x1F\x41\x41\x0B\x0C\x1F\x43\x41B"),
        ];
        yield 'a tall character split by scrolling, scrolled again' => [
            new Vdt("\x1F\x58\x41\x1BMA" . Scroll::On->sequence() . "\x1F\x41\x41\x0B\x0B"),
        ];
        yield 'a tall character on row 1, split by scrolling, cleared, then scrolled again' => [
            new Vdt("\x1F\x58\x41\x1BM\x0AA" . Scroll::On->sequence() . "\x1F\x41\x41\x0B\x0C\x1F\x41\x41\x0B"),
        ];
        // Its top half on row 1, scrolled off, after a character on its row
        yield 'a tall character split by scrolling, after another one' => [
            new Vdt("\x1F\x42\x41x\x1BMA" . Scroll::On->sequence() . "\x1F\x58\x41\x0A"),
        ];
        // The last character, which a REP draws again, scrolled off; Y stays
        yield 'the last character scrolled off' => [
            new Vdt(Scroll::On->sequence() . "\x1F\x58\x41Y\x1F\x41\x41X\x1F\x58\x41\x0A\x12\x42"),
        ];
    }

    #[DataProvider('screens')]
    public function testDrawsTheSameScreen(Vdt $vdt): void
    {
        // Each cell showing the same character, in the same attributes, the same part of it
        self::assertSame(ScreenRows::cellsDrawn($vdt), ScreenRows::cellsDrawn((new Compactor())->compact($vdt)));
    }

    /**
     * Content and a response drawn over it, which shows the same over the rewrite: what the
     * Minitel is left in counts, not only what it shows
     *
     * @return iterable<string, array{Vdt, Vdt}>
     */
    public static function responses(): iterable
    {
        yield 'a repetition first, after a clear screen' => [new Vdt("X\x0C"), new Vdt("\x12\x42")];
        yield 'a repetition first' => [new Vdt("\x1F\x43\x41AB"), new Vdt("\x12\x43")];
        yield 'a repetition first, of a space a CAN drew' => [new Vdt("\x1F\x43\x41AB\x18"), new Vdt("\x12\x43")];
        yield 'text without positioning' => [new Vdt("\x1F\x43\x45Hello"), new Vdt(' World')];
        yield 'text after the last column, wrapping' => [new Vdt("\x1F\x43\x68\x1BNA"), new Vdt('B')];
        yield 'text in the current attributes' => [new Vdt("\x1F\x43\x41\x1BA\x1BM\x1B]x"), new Vdt('yz')];
        yield 'a delimiter on the background the last one set' => [
            new Vdt("\x1F\x43\x41\x1BQ Red"),
            new Vdt("\x1BZ underlined"),
        ];
        yield 'a delimiter on a background set in mosaic' => [new Vdt("\x0E\x1BQ\x0F"), new Vdt("\x1BZ X")];
        yield 'a space on a background set in mosaic, not a delimiter' => [new Vdt("\x0E\x1BQ\x0F"), new Vdt(' A')];
        yield 'a delimiter of what waits' => [new Vdt("\x1F\x43\x41\x1BQ\x1BX"), new Vdt(' X')];
        yield 'a delimiter of what waits, after SO and SI' => [new Vdt("\x1F\x43\x41\x1BZ\x0E"), new Vdt("\x0F X")];
        yield 'mosaic, then a delimiter of what waits' => [new Vdt("\x1F\x43\x41\x1BZ\x0E"), new Vdt("#\x0F X")];
        yield 'mosaic, in the current attributes' => [new Vdt("\x1F\x43\x41\x0E\x1BT\x1BZ\x1BA#"), new Vdt('#$')];
        yield 'a delimiter in an underlined zone' => [new Vdt("\x1F\x43\x41\x1BZ Field"), new Vdt("\x1BQ more")];
        yield 'a delimiter in a masked zone' => [new Vdt("\x1F\x43\x41\x1BX secret"), new Vdt("\x1BQ x")];
        yield 'back from row 0 (LF), as before it' => [
            new Vdt("\x1F\x43\x45\x1BA\x1BQ x\x1F\x40\x41Status"),
            new Vdt("\x0AX"),
        ];
        yield 'on row 0 in the attributes it came with' => [
            new Vdt("\x1F\x43\x45\x1BA\x1F\x40\x41\x1BAS"),
            new Vdt('T'),
        ];
        yield 'back from row 0 (LF), to row 0' => [new Vdt("\x1F\x40\x45\x1BA\x1F\x40\x41S"), new Vdt("\x0AX")];
        yield 'back from row 0 (LF), to an underlined zone' => [
            new Vdt("\x1F\x43\x45\x1BZ x\x1F\x40\x41S"),
            new Vdt("\x0A\x1BQ y"),
        ];
        yield 'tall on row 1' => [new Vdt("\x1F\x58\x41\x1BM\x0A"), new Vdt('X')];
        yield 'a sequence the content cuts' => [new Vdt("\x1F\x43\x41AB\x19"), new Vdt("\x42e")];
        // Case 18c of the emulator (PR #344): the cursor stays tall on the last row as it scrolls
        yield 'tall on the last row, scrolled' => [
            new Vdt("\x0C" . Scroll::On->sequence() . "\x1F\x58\x41Z\x1BM\x0A"),
            new Vdt('XY'),
        ];
        // Case 19 of the emulator (PR #344): scrolled, then page mode, which wraps
        yield 'scrolled, then in page mode' => [
            new Vdt(Scroll::On->sequence() . "\x1F\x58\x41L1\x0D\x0AL2" . Scroll::Off->sequence()),
            new Vdt("\x0D\x0AL3"),
        ];
        yield 'in roll mode' => [new Vdt(Scroll::On->sequence() . "\x1F\x58\x41L1"), new Vdt("\x0D\x0AL2")];
        yield 'the last character scrolled off by a screen, repeated' => [
            new Vdt(Scroll::On->sequence() . "\x1F\x41\x41X\x1F\x58\x41" . str_repeat("\x0A", times: 40)),
            new Vdt("\x12\x42"),
        ];
        yield 'the last character scrolled off down by a screen, repeated' => [
            new Vdt(Scroll::On->sequence() . "\x1F\x58\x41X\x1F\x41\x41" . str_repeat("\x0B", times: 40)),
            new Vdt("\x12\x42"),
        ];
        yield 'a tall character split, drawn over' => [
            new Vdt("\x1F\x42\x41\x1BMAB" . Scroll::On->sequence() . "\x1F\x58\x41\x0A"),
            new Vdt("\x1F\x41\x42x\x0A\x0A"),
        ];
        yield 'the last character scrolled off, repeated' => [
            new Vdt(Scroll::On->sequence() . "\x1F\x41\x41X\x1F\x58\x41\x0A"),
            new Vdt("\x12\x42"),
        ];
        yield 'a page drawn without clearing over several keys' => [
            VdtFixtures::content('features')->append(new Vdt("\x1F\x45\x41\x1BB1\x1F\x46\x41\x1BC2")),
            new Vdt("\x1F\x47\x41\x1BD3"),
        ];
    }

    #[DataProvider('responses')]
    public function testAResponseDrawnOverItShowsTheSame(Vdt $vdt, Vdt $response): void
    {
        $compact = (new Compactor())->compact($vdt);

        $drawn = ScreenRows::cellsDrawn($vdt->append($response));

        self::assertSame($drawn, ScreenRows::cellsDrawn($compact->append($response)));
        // As the web view keeps its screen: the response drawn over it, written again
        self::assertSame($drawn, ScreenRows::cellsDrawn((new Compactor())->compact($compact->append($response))));
    }

    public function testARepetitionFirstDrawsTheLastCharacterAgain(): void
    {
        $screen = Screen::of(
            (new Compactor())
                ->compact(new Vdt("\x1F\x40\x41X\x0C"))
                ->append(new Vdt("\x12\x42\x1F\x40\x45!")),
        );

        self::assertSame(['X   !', 'XX'], [rtrim($screen->line(0)), rtrim($screen->line(1))]);
    }

    /**
     * Where only drawing could put the cursor back (CursorSnapshot::isRestorable()), what
     * follows the last point where it can be is kept as it is: here, from the delimiter of
     * the underlined zone the cursor is in
     */
    public function testKeepsWhatFollowsWhereOnlyDrawingWouldPutTheCursorBack(): void
    {
        self::assertSame(
            "\x1F\x43\x41\x1BZ Field",
            (new Compactor())
                ->compact(new Vdt("\x1F\x43\x41\x1BZ Field"))
                ->toString(),
        );
        // Until a positioning: all of it written again
        self::assertSame(
            "\x1F\x43\x41\x1BZ Field\x1F\x44\x41",
            (new Compactor())
                ->compact(new Vdt("\x1F\x43\x41\x1BZ Field\x1F\x44\x41"))
                ->toString(),
        );
    }

    /**
     * Of the bytes sent as they are, which change nothing the screen model draws, only the
     * modes they set are kept, for what a Minitel draws after it: the last cursor visibility
     * (CON or COF) and the last scrolling, after the cursor put back (whose LF would scroll)
     */
    /**
     * In roll mode, what scrolled is written where it shows, compactly; while the screen shows
     * a tall character a scroll split, or once a scroll took the last character drawn off the
     * screen, it is written where it was drawn, then scrolled as it was, in roll mode set for
     * that only (StillShownWriter)
     *
     * @return iterable<string, array{string, string}> the content, and what it is written as
     */
    public static function scrolledContents(): iterable
    {
        $roll = Scroll::On->sequence();
        $page = Scroll::Off->sequence();
        yield 'scrolled up, the last character still shown' => [
            "{$roll}\x1F\x58\x41AB\x0D\x0A",
            "\x1F\x57\x41AB\x1F\x58\x41{$roll}",
        ];
        yield 'row 0 staying' => [
            "\x1F\x40\x41S{$roll}\x1F\x58\x41\x0A",
            "\x1F\x40\x41S\x1F\x58\x41{$roll}",
        ];
        yield 'a tall character scrolled up, whole' => [
            "\x1F\x43\x41\x1BMA{$roll}\x1F\x58\x41\x0A",
            "\x1F\x42\x41\x1BMA\x1F\x58\x41{$roll}",
        ];
        yield 'row 1 scrolled down' => [
            "\x1F\x41\x41A{$roll}\x1F\x41\x41\x0B",
            "\x1F\x42\x41A\x1F\x41\x41{$roll}",
        ];
        yield 'row 2 scrolled up to row 1' => [
            "\x1F\x42\x41A{$roll}\x1F\x58\x41\x0A",
            "\x1F\x41\x41A\x1F\x58\x41{$roll}",
        ];
        yield 'moved up within the screen' => [
            "{$roll}\x1F\x45\x41A\x0BB",
            "\x1F\x45\x41A\x1F\x44\x42B\x1F\x44\x43{$roll}",
        ];
        // Its top half on row 0 is written before the clear screen, as drawn
        yield 'a tall character on row 1 split, cleared, then scrolled' => [
            "\x1F\x58\x41\x1BM\x0AA{$roll}\x1F\x41\x41\x0B\x0C\x1F\x43\x41B\x1F\x58\x41\x0A",
            "\x1F\x58\x41\x1BM\x0AA\x1E\x41\x0C\x1F\x42\x41B\x1F\x58\x41{$roll}",
        ];
        // Its bottom half on row 24, its top half on row 23, which moves to row 24; B drawn
        // after it, still shown: both written as drawn, then scrolled down (VT on row 1)
        yield 'a tall character scrolled down, split' => [
            "{$roll}\x1F\x58\x41\x1BMA\x1F\x43\x41B\x1F\x41\x41\x0B",
            "\x1F\x58\x41\x1BMA\x1F\x43\x41B{$roll}\x1F\x41\x41\x0B{$page}\x1F\x41\x41{$roll}",
        ];
        // Its bottom half, split, drawn over: written again as the screen shows it
        yield 'the half of a split tall character drawn over' => [
            "{$roll}\x1F\x43\x41\x1BMA\x1F\x58\x41\x0A\x0A\x1F\x41\x41Z",
            "\x1F\x41\x41Z\x1F\x41\x42{$roll}",
        ];
        // Then no half split shown: B, drawn before the scrolls, is written where it shows
        yield 'the half of a split tall character drawn over, after another one' => [
            "{$roll}\x1F\x4A\x41B\x1F\x43\x41\x1BMA\x1F\x58\x41\x0A\x0A\x1F\x41\x41Z",
            "\x1F\x48\x41B\x1F\x41\x41Z\x1F\x41\x42{$roll}",
        ];
        // Drawn after a scroll, moved by another, then split by a third: written as drawn,
        // then scrolled by both (LF on the last row); not by the one before it was drawn
        yield 'a tall character moved, then split' => [
            "{$roll}\x1F\x58\x41\x0A\x1F\x43\x41\x1BMA\x1F\x58\x41\x0A\x0A",
            "\x1F\x43\x41\x1BMA{$roll}\x1F\x58\x41\x0A\x0A{$page}\x1F\x58\x41{$roll}",
        ];
        // On row 2, A's top half, which moves whole to row 1, then B's bottom half, split
        yield 'a tall character split after one that is not' => [
            "{$roll}\x1F\x43\x41\x1BMA\x1F\x42\x43\x1BMB\x1F\x58\x41\x0A",
            "\x1F\x43\x41\x1BMA\x1F\x42\x43\x1BMB{$roll}\x1F\x58\x41\x0A{$page}\x1F\x58\x41{$roll}",
        ];
        // A tall character split, then one drawn: drawn after the scroll that split it
        yield 'a tall character split, then one drawn' => [
            "\x1F\x42\x41\x1BMAB{$roll}\x1F\x58\x41\x0A\x1F\x58\x41x",
            "\x1F\x42\x41\x1BMAB{$roll}\x1F\x58\x41\x0A{$page}x\x1F\x58\x42{$roll}",
        ];
        // Split, then moved back down, its bottom half on row 2 under an empty row 1: drawn,
        // then scrolled up and back down before B, drawn where the screen hadn't scrolled
        yield 'a tall character split, then scrolled back' => [
            "{$roll}\x1F\x42\x41\x1BMA\x1F\x58\x41\x0A\x1F\x41\x41\x0B\x1F\x45\x41B",
            "\x1F\x42\x41\x1BMA{$roll}\x1F\x58\x41\x0A\x1F\x41\x41\x0B{$page}\x1F\x45\x41B\x1F\x45\x42{$roll}",
        ];
        // Scrolled up, down 2, then up, before B: as far each way, the farthest down first
        yield 'a tall character split, then scrolled both ways' => [
            "{$roll}\x1F\x42\x41\x1BMA\x1F\x58\x41\x0A\x1F\x41\x41\x0B\x0B\x1F\x58\x41\x0A\x1F\x45\x41B",
            "\x1F\x42\x41\x1BMA{$roll}\x1F\x41\x41\x0B\x1F\x58\x41\x0A\x0A\x1F\x41\x41\x0B{$page}\x1F\x45\x41B\x1F\x45\x42{$roll}",
        ];
        // Split, then scrolled down 3 and up 1 before B, drawn lower than A: as far each way,
        // the farthest up first
        yield 'a tall character split, then scrolled down further' => [
            "{$roll}\x1F\x42\x41\x1BMA\x1F\x58\x41\x0A\x1F\x41\x41\x0B\x0B\x0B\x1F\x58\x41\x0A\x1F\x45\x41B",
            "\x1F\x42\x41\x1BMA{$roll}\x1F\x58\x41\x0A\x1F\x41\x41\x0B\x0B\x0B\x1F\x58\x41\x0A{$page}\x1F\x45\x41B\x1F\x45\x42{$roll}",
        ];
        // B drawn once the screen scrolled down, then A split as both scroll up: A written,
        // scrolled down for B, then both scrolled up
        yield 'a tall character split after one drawn lower' => [
            "{$roll}\x1F\x42\x41\x1BMA\x1F\x41\x41\x0B\x1F\x45\x41B\x1F\x58\x41\x0A\x0A",
            "\x1F\x42\x41\x1BMA{$roll}\x1F\x41\x41\x0B{$page}\x1F\x45\x41B{$roll}\x1F\x58\x41\x0A\x0A{$page}\x1F\x58\x41{$roll}",
        ];
        // A zone moved up with its row: the space drawn in it after the scroll isn't its
        // delimiter
        yield 'a tall character split, a zone scrolled with it' => [
            "{$roll}\x1F\x42\x41\x1BMA\x1F\x45\x41\x1BQ x\x1F\x58\x41\x0A\x1F\x44\x43 ",
            "\x1F\x42\x41\x1BMA\x1F\x45\x41\x1BQ x{$roll}\x1F\x58\x41\x0A{$page}\x1F\x44\x43 \x1F\x44\x44{$roll}",
        ];
        // Row 0 doesn't scroll: S drawn between A and B as the screen is, without scrolls
        yield 'a tall character split, row 0 drawn after it' => [
            "{$roll}\x1F\x43\x41\x1BMA\x1F\x58\x41\x0A\x1F\x40\x41S\x1F\x43\x45\x1BMB\x1F\x58\x41\x0A",
            "\x1F\x43\x41\x1BMA\x1F\x40\x41S{$roll}\x1F\x58\x41\x0A{$page}\x1F\x43\x45\x1BMB{$roll}\x1F\x58\x41\x0A{$page}\x1F\x58\x41{$roll}",
        ];
        yield 'a tall character split, row 0 drawn before it' => [
            "\x1F\x40\x41S{$roll}\x1F\x43\x41\x1BMA\x1F\x58\x41\x0A\x0A",
            "\x1F\x40\x41S\x1F\x43\x41\x1BMA{$roll}\x1F\x58\x41\x0A\x0A{$page}\x1F\x58\x41{$roll}",
        ];
        // The last character drawn, which a REP draws again, scrolled off with 30 LF: written,
        // then scrolled off with as many rows as the screen has (issue #349)
        yield 'the last character scrolled off' => [
            "{$roll}\x1F\x41\x41X\x1F\x58\x41" . str_repeat("\x0A", times: 30),
            "\x1F\x41\x41X{$roll}\x1F\x58\x41" . str_repeat("\x0A", times: 24) . "{$page}\x1F\x58\x41{$roll}",
        ];
        // Scrolled off down, with VT: as many rows down (VT on row 1)
        yield 'the last character scrolled off down' => [
            "{$roll}\x1F\x58\x41X\x1F\x41\x41" . str_repeat("\x0B", times: 30),
            "\x1F\x58\x41X{$roll}\x1F\x41\x41" . str_repeat("\x0B", times: 24) . "{$page}\x1F\x41\x41{$roll}",
        ];
        // Scrolled down once before it was drawn, then again, which scrolls it off the last row
        yield 'the last character scrolled off down, the screen scrolled there before' => [
            "{$roll}\x1F\x41\x41\x0B\x1F\x58\x41\x0A\x1F\x58\x41D\x1F\x41\x41\x0B\x1F\x58\x41\x0A",
            "\x1F\x58\x41D{$roll}\x1F\x41\x41\x0B\x1F\x58\x41\x0A{$page}\x1F\x58\x41{$roll}",
        ];
        // Scrolled off with fewer rows: with as many
        yield 'the last character scrolled off with 3 LF' => [
            "{$roll}\x1F\x41\x41X\x1F\x58\x41\x0A\x0A\x0A",
            "\x1F\x41\x41X{$roll}\x1F\x58\x41\x0A\x0A\x0A{$page}\x1F\x58\x41{$roll}",
        ];
        // Its top half on row 0 stays, its bottom half scrolls off
        yield 'a tall character on row 1 split' => [
            "\x1F\x58\x41\x1BM\x0AA{$roll}\x1F\x58\x41\x0A",
            "\x1F\x58\x41\x1BM\x0AA{$roll}\x1F\x58\x41\x0A{$page}\x1F\x58\x41{$roll}",
        ];
    }

    #[DataProvider('scrolledContents')]
    public function testWritesWhatScrolledWhereItShows(string $vdt, string $written): void
    {
        self::assertSame(
            $written,
            (new Compactor())
                ->compact(new Vdt($vdt))
                ->toString(),
        );
    }

    public function testKeepsTheModesTheBytesSentAsTheyAreSet(): void
    {
        self::assertSame(
            "\x1F\x43\x41A\x1F\x43\x42" . Videotex::CURSOR_ON . Scroll::On->sequence(),
            (new Compactor())
                ->compact(
                    new Vdt(
                        Videotex::CURSOR_OFF
                        . Scroll::Off->sequence()
                        . "\x07\x1F\x43\x41A"
                        . Videotex::CURSOR_ON
                        . Scroll::On->sequence()
                        . "\x1B\x3A\x69\x45",
                    ),
                )
                ->toString(),
        );
        self::assertSame(
            "\x1F\x41\x41" . Videotex::CURSOR_OFF . Scroll::Off->sequence(),
            (new Compactor())
                ->compact(new Vdt(Scroll::Off->sequence() . Videotex::CURSOR_OFF))
                ->toString(),
        );
    }

    public function testDoesntGrowWithWhatIsDrawnWithoutClearing(): void
    {
        // As the web view keeps its screen: each key's response drawn over it, written again
        $compactor = new Compactor();
        $screen = $compactor->compact(Vdt::clearScreen()->append(Vdt::line0('Message'), Vdt::text('Page')));
        $sizes = [];
        foreach (range(start: 1, end: 5) as $key) {
            $screen = $compactor->compact($screen->append(new Vdt("\x1F\x45\x41\x1BA{$key}\x1F\x45\x41")));
            $sizes[] = \strlen($screen->toString());
        }

        self::assertSame(array_fill(start_index: 0, count: 5, value: $sizes[0]), $sizes);
        self::assertSame(
            ['Message', 'Page', '5'],
            array_map(static fn(int $row) => rtrim(Screen::of($screen)->line($row)), [0, 1, 5]),
        );
    }

    /**
     * Content that leaves the screen showing what no character written where it shows can
     * draw, in roll mode, then goes on scrolling or drawing: its rewrite is no longer as it
     * does so longer (issue #349)
     *
     * @return iterable<string, array{string, string}> the content, then what it goes on with
     */
    public static function unwritableScreens(): iterable
    {
        $roll = Scroll::On->sequence();
        // A full screen, scrolled off with the last character drawn, which a REP draws again
        yield 'the last character scrolled off' => [
            "\x1F\x41\x41" . str_repeat('A', times: 959) . "{$roll}\x1F\x58\x41",
            "\x0A",
        ];
        // A tall title on row 2, its top half scrolled off, then a character drawn at each key
        yield 'a tall title split' => ["\x0C\x1F\x42\x41\x1BMTitle{$roll}\x1F\x58\x41\x0A", "\x1F\x58\x41x"];
        // A tall title scrolled down, its bottom half off the last row
        yield 'a tall title split, scrolled down' => [
            "\x0C\x1F\x58\x41\x1BMTitle{$roll}\x1F\x41\x41\x0B",
            "\x1F\x41\x41x",
        ];
        // A tall title on row 1, its top half on row 0 staying as its bottom half scrolls off
        yield 'a tall title on row 1 split' => [
            "\x0C\x1F\x58\x41\x1BM\x0ATitle{$roll}\x1F\x58\x41\x0A",
            "\x1F\x58\x41x",
        ];
    }

    #[DataProvider('unwritableScreens')]
    public function testDoesntGrowWhileNoCharacterCanBeWrittenWhereItShows(string $content, string $more): void
    {
        $sizes = [];
        foreach ([30, 100, 300] as $times) {
            $vdt = new Vdt($content . str_repeat($more, $times));
            $compact = (new Compactor())->compact($vdt);

            self::assertSame(ScreenRows::cellsDrawn($vdt), ScreenRows::cellsDrawn($compact));
            $sizes[] = \strlen($compact->toString());
        }

        self::assertSame(array_fill(start_index: 0, count: 3, value: $sizes[0]), $sizes);
    }

    /**
     * What it keeps of what is drawn is bounded by the screen, not by the content: 8 KB of
     * repetitions, drawing 63 characters each, cost no more memory than 8 KB of text, on
     * row 0 too
     */
    public function testKeepsNoMoreThanTheScreenOfWhatIsDrawn(): void
    {
        // The peak memory of 8 KB of the sequence repeated
        $peak = static function (string $sequence): int {
            $vdt = new Vdt(substr(str_repeat($sequence, 8 * 1024), offset: 0, length: 8 * 1024));
            // Without the garbage of the tests before, which collecting it while measuring
            // would take off the peak
            gc_collect_cycles();
            $before = memory_get_usage();
            memory_reset_peak_usage();
            (new Compactor())->compact($vdt);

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
     * Random content, of the codes that draw or move, sometimes cut at its end, and responses
     * drawn over it, one per key: the same each run (seeded), so that a failure can be replayed
     *
     * @return iterable<string, array{Vdt, list<Vdt>}>
     */
    public static function randomContents(): iterable
    {
        $random = new Randomizer(new Mt19937(seed: 338));
        $codes = [
            'A',
            'b',
            ' ',
            ' ',
            '0',
            '~',
            "\x60",
            "\x7F",
            "\x1A",
            "\x19\x42e",
            "\x19\x23",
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
            "\x1F\x41\x68",
            "\x1F\x43\x45",
            "\x1F\x58\x41",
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
            "\x11",
            "\x14",
            Scroll::On->sequence(),
            Scroll::On->sequence(),
            Scroll::Off->sequence(),
        ];
        $cuts = ['', '', '', "\x19", "\x1B", "\x1F\x43", "\x12", "\x1B\x3A"];
        $content = static fn(int $length) => implode('', array_map(
            static fn(int $code) => $codes[$code],
            array_map(static fn() => $random->getInt(0, \count($codes) - 1), range(1, $length)),
        ));
        $cut = static fn() => $cuts[$random->getInt(0, \count($cuts) - 1)];
        for ($n = 0; $n < 100; $n++) {
            yield "content {$n}" => [
                new Vdt($content($random->getInt(1, 40)) . $cut()),
                array_map(static fn() => new Vdt($content($random->getInt(1, 10)) . $cut()), range(start: 1, end: 3)),
            ];
        }
    }

    /**
     * @param list<Vdt> $responses
     */
    #[DataProvider('randomContents')]
    public function testNeverChangesTheScreen(Vdt $vdt, array $responses): void
    {
        $compact = (new Compactor())->compact($vdt);
        self::assertSame(ScreenRows::cellsDrawn($vdt), ScreenRows::cellsDrawn($compact));
        // As the web view keeps its screen: each response drawn over it, written again
        foreach ($responses as $response) {
            $vdt = $vdt->append($response);
            $compact = (new Compactor())->compact($compact->append($response));

            self::assertSame(ScreenRows::cellsDrawn($vdt), ScreenRows::cellsDrawn($compact));
        }
    }
}
