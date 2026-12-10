<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt\Writing;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Vdt\Screen\Attribute\Attribute;
use MiniPaviService\Vdt\Screen\Attribute\BackgroundColor;
use MiniPaviService\Vdt\Screen\Attribute\Masking;
use MiniPaviService\Vdt\Screen\Attribute\Underlining;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Writing\DelimiterAttributes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The zone attributes the Writer sends to make a space a delimiter starting a zone
 */
#[CoversClass(DelimiterAttributes::class)]
final class DelimiterAttributesTest extends TestCase
{
    /**
     * One zone attribute at least must wait for a space to be a delimiter: underlining, as the
     * zone before has it, when nothing differs
     */
    public function testSendsTheUnderliningAloneWhenNothingDiffers(): void
    {
        self::assertSame(
            Underlining::NoUnderline->code(),
            self::sent(new DelimiterAttributes(Zone::none(), Attributes::defaults(), Zone::none())),
        );
        $underlined = self::zone(Underlining::Underline, Color::Black, Masking::Unmask);
        self::assertSame(
            Underlining::Underline->code(),
            self::sent(new DelimiterAttributes($underlined, Attributes::defaults(), $underlined)),
        );
    }

    public function testSendsWhatDiffersInTheOrderBackgroundMaskingUnderlining(): void
    {
        $zone = self::zone(Underlining::Underline, Color::Green, Masking::Mask);

        self::assertSame(
            (new BackgroundColor(Color::Green))->code() . Masking::Mask->code() . Underlining::Underline->code(),
            self::sent(new DelimiterAttributes(Zone::none(), Attributes::defaults(), $zone)),
        );
        self::assertSame(
            (new BackgroundColor(Color::Black))->code() . Masking::Unmask->code() . Underlining::NoUnderline->code(),
            self::sent(
                new DelimiterAttributes($zone, Attributes::defaults()->withBackground(Color::Green), Zone::none()),
            ),
        );
    }

    /**
     * The underlining isn't sent with another attribute that differs when the zone before has
     * it already
     */
    public function testSendsOnlyWhatDiffers(): void
    {
        $masked = self::zone(Underlining::NoUnderline, Color::Black, Masking::Mask);

        self::assertSame(
            Masking::Mask->code(),
            self::sent(new DelimiterAttributes(Zone::none(), Attributes::defaults(), $masked)),
        );
    }

    /**
     * A delimiter takes the background colour last applied, the cursor's, not the zone's
     * before it: the background colour is sent when it differs from the cursor's
     */
    public function testComparesTheBackgroundWithTheCursors(): void
    {
        $blue = self::zone(Underlining::NoUnderline, Color::Blue, Masking::Unmask);

        self::assertSame(
            Underlining::NoUnderline->code(),
            self::sent(
                new DelimiterAttributes(Zone::none(), Attributes::defaults()->withBackground(Color::Blue), $blue),
            ),
        );
        self::assertSame(
            Underlining::NoUnderline->code(),
            self::sent(new DelimiterAttributes($blue, Attributes::defaults(), Zone::none())),
        );
        self::assertSame(
            (new BackgroundColor(Color::Blue))->code(),
            self::sent(new DelimiterAttributes($blue, Attributes::defaults(), $blue)),
        );
    }

    /**
     * What waits in the cursor's zone is what a delimiter would start with: a zone attribute
     * waiting that the zone doesn't have is sent again to set it back
     */
    public function testComparesWithWhatWaitsInTheCursorsZone(): void
    {
        self::assertSame(
            Masking::Unmask->code(),
            self::sent(
                new DelimiterAttributes(
                    Zone::none()->withMaskWaiting(Masking::Mask),
                    Attributes::defaults(),
                    Zone::none(),
                ),
            ),
        );
    }

    /**
     * The zone a delimiter starts with these zone attributes waiting, drawn on black
     */
    private static function zone(Underlining $underline, Color $background, Masking $mask): Zone
    {
        return Zone::none()
            ->withUnderlineWaiting($underline)
            ->withBackgroundWaiting($background)
            ->withMaskWaiting($mask)
            ->delimited(Attributes::defaults());
    }

    private static function sent(DelimiterAttributes $delimiter): string
    {
        return implode('', array_map(static fn(Attribute $attribute) => $attribute->code(), $delimiter->attributes()));
    }
}
