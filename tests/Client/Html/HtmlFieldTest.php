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

    public function testRefusesNoCharacterForItsEmptyCells(): void
    {
        // Its drawing would repeat whatever character the Minitel showed last
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('A field shows one character at least in its empty cells, not none');

        new HtmlField(new Span(new Position(2), length: 5), spaceChar: '');
    }

    public function testTakesASpaceForItsEmptyCells(): void
    {
        self::assertSame(' ', (new HtmlField(new Span(new Position(2), length: 5), spaceChar: ' '))->spaceChar);
    }
}
