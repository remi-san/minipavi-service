<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt\Screen;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Vdt\Screen\Attribute\TextColor;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The cells of a span made blank (Screen::blanked()), e.g. under a field of HtmlClient's page
 */
#[CoversClass(Screen::class)]
final class BlankedTest extends TestCase
{
    public function testTheCellsOfTheSpanAreSpacesInTheirAttributes(): void
    {
        $screen = Screen::of(Vdt::join(
            Vdt::position(new Position(2, 1)),
            Vdt::attributes(new TextColor(Color::Red)),
            Vdt::text('ABCDEF'),
            Vdt::position(new Position(3, 1)),
            Vdt::text('GHIJ'),
        ));

        $blanked = $screen->blanked(new Span(new Position(2, 2), 3));

        self::assertSame('A   EF', rtrim($blanked->line(2)));
        // Only that row: the next one as it was
        self::assertSame('GHIJ', rtrim($blanked->line(3)));
        $before = $screen->cell(2, 3);
        $after = $blanked->cell(2, 3);
        self::assertNotNull($before);
        self::assertNotNull($after);
        self::assertSame(' ', $after->bytes);
        self::assertEquals($before->attributes, $after->attributes);
        self::assertEquals($before->part, $after->part);
        // The screen it was made from stays as it was
        self::assertSame('ABCDEF', rtrim($screen->line(2)));
    }

    public function testAnEmptyCellStaysEmptyAndTheOthersAreBlank(): void
    {
        $screen = Screen::of(Vdt::position(new Position(2, 4))->append(Vdt::text('XY')));

        $blanked = $screen->blanked(new Span(new Position(2, 2), 4));

        self::assertNull($blanked->cell(2, 2));
        self::assertSame(' ', $blanked->cell(2, 4)?->bytes);
        self::assertSame(' ', $blanked->cell(2, 5)?->bytes);
    }
}
