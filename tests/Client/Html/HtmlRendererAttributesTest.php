<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html;

use MiniPaviService\Client\Html\HtmlGlyph;
use MiniPaviService\Client\Html\HtmlRenderer;
use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Page\Display\Key;
use MiniPaviService\Tests\Support\Http\HtmlScreens;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The attributes of a cell, as HtmlRenderer draws them: its colours and those of its zone,
 * inverse video, blinking, underline and masking
 */
#[CoversClass(HtmlRenderer::class)]
#[CoversClass(HtmlGlyph::class)]
final class HtmlRendererAttributesTest extends TestCase
{
    public function testDrawsTextInItsColoursWithItsAccents(): void
    {
        $html = HtmlScreens::render(Vdt::join(
            Vdt::position(new Position(row: 1)),
            new Vdt("\x1B\x41"),
            Vdt::text('é<'),
        ));

        self::assertStringContainsString('style="color:#ff0000;background:#000000">é</span>', $html);
        self::assertStringContainsString('>&lt;</span>', $html);
    }

    public function testInverseVideoSwapsTheColours(): void
    {
        // Blue text, in a zone on white (from its delimiter, a space): the text white on blue
        $html = HtmlScreens::renderCell("\x1B\x44\x1B\x57 \x1B\x5Dx");

        self::assertStringContainsString('style="color:#ffffff;background:#0000ff">x</span>', $html);
        // With no delimiter, the zone is black: the text black on blue
        self::assertStringContainsString(
            'style="color:#000000;background:#0000ff">x</span>',
            HtmlScreens::renderCell("\x1B\x44\x1B\x57\x1B\x5Dx"),
        );
    }

    public function testDoubleHeightBlinkAndUnderline(): void
    {
        // On row 2: row 1 has no double height
        self::assertStringContainsString('class="c h2 bottom"', HtmlScreens::render(new Vdt("\x1F\x42\x41\x1B\x4Dx")));
        self::assertStringContainsString('class="c blink"', HtmlScreens::renderCell("\x1B\x48x"));
        // Underlined from a delimiter, a space (Screen\Zone)
        self::assertStringContainsString('class="c u"', HtmlScreens::renderCell("\x1B\x5A x"));
        // Not in inverse video: the key badges, as in MiniPavi's emulator
        self::assertStringNotContainsString('class="c u"', HtmlScreens::renderCell("\x1B\x5A \x1B\x5Dx"));
        // Not the delimiter itself
        self::assertStringNotContainsString('class="c u"', HtmlScreens::renderCell("\x1B\x5A "));
        // But the spaces in the zone, as MiniPavi's emulator draws them: x, a space, y
        self::assertSame(3, substr_count(HtmlScreens::renderCell("\x1B\x5A x y"), needle: 'class="c u"'));
    }

    public function testBlinkingHidesTheCharacterOnly(): void
    {
        // As MiniPavi's emulator does, every 1.5 s: the character (its pixels in mosaic, its
        // underline) shown for 0.75 s, then hidden for 0.75 s, its background kept
        $style = (new HtmlRenderer())->style('http://services/Svc/fonts/Minitel.ttf');

        self::assertStringContainsString(
            '.blink, .blink-inverse { animation: blink 1.5s steps(1, end) infinite; }',
            $style,
        );
        self::assertStringContainsString('@keyframes blink { 50% { color: transparent; } }', $style);
        self::assertStringNotContainsString('visibility', $style);
        // In a zone on blue (from its delimiter, a space): the cell keeps the zone's background
        self::assertStringContainsString(
            '<span class="c blink" style="color:#ffffff;background:#0000ff">x</span>',
            HtmlScreens::renderCell("\x1B\x54 \x1B\x48x"),
        );
        // In double size too
        self::assertStringContainsString(
            '<span class="c w2 h2 bottom blink" style="color:#ffffff;background:#000000"><span class="g">x</span></span>',
            HtmlScreens::render(new Vdt("\x1F\x42\x41\x1B\x4F\x1B\x48x")),
        );
        // And in mosaic, where inverse video doesn't apply
        self::assertStringContainsString(
            '<span class="c blink" style="color:#ffffff;background:#0000ff"><span class="m">',
            HtmlScreens::renderCell("\x1B\x48\x1B\x5D\x0E\x1B\x54\x7F"),
        );
    }

    public function testBlinkingInInverseVideoShowsTheCharacterWhenTheOthersAreHidden(): void
    {
        // As MiniPavi's emulator does: hidden for the first 0.75 s, on the text's colour
        $style = (new HtmlRenderer())->style('http://services/Svc/fonts/Minitel.ttf');

        self::assertStringContainsString('.blink-inverse { animation-delay: -0.75s; }', $style);
        self::assertStringContainsString(
            '<span class="c blink-inverse" style="color:#000000;background:#ffffff">x</span>',
            HtmlScreens::renderCell("\x1B\x48\x1B\x5Dx"),
        );
    }

    public function testKeyBadgesArentUnderlined(): void
    {
        $html = HtmlScreens::render((new Key('Envoi', new Position(1, 1), Color::Green, bg: null))->toVdt(
            new Terminal(),
        ));

        self::assertStringContainsString('>E</span>', $html);
        self::assertStringNotContainsString(' u"', $html);
    }

    public function testMaskedZoneIsHidden(): void
    {
        // Masking starts at a delimiter (Screen\Zone): s, blinking, then a mosaic character,
        // both masked, only the zone's background shown
        $html = HtmlScreens::renderCell("\x1B\x58\x1B\x54 \x1B\x48s\x0E\x7F");

        $masked = '<span class="c blink" style="color:#ffffff;background:#0000ff"> </span>';
        self::assertSame(
            HtmlScreens::screenWith(
                '<span class="c" style="color:#ffffff;background:#0000ff"> </span>',
                $masked,
                $masked,
            ),
            $html,
        );
        // Not before one
        self::assertSame(
            HtmlScreens::screenWith('<span class="c" style="color:#ffffff;background:#000000">s</span>'),
            HtmlScreens::renderCell("\x1B\x58s"),
        );
    }

    public function testDrawsTextOnTheBackgroundOfItsZone(): void
    {
        // From a delimiter, a space
        self::assertStringContainsString(
            'style="color:#ffffff;background:#0000ff">A</span>',
            HtmlScreens::renderCell("\x1B\x54 A"),
        );
        // Not before one
        self::assertStringContainsString(
            'style="color:#ffffff;background:#000000">A</span>',
            HtmlScreens::renderCell("\x1B\x54A"),
        );
    }

    public function testDrawsEachColour(): void
    {
        // A in each foreground colour, ESC 0x40 (black) to ESC 0x47 (white)
        $html = HtmlScreens::renderCell(implode('', array_map(
            static fn(int $code) => "\x1B" . \chr($code) . 'A',
            range(start: 0x40, end: 0x47),
        )));

        self::assertSame(
            HtmlScreens::screenWith(...array_map(
                static fn(string $color) => '<span class="c" style="color:' . $color . ';background:#000000">A</span>',
                ['#000000', '#ff0000', '#00ff00', '#ffff00', '#0000ff', '#ff00ff', '#00ffff', '#ffffff'],
            )),
            $html,
        );
    }
}
