<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Minitel;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Mask;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InputField::class)]
final class InputFieldTest extends TestCase
{
    public function testIsAMessageWithSeveralLines(): void
    {
        self::assertFalse((new InputField(new Span(new Position(5, 1), 10)))->isMessage());
        self::assertTrue((new InputField(new Span(new Position(5, 1), 40), lines: 2))->isMessage());
    }

    public function testIsNotMaskedByDefault(): void
    {
        self::assertNull((new InputField(new Span(new Position(5, 1), 10)))->mask);
    }

    public function testATextFieldCanBeMasked(): void
    {
        $mask = new Mask('*');

        self::assertSame($mask, (new InputField(new Span(new Position(5, 1), 10), mask: $mask))->mask);
    }

    public function testAMessageCantBeMasked(): void
    {
        // The gateway shows what is typed in a message (InputMsg) as it is
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('A masked input field is one line (lines="1"), not 2');

        new InputField(new Span(new Position(5, 1), 10), lines: 2, mask: new Mask('*'));
    }

    public function testAMaskedFieldIsntPrefilled(): void
    {
        $field = new InputField(new Span(new Position(5, 1), 10), mask: new Mask('*'));

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage("A masked field isn't prefilled");

        $field->checkPrefill(InputValues::lines('secret'));
    }

    public function testAMaskedFieldCanBePrefilledWithNothing(): void
    {
        $this->expectNotToPerformAssertions();

        $field = new InputField(new Span(new Position(5, 1), 10), mask: new Mask('*'));
        $field->checkPrefill(InputValues::none());
        $field->checkPrefill(InputValues::lines(''));
    }

    public function testAFieldThatIsntMaskedCanBePrefilled(): void
    {
        $this->expectNotToPerformAssertions();

        (new InputField(new Span(new Position(5, 1), 10), lines: 2))->checkPrefill(InputValues::lines('a', 'b'));
    }
}
