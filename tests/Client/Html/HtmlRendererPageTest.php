<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html;

use MiniPaviService\Client\Html\HtmlGlyph;
use MiniPaviService\Client\Html\HtmlRenderer;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Tests\Support\Http\HtmlScreens;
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

    public function testItsStyleLoadsTheFontFromTheUrlGiven(): void
    {
        $html = (new HtmlRenderer())->style('http://services/Svc/fonts/Minitel.ttf');

        self::assertStringContainsString(
            '@font-face { font-family: Minitel; src: url("http://services/Svc/fonts/Minitel.ttf") format("truetype"); }',
            $html,
        );
        self::assertStringContainsString('--font: var(--w)/var(--h) Minitel,', $html);
        self::assertStringContainsString('.minitel { font: var(--font);', $html);
    }

    public function testItsScreenHasAColumnPerColumnOfTheMinitel(): void
    {
        // A grid of COLS cells a row: render() writes COLS cells a row, which it wraps
        $style = (new HtmlRenderer())->style('http://services/Svc/fonts/Minitel.ttf');

        self::assertStringContainsString(
            'display: grid; grid-template-columns: repeat('
            . ScreenSize::COLS
            . ', var(--w)); grid-auto-rows: var(--h);',
            $style,
        );
    }

    public function testTheFontsUrlCantEndItsStringNorTheStyle(): void
    {
        // E.g. from the request's Host: what could end the CSS string or the <style> escaped
        // (CSS, as HTML isn't decoded in a <style>), a URL's characters as they are
        $html = (new HtmlRenderer())->style("http://a\"b\\c</style> d\né/f-1.2_~:?#[]@!$&'()*+,;=%20");

        self::assertStringStartsWith(
            '@font-face { font-family: Minitel; src: url("http://a\22 b\5c c\3c /style\3e \20 d\a \c3 \a9 /f-1.2_~:?#[]@!$&\'()*+,;=%20") format("truetype"); }',
            $html,
        );
    }

    public function testPutsTheOverlayOverTheScreen(): void
    {
        self::assertStringEndsWith('<input class="field"></div>', (new HtmlRenderer())->render(
            Screen::of(new Vdt()),
            overlay: '<input class="field">',
        ));
    }

    public function testPlacesAnElementOverACellWithAllOfItsGeometry(): void
    {
        self::assertSame('position: absolute; left: calc(var(--pad) + 3*var(--w) - var(--w)); top: calc(var(--pad) + 2*var(--h));'
        . ' width: calc(4*var(--w)); height: var(--h); box-sizing: border-box; z-index: 2;', (new HtmlRenderer())->place(
            new Position(row: 2, col: 3),
            length: 4,
        ));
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
