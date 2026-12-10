<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Minitel;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\InputDisplay;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(InputDisplay::class)]
final class InputDisplayTest extends TestCase
{
    public function testShowsTheCursorAndADotInTheEmptyCellsByDefault(): void
    {
        $display = new InputDisplay();

        self::assertSame([true, '.'], [$display->cursor, $display->spaceChar]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function characters(): iterable
    {
        yield 'space, the first' => [' '];
        yield 'tilde, the last' => ['~'];
        yield 'underscore' => ['_'];
    }

    #[DataProvider('characters')]
    public function testTheEmptyCellsShowAPrintableAsciiCharacter(string $character): void
    {
        self::assertSame($character, (new InputDisplay(spaceChar: $character))->spaceChar);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notOneCharacter(): iterable
    {
        // Blank cells are a space: none would leave the gateway's own default, a space for a
        // field but a dot for a form
        yield 'none' => [''];
        // The gateway would keep the first one only
        yield 'two' => ['-='];
        // The gateway writes it to the Minitel as it is, not encoded (G2) as text is: an
        // accented character would show wrong
        yield 'accented' => ['é'];
        yield 'control, below space' => ["\x1B"];
        yield 'DEL, past tilde' => ["\x7F"];
    }

    #[DataProvider('notOneCharacter')]
    public function testTheEmptyCellsShowOneCharacterFromSpaceToTilde(string $character): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            "The empty cells of a field show one character from space to ~ (U+0020 to U+007E), not \"{$character}\"",
        );

        new InputDisplay(spaceChar: $character);
    }

    public function testChecksACharacterForTheEmptyCellsOfAFieldBuiltElsewhere(): void
    {
        // As HtmlField does with one the browser posts back
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            'The empty cells of a field show one character from space to ~ (U+0020 to U+007E), not "é"',
        );

        InputDisplay::checkSpaceChar('é');
    }
}
