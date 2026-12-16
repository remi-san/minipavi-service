<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt\Screen;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Scroll;
use MiniPaviService\Vdt\Playing\EscapeSequence;
use MiniPaviService\Vdt\Playing\Parser;
use MiniPaviService\Vdt\Playing\Pen;
use MiniPaviService\Vdt\Playing\Player;
use MiniPaviService\Vdt\Playing\Token\Attribute;
use MiniPaviService\Vdt\Playing\Token\CarriageReturn;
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
use MiniPaviService\Vdt\Playing\Token\ScrollSetting;
use MiniPaviService\Vdt\Screen\Attribute\AttributeReader;
use MiniPaviService\Vdt\Screen\Attribute\BackgroundColor;
use MiniPaviService\Vdt\Screen\Attribute\CharacterSize;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\Cell;
use MiniPaviService\Vdt\Screen\CharacterAttributes;
use MiniPaviService\Vdt\Screen\CoveredCells;
use MiniPaviService\Vdt\Screen\Cursor;
use MiniPaviService\Vdt\Screen\CursorState;
use MiniPaviService\Vdt\Screen\G0Characters;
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Roll mode (Minitel\Scroll::On, PRO2 START ROLL): past the last row, the screen scrolls up,
 * and before row 1, down, as MiniPavi's emulator does (decoder.js, moveCursor(); vram.js,
 * scroll()): rows 1 to 24 move with what they show, row 0 stays, and the row coming in is
 * empty. In page mode (Scroll::Off, as a Minitel starts), the cursor wraps instead
 */
#[CoversClass(Parser::class)]
#[CoversClass(EscapeSequence::class)]
#[CoversClass(Pen::class)]
#[CoversClass(Player::class)]
#[CoversClass(Attribute::class)]
#[CoversClass(CarriageReturn::class)]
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
#[CoversClass(ScrollSetting::class)]
#[CoversClass(AttributeReader::class)]
#[CoversClass(BackgroundColor::class)]
#[CoversClass(CharacterSize::class)]
#[CoversClass(Attributes::class)]
#[CoversClass(CharacterAttributes::class)]
#[CoversClass(Cell::class)]
#[CoversClass(Cursor::class)]
#[CoversClass(CursorState::class)]
#[CoversClass(G0Characters::class)]
#[CoversClass(PageMode::class)]
#[CoversClass(Part::class)]
#[CoversClass(RollMode::class)]
#[CoversClass(Screen::class)]
#[CoversClass(ScreenCells::class)]
#[CoversClass(ScrolledRows::class)]
#[CoversClass(Zone::class)]
#[CoversClass(ZoneAttributes::class)]
#[CoversClass(Zones::class)]
#[CoversClass(CoveredCells::class)]
final class RollModeTest extends TestCase
{
    private const ROLL = "\x1B\x3A\x69\x43";
    private const PAGE = "\x1B\x3A\x6A\x43";

    public function testTheSequencesAreThoseOfScroll(): void
    {
        self::assertSame([self::ROLL, self::PAGE], [Scroll::On->sequence(), Scroll::Off->sequence()]);
    }

    public function testLineFeedOnTheLastRowScrollsTheScreenUp(): void
    {
        // Row 0, row 1, row 2 and row 24 drawn, then LF from row 24
        $screen = Screen::of(
            new Vdt(
                "\x1F\x40\x41status\x1F\x41\x41first\x1F\x42\x41second\x1F\x58\x41last" . self::ROLL . "\x0D\x0Anew",
            ),
        );

        self::assertSame(['status', 'second', '', 'last', 'new'], array_map(rtrim(...), [
            $screen->line(0),
            $screen->line(1),
            $screen->line(2),
            $screen->line(23),
            $screen->line(24),
        ]));
        self::assertSame(1, substr_count($screen->text(), needle: 'last'));
        self::assertStringNotContainsString('first', $screen->text());
    }

    /**
     * @return iterable<string, array{string, string, string}> what moves the cursor from row
     *                                                         24, column 40, and the text of
     *                                                         rows 23 and 24 then
     */
    public static function movesPastTheLastRow(): iterable
    {
        yield 'text wrapping' => ['AB', 'last' . str_repeat(' ', times: 35) . 'A', 'B'];
        yield 'HT from the last column' => ["\x09B", 'last', 'B'];
        yield 'LF' => ["\x0A", 'last', ''];
        // CAN clears to the end of the row without moving the cursor, as in page mode
        yield 'CAN, which does not move' => ["\x18", '', 'last'];
    }

    #[DataProvider('movesPastTheLastRow')]
    public function testMovesPastTheLastRowScrollTheScreenUp(string $move, string $row23, string $row24): void
    {
        $screen = Screen::of(new Vdt(self::ROLL . "\x1F\x58\x41last\x1F\x58\x68" . $move));

        self::assertSame([$row23, $row24], [rtrim($screen->line(23)), rtrim($screen->line(24))]);
    }

    /**
     * @return iterable<string, array{string, int}> what moves the cursor up from row 1,
     *                                              column 1, and the column it then draws at
     */
    public static function movesBeforeRow1(): iterable
    {
        yield 'VT' => ["\x0B", 1];
        yield 'BS from column 1, to the last column' => ["\x08", 40];
    }

