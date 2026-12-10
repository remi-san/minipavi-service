<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt\Writing;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Vdt\Screen\Attribute\Attribute;
use MiniPaviService\Vdt\Screen\Attribute\BackgroundColor;
use MiniPaviService\Vdt\Screen\Attribute\Blinking;
use MiniPaviService\Vdt\Screen\Attribute\CharacterSize;
use MiniPaviService\Vdt\Screen\Attribute\Charset;
use MiniPaviService\Vdt\Screen\Attribute\Inversion;
use MiniPaviService\Vdt\Screen\Attribute\Masking;
use MiniPaviService\Vdt\Screen\Attribute\TextColor;
use MiniPaviService\Vdt\Screen\Attribute\Underlining;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Writing\AttributeChanges;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The attributes the Writer sends to go from the cursor's character attributes to those it
 * writes with
 */
#[CoversClass(AttributeChanges::class)]
final class AttributeChangesTest extends TestCase
{
    public function testSendsNothingForTheSameAttributes(): void
    {
        $attributes = Attributes::defaults()->withForeground(Color::Red)->with(Inversion::Inverse);

        self::assertSame('', self::sent(AttributeChanges::ofCharacters($attributes, $attributes)));
    }

    public function testSendsOnlyTheAttributesThatDiffer(): void
    {
        $current = Attributes::defaults()->withForeground(Color::Red)->with(Blinking::Blink);
        $target = $current->with(Inversion::Inverse);

        self::assertSame(Inversion::Inverse->code(), self::sent(AttributeChanges::ofCharacters($current, $target)));
    }

    public function testSendsTheAttributesThatDifferInTheirOrder(): void
    {
        $current = Attributes::defaults();
        $target = Attributes::defaults()
            ->with(Inversion::Inverse)
            ->with(Underlining::Underline)
            ->with(Masking::Mask)
            ->with(Blinking::Blink)
            ->with(CharacterSize::DoubleWidth)
            ->withBackground(Color::Blue)
            ->withForeground(Color::Green);

        self::assertSame(
            (new TextColor(Color::Green))->code()
                . (new BackgroundColor(Color::Blue))->code()
                . CharacterSize::DoubleWidth->code()
                . Blinking::Blink->code()
                . Masking::Mask->code()
                . Underlining::Underline->code()
                . Inversion::Inverse->code(),
            self::sent(AttributeChanges::ofCharacters($current, $target)),
        );
        self::assertSame(
            (new TextColor(Color::White))->code()
                . (new BackgroundColor(Color::Black))->code()
                . CharacterSize::Normal->code()
                . Blinking::Fixed->code()
                . Masking::Unmask->code()
                . Underlining::NoUnderline->code()
                . Inversion::NoInverse->code(),
            self::sent(AttributeChanges::ofCharacters($target, $current)),
        );
    }

    /**
     * SO and SI, sent before the attributes, set the size, underlining and inverse video back:
     * they aren't sent again to turn them off
     */
    public function testDoesNotSendWhatSwitchingTheCharsetSetsBack(): void
    {
        $text = Attributes::defaults()
            ->with(CharacterSize::Double)
            ->with(Underlining::Underline)
            ->with(Inversion::Inverse)
            ->with(Blinking::Blink);
        $mosaic = Attributes::defaults()->withCharset(Charset::Mosaic);

        self::assertSame(Blinking::Fixed->code(), self::sent(AttributeChanges::ofCharacters($text, $mosaic)));
        self::assertSame(
            CharacterSize::Double->code() . Underlining::Underline->code() . Inversion::Inverse->code(),
            self::sent(AttributeChanges::ofCharacters($mosaic->with(Blinking::Blink), $text)),
        );
    }

    /**
     * In the same charset, nothing is set back: the attributes turned off are sent
     */
    public function testSendsWhatIsTurnedOffInTheSameCharset(): void
    {
        $wide = Attributes::defaults()->with(CharacterSize::DoubleWidth)->with(Inversion::Inverse);

        self::assertSame(
            CharacterSize::Normal->code() . Inversion::NoInverse->code(),
            self::sent(AttributeChanges::ofCharacters($wide, Attributes::defaults())),
        );
    }

    private static function sent(AttributeChanges $changes): string
    {
        return implode('', array_map(static fn(Attribute $attribute) => $attribute->code(), $changes->attributes()));
    }
}
