<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Page\Building;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Color;
use MiniPaviService\Page\Building\AttributeValues;
use MiniPaviService\Page\Building\PageXmlException;
use MiniPaviService\Tests\Support\Page\Rating;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AttributeValues::class)]
final class AttributeValuesTest extends TestCase
{
    public function testARequiredValueIsTrimmed(): void
    {
        self::assertSame('games', (new AttributeValues(['items' => ' games ']))->required('items'));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function missing(): iterable
    {
        yield 'absent' => [[]];
        yield 'empty' => [['items' => '']];
        yield 'blank' => [['items' => '  ']];
    }

    /**
     * @param array<string, string> $values
     */
    #[DataProvider('missing')]
    public function testARequiredValueMissingIsAnError(array $values): void
    {
        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('items is missing');

        (new AttributeValues($values))->required('items');
    }

    /**
     * For a service's element (ElementBuilder): an attribute given empty is given
     */
    public function testTellsWhetherAnAttributeIsGiven(): void
    {
        $values = new AttributeValues(['note' => '', 'count' => '2']);

        self::assertTrue($values->has('note'));
        self::assertTrue($values->has('count'));
        self::assertFalse($values->has('end'));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function numbers(): iterable
    {
        yield 'zero' => ['0', 0];
        yield 'digits' => ['12', 12];
        yield 'with spaces' => [' 7 ', 7];
        yield 'with leading zeros' => ['007', 7];
        yield 'zeros' => ['000', 0];
        yield 'the largest' => [(string) PHP_INT_MAX, PHP_INT_MAX];
        yield 'the largest, with leading zeros' => ['00' . PHP_INT_MAX, PHP_INT_MAX];
    }

    #[DataProvider('numbers')]
    public function testANumberIsItsValue(string $value, int $number): void
    {
        $values = new AttributeValues(['count' => $value]);

        self::assertSame($number, $values->optionalInt('count'));
        self::assertSame($number, $values->int('count', default: 3));
    }

    public function testANumberAbsentIsNoneOrItsDefault(): void
    {
        $values = new AttributeValues([]);

        self::assertNull($values->optionalInt('count'));
        self::assertSame(3, $values->int('count', default: 3));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidNumbers(): iterable
    {
        yield 'not a number' => ['a', 'count="a" is not a number'];
        yield 'a decimal' => ['1.5', 'count="1.5" is not a number'];
        yield 'empty' => ['', 'count="" is not a number'];
        yield 'negative' => ['-1', 'count="-1" must be a number from 0'];
        yield 'negative, with spaces' => [' -12 ', 'count="-12" must be a number from 0'];
        yield 'a minus sign alone' => ['-', 'count="-" is not a number'];
        yield 'a minus sign before letters' => ['-a', 'count="-a" is not a number'];
        yield 'a minus sign between digits' => ['1-2', 'count="1-2" is not a number'];
        // Not cast to the largest int, which the author didn't write
        yield 'past the largest' => ['9223372036854775808', 'count="9223372036854775808" is too large a number'];
        yield 'far past the largest' => ['99999999999999999999', 'count="99999999999999999999" is too large a number'];
    }

    #[DataProvider('invalidNumbers')]
    public function testAnInvalidNumberIsAnError(string $value, string $error): void
    {
        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage($error);

        (new AttributeValues(['count' => $value]))->optionalInt('count');
    }

    public function testAPositionIsAtRowAndCol(): void
    {
        $position = (new AttributeValues(['row' => '3', 'col' => '7']))->position();

        self::assertSame([3, 7], [$position->row, $position->col]);
    }

    public function testAPositionWithoutRowOrColIsAtItsDefaultRowAndTheFirstColumn(): void
    {
        $top = (new AttributeValues([]))->position();
        $input = (new AttributeValues(['col' => '5']))->position(defaultRow: 13);

        self::assertSame([1, 1], [$top->row, $top->col]);
        self::assertSame([13, 5], [$input->row, $input->col]);
    }

    public function testAPositionOffTheScreenIsAnError(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Column 41 is off the screen (1 to 40)');

        (new AttributeValues(['col' => '41']))->position();
    }

    public function testAnEnumIsTheCaseOfTheAttributesValue(): void
    {
        $values = new AttributeValues(['color' => 'blue']);

        self::assertSame(Color::Blue, $values->enum('color', ...Color::cases()));
        self::assertNull($values->enum('bg', ...Color::cases()));
    }

    public function testAnIntBackedEnumIsTheCaseOfTheAttributesNumber(): void
    {
        self::assertSame(Rating::Two, (new AttributeValues(['stars' => '2']))->enum('stars', ...Rating::cases()));
    }

    public function testAnEnumOtherThanTheCasesGivenIsAnErrorNamingThem(): void
    {
        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('unknown color "green" (red, blue)');

        (new AttributeValues(['color' => 'green']))->enum('color', Color::Red, Color::Blue);
    }

    public function testARequiredEnumIsTheCaseOfTheAttributesValue(): void
    {
        self::assertSame(Color::Blue, (new AttributeValues(['color' => 'blue']))->requiredEnum(
            'color',
            ...Color::cases(),
        ));
    }

    public function testARequiredEnumMissingIsAnErrorNamingTheCases(): void
    {
        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('color is missing (red, green, blue)');

        (new AttributeValues([]))->requiredEnum('color', Color::Red, Color::Green, Color::Blue);
    }

    public function testARequiredEnumOtherThanTheCasesGivenIsAnErrorNamingThem(): void
    {
        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('unknown color "green" (red, blue)');

        (new AttributeValues(['color' => 'green']))->requiredEnum('color', Color::Red, Color::Blue);
    }

    public function testAColorIsTheOneNamedByTheAttribute(): void
    {
        $values = new AttributeValues(['color' => 'blue', 'bg' => 'red']);

        self::assertSame(Color::Blue, $values->color('color'));
        self::assertSame(Color::Red, $values->optionalColor('bg'));
    }

    public function testAColorAbsentIsWhiteByDefault(): void
    {
        self::assertSame(Color::White, (new AttributeValues([]))->color('color'));
    }

    public function testAColorAbsentIsTheDefaultGiven(): void
    {
        self::assertSame(Color::Green, (new AttributeValues([]))->color('color', default: Color::Green));
    }

    public function testAnOptionalColorAbsentIsNone(): void
    {
        self::assertNull((new AttributeValues([]))->optionalColor('bg'));
    }

    /**
     * @return iterable<string, array{\Closure(AttributeValues): ?Color}>
     */
    public static function colorReads(): iterable
    {
        yield 'color' => [static fn(AttributeValues $values) => $values->color('color')];
        yield 'optional color' => [static fn(AttributeValues $values) => $values->optionalColor('color')];
    }

    /**
     * @param \Closure(AttributeValues): ?Color $read
     */
    #[DataProvider('colorReads')]
    public function testAnUnknownColorIsAnErrorNamingTheColors(\Closure $read): void
    {
        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('unknown color "pink" (black, red, green, yellow, blue, magenta, cyan, white)');

        $read(new AttributeValues(['color' => 'pink']));
    }
}
