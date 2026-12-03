<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt\Writing;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Screen\Attribute\Masking;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Vdt;
use MiniPaviService\Vdt\Writing\CharacterBytes;
use MiniPaviService\Vdt\Writing\PriorCharacter;
use MiniPaviService\Vdt\Writing\RepeatingOutput;
use MiniPaviService\Vdt\Writing\Writer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CharacterBytes::class)]
#[CoversClass(PriorCharacter::class)]
#[CoversClass(Writer::class)]
#[CoversClass(RepeatingOutput::class)]
final class WriterTest extends TestCase
{
    public function testWritesASpaceAsADelimiterOfAZoneTheCellsBeforeItArentIn(): void
    {
        $green = Zone::none()->withBackgroundWaiting(Color::Green)->delimited(Attributes::defaults());
        $writer = new Writer();
        $writer->glyph(new Position(row: 1, col: 1), bytes: ' ', attributes: Attributes::defaults(), zone: $green);
        $writer->glyph(new Position(row: 1, col: 2), bytes: 'A', attributes: Attributes::defaults(), zone: $green);

        // ESC R before the space: a green delimiter, A then in its zone
        $written = $writer->vdt();
        self::assertSame("\x1F\x41\x41\x1B\x52 A", $written);
        self::assertSame(Color::Green, Screen::of(new Vdt($written))->cell(1, 2)?->attributes->background());
    }

    /**
     * Masking sent with a character's attributes waits for a delimiter: a delimiter starting
     * an unmasked zone then sends ESC _, so that the zone it starts isn't masked
     */
    public function testADelimiterStartsItsZoneWhateverWaitsBeforeIt(): void
    {
        $writer = new Writer();
        $writer->delimiter(
            new Position(row: 2, col: 1),
            attributes: Attributes::defaults()->withMasking(Masking::Mask),
            zone: Zone::none(),
        );

        $written = $writer->vdt();
        self::assertSame("\x1F\x42\x41\x1B\x58\x1B\x5F ", $written);
        self::assertFalse(Screen::of(new Vdt($written . 'A'))->cell(2, 2)?->attributes->isMasked());
    }
}
