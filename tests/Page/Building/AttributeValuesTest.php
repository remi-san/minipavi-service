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
