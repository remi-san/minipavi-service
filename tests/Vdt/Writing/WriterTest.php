<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt\Writing;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Screen\Attribute\CharacterSize;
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

    /**
     * The cursor is positioned only where the next character isn't already: past the one
     * before, as wide as it is
     */
    public function testPositionsTheCursorOnlyWhereTheNextCharacterIsntAlready(): void
    {
        $wide = Attributes::defaults()->withSize(CharacterSize::DoubleWidth);
        $writer = new Writer();
        $writer->glyph(
            new Position(row: 3, col: 5),
            bytes: 'A',
            attributes: Attributes::defaults(),
            zone: Zone::none(),
        );
        $writer->glyph(new Position(row: 3, col: 6), bytes: 'B', attributes: $wide, zone: Zone::none());
        $writer->glyph(new Position(row: 3, col: 8), bytes: 'C', attributes: $wide, zone: Zone::none());
        $writer->glyph(new Position(row: 3, col: 11), bytes: 'D', attributes: $wide, zone: Zone::none());

        self::assertSame("\x1F\x43\x45A\x1B\x4EBC\x1F\x43\x4B\x1B\x4ED", $writer->vdt());
    }

    /**
     * Past the last column, the screen wraps, but the writer positions the next character
     * again, even at the start of the next row
     */
    public function testPositionsTheCursorAgainAfterTheLastColumn(): void
    {
        $writer = new Writer();
        $writer->glyph(
            new Position(row: 3, col: 40),
            bytes: 'A',
            attributes: Attributes::defaults(),
            zone: Zone::none(),
        );
        $writer->glyph(
            new Position(row: 4, col: 1),
            bytes: 'B',
            attributes: Attributes::defaults(),
            zone: Zone::none(),
        );

        self::assertSame("\x1F\x43\x68A\x1F\x44\x41B", $writer->vdt());
    }

    /**
     * Row 1 refuses a tall size: a tall character there, its top half on row 0, gets it on
     * the last row, from which LF wraps to row 1, without moving to row 1 first. The next one
     * at its side needs no more
     */
    public function testWritesATallCharacterOnRowOneFromTheLastRow(): void
    {
        $tall = Attributes::defaults()->withSize(CharacterSize::DoubleHeight);
        $writer = new Writer();
        $writer->glyph(new Position(row: 1, col: 5), bytes: 'A', attributes: $tall, zone: Zone::none());
        $writer->glyph(new Position(row: 1, col: 6), bytes: 'B', attributes: $tall, zone: Zone::none());

        $written = $writer->vdt();
        self::assertSame("\x1F\x58\x45\x1B\x4D\x0AAB", $written);
        $screen = Screen::of(new Vdt($written));
        self::assertSame(['AB', 'AB'], [trim($screen->line(0)), trim($screen->line(1))]);
        self::assertSame(2, $screen->cell(0, 5)?->attributes->height());
    }

    /**
     * A tall character on row 1 is written from the last row unless the cursor is already at
     * it with a tall size: not after a normal character, nor after a tall one elsewhere
     */
    public function testWritesATallCharacterOnRowOneFromTheLastRowUnlessTheCursorIsAtItWithItsSize(): void
    {
        $tall = Attributes::defaults()->withSize(CharacterSize::DoubleHeight);
        $writer = new Writer();
        $writer->glyph(
            new Position(row: 1, col: 4),
            bytes: 'a',
            attributes: Attributes::defaults(),
            zone: Zone::none(),
        );
        $writer->glyph(new Position(row: 1, col: 5), bytes: 'A', attributes: $tall, zone: Zone::none());
        $writer->glyph(new Position(row: 1, col: 10), bytes: 'B', attributes: $tall, zone: Zone::none());

        $written = $writer->vdt();
        self::assertSame("\x1F\x41\x44a\x1F\x58\x45\x1B\x4D\x0AA\x1F\x58\x4A\x1B\x4D\x0AB", $written);
        $screen = Screen::of(new Vdt($written));
        self::assertSame(['A    B', 'aA    B'], [trim($screen->line(0)), trim($screen->line(1))]);
        self::assertSame(2, $screen->cell(0, 10)?->attributes->height());
    }

    /**
     * The cursor stays where a CAN clears from, and goes home with a clear screen
     */
    public function testKnowsWhereTheCursorIsAfterAClearLineOrAClearScreen(): void
    {
        $writer = new Writer();
        $writer->clearLine(new Position(row: 3, col: 5), Attributes::defaults(), Zone::none(), delimiter: null);
        $writer->glyph(
            new Position(row: 3, col: 5),
            bytes: 'A',
            attributes: Attributes::defaults(),
            zone: Zone::none(),
        );
        $writer->clear();
        $writer->glyph(
            new Position(row: 1, col: 1),
            bytes: 'B',
            attributes: Attributes::defaults(),
            zone: Zone::none(),
        );

        self::assertSame("\x1F\x43\x45\x18A\x0CB", $writer->vdt());
    }

    /**
     * The character printed before the content is written with REP, a delimiter where its
     * zone attributes are sent just before it, and the next character goes past it
     */
    public function testWritesThePriorCharacterWithRepAndGoesPastIt(): void
    {
        $green = Zone::none()->withBackgroundWaiting(Color::Green)->delimited(Attributes::defaults());
        $writer = new Writer();
        $writer->priorCharacter(new Position(row: 2, col: 1), Attributes::defaults(), delimiter: null);
        $writer->priorCharacter(new Position(row: 2, col: 2), Attributes::defaults(), delimiter: $green);
        $writer->glyph(new Position(row: 2, col: 3), bytes: 'A', attributes: Attributes::defaults(), zone: $green);

        $written = $writer->vdt();
        self::assertSame("\x1F\x42\x41\x12\x41\x1B\x52\x12\x41A", $written);
        self::assertSame(Color::Green, Screen::of(new Vdt(' ' . $written))->cell(2, 3)?->attributes->background());
    }
}
