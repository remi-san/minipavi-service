<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Minitel;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Position::class)]
#[CoversClass(ScreenSize::class)]
final class PositionTest extends TestCase
{
    public function testIsACellOfTheScreenFromTheStatusRow(): void
    {
        self::assertSame([0, 1], [(new Position(0))->row, (new Position(0))->col]);
        self::assertSame([24, 40], [(new Position(24, 40))->row, (new Position(24, 40))->col]);
    }

    /**
     * @return iterable<string, array{int, int, string}>
     */
    public static function cellsOffTheScreen(): iterable
    {
        yield 'above the status row' => [-1, 1, 'Row -1 is off the screen (0 to 24)'];
        yield 'below the screen' => [25, 1, 'Row 25 is off the screen (0 to 24)'];
        yield 'left of the screen' => [1, 0, 'Column 0 is off the screen (1 to 40)'];
        yield 'right of the screen' => [1, 41, 'Column 41 is off the screen (1 to 40)'];
    }

    #[DataProvider('cellsOffTheScreen')]
    public function testACellOffTheScreenIsRefused(int $row, int $col, string $error): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage($error);

        new Position($row, $col);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function centeredWidths(): iterable
    {
        // Its width, then its first column
        yield 'as many columns on each side' => [10, 16];
        yield 'one more on the right' => [9, 16];
        yield 'one column' => [1, 20];
        yield 'as wide as the screen' => [40, 1];
        yield 'wider than the screen' => [45, 1];
    }

    #[DataProvider('centeredWidths')]
    public function testCenteredStartsWithAsManyColumnsOnItsLeftAsOnItsRight(int $width, int $col): void
    {
        $centered = Position::centered(row: 5, width: $width);

        self::assertSame([5, $col], [$centered->row, $centered->col]);
    }

    public function testEqualsTheSameCellOnly(): void
    {
        $position = new Position(5, 10);

        self::assertTrue($position->equals(new Position(5, 10)));
        self::assertFalse($position->equals(new Position(6, 10)));
        self::assertFalse($position->equals(new Position(5, 11)));
    }
}
