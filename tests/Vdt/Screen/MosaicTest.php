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
 * What the screen shows in mosaic: its characters, and the attributes it takes or discards
 */
#[CoversClass(Parser::class)]
#[CoversClass(EscapeSequence::class)]
#[CoversClass(Pen::class)]
#[CoversClass(Player::class)]
#[CoversClass(Attribute::class)]
#[CoversClass(Charset::class)]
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
final class MosaicTest extends TestCase
{
    public function testG0CharactersInMosaicAreMosaic(): void
    {
        self::assertSame('#####!', rtrim(Screen::of(new Vdt("\x1F\x41\x41\x0E\x5E\x60\x7B\x7E\x7F\x0F!"))->line(1)));
    }

    public function testSizeSentInMosaicIsIgnored(): void
    {
        // Row 10, column 40: SO, ESC M, SI, then AB: the Minitel ignores the size in mosaic,
        // so B is at normal size, 1 row down (checked in MiniPavi's emulator)
        $screen = Screen::of(Vdt::join(
            Vdt::position(new Position(row: 10, col: 40)),
            new Vdt(Videotex::MOSAIC_SET . CharacterSize::DoubleHeight->code() . Videotex::TEXT_SET . 'AB'),
        ));

        $b = $screen->cell(11, col: 1) ?? self::fail('Nothing at row 11, column 1');
        self::assertSame('B', $b->bytes);
        self::assertFalse($b->attributes->isDoubleHeight());
        self::assertNull($screen->cell(12, col: 1));
    }

    public function testErrorCharacterIsAMosaicCellWithPixelsInMosaic(): void
    {
        $screen = Screen::of(new Vdt("\x1F\x41\x41\x0E" . Videotex::SUB));

        self::assertSame('#', rtrim($screen->line(1)));
    }

    public function testUnderlinedMosaicIsSeparated(): void
    {
        // SO, ESC Z, red, a mosaic character, then one after SO again (no longer separated);
        // SO first, as it turns separation off
        $screen = Screen::of(
            new Vdt(
                Videotex::MOSAIC_SET
                . Underlining::Underline->code()
                . Videotex::ESC
                . "\x41\x7F"
                . Videotex::MOSAIC_SET
                . "\x7F",
            ),
        );

        $separated = $screen->cell(1, col: 1) ?? self::fail('Nothing at row 1, column 1');
        self::assertTrue($separated->attributes->isMosaic());
        self::assertTrue($separated->attributes->isSeparated());
        self::assertSame(Color::Red, $separated->attributes->foreground());
        self::assertFalse($screen->cell(1, col: 2)?->attributes->isSeparated());
    }

    public function testUnderlinedTextIsntSeparated(): void
    {
        $a = Screen::of(new Vdt(Underlining::Underline->code() . ' A'))->cell(1, col: 2) ?? self::fail(
            'Nothing at column 2',
        );

        self::assertTrue($a->attributes->isUnderlined());
        self::assertFalse($a->attributes->isSeparated());
    }

    /**
     * As the Minitel does: in mosaic, ESC L, M, N, O and ESC ] are discarded (MiniPavi's
     * emulator, setSize() and setInvert())
     *
     * @return iterable<string, array{string}>
     */
    public static function discardedInMosaic(): iterable
    {
        yield 'double height' => [CharacterSize::DoubleHeight->code()];
        yield 'double width' => [CharacterSize::DoubleWidth->code()];
        yield 'double size' => [CharacterSize::Double->code()];
        yield 'inverse' => [Inversion::Inverse->code()];
    }

    #[DataProvider('discardedInMosaic')]
    public function testSizesAndInverseAreDiscardedInMosaic(string $sent): void
    {
        $screen = Screen::of(Vdt::join(
            Vdt::position(new Position(row: 10)),
            new Vdt(Videotex::MOSAIC_SET . $sent . "\x7F"),
        ));

        $cell = $screen->cell(10, col: 1) ?? self::fail('Nothing at row 10, column 1');
        self::assertTrue($cell->attributes->isMosaic());
        self::assertFalse($cell->attributes->isDoubleHeight());
        self::assertFalse($cell->attributes->isDoubleWidth());
        self::assertFalse($cell->attributes->isInverse());
    }

    /**
     * In mosaic, the text colour, blinking, the background colour and separation apply at
     * once, to the next mosaic character
     */
    public function testColorsBlinkingAndSeparationApplyAtOnceInMosaic(): void
    {
        $screen = Screen::of(
            new Vdt(
                Videotex::MOSAIC_SET
                . (new TextColor(Color::Red))->code()
                . Blinking::Blink->code()
                . (new BackgroundColor(Color::Blue))->code()
                . Underlining::Underline->code()
                . "\x7F",
            ),
        );

        $cell = $screen->cell(1, col: 1) ?? self::fail('Nothing at column 1');
        self::assertSame(Color::Red, $cell->attributes->foreground());
        self::assertTrue($cell->attributes->isBlinking());
        self::assertSame(Color::Blue, $cell->attributes->background());
        self::assertTrue($cell->attributes->isSeparated());
    }
}
