<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Io\FileReader;
use MiniPaviService\Io\Files;
use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Screen\Cell;
use MiniPaviService\Vdt\Screen\Screen;

/**
 * Draws a Screen in HTML, without JavaScript, as MiniPavi's emulator shows it: each cell in
 * the Minitel's colours, sizes and attributes, text in a Minitel font (MINITEL_FONT), mosaic
 * as its pixels, and each cell showing its part of a bigger character (Part).
 *
 * It draws the screen only: the page around it (e.g. HtmlForm's) puts render() in its body
 * and style() in its <style>, and places its elements over the screen with place().
 */
final readonly class HtmlRenderer
{
    // Minitel-Canvas's Minitel font (resources/fonts, CC0)
    public const MINITEL_FONT = __DIR__ . '/../../../resources/fonts/Minitel.ttf';

    /**
     * @param string $fontFile TrueType font of the text, embedded in style() (e.g.
     *                         MINITEL_FONT): its glyphs 1 em wide, 1.25 em high
     * @param FileReader $files reads the font file
     */
    public function __construct(
        private string $fontFile,
        private FileReader $files = new Files(),
    ) {}

    /**
     * The screen (a <div class="minitel">), with what overlay puts over it (e.g. input fields,
     * placed with place())
     *
     * @param string $overlay HTML over the screen
     */
    public function render(Screen $screen, string $overlay = ''): string
    {
        $cells = '';
        for ($row = 0; $row <= ScreenSize::ROWS; $row++) {
            for ($col = 1; $col <= ScreenSize::COLS; $col++) {
                $cells .= $this->cell($screen->cell($row, $col), $row);
            }
        }

        return '<div class="minitel">' . $cells . $overlay . '</div>';
    }

    /**
     * Style placing an element over the screen (e.g. an input field of the overlay) at a cell,
     * length cells wide and a cell high, its border included, and above the screen's cells:
     * all of the screen's geometry, kept with its CSS, so the element's own style needn't
     * know it
     *
     * @param Position $position the cell of the element's first character
     * @param int $length the element's width, in cells
     * @return string an inline style (style="..."): it takes over the element's own position,
     *                size, box-sizing and z-index
     */
    public function place(Position $position, int $length): string
    {
        return "position: absolute; left: calc(var(--pad) + {$position->col}*var(--w) - var(--w)); top: calc(var(--pad) + {$position->row}*var(--h)); width: calc({$length}*var(--w)); height: var(--h); box-sizing: border-box; z-index: 2;";
    }

    /**
     * The CSS of render()'s screen, its font included, read now: a page shows it once, and a
     * renderer serves one request (a Kernel's), so keeping the font would read it no less. It
     * sets for the page --w and --h (a cell's size), --pad (the screen's padding) and --font
     * (the Minitel font)
     *
     * @throws InvalidValueException if the font file can't be read
     */
    public function style(): string
    {
        $font = $this->files->read($this->fontFile);
        if ($font === null) {
            throw new InvalidValueException("Font file not found: {$this->fontFile}");
        }

        return (
            '@font-face { font-family: Minitel; src: url(data:font/ttf;base64,'
            . base64_encode($font)
            . ') format("truetype"); }'
            . self::rules()
        );
    }

    /**
     * The rules of style(), but the font's: the screen, a grid of ScreenSize::COLS cells a
     * row, as render() writes them, and its cells
     */
    private static function rules(): string
    {
        $columns = ScreenSize::COLS;

        return <<<CSS
            :root { --w: 16px; --h: 20px; --pad: 12px; --font: var(--w)/var(--h) Minitel, "DejaVu Sans Mono", Menlo, Consolas, monospace; }
            .minitel { font: var(--font); position: relative; display: grid; grid-template-columns: repeat({$columns}, var(--w)); grid-auto-rows: var(--h);
                padding: var(--pad); background: #000; }
            .status { border-bottom: 1px solid #444; }
            .c { position: relative; white-space: pre; text-align: center; overflow: hidden; }
            .g { position: absolute; left: 0; top: 0; width: var(--w); height: var(--h); transform-origin: top left; }
            .w2 > .g { transform: scaleX(2); }
            .h2 > .g { transform: scaleY(2); }
            .w2.h2 > .g { transform: scale(2); }
            .right > .g { left: calc(-1 * var(--w)); }
            .bottom > .g { top: calc(-1 * var(--h)); }
            .u, .u > .g { text-decoration: underline; }
            .blink, .blink-inverse { animation: blink 1.5s steps(1, end) infinite; }
            .blink-inverse { animation-delay: -0.75s; }
            @keyframes blink { 50% { color: transparent; } }
            .m { display: grid; grid-template: repeat(3, 1fr) / repeat(2, 1fr); height: 100%; }
            .m i { background: transparent; }
            .m i.on { background: currentColor; }
            .m.sep i.on { margin: 0 2px 2px 0; }
            .l { position: absolute; background: currentColor; }
            .l.top, .l.middle { left: 0; width: 100%; height: 10%; }
            .l.top { top: 0; }
            .l.middle { top: 40%; }
            .l.left, .l.right { top: 0; width: 12.5%; height: 100%; }
            .l.left { left: 0; }
            .l.right { right: 0; }
            CSS;
    }

    private function cell(?Cell $cell, int $row): string
    {
        $classes = $row === 0 ? ['c', 'status'] : ['c'];
        if ($cell === null) {
            return '<span class="' . implode(' ', $classes) . '"> </span>';
        }

        $attributes = $cell->attributes;
        $foreground = self::color($attributes->foreground());
        $background = self::color($attributes->background());
        $mosaic = $attributes->isMosaic();
        $inverse = !$mosaic && $attributes->isInverse();
        if ($inverse) {
            [$foreground, $background] = [$background, $foreground];
        }
        // The size of its character, and the part of it the cell shows
        $glyph = new HtmlGlyph($cell);
        $classes = [...$classes, ...$glyph->classes()];
        if ($attributes->isBlinking()) {
            // Only the character blinks (its colour, which its underline and mosaic pixels
            // take, made transparent), on its background, as in MiniPavi's emulator; there,
            // in inverse video, it is hidden while the others are shown
            $classes[] = $inverse ? 'blink-inverse' : 'blink';
        }
        $underline = $attributes->isUnderlined();
        // Inverse video (the key badges, Page\Display\Key) isn't underlined, as in MiniPavi's
        // emulator; spaces in an underlined zone are (the delimiter starting it isn't: Zone)
        if (!$mosaic && $underline && !$inverse) {
            $classes[] = 'u';
        }

        $style = "color:{$foreground};background:{$background}";
        if ($attributes->isMasked()) {
            // Masked: hidden until revealed
            return '<span class="' . implode(' ', $classes) . '" style="' . $style . '"> </span>';
        }

        return '<span class="' . implode(' ', $classes) . '" style="' . $style . '">' . $glyph->html() . '</span>';
    }

    private static function color(Color $color): string
    {
        return match ($color) {
            Color::Black => '#000000',
            Color::Red => '#ff0000',
            Color::Green => '#00ff00',
            Color::Yellow => '#ffff00',
            Color::Blue => '#0000ff',
            Color::Magenta => '#ff00ff',
            Color::Cyan => '#00ffff',
            Color::White => '#ffffff',
        };
    }
}
