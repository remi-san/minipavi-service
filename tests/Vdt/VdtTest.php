<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Tests\Support\Vdt\VdtFixtures;
use MiniPaviService\Vdt\G2;
use MiniPaviService\Vdt\Screen\Attribute\BackgroundColor;
use MiniPaviService\Vdt\Screen\Attribute\Blinking;
use MiniPaviService\Vdt\Screen\Attribute\CharacterSize;
use MiniPaviService\Vdt\Screen\Attribute\Inversion;
use MiniPaviService\Vdt\Screen\Attribute\TextColor;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;
use MiniPaviService\Vdt\Videotex;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Videotex content: text, repetitions, and joining contents
 */
#[CoversClass(G2::class)]
#[CoversClass(Vdt::class)]
#[CoversClass(Videotex::class)]
final class VdtTest extends TestCase
{
    public function testTextShowsItsAccents(): void
    {
        self::assertStringStartsWith('Déjà vu ', Screen::of(Vdt::text('Déjà vu'))->line(1));
        // Control characters can't slip in as text: a clear screen would erase the "a"
        self::assertStringStartsWith('a b ', Screen::of(Vdt::text("a\x0Cb"))->line(1));
    }

    /**
     * Uppercase letters keep their case: Ç is the Minitel's Ç, not ç. The Minitel has
     * no Î, which it would show as _ (as MiniPavi's emulator does): Î is shown as I
     */
    public function testTextShowsUppercaseLettersAsTheMinitelHasThem(): void
    {
        self::assertStringStartsWith('ÇA ç ILE île ', Screen::of(Vdt::text('ÇA ç ÎLE île'))->line(1));
        self::assertStringStartsWith('ÇA ç ILE île ', Screen::of(Vdt::line0('ÇA ç ÎLE île'))->line(0));
    }

    /**
     * The Minitel has no §, which MiniPaviCli::send() sends as ?: the screen shows the ?
     * the Minitel shows, not §
     */
    public function testTextShowsACharacterTheMinitelDoesntHaveAsTheMinitelDoes(): void
    {
        self::assertStringStartsWith('? 1 ', Screen::of(Vdt::text('§ 1'))->line(1));
    }

    /**
     * Typographic characters the Minitel doesn't have are shown as the closest ASCII,
     * € as EUR
     */
    public function testTextShowsTypographicCharactersAsTheirClosestAscii(): void
    {
        self::assertStringStartsWith(
            '"a" "b" c-d-e... 5EUR \'c\' "d" ',
            Screen::of(Vdt::text('«a» “b” c–d—e… 5€ ‘c’ „d“'))->line(1),
        );
        // The narrow no-break space (a French thousands separator, and before ; : ! ?) as a
        // space, as the no-break space is
        self::assertStringStartsWith('1 000 EUR ! ', Screen::of(Vdt::text("1\u{202F}000\u{A0}€\u{202F}!"))->line(1));
    }

    /**
     * Any other character the Minitel doesn't have is shown as one ?, whatever its length
     * in UTF-8, as are bytes that aren't UTF-8
     *
     * @return iterable<string, array{string, string}> the text, then what the screen shows
     */
    public static function charactersTheMinitelDoesntHave(): iterable
    {
        yield 'two bytes' => ['Łódź čas', '?od? ?as'];
        yield 'three bytes' => ['a✓b', 'a?b'];
        yield 'four bytes' => ['a😀b', 'a?b'];
        yield 'not UTF-8' => ["a\xFFb\xC3", 'a?b?'];
        // A byte that isn't UTF-8 after a character leaves the character as it is
        yield 'not UTF-8, after a character the Minitel has' => ["\xC3\xA9\x80x", 'é?x'];
        yield 'not UTF-8, after a character shown as another' => ["\xC3\xBC\x80x", 'u?x'];
        yield 'not UTF-8, after a character it doesn\'t have' => ["\xC5\x81\xA9x", '??x'];
    }

    /**
     * The screen shows what the Minitel shows with the bytes sent: MiniPaviCli::send() sends
     * them in 7 bits, each byte left out of 7 bits as ?, which leaves Vdt's text as it is
     */
    #[DataProvider('charactersTheMinitelDoesntHave')]
    public function testTextShowsACharacterTheMinitelDoesntHaveAsOneQuestionMark(string $text, string $shown): void
    {
        $bytes = Vdt::text($text)->toString();
        $sent = mb_convert_encoding($bytes, to_encoding: '7bit');

        self::assertSame($bytes, $sent);
        self::assertStringStartsWith($shown . ' ', Screen::of(Vdt::text($text))->line(1));
    }

    public function testJoinsContents(): void
    {
        $a = new Vdt("\x0C");

        self::assertSame("\x0Cab", Vdt::join($a, Vdt::text('a'), Vdt::text('b'))->toString());
        self::assertSame("\x0Cab", $a->append(Vdt::text('a'), Vdt::text('b'))->toString());
        // Immutable
        self::assertSame("\x0C", $a->toString());
    }