    #[DataProvider('movesBeforeRow1')]
    public function testMovesBeforeRow1ScrollTheScreenDown(string $move, int $col): void
    {
        // Row 1 and row 24 drawn, then the move from row 1, column 1
        $screen = Screen::of(
            new Vdt("\x1F\x40\x41status\x1F\x58\x41last\x1F\x41\x41first" . self::ROLL . "\x1F\x41\x41" . $move . 'N'),
        );

        self::assertSame('status', rtrim($screen->line(0)));
        self::assertSame('N', $screen->cell(1, $col)?->bytes);
        self::assertSame(1, substr_count($screen->text(), needle: 'N'));
        self::assertSame('first', rtrim($screen->line(2)));
        self::assertStringNotContainsString('last', $screen->text());
    }

    public function testMovesWithinTheScreenDontScroll(): void
    {
        // A on row 5, VT, B on row 4; then LF on row 23, C on row 24
        $screen = Screen::of(new Vdt(self::ROLL . "\x1F\x45\x41A\x0BB\x1F\x57\x41\x0AC"));

        self::assertSame([' B', 'A', 'C'], [
            rtrim($screen->line(4)),
            rtrim($screen->line(5)),
            rtrim($screen->line(24)),
        ]);
    }

    public function testATallCharacterWrappingPastTheLastRowScrollsTwice(): void
    {
        // A and B in double height from row 24, column 40: B wraps two rows down
        $screen = Screen::of(new Vdt(self::ROLL . "\x1F\x58\x68" . CharacterSize::DoubleHeight->code() . 'AB'));

        self::assertSame('A', $screen->cell(21, col: 40)?->bytes);
        self::assertTrue($screen->cell(22, col: 40)?->part->isBottom());
        self::assertSame('B', $screen->cell(23, col: 1)?->bytes);
        self::assertTrue($screen->cell(24, col: 1)?->part->isBottom());
        self::assertSame(['', ''], [trim($screen->line(23 - 3)), trim(substr($screen->line(24), offset: 1))]);
    }

    /**
     * Case 18c of the emulator (PR #344): Z on row 24, double height, LF: the screen scrolls,
     * so the tall XY drawn then shows on rows 23 and 24, with Z on row 23
     */
    public function testATallCursorOnTheLastRowStaysThereAsTheScreenScrolls(): void
    {
        $screen = Screen::of(
            new Vdt("\x0C" . self::ROLL . "\x1F\x58\x41Z" . CharacterSize::DoubleHeight->code() . "\x0AXY"),
        );

        self::assertSame(['ZXY', ' XY'], [rtrim($screen->line(23)), rtrim($screen->line(24))]);
        self::assertFalse($screen->cell(23, col: 2)?->part->isBottom());
        self::assertTrue($screen->cell(24, col: 2)?->part->isBottom());
        self::assertSame('', trim($screen->line(1)));
    }

    public function testATallCharacterLosesItsTopHalfScrolledOffRow1(): void
    {
        // A in double height on row 2 (its top half on row 1), then LF from row 24
        $screen = Screen::of(
            new Vdt("\x1F\x42\x41" . CharacterSize::DoubleHeight->code() . 'A' . self::ROLL . "\x1F\x58\x41\x0A"),
        );

        self::assertSame('', trim($screen->line(0)));
        $bottom = $screen->cell(1, col: 1) ?? self::fail('Nothing at row 1, column 1');
        self::assertSame('A', $bottom->bytes);
        self::assertTrue($bottom->part->isBottom());
        self::assertSame('', trim($screen->line(2)));
    }

    public function testZonesMoveWithTheirRows(): void
    {
        // A zone on blue on row 24, then LF from it: the zone shows on row 23
        $screen = Screen::of(
            new Vdt(self::ROLL . "\x1F\x58\x41" . (new BackgroundColor(Color::Blue))->code() . " blue\x0D\x0Ax"),
        );

        self::assertSame('blue', trim($screen->line(23)));
        self::assertSame(Color::Blue, $screen->cell(23, col: 3)?->attributes->background());
        self::assertSame(Color::Black, $screen->cell(24, col: 1)?->attributes->background());
    }

    public function testLeavingRow0DoesntScroll(): void
    {
        // From row 24 onto row 0, then LF: back to row 24, after last
        $screen = Screen::of(new Vdt(self::ROLL . "\x1F\x58\x41last\x1F\x40\x41S\x0AM"));

        self::assertSame(['S', 'lastM'], [rtrim($screen->line(0)), rtrim($screen->line(24))]);
    }

    public function testAClearScreenKeepsRollMode(): void
    {
        $screen = Screen::of(new Vdt(self::ROLL . "\x0C\x1F\x58\x41last\x0D\x0Anew"));

        self::assertSame(['last', 'new'], [rtrim($screen->line(23)), rtrim($screen->line(24))]);
    }

    /**
     * Case 19 of the emulator (PR #344): L1 and L2 drawn in roll mode, scrolling; then, in
     * page mode, LF from row 24 wraps to row 1
     */
    public function testPageModeWrapsAgain(): void
    {
        $screen = Screen::of(new Vdt(self::ROLL . "\x1F\x58\x41L1\x0D\x0AL2" . self::PAGE . "\x0D\x0AL3"));

        self::assertSame(['L3', 'L1', 'L2'], [
            rtrim($screen->line(1)),
            rtrim($screen->line(23)),
            rtrim($screen->line(24)),
        ]);
    }

    public function testContentStartsInPageMode(): void
    {
        $screen = Screen::of(new Vdt("\x1F\x58\x41last\x0D\x0Anew"));

        self::assertSame(['new', 'last'], [rtrim($screen->line(1)), rtrim($screen->line(24))]);
    }
}
