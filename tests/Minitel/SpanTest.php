<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Minitel;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Span::class)]
final class SpanTest extends TestCase
{
    public function testGoesToTheEndOfTheRowByDefault(): void
    {
        self::assertSame(31, (new Span(new Position(5, col: 10)))->length);
        self::assertSame(40, (new Span(new Position(0)))->length);
    }

    public function testCanEndOnTheLastColumn(): void
    {
        self::assertSame(6, (new Span(new Position(1, col: 35), length: 6))->length);
        self::assertSame(1, (new Span(new Position(1, col: 40), length: 1))->length);
    }

    public function testLastColumnIsThatOfItsLastCell(): void
    {
        self::assertSame(40, (new Span(new Position(1, col: 35), length: 6))->lastColumn());
        self::assertSame(12, (new Span(new Position(1, col: 12), length: 1))->lastColumn());
    }

    public function testCutsATextToItsCells(): void
    {
        $span = new Span(new Position(1, col: 10), length: 4);

        self::assertSame('abcd', $span->cut('abcdef'));
        self::assertSame('abcd', $span->cut('abcd'));
        self::assertSame('ab', $span->cut('ab'));
        self::assertSame('', $span->cut(''));
    }

    public function testCutsATextInCharactersNotBytes(): void
    {
        // As the gateway counts what is typed: é is one character, two bytes in UTF-8
        self::assertSame('éàçô', (new Span(new Position(1, col: 10), length: 4))->cut('éàçôù'));
    }

    /**
     * @return iterable<string, array{\Closure(): mixed, string}>
     */
    public static function offTheScreen(): iterable
    {
        yield 'row before the status line' => [static fn() => new Position(-1), 'Row -1 is off the screen (0 to 24)'];
        yield 'row after the last' => [static fn() => new Position(25), 'Row 25 is off the screen (0 to 24)'];
        yield 'column 0' => [static fn() => new Position(1, col: 0), 'Column 0 is off the screen (1 to 40)'];
        yield 'column after the last' => [
            static fn() => new Position(1, col: 41),
            'Column 41 is off the screen (1 to 40)',
        ];
        yield 'past the last column' => [
            static fn() => new Span(new Position(1, col: 35), length: 7),
            'Length 7 from column 35 goes past column 40',
        ];
        yield 'empty' => [
            static fn() => new Span(new Position(1), length: 0),
            'Length 0 from column 1 goes past column 40',
        ];
    }

    /**
     * @param \Closure(): mixed $build
     */
    #[DataProvider('offTheScreen')]
    public function testCannotBeOffTheScreen(\Closure $build, string $message): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage($message);

        $build();
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function overlapping(): iterable
    {
        // The first span: row 5, columns 10 to 19
        yield 'ending on its first column' => [5, 6];
        yield 'starting on its last column' => [19, 5];
        yield 'inside it' => [12, 2];
        yield 'over it' => [9, 12];
        yield 'the same' => [10, 10];
    }

    #[DataProvider('overlapping')]
    public function testOverlapsASpanSharingACell(int $col, int $length): void
    {
        $first = new Span(new Position(5, 10), 10);
        $second = new Span(new Position(5, $col), $length);

        self::assertTrue($first->overlaps($second));
        self::assertTrue($second->overlaps($first));
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function besides(): iterable
    {
        // The first span: row 5, columns 10 to 19
        yield 'just before it' => [5, 5, 5];
        yield 'just after it' => [5, 20, 5];
        yield 'on the row before' => [4, 10, 10];
        yield 'on the row after' => [6, 10, 10];
    }

    #[DataProvider('besides')]
    public function testDoesntOverlapASpanSharingNoCell(int $row, int $col, int $length): void
    {
        $first = new Span(new Position(5, 10), 10);
        $second = new Span(new Position($row, $col), $length);

        self::assertFalse($first->overlaps($second));
        self::assertFalse($second->overlaps($first));
    }
}