    public function testAttributesApplyToTheTextAfterThemInTheirOrder(): void
    {
        $vdt = Vdt::position(new Position(row: 3))->append(
            Vdt::attributes(CharacterSize::DoubleWidth, Inversion::Inverse, Blinking::Blink, CharacterSize::Normal),
            Vdt::attributes(new TextColor(Color::Red)),
            Vdt::text('a'),
        );

        $cell = Screen::of($vdt)->cell(3, 1);

        self::assertNotNull($cell);
        self::assertSame('a', $cell->text());
        // The last size set wins: the sizes were set in the order given
        self::assertFalse($cell->attributes->isDoubleWidth());
        self::assertTrue($cell->attributes->isInverse());
        self::assertTrue($cell->attributes->isBlinking());
        self::assertSame(Color::Red, $cell->attributes->foreground());
        self::assertTrue(Vdt::attributes()->isEmpty());
    }

    public function testBackgroundColorAppliesFromTheNextDelimiter(): void
    {
        $vdt = Vdt::position(new Position(row: 3))->append(
            Vdt::attributes(new BackgroundColor(Color::Blue)),
            Vdt::text('a b'),
        );

        $screen = Screen::of($vdt);

        self::assertSame(Color::Black, $screen->cell(3, 1)?->attributes->background());
        self::assertSame(Color::Blue, $screen->cell(3, 2)?->attributes->background());
        self::assertSame(Color::Blue, $screen->cell(3, 3)?->attributes->background());
    }

    public function testAnOptionalAttributeIsSetWhenGivenAndNothingIsWrittenForNone(): void
    {
        $vdt = Vdt::position(new Position(row: 3))->append(Vdt::attributeIfAny(Inversion::Inverse), Vdt::text('a'));

        self::assertTrue(Screen::of($vdt)->cell(3, 1)?->attributes->isInverse());
        self::assertTrue(Vdt::attributeIfAny(null)->isEmpty());
    }

    public function testClearLineClearsTheRowFromTheCursor(): void
    {
        $before = Vdt::position(new Position(row: 3))->append(Vdt::text('Before'));

        $screen = Screen::of($before->append(Vdt::position(new Position(row: 3, col: 3)), Vdt::clearLine()));

        self::assertSame('Be', rtrim($screen->line(3)));
    }

    public function testClearScreenClearsTheStatusRowToo(): void
    {
        $before = Vdt::line0('Status')->append(Vdt::position(new Position(row: 3)), Vdt::text('Before'));

        $screen = Screen::of($before->append(Vdt::clearScreen(), Vdt::text('After')));

        self::assertSame('', trim($screen->line(0)));
        self::assertSame('', trim($screen->line(3)));
        // Drawing from row 1, column 1
        self::assertStringStartsWith('After', $screen->line(1));
        // Row 0 cleared with 40 spaces (FF doesn't clear it): a space, then a space and REP 38
        // more; then the screen cleared from row 1, and the cursor turned off
        self::assertSame("\x1F\x40\x41" . '  ' . "\x12\x66\x1F\x41\x41\x0C\x14", Vdt::clearScreen()->toString());
    }

    public function testLine0ShowsItsTextAloneOnTheStatusRowThenLeavesIt(): void
    {
        $full = Vdt::position(new Position(row: 0))->append(Vdt::text(str_repeat('X', times: 40)));

        $screen = Screen::of($full->append(Vdt::line0('Hi')));

        self::assertSame('Hi' . str_repeat(' ', times: 38), $screen->line(0));
        // At row 0, column 1, the text not blinking, the rest of the row cleared, then down to
        // row 1
        self::assertSame("\x1F\x40\x41Hi\x1B\x49\x18\x0A", Vdt::line0('Hi')->toString());
    }

    public function testEmptyContentIsNothing(): void
    {
        self::assertTrue((new Vdt())->isEmpty());
        self::assertTrue(Vdt::join()->isEmpty());
        self::assertFalse(Vdt::text(' ')->isEmpty());
    }

    public function testGivesBackItsBytesAsTheyAre(): void
    {
        $vdt = (string) file_get_contents(VdtFixtures::FOLDER . '/background.vdt');

        self::assertSame($vdt, (new Vdt($vdt))->toString());
        // Equal by its bytes, drawn or not
        $drawn = new Vdt("\x1F\x41\x41Hi");
        Screen::of($drawn);
        self::assertEquals(new Vdt("\x1F\x41\x41Hi"), $drawn);
    }

    public function testTakesEvery7BitByte(): void
    {
        $bytes = implode('', array_map(\chr(...), range(0x00, end: 0x7F)));

        self::assertSame($bytes, (new Vdt($bytes))->toString());
    }

