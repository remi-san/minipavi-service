<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Minitel;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Mask;
use MiniPaviService\Minitel\RawCharacter;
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
        $this->expectNotToPerformAssertions();

        (new Mask('*'))->checkPrefill('');
    }

    public function testShowsItsCharacterForEachOneTyped(): void
    {
        $mask = new Mask('*');

        // An accented letter is one character typed
        self::assertSame(['****', ''], [$mask->shown('café'), $mask->shown('')]);
    }
}
