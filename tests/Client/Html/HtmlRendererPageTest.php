<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html;

use MiniPaviService\Client\Html\HtmlGlyph;
use MiniPaviService\Client\Html\HtmlRenderer;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Tests\Support\HtmlScreens;
use MiniPaviService\Tests\Support\MemoryFiles;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The page HtmlRenderer draws a screen on: a cell for each cell of each row, the status row
 * apart, its style and font, and the elements placed over it
 */
#[CoversClass(HtmlRenderer::class)]
#[CoversClass(HtmlGlyph::class)]
final class HtmlRendererPageTest extends TestCase
{
    public function testDrawsEveryCellOfEveryRow(): void
    {
        $html = HtmlScreens::render(new Vdt());

        self::assertStringStartsWith('<div class="minitel">', $html);
        self::assertSame((ScreenSize::ROWS + 1) * ScreenSize::COLS, substr_count($html, needle: '<span class="c'));
        // Row 0, the status line, is set apart
        self::assertSame(ScreenSize::COLS, substr_count($html, needle: 'class="c status"'));
        self::assertStringNotContainsString('<script', $html);
    }

    public function testItsStyleEmbedsTheMinitelFont(): void
    {
        $html = (new HtmlRenderer(HtmlRenderer::MINITEL_FONT))->style();

        self::assertStringContainsString(
            '@font-face { font-family: Minitel; src: url(data:font/ttf;base64,'
            . base64_encode((string) file_get_contents(HtmlRenderer::MINITEL_FONT))
            . ') format("truetype"); }',
            $html,
        );
        self::assertStringContainsString('--font: var(--w)/var(--h) Minitel,', $html);
        self::assertStringContainsString('.minitel { font: var(--font);', $html);
    }

    public function testItsScreenHasAColumnPerColumnOfTheMinitel(): void
    {
        // A grid of COLS cells a row: render() writes COLS cells a row, which it wraps
        $style = (new HtmlRenderer(HtmlRenderer::MINITEL_FONT))->style();

        self::assertStringContainsString(
            'display: grid; grid-template-columns: repeat('
            . ScreenSize::COLS
            . ', var(--w)); grid-auto-rows: var(--h);',
            $style,
        );
    }

    public function testReadsTheFontThroughItsFileReader(): void
    {
        $html = (new HtmlRenderer('/fonts/font.ttf', new MemoryFiles(['/fonts/font.ttf' => 'FONT'])))->style();

        self::assertStringContainsString('src: url(data:font/ttf;base64,' . base64_encode('FONT') . ')', $html);
    }

    public function testMissingFontIsAnErrorOfItsStyleOnly(): void
    {
        $renderer = new HtmlRenderer('/missing.ttf');
        // The screen doesn't need it
        $renderer->render(Screen::of(new Vdt()));

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Font file not found: /missing.ttf');

        $renderer->style();
    }

    public function testPutsTheOverlayOverTheScreen(): void
    {
        self::assertStringEndsWith('<input class="field"></div>', (new HtmlRenderer(
            HtmlRenderer::MINITEL_FONT,
        ))->render(Screen::of(new Vdt()), overlay: '<input class="field">'));
    }

    public function testPlacesAnElementOverACellWithAllOfItsGeometry(): void
    {
        self::assertSame('position: absolute; left: calc(var(--pad) + 3*var(--w) - var(--w)); top: calc(var(--pad) + 2*var(--h));'
        . ' width: calc(4*var(--w)); height: var(--h); box-sizing: border-box; z-index: 2;', (new HtmlRenderer(
            HtmlRenderer::MINITEL_FONT,
        ))->place(new Position(row: 2, col: 3), length: 4));
    }

    public function testDrawsTheStatusLine(): void
    {
        $html = HtmlScreens::render(Vdt::line0('Bonjour'));

        self::assertStringContainsString(
            '<span class="c status" style="color:#ffffff;background:#000000">B</span>',
            $html,
        );
    }
}
