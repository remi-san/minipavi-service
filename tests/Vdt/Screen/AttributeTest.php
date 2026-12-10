<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt\Screen;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Vdt\Screen\Attribute\Attribute;
use MiniPaviService\Vdt\Screen\Attribute\AttributeReader;
use MiniPaviService\Vdt\Screen\Attribute\BackgroundColor;
use MiniPaviService\Vdt\Screen\Attribute\Blinking;
use MiniPaviService\Vdt\Screen\Attribute\CharacterSize;
use MiniPaviService\Vdt\Screen\Attribute\Charset;
use MiniPaviService\Vdt\Screen\Attribute\ColorByte;
use MiniPaviService\Vdt\Screen\Attribute\Inversion;
use MiniPaviService\Vdt\Screen\Attribute\Masking;
use MiniPaviService\Vdt\Screen\Attribute\TextColor;
use MiniPaviService\Vdt\Screen\Attribute\Underlining;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\CharacterAttributes;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Screen\ZoneAttributes;
use MiniPaviService\Vdt\Videotex;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The attributes Videotex content sets with ESC and a byte, read from it and written back
 */
#[CoversClass(AttributeReader::class)]
#[CoversClass(BackgroundColor::class)]
#[CoversClass(Blinking::class)]
#[CoversClass(CharacterSize::class)]
#[CoversClass(Charset::class)]
#[CoversClass(ColorByte::class)]
#[CoversClass(Inversion::class)]
#[CoversClass(Masking::class)]
#[CoversClass(TextColor::class)]
#[CoversClass(Underlining::class)]
#[CoversClass(Attributes::class)]
#[CoversClass(CharacterAttributes::class)]
#[CoversClass(Zone::class)]
#[CoversClass(ZoneAttributes::class)]
final class AttributeTest extends TestCase
{
    // The bytes after ESC setting an attribute: the colours, the sizes, blinking, masking,
    // underlining and inverse video
    private const ATTRIBUTE_BYTES =
        "\x40\x41\x42\x43\x44\x45\x46\x47\x48\x49\x4C\x4D\x4E\x4F"
            . "\x50\x51\x52\x53\x54\x55\x56\x57\x58\x59\x5A\x5C\x5D\x5F";

    /**
     * Each byte after ESC sets an attribute or not, as before attributes were typed; the
     * attribute's code is ESC and that byte
     */
    public function testEachAttributeIsReadFromItsByteAndWrittenBackAsIt(): void
    {
        for ($code = 0; $code < 0x80; $code++) {
            $byte = \chr($code);
            $attribute = AttributeReader::read($byte);
            if (!str_contains(self::ATTRIBUTE_BYTES, $byte)) {
                self::assertNull($attribute, bin2hex($byte));
                continue;
            }
            self::assertNotNull($attribute, bin2hex($byte));
            self::assertSame(Videotex::ESC . $byte, $attribute->code());
        }
    }

    /**
     * @return iterable<string, array{Color}>
     */
    public static function colors(): iterable
    {
        foreach (Color::cases() as $color) {
            yield $color->value => [$color];
        }
    }

    #[DataProvider('colors')]
    public function testAColorIsSetByTheCodeOfItsIndex(Color $color): void
    {
        $text = new TextColor($color);
        $background = new BackgroundColor($color);

        self::assertSame(Videotex::ESC . \chr(0x40 + $color->index()), $text->code());
        self::assertSame(Videotex::ESC . \chr(0x50 + $color->index()), $background->code());
        self::assertSame($color, Attributes::defaults()->with($text)->foreground());
        self::assertSame($color, Attributes::defaults()->with($background)->background());
    }

    /**
     * Each attribute sets its own character attribute
     */
    public function testEachAttributeSetsItsCharacterAttribute(): void
    {
        $defaults = Attributes::defaults();

        self::assertTrue($defaults->with(Blinking::Blink)->isBlinking());
        self::assertTrue($defaults->with(Masking::Mask)->isMasked());
        self::assertTrue($defaults->with(Underlining::Underline)->isUnderlined());
        self::assertTrue($defaults->with(Inversion::Inverse)->isInverse());
        self::assertTrue($defaults->with(CharacterSize::Double)->isDoubleHeight());
    }

