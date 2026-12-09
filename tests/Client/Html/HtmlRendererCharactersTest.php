<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html;

use MiniPaviService\Client\Html\HtmlGlyph;
use MiniPaviService\Client\Html\HtmlRenderer;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Tests\Support\Http\HtmlScreens;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The characters HtmlRenderer draws as MiniPavi's emulator does, which the Minitel font
 * doesn't have: G2 characters, mosaic pixels, full blocks and the G0 lines
 */
#[CoversClass(HtmlRenderer::class)]
#[CoversClass(HtmlGlyph::class)]
final class HtmlRendererCharactersTest extends TestCase
{
    public function testDrawsAG2CharacterTheMinitelDoesntHaveAsItDoes(): void
    {
        // A diaeresis and u, which the Minitel shows as _
        $html = HtmlScreens::render(Vdt::join(Vdt::position(new Position(row: 1)), new Vdt("\x19\x48u")));

        self::assertStringContainsString('style="color:#ffffff;background:#000000">_</span>', $html);
    }

    public function testDrawsMosaicPixels(): void
    {
        // 0x21: the top left pixel; 0x7F: all six
        self::assertSame(
            HtmlScreens::screenWith(
                '<span class="c" style="color:#ffffff;background:#000000"><span class="m">'
                . '<i class="on"></i><i></i><i></i><i></i><i></i><i></i></span></span>',
                '<span class="c" style="color:#ffffff;background:#000000"><span class="m">'
                . str_repeat('<i class="on"></i>', times: 6)
                . '</span></span>',
            ),
            HtmlScreens::renderCell("\x0E\x21\x7F"),
        );
        // 0x40 to 0x5F too: 0x4A is the right column
        self::assertStringContainsString(
            '<span class="m"><i></i><i class="on"></i><i></i><i class="on"></i><i></i><i class="on"></i></span>',
            HtmlScreens::renderCell("\x0E\x4A"),
        );
        // Underlined mosaic is separated
        self::assertStringContainsString('<span class="m sep">', HtmlScreens::renderCell("\x0E\x1B\x5A\x7F"));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function fullBlocks(): iterable
    {
        // MiniPavi's emulator prints SUB as 0x7F, in mosaic all six pixels, and in text the
        // G0 character 0x7F, a full block too
        yield 'SUB in mosaic' => ["\x0E\x1A"];
        yield 'SUB in text' => ["\x1A"];
        yield '0x7F in text' => ["\x7F"];
    }

    #[DataProvider('fullBlocks')]
    public function testDrawsAFullBlockAsTheEmulatorDoes(string $vdt): void
    {
        self::assertSame(
            HtmlScreens::screenWith(
                '<span class="c" style="color:#ffffff;background:#000000"><span class="m">'
                . str_repeat('<i class="on"></i>', times: 6)
                . '</span></span>',
            ),
            HtmlScreens::renderCell($vdt),
        );
    }

    /**
     * The G0 characters MiniPavi's emulator draws as a line across or down the cell (its
     * sprite sheet, font/ef9345-g0.png), which the Minitel font doesn't have
     *
     * @return iterable<string, array{string, string}> the character, and the edge of its line
     */
    public static function g0Lines(): iterable
    {
        yield '0x60, a line across the middle' => ["\x60", 'middle'];
        yield '0x7B, a line down the left edge' => ["\x7B", 'left'];
        yield '0x7D, a line down the right edge' => ["\x7D", 'right'];
        yield '0x7E, a line across the top' => ["\x7E", 'top'];
    }

    #[DataProvider('g0Lines')]
    public function testDrawsTheG0LinesAsTheEmulatorDoes(string $char, string $line): void
    {
        self::assertSame(
            HtmlScreens::screenWith(
                '<span class="c" style="color:#ffffff;background:#000000"> <i class="l ' . $line . '"></i></span>',
            ),
            HtmlScreens::renderCell($char),
        );
    }

    #[DataProvider('g0Lines')]
    public function testDrawsTheG0LinesAtTheirSize(string $char, string $line): void
    {
        // Double size on row 2: the bottom left quarter, scaled with the character
        self::assertStringContainsString(
            '<span class="c w2 h2 bottom" style="color:#ffffff;background:#000000">'
            . '<span class="g"> <i class="l '
            . $line
            . '"></i></span></span>',
            HtmlScreens::render(new Vdt("\x1F\x42\x41\x1B\x4F{$char}")),
        );
    }

    public function testG0LinesAreUnderlinedAndBlinkAsText(): void
    {
        // Drawn in the text's colour, which blinking makes transparent, beside a space,
        // which underlining draws under
        $style = (new HtmlRenderer())->style('http://services/Svc/fonts/Minitel.ttf');
        self::assertStringContainsString('.l { position: absolute; background: currentColor; }', $style);
        self::assertStringContainsString(
            '<span class="c blink u" style="color:#ffffff;background:#000000"> <i class="l top"></i></span>',
            // From a delimiter, a space, which starts the underlined zone
            HtmlScreens::renderCell("\x1B\x5A \x1B\x48\x7E"),
        );
    }

    public function testOtherG0CharactersAreDrawnWithTheMinitelFont(): void
    {
        // As the emulator draws them: 0x5E an arrow up (Cell::text()), which the font has,
        // 0x5F a line across the bottom, 0x7C a line down the middle
        $cell = static fn(string $text) => (
            '<span class="c" style="color:#ffffff;background:#000000">' . $text . '</span>'
        );
        self::assertSame(
            HtmlScreens::screenWith($cell('↑'), $cell('_'), $cell('|')),
            HtmlScreens::renderCell("\x5E\x5F\x7C"),
        );
    }

    public function testMosaicCharactersOfTheG0LinesArePixels(): void
    {
        self::assertStringNotContainsString('class="l', HtmlScreens::renderCell("\x0E\x60\x7B\x7D\x7E"));
    }

    public function testMosaicSpaceIsDrawnAsPixelsOnItsBackground(): void
    {
        // No pixel, on the blue background: not as text (Cell::text() shows it as #)
        self::assertSame(
            HtmlScreens::screenWith(
                '<span class="c" style="color:#ffffff;background:#0000ff"><span class="m">'
                . str_repeat('<i></i>', times: 6)
                . '</span></span>',
            ),
            HtmlScreens::renderCell("\x1B\x54\x0E "),
        );
    }
}
