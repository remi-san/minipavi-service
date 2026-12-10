<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Minitel;

use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Mask;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\RawCharacter;
use MiniPaviService\Minitel\Span;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Mask::class)]
#[CoversClass(RawCharacter::class)]
final class MaskTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function characters(): iterable
    {
        yield 'star' => ['*'];
        yield 'space, the first' => [' '];
        yield 'tilde, the last' => ['~'];
        yield 'letter' => ['x'];
    }

    #[DataProvider('characters')]
    public function testIsAPrintableAsciiCharacter(string $character): void
    {
        self::assertSame($character, (new Mask($character))->character);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notOneCharacter(): iterable
    {
        yield 'none' => [''];
        yield 'two' => ['**'];
        // Sent to the Minitel as it is, once per character typed: not a G2 or UTF-8 character
        yield 'accented' => ['é'];
        yield 'control, below space' => ["\x1F"];
        yield 'DEL, past tilde' => ["\x7F"];
        yield 'followed by a new line' => ["*\n"];
    }

    #[DataProvider('notOneCharacter')]
    public function testIsOneCharacterFromSpaceToTilde(string $character): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            "A mask is one character from space to ~ (U+0020 to U+007E), not \"{$character}\"",
        );

        new Mask($character);
    }

    public function testRefusesATextToPrefill(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            "A masked field isn't prefilled: the gateway would show its prefill as it is, not masked",
        );

        (new Mask('*'))->checkPrefill('secret');
    }

    public function testAcceptsNoTextToPrefill(): void
    {
        $field = new InputField(new Span(new Position(5, 1), 10), mask: new Mask('*'));

        // The command reading its field, as the gateway is sent it
        self::assertSame([''], (new InputCommand($field, InputValues::lines('')))->prefill->texts());
    }

    public function testShowsItsCharacterForEachOneTyped(): void
    {
        $mask = new Mask('*');

        // An accented letter is one character typed
        self::assertSame(['****', ''], [$mask->shown('café'), $mask->shown('')]);
    }
}
