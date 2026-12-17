<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt\Offset;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Tests\Support\Vdt\MovedScreens;
use MiniPaviService\Tests\Support\Vdt\VdtFixtures;
use MiniPaviService\Tests\Vdt\Screen\CursorTest;
use MiniPaviService\Tests\Vdt\Screen\SequencesTest;
use MiniPaviService\Vdt\Offset;
use MiniPaviService\Vdt\Playing\ClearedSpaces;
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
use MiniPaviService\Vdt\Screen\PageMode;
use MiniPaviService\Vdt\Screen\Part;
use MiniPaviService\Vdt\Screen\RollMode;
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
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

/**
 * Offset moves the screen a content draws: what goes off it, the status row, and the golden
 * files
 */
#[CoversClass(Offset::class)]
#[CoversClass(ClearedSpaces::class)]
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
#[CoversClass(PageMode::class)]
#[CoversClass(RollMode::class)]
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
final class OffsetTest extends TestCase
{
    // PHPUnit's assertions take no named arguments: their messages are constants
    private const GOLDEN_MISSING = 'Run the tests with UPDATE_GOLDEN=1 to write it';

    public function testOffsetDropsWhatGoesOffTheScreenInsteadOfWrapping(): void
    {
        $abcde = new Vdt("\x1F\x41\x41ABCDE");

        self::assertSame('CDE', rtrim(Screen::of((new Offset(x: -2, y: 0))->apply($abcde))->line(1)));
        self::assertSame(
            str_repeat(' ', times: 37) . 'ABC',
            Screen::of((new Offset(x: 37, y: 0))->apply($abcde))->line(1),
        );
        self::assertSame('', trim(Screen::of((new Offset(x: 37, y: 0))->apply($abcde))->line(2)));
        self::assertSame('', trim(Screen::of((new Offset(x: 0, y: -1))->apply(new Vdt("\x1F\x41\x41ABC")))->text()));
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function offsetsOnTheScreen(): iterable
    {
        yield 'a whole screen left' => [-40, 0];
        yield 'a whole screen right' => [40, 0];
        yield 'a whole screen up' => [0, -24];
        yield 'a whole screen down' => [0, 24];
    }

    #[DataProvider('offsetsOnTheScreen')]
    public function testOffsetMovesAsFarAsAWholeScreen(int $x, int $y): void
    {
        // Moved a whole screen away, the content is off it
        $moved = (new Offset($x, $y))->apply(new Vdt("\x1F\x41\x41A\x1F\x58\x68B"));

        self::assertSame('', trim(Screen::of($moved)->text()));
    }

    /**
     * @return iterable<string, array{int, int, string}>
     */
    public static function offsetsOffTheScreen(): iterable
    {
        yield 'one column past the left' => [-41, 0, 'x must be from -40 to 40, not -41'];
        yield 'one column past the right' => [41, 0, 'x must be from -40 to 40, not 41'];
        yield 'one row past the top' => [0, -25, 'y must be from -24 to 24, not -25'];
        yield 'one row past the bottom' => [0, 25, 'y must be from -24 to 24, not 25'];
        yield 'the largest integer' => [\PHP_INT_MAX, 0, 'x must be from -40 to 40, not ' . \PHP_INT_MAX];
    }

    #[DataProvider('offsetsOffTheScreen')]
    public function testOffsetRefusesToMoveFurtherThanAWholeScreen(int $x, int $y, string $message): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage($message);

        new Offset($x, $y);
    }

    #[DataProviderExternal(SequencesTest::class, 'sequencesDrawingNothing')]
    public function testOffsetKeepsTheSequencesThatDrawNothing(string $sequence): void
    {
        $moved = (new Offset(x: 1, y: 1))
            ->apply(new Vdt("\x1F\x41\x41{$sequence}A"))
            ->toString();

        // Sent whole, and only the A after it shown, moved
        self::assertStringContainsString($sequence, $moved);
        $screen = Screen::of(new Vdt($moved));
        self::assertSame('A', trim($screen->text()));
        self::assertStringStartsWith(' A ', $screen->line(2));
    }

    #[DataProviderExternal(CursorTest::class, 'positionsOutsideTheScreen')]
    public function testOffsetDropsAPositioningTheMinitelIgnores(string $position): void
    {
        // Row 5: red A, B, the positioning, then C, drawn after B, still red
        self::assertSame(
            "\x1F\x46\x43\x1B\x41ABC",
            (new Offset(x: 2, y: 1))
                ->apply(new Vdt("\x1F\x45\x41\x1B\x41AB{$position}C"))
                ->toString(),
        );
    }

