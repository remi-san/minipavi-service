<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Minitel;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Color;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Color::class)]
final class ColorTest extends TestCase
{
    public function testHasTheIndexesOfVideotex(): void
    {
        self::assertSame([0, 1, 2, 3, 4, 5, 6, 7], array_map(static fn(Color $color) => $color->index(), [
            Color::Black,
            Color::Red,
            Color::Green,
            Color::Yellow,
            Color::Blue,
            Color::Magenta,
            Color::Cyan,
            Color::White,
        ]));
    }

    public function testEachColorIsItsIndex(): void
    {
        foreach (Color::cases() as $color) {
            self::assertSame($color, Color::fromIndex($color->index()));
        }
    }

    public function testEachColorIsTriedFromItsIndex(): void
    {
        foreach (Color::cases() as $color) {
            self::assertSame($color, Color::tryFromIndex($color->index()));
        }
    }

    public function testNoColorIsTriedFromAnotherIndex(): void
    {
        self::assertNull(Color::tryFromIndex(-1));
        self::assertNull(Color::tryFromIndex(8));
    }

    public function testAnotherIndexIsAnInvalidValue(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('No color of index 8');

        Color::fromIndex(8);
    }
}
