<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Vdt\DrawingLimit;
use MiniPaviService\Vdt\Playing\CellCounter;
use MiniPaviService\Vdt\Playing\ClearedSpaces;
use MiniPaviService\Vdt\Playing\StandInSpace;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DrawingLimit::class)]
#[CoversClass(CellCounter::class)]
#[CoversClass(StandInSpace::class)]
#[CoversClass(ClearedSpaces::class)]
final class DrawingLimitTest extends TestCase
{
    /**
     * Content drawing 3 cells, and the same drawing one more
     *
     * @return iterable<string, array{string, string}>
     */
    public static function drawings(): iterable
    {
        yield 'characters' => ['ABC', 'ABCD'];
        yield 'a repetition (REP), each character it draws' => ["A\x12\x42", "A\x12\x43"];
        // REP first: the character printed before the content, drawn again
        yield 'the character printed before, drawn again' => ["\x12\x43", "\x12\x44"];
        // A space with a background colour, in a text zone: a delimiter
        yield 'a delimiter' => ["AB\x1BQ ", "ABC\x1BQ "];
        // From column 38 or 37 to the last, 40: the spaces it draws
        yield 'a clear line (CAN), each space it draws' => ["\x1F\x41\x66\x18", "\x1F\x41\x65\x18"];
        yield 'a clear line (CAN) starting a zone' => ["\x1F\x41\x66\x1BQ\x18", "\x1F\x41\x65\x1BQ\x18"];
    }

    #[DataProvider('drawings')]
    public function testContentDrawingUpToTheLimitIsKept(string $within): void
    {
        $vdt = new Vdt($within);

        self::assertSame($vdt, (new DrawingLimit(maxCells: 3))->check($vdt));
    }

    #[DataProvider('drawings')]
    public function testContentDrawingMoreIsRefused(string $within, string $over): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Videotex drawing over 3 cells');

        (new DrawingLimit(maxCells: 3))->check(new Vdt($over));
    }

    public function testWhatDrawsNoCellIsNotCounted(): void
    {
        // Clear screens, moves, attributes, bytes sent as they are (cursor on): none drawn
        $vdt = new Vdt("\x0C\x0C\x1F\x41\x41\x0A\x08\x1BA\x11\x0CABC");

        self::assertSame($vdt, (new DrawingLimit(maxCells: 3))->check($vdt));
    }

    public function testScrollingIsNotCounted(): void
    {
        // Roll mode, ABC on row 24, then LF and VT from row 1: the screen scrolls, moving the
        // cells drawn, drawing none
        $vdt = new Vdt("\x1B\x3A\x69\x43\x1F\x58\x41ABC\x0A\x0A\x1F\x41\x41\x0B");

        self::assertSame($vdt, (new DrawingLimit(maxCells: 3))->check($vdt));
    }
}
