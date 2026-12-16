<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt\Offset;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Tests\Support\Vdt\MovedScreens;
use MiniPaviService\Tests\Vdt\Screen\BackgroundAndMaskingZonesTest;
use MiniPaviService\Tests\Vdt\Screen\TallZonesTest;
use MiniPaviService\Tests\Vdt\Screen\UnderlineZonesTest;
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
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

/**
 * Content moved by Offset keeps its attributes and zones: Offset writes their delimiters
 * again with it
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
final class OffsetZonesTest extends TestCase
{
    public function testOffsetMovesTextAndKeepsItsAttributes(): void
    {
        // HELLO on row 1, then four red A (the last three as a repetition) on row 2
        $moved = Screen::of((new Offset(x: 2, y: 3))->apply(
            new Vdt("\x1F\x41\x41HELLO\x1F\x42\x41\x1B\x41AA\x12\x42"),
        ));

        self::assertSame('  HELLO', rtrim($moved->line(4)));
        self::assertSame('  AAAA', rtrim($moved->line(5)));
        // Still red, after the positioning, which resets the attributes
        foreach ([3, 6] as $col) {
            self::assertSame(Color::Red, $moved->cell(row: 5, col: $col)?->attributes->foreground());
        }
        self::assertSame('', trim($moved->line(1) . $moved->line(2)));
    }

    public function testOffsetKeepsTheSizeSetAfterSi(): void
    {
        // Row 10: SO, ESC M (ignored in mosaic), a mosaic character, SI, ESC M, A: SI sets the
        // size back to normal, so offset() must send ESC M after it again
        $moved = Screen::of((new Offset(x: 0, y: 2))->apply(new Vdt("\x1F\x4A\x41\x0E\x1B\x4D\x7F\x0F\x1B\x4DA")));

        self::assertSame('A', $moved->cell(row: 12, col: 2)?->bytes);
        self::assertTrue($moved->cell(row: 12, col: 2)?->attributes->isDoubleHeight());
    }

    public function testOffsetKeepsInverseAndUnderlineSetAfterSi(): void
    {
        // Row 10: ESC ], ESC Z, a space, A, SO, a mosaic character, SI, ESC ], ESC Z, a space,
        // B: SO and SI turn them off, so offset() must send them after the SI again, and
        // the mosaic cell ends the zone, so the space after it must start it again
        $moved = Screen::of((new Offset(x: 0, y: 2))->apply(
            new Vdt("\x1F\x4A\x41\x1B\x5D\x1B\x5A A\x0E\x7F\x0F\x1B\x5D\x1B\x5A B"),
        ));

        $b = $moved->cell(row: 12, col: 5) ?? self::fail('Nothing at row 12, column 5');
        self::assertSame('B', $b->bytes);
        self::assertTrue($b->attributes->isInverse());
        self::assertTrue($b->attributes->isUnderlined());
    }

    public function testOffsetWritesDelimitersAgain(): void
    {
        // Row 10: ESC Z, a space, A, B, ESC Y, C, a space (ending the zone), D: moved, each
        // delimiter is sent again with its ESC Z or ESC Y just before it
        $vdt = new Vdt("\x1F\x4A\x41\x1B\x5A AB\x1B\x59C D");

        self::assertSame(
            "\x1F\x4A\x41\x1B\x5A ABC\x1B\x59 D",
            (new Offset(x: 0, y: 0))
                ->apply($vdt)
                ->toString(),
        );
        $moved = Screen::of((new Offset(x: 2, y: 1))->apply($vdt));
        $underlined = array_map(
            static fn(int $col): bool => $moved->cell(row: 11, col: $col)?->attributes->isUnderlined() === true,
            range(3, end: 8),
        );
        // Columns 3 to 8: the delimiter, A, B, C, the delimiter, D
        self::assertSame([false, true, true, true, false, false], $underlined);
    }

    /**
     * A zone is kept moved, its delimiter written again, and its background,
     * masking and underline sent only before it, as on the Minitel they wait for one
     */
    #[DataProviderExternal(BackgroundAndMaskingZonesTest::class, 'backgroundZones')]
    #[DataProviderExternal(BackgroundAndMaskingZonesTest::class, 'maskZones')]
    #[DataProviderExternal(UnderlineZonesTest::class, 'underlineZones')]
    #[DataProviderExternal(UnderlineZonesTest::class, 'clearedUnderlineZones')]
    #[DataProviderExternal(TallZonesTest::class, 'zonesOnTheRowAbove')]
    #[DataProviderExternal(TallZonesTest::class, 'tallTextOnTheRowAbove')]
    public function testOffsetKeepsTheZones(string $sent): void
    {
        $original = Vdt::join(Vdt::position(new Position(row: 10)), new Vdt($sent));

        MovedScreens::assertScreenMoved($original, x: 2, y: 1);
    }
}