    /**
     * Bytes from 0x80, which the gateway's client (MiniPaviCli::send()) would send as "?": the
     * Minitel would show something else than the screen drawn here
     *
     * @return iterable<string, array{string, string}>
     */
    public static function bytesOver7Bits(): iterable
    {
        yield 'the first 8-bit byte' => ["\x80", '0x80 at offset 0'];
        yield 'the last' => ["\xFF", '0xFF at offset 0'];
        // The first one: a Latin-1 "AÁBé"
        yield 'among 7-bit bytes' => ["A\xC1B\xE9", '0xC1 at offset 1'];
        // A 7-bit byte with its parity bit set
        yield 'with a parity bit' => ["\x1F\x41\xC1", '0xC1 at offset 2'];
    }

    #[DataProvider('bytesOver7Bits')]
    public function testRefusesABytePast7Bits(string $bytes, string $byte): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage("Videotex is sent in 7 bits: {$byte}, which the gateway would send as ?");

        new Vdt($bytes);
    }

    /**
     * Raw Videotex too: a character of text is repeated with repeatedText()
     */
    public function testRefusesToRepeatACharacterPast7Bits(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            'Videotex is sent in 7 bits: 0xC3 at offset 0, which the gateway would send as ?',
        );

        Vdt::repeat('é', count: 3);
    }

    /**
     * A REP counts 63 more at most (0x7F): beyond, the count is no longer a 7-bit byte, which
     * the gateway's client (MiniPaviCli::send()) turns into "?", so the character would be shown
     * once. More repetitions follow.
     */
    public function testRepeatsACharacterAsManyTimesAsAsked(): void
    {
        foreach ([1, 40, 64, 65, 100, 128, 129] as $count) {
            $vdt = Vdt::repeat('-', $count);

            self::assertSame(0, preg_match('/[\x80-\xFF]/', $vdt->toString()), "{$count} times: 7-bit");
            self::assertSame(
                str_repeat('-', $count),
                str_replace(["\n", ' '], replace: '', subject: Screen::of($vdt)->text()),
                "{$count} times",
            );
        }
        // The character alone: no REP when there is nothing more to repeat
        self::assertSame('-', Vdt::repeat('-', count: 1)->toString());
        // The character and 63 more, in one REP
        self::assertSame("-\x12\x7F", Vdt::repeat('-', count: 64)->toString());
        // The character, 63 more, then 1 more
        self::assertSame("-\x12\x7F\x12\x41", Vdt::repeat('-', count: 65)->toString());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function countsBelowOne(): iterable
    {
        yield 'none' => [0];
        yield 'negative' => [-1];
    }

    #[DataProvider('countsBelowOne')]
    public function testRefusesToRepeatACharacterLessThanOnce(int $count): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage("A character is repeated once at least, got {$count}");

        Vdt::repeat('-', $count);
    }

    public function testTheLengthOfTextIsTheCellsItIsShownIn(): void
    {
        self::assertSame(1, Vdt::textLength('é'));
        self::assertSame(2, Vdt::textLength('ab'));
        self::assertSame(2, Vdt::textLength('ß'));
        self::assertSame(3, Vdt::textLength('…'));
    }

    public function testRepeatsACharacterOfTextEncodedAsText(): void
    {
        // The G2 character once, then REP: the Minitel repeats the character it showed
        self::assertSame("\x19\x42\x65\x12\x42", Vdt::repeatedText('é', count: 3)->toString());
        self::assertSame("\x19\x23", Vdt::repeatedText('£', count: 1)->toString());
        self::assertSame("-\x12\x7F\x12\x41", Vdt::repeatedText('-', count: 65)->toString());
        self::assertSame('ééé', rtrim(Screen::of(Vdt::repeatedText('é', count: 3))->line(1)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notOneCell(): iterable
    {
        yield 'none' => [''];
        yield 'two characters' => ['ab'];
        yield 'shown as two' => ['ß'];
        yield 'shown as three' => ['…'];
    }

    #[DataProvider('notOneCell')]
    public function testRefusesToRepeatTextNotShownInOneCell(string $text): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage("A character repeated is one shown in one cell, got '{$text}'");

        Vdt::repeatedText($text, count: 2);
    }

    public function testRefusesToRepeatTextLessThanOnce(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('A character is repeated once at least, got 0');

        Vdt::repeatedText('é', count: 0);
    }

    public function testDoubleWidthTakesTwoColumnsInTextButNotInMosaic(): void
    {
        $text = Screen::of(new Vdt("\x1F\x41\x41\x1B\x4EAB"));
        $mosaic = Screen::of(new Vdt("\x1F\x41\x41\x0E\x1B\x4E\x21\x22"));

        self::assertSame(['A', 'A', 'B', 'B'], array_map(static fn(int $col) => $text->cell(1, $col)?->bytes, [
            1,
            2,
            3,
            4,
        ]));
        self::assertSame(
            ["\x21", "\x22", null],
            array_map(static fn(int $col) => $mosaic->cell(1, $col)?->bytes, [1, 2, 3]),
        );
    }
}