    /**
     * Roll mode, then a scroll: the screen scrolls up as the cursor passes row 24, down as it
     * goes up from row 1
     *
     * @return iterable<string, array{string, int, int}>
     */
    public static function scrollingContents(): iterable
    {
        yield 'scrolling up' => ["\x1B\x3A\x69\x43\x1F\x58\x41L1\x0D\x0AL2", 2, -1];
        yield 'scrolling down' => ["\x1B\x3A\x69\x43\x1F\x41\x41L1\x0BL2", 2, 1];
        yield 'scrolling several rows' => ["\x1B\x3A\x69\x43\x1F\x57\x41L1\x0A\x0A\x0AL2", 0, -3];
        // Not moved, a scroll is still the whole screen's, not the content's
        yield 'scrolling, not moved' => ["\x1B\x3A\x69\x43\x1F\x58\x41L1\x0D\x0AL2", 0, 0];
    }

    #[DataProvider('scrollingContents')]
    public function testOffsetRefusesContentThatScrolls(string $content, int $x, int $y): void
    {
        // A Minitel scrolls the whole screen, not the part the content is moved to
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            'Content that scrolls (roll mode) can\'t be moved: a Minitel scrolls the whole screen',
        );

        (new Offset($x, $y))->apply(new Vdt($content));
    }

    public function testOffsetMovesContentInRollModeThatDoesNotScroll(): void
    {
        // Roll mode, L1 on row 23, then CR LF and L2 on row 24: nothing scrolls
        $moved = Screen::of((new Offset(x: 2, y: -1))->apply(new Vdt("\x1B\x3A\x69\x43\x1F\x57\x41L1\x0D\x0AL2")));

        self::assertSame('  L1', rtrim($moved->line(22)));
        self::assertSame('  L2', rtrim($moved->line(23)));
    }

    public function testOffsetDoesNotMoveTheStatusRow(): void
    {
        $moved = Screen::of((new Offset(x: 1, y: 1))->apply(new Vdt("\x1F\x40\x41status\x1F\x41\x41X")));

        self::assertSame('status', rtrim($moved->line(0)));
        self::assertSame(' X', rtrim($moved->line(2)));
    }

    public function testOffsetMovesWhatALineFeedFromTheStatusRowDraws(): void
    {
        // X at row 10, column 7, L on row 0, then LF: M back where the cursor was before row 0,
        // in red, as set before it
        $moved = (new Offset(x: 2, y: 3))->apply(new Vdt("\x1F\x4A\x47\x1B\x41X\x1F\x40\x45L\x0AM"));

        self::assertSame("\x1F\x4D\x49\x1B\x41X\x1F\x40\x45L\x1F\x4D\x4A\x1B\x41M", $moved->toString());
    }

    /**
     * background.vdt: a page made with a Videotex editor; features.vdt: made
     * by hand to have every kind of token (status row, CAN with a background color, double
     * width, mosaic and repetitions, G2, wrapping at column 40, BS/LF/CR/HT/VT, US in digits)
     *
     * @return iterable<string, array{string, int, int}>
     */
    public static function offsets(): iterable
    {
        foreach (['background', 'features'] as $file) {
            yield "{$file}, none" => [$file, 0, 0];
            yield "{$file}, right and up" => [$file, 8, -2];
            yield "{$file}, left and down" => [$file, -5, 3];
            yield "{$file}, mostly off the screen" => [$file, 30, 20];
            yield "{$file}, one column left" => [$file, -1, 0];
        }
    }

    /**
     * The screen drawn by the moved content is the original one, moved: every cell is found
     * x columns right and y rows down, with the same character and attributes, except on
     * row 0 (the status row), which stays as it is; nothing else is drawn (see
     * MovedScreens::assertScreenMoved() for what shows of a double-width character partly off
     * the screen)
     */
    #[DataProvider('offsets')]
    public function testOffsetDrawsTheSameScreenMoved(string $file, int $x, int $y): void
    {
        MovedScreens::assertScreenMoved(VdtFixtures::content($file), $x, $y);
    }

    /**
     * Byte-for-byte output, to notice any change in how the content is written
     */
    #[DataProvider('offsets')]
    public function testOffsetMatchesTheGoldenFile(string $file, int $x, int $y): void
    {
        $golden = VdtFixtures::FOLDER . "/{$file}.offset_{$x}_{$y}.vdt";
        $vdt = (new Offset($x, $y))
            ->apply(VdtFixtures::content($file))
            ->toString();

        if (getenv('UPDATE_GOLDEN') === '1') {
            file_put_contents($golden, $vdt);
        }
        self::assertFileExists($golden, self::GOLDEN_MISSING);
        self::assertSame((string) file_get_contents($golden), $vdt);
    }
}