    /**
     * Attributes, each with its opposite
     *
     * @return iterable<string, array{Attribute, Attribute}>
     */
    public static function opposites(): iterable
    {
        yield 'blinking' => [Blinking::Blink, Blinking::Fixed];
        yield 'masking' => [Masking::Mask, Masking::Unmask];
        yield 'underlining' => [Underlining::Underline, Underlining::NoUnderline];
        yield 'inversion' => [Inversion::Inverse, Inversion::NoInverse];
        yield 'size' => [CharacterSize::Double, CharacterSize::Normal];
        yield 'text color' => [new TextColor(Color::Red), new TextColor(Color::White)];
        yield 'background color' => [new BackgroundColor(Color::Red), new BackgroundColor(Color::Black)];
    }

    /**
     * An attribute changes the character attributes, and its opposite sets them back
     */
    #[DataProvider('opposites')]
    public function testAnAttributesOppositeSetsItBack(Attribute $on, Attribute $off): void
    {
        $defaults = Attributes::defaults();

        self::assertEquals($defaults, $defaults->with($on)->with($off), $on->code());
        self::assertNotEquals($defaults, $defaults->with($on), $on->code());
    }

    /**
     * The attributes setting a set of character attributes, one for each but the charset, set
     * them: applied in their charset, from any others, they give them back
     */
    public function testTheSettingsOfAttributesSetThem(): void
    {
        $attributes = Attributes::defaults()
            ->withCharset(Charset::Mosaic)
            ->withForeground(Color::Red)
            ->withBackground(Color::Blue)
            ->with(CharacterSize::DoubleWidth)
            ->with(Blinking::Blink)
            ->with(Masking::Mask)
            ->with(Underlining::Underline)
            ->with(Inversion::Inverse);
        $others = Attributes::defaults()->withCharset(Charset::Mosaic);

        $settings = $attributes->settings();
        foreach ($settings as $attribute) {
            $others = $others->with($attribute);
        }

        self::assertCount(7, $settings);
        self::assertEquals($attributes, $others);
        self::assertSame(
            [
                (new TextColor(Color::White))->code(),
                (new BackgroundColor(Color::Black))->code(),
                CharacterSize::Normal->code(),
                Blinking::Fixed->code(),
                Masking::Unmask->code(),
                Underlining::NoUnderline->code(),
                Inversion::NoInverse->code(),
            ],
            array_map(static fn(Attribute $attribute) => $attribute->code(), Attributes::defaults()->settings()),
        );
    }

    /**
     * The zone attributes setting a zone set it: waiting, a delimiter starts it
     */
    public function testTheSettingsOfAZoneSetIt(): void
    {
        $zone = Zone::none()
            ->withBackgroundWaiting(Color::Blue)
            ->withMaskWaiting(Masking::Mask)
            ->withUnderlineWaiting(Underlining::Underline)
            ->delimited(Attributes::defaults());
        $settings = $zone->settings();
        $others = Zone::none();
        foreach ($settings as $attribute) {
            $others = $attribute->waitingIn($others);
        }

        self::assertEquals($zone, $others->delimited(Attributes::defaults()));
        self::assertSame(
            [(new BackgroundColor(Color::Black))->code(), Masking::Unmask->code(), Underlining::NoUnderline->code()],
            array_map(static fn(Attribute $attribute) => $attribute->code(), Zone::none()->settings()),
        );
    }

    /**
     * The attributes other than masking, underlining and the background colour
     *
     * @return iterable<string, array{Attribute}>
     */
    public static function notWaiting(): iterable
    {
        yield 'text color' => [new TextColor(Color::Red)];
        yield 'size' => [CharacterSize::DoubleWidth];
        yield 'blinking' => [Blinking::Blink];
        yield 'inversion' => [Inversion::Inverse];
    }

