<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html;

use MiniPaviService\Client\Html\HtmlGlyph;
use MiniPaviService\Client\Html\HtmlRenderer;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Tests\Support\Http\HtmlScreens;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Double width and double height, as HtmlRenderer draws them: each cell shows its part of
 * the character, scaled from it
 */
#[CoversClass(HtmlRenderer::class)]
#[CoversClass(HtmlGlyph::class)]
final class HtmlRendererSizesTest extends TestCase
{
    public function testDoubleWidthShowsAHalfInEachOfItsColumns(): void
    {
        $html = HtmlScreens::render(Vdt::join(
            Vdt::position(new Position(row: 1)),
            new Vdt("\x1B\x4E"),
            Vdt::text('W'),
        ));

        // Each cell in its own column, as MiniPavi's emulator draws them: the character
        // twice as wide, each column showing its half
        self::assertSame((ScreenSize::ROWS + 1) * ScreenSize::COLS, substr_count($html, needle: '<span class="c'));
        self::assertStringContainsString(
            '<span class="c w2" style="color:#ffffff;background:#000000"><span class="g">W</span></span>'
            . '<span class="c w2 right" style="color:#ffffff;background:#000000"><span class="g">W</span></span>',
            $html,
        );
    }

    public function testDoubleWidthInTheLastColumnShowsItsLeftHalfOnly(): void
    {
        // As in MiniPavi's emulator: the row keeps its 40 columns, the next row is
        // where it was
        $html = HtmlScreens::render(new Vdt("\x1F\x41\x68\x1B\x4EW\x1F\x42\x41Z"));

        self::assertSame((ScreenSize::ROWS + 1) * ScreenSize::COLS, substr_count($html, needle: '<span class="c'));
        self::assertStringContainsString(
            '<span class="c w2" style="color:#ffffff;background:#000000"><span class="g">W</span></span>'
            . '<span class="c" style="color:#ffffff;background:#000000">Z</span>',
            $html,
        );
        self::assertStringNotContainsString('right', $html);
    }

    public function testDoubleHeightShowsItsTopHalfOnTheRowAbove(): void
    {
        // Row 1: a zone on blue; ESC M and x on row 2, column 3: its top half on blue, on
        // row 1, its bottom half on black, as in MiniPavi's emulator
        $html = HtmlScreens::render(new Vdt("\x1F\x41\x41\x1B\x54 \x18\x1F\x42\x43\x1B\x4Dx"));

        self::assertStringContainsString(
            '<span class="c h2" style="color:#ffffff;background:#0000ff"><span class="g">x</span></span>',
            $html,
        );
        self::assertStringContainsString(
            '<span class="c h2 bottom" style="color:#ffffff;background:#000000"><span class="g">x</span></span>',
            $html,
        );
    }

    public function testEachPartShowsTheCharacterScaledFromItsCell(): void
    {
        $style = (new HtmlRenderer())->style('http://services/Svc/fonts/Minitel.ttf');

        self::assertStringContainsString(
            '.c { position: relative; white-space: pre; text-align: center; overflow: hidden; }',
            $style,
        );
        self::assertStringContainsString('.w2 > .g { transform: scaleX(2); }', $style);
        self::assertStringContainsString('.h2 > .g { transform: scaleY(2); }', $style);
        self::assertStringContainsString('.w2.h2 > .g { transform: scale(2); }', $style);
        self::assertStringContainsString('.right > .g { left: calc(-1 * var(--w)); }', $style);
        self::assertStringContainsString('.bottom > .g { top: calc(-1 * var(--h)); }', $style);
    }

    public function testMosaicIsNeverDoubleHeight(): void
    {
        // ESC M then SO on row 2: the Minitel draws mosaic at normal size
        self::assertStringNotContainsString(' h2', HtmlScreens::render(new Vdt("\x1F\x42\x41\x1B\x4D\x0E\x7F")));
    }
}
