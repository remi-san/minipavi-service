<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html;

use MiniPaviService\Client\Html\HtmlField;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\InputDisplay;
use MiniPaviService\Minitel\Mask;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(HtmlField::class)]
final class HtmlFieldTest extends TestCase
{
    public function testIsEmptyAndNotMaskedByDefault(): void
    {
        $field = new HtmlField(new Span(new Position(2), length: 5));

        self::assertSame(['', null, false], [$field->text, $field->mask, $field->isMasked()]);
        self::assertTrue((new HtmlField(new Span(new Position(2), length: 5), mask: new Mask('*')))->isMasked());
    }

    public function testItsEmptyCellsShowTheCharacterOfAnInputByDefault(): void
    {
        self::assertSame(
            (new InputDisplay())->spaceChar,
            (new HtmlField(new Span(new Position(2), length: 5)))->spaceChar,
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notOneCharacter(): iterable
    {
        // Its drawing would repeat whatever character the Minitel showed last
        yield 'none' => [''];
        yield 'two' => ['-='];
        // The gateway writes it as it is, not encoded (G2) as text is
        yield 'accented' => ['é'];
        // Posted back by the browser: nothing to write to the Minitel
        yield 'control' => ["\x1B"];
    }

    #[DataProvider('notOneCharacter')]
    public function testItsEmptyCellsShowOneCharacterFromSpaceToTilde(string $character): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            "The empty cells of a field show one character from space to ~ (U+0020 to U+007E), not \"{$character}\"",
        );

        new HtmlField(new Span(new Position(2), length: 5), spaceChar: $character);
    }

    public function testTakesASpaceForItsEmptyCells(): void
    {
        self::assertSame(' ', (new HtmlField(new Span(new Position(2), length: 5), spaceChar: ' '))->spaceChar);
    }
}
