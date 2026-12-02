<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Minitel;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\InputValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InputValues::class)]
final class InputValuesTest extends TestCase
{
    public function testNoneHasNoText(): void
    {
        self::assertSame([], InputValues::none()->texts());
        self::assertFalse(InputValues::none()->has('name'));
    }

    public function testLinesAreTheirTextsInOrderWithoutNames(): void
    {
        $values = InputValues::lines('first', 'second');

        self::assertSame(['first', 'second'], $values->texts());
        self::assertFalse($values->has('first'));
    }

    public function testLinesGivenByKeyAreInTheirOrder(): void
    {
        self::assertSame(['a', 'b'], InputValues::lines(...['x' => 'a', 'y' => 'b'])->texts());
    }

    public function testFieldsAreReadByName(): void
    {
        $values = InputValues::fields(['name' => 'Rémi', 'city' => 'Paris']);

        self::assertSame('Rémi', $values->get('name'));
        self::assertSame('Paris', $values->get('city'));
        self::assertTrue($values->has('city'));
        self::assertFalse($values->has('code'));
        self::assertSame(['Rémi', 'Paris'], $values->texts());
        self::assertSame(['name', 'city'], $values->names());
    }

    public function testNamesAreTexts(): void
    {
        // A name of digits, e.g. a form's field named "1", is an integer key of an array
        $byName = array_combine(['1', 'name'], ['a', 'b']);

        self::assertSame(['1', 'name'], InputValues::fields($byName)->names());
    }

    public function testLinesHaveNoNames(): void
    {
        self::assertSame([], InputValues::lines('a', 'b')->names());
        self::assertSame([], InputValues::none()->names());
    }

    public function testAnUnknownFieldIsAnError(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('No field "code" in the values (name, city)');

        InputValues::fields(['name' => 'Rémi', 'city' => 'Paris'])->get('code');
    }

    public function testLinesHaveNoField(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('No field "0" in the values (none)');

        InputValues::lines('a')->get('0');
    }
}