    /**
     * The attributes other than masking, underlining and the background colour don't wait for
     * a delimiter: they leave the zone attributes as they are
     */
    #[DataProvider('notWaiting')]
    public function testOtherAttributesDontWait(Attribute $attribute): void
    {
        $zone = Zone::none();

        self::assertFalse($attribute->waitsIn(Attributes::defaults()), $attribute->code());
        self::assertSame($zone, $attribute->waitingIn($zone), $attribute->code());
    }

    /**
     * Masking, underlining and the background colour
     *
     * @return iterable<string, array{Attribute}>
     */
    public static function zoneAttributes(): iterable
    {
        yield 'background color' => [new BackgroundColor(Color::Red)];
        yield 'masking' => [Masking::Mask];
        yield 'underlining' => [Underlining::Underline];
    }

    /**
     * Masking, underlining and the background colour wait for a delimiter, which starts the
     * zone they set
     */
    #[DataProvider('zoneAttributes')]
    public function testZoneAttributesWait(Attribute $attribute): void
    {
        self::assertTrue($attribute->waitsIn(Attributes::defaults()), $attribute->code());
        self::assertTrue($attribute->waitingIn(Zone::none())->isWaiting(), $attribute->code());
    }

    /**
     * A size is double height when tall, double width when wide; in a single row (on rows 0
     * and 1), double height is normal size, and double size double width; in a single
     * column, double width is normal size, and double size double height
     */
    public function testSizes(): void
    {
        $sizes = [];
        foreach (CharacterSize::cases() as $size) {
            $sizes[$size->name] = [$size->isTall(), $size->isWide(), $size->flattened(), $size->narrowed()];
        }

        self::assertSame(
            [
                'Normal' => [false, false, CharacterSize::Normal, CharacterSize::Normal],
                'DoubleHeight' => [true, false, CharacterSize::Normal, CharacterSize::DoubleHeight],
                'DoubleWidth' => [false, true, CharacterSize::DoubleWidth, CharacterSize::Normal],
                'Double' => [true, true, CharacterSize::DoubleWidth, CharacterSize::DoubleHeight],
            ],
            $sizes,
        );
    }

    /**
     * A tall size is writable from row 2 only; two sizes are alike when they take as many
     * columns and rows
     */
    public function testWhereASizeIsWritableAndWhatItTakes(): void
    {
        $sizes = [];
        foreach (CharacterSize::cases() as $size) {
            $attributes = Attributes::defaults()->withSize($size);
            $sizes[$size->name] = [
                $attributes->isWritableOn(1),
                $attributes->isWritableOn(2),
                $attributes->isSizedAs(Attributes::defaults()->withSize(CharacterSize::DoubleHeight)),
                $attributes->isSizedAs(Attributes::defaults()->withSize(CharacterSize::DoubleWidth)),
            ];
        }

        self::assertSame(
            [
                'Normal' => [true, true, false, false],
                'DoubleHeight' => [false, true, true, false],
                'DoubleWidth' => [true, true, false, true],
                'Double' => [false, true, false, false],
            ],
            $sizes,
        );
    }

    /**
     * SI and SO are the codes of the text and mosaic character sets; the Minitel starts in
     * text, and each sets the attributes in its own
     */
    public function testEachCharsetIsSetByItsCode(): void
    {
        $defaults = Attributes::defaults();
        $mosaic = $defaults->withCharset(Charset::Mosaic);

        self::assertSame("\x0F", Charset::Text->code());
        self::assertSame("\x0E", Charset::Mosaic->code());
        self::assertSame(Charset::Text, $defaults->charset());
        self::assertFalse($defaults->isMosaic());
        self::assertSame(Charset::Mosaic, $mosaic->charset());
        self::assertTrue($mosaic->isMosaic());
        self::assertSame(Charset::Text, $mosaic->withCharset(Charset::Text)->charset());
        self::assertFalse($mosaic->withCharset(Charset::Text)->isMosaic());
    }
}
