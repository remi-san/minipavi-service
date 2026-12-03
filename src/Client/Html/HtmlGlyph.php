<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\Cell;
use MiniPaviService\Vdt\Screen\G0Characters;

/**
 * What a cell of HtmlRenderer's screen draws of its character, in HTML: pixels (mosaic, or a
 * full block), a line (LINES), or text; a character bigger than a cell at its size, from the
 * cell's top left corner, the cell showing its part of it (Part). HtmlRenderer's style draws
 * them. Immutable.
 *
 * @internal
 */
final readonly class HtmlGlyph
{
    // Pixels of a mosaic character, top left to bottom right, and the bit of each
    private const MOSAIC_BITS = [0x01, 0x02, 0x04, 0x08, 0x10, 0x40];

    // G0 characters the emulator draws as a line along an edge or across the middle of the
    // cell (its sprite sheet, font/ef9345-g0.png), which the Minitel font doesn't have: the
    // class of each line
    private const LINES = ["\x60" => 'middle', "\x7B" => 'left', "\x7D" => 'right', "\x7E" => 'top'];

    public function __construct(
        public Cell $cell,
    ) {}

    /**
     * The classes of the cell for its character's size (w2, h2), and the part of it the cell
     * shows (Part): its right or bottom half
     *
     * @return list<string>
     */
    public function classes(): array
    {
        $classes = [];
        if ($this->cell->attributes->width() === 2) {
            $classes[] = 'w2';
        }
        if ($this->cell->attributes->height() === 2) {
            $classes[] = 'h2';
        }
        if ($this->cell->part->isRight()) {
            $classes[] = 'right';
        }
        if ($this->cell->part->isBottom()) {
            $classes[] = 'bottom';
        }

        return $classes;
    }

    /**
     * The character, drawn at its size from the cell's top left corner when it is bigger than
     * the cell
     */
    public function html(): string
    {
        $content = self::content($this->cell);
        $attributes = $this->cell->attributes;
        if ($attributes->width() === 2 || $attributes->height() === 2) {
            return '<span class="g">' . $content . '</span>';
        }

        return $content;
    }

    /**
     * What the cell draws: pixels (mosaic, or a full block), a line (LINES), or text
     */
    private static function content(Cell $cell): string
    {
        $bytes = $cell->shownBytes();
        if (self::isPixels($bytes, $cell->attributes)) {
            return self::mosaic($bytes, $cell->attributes);
        }
        if (\array_key_exists($bytes, self::LINES)) {
            return self::line(self::LINES[$bytes]);
        }

        return Html::escape($cell->text());
    }

    /**
     * A mosaic character, drawn as its pixels: separated ones when they are (Attributes)
     */
    private static function mosaic(string $byte, Attributes $attributes): string
    {
        $classes = $attributes->isSeparated() ? 'm sep' : 'm';

        return '<span class="' . $classes . '">' . self::pixels($byte) . '</span>';
    }

    /**
     * A G0 character drawn as a line (LINES), in the text's colour, beside a space, which an
     * underlined zone draws its underline under
     */
    private static function line(string $class): string
    {
        return ' <i class="l ' . $class . '"></i>';
    }

    /**
     * Pixels of a mosaic character
     */
    private static function pixels(string $byte): string
    {
        $code = \ord($byte);
        $pixels = '';
        foreach (self::MOSAIC_BITS as $bit) {
            $pixels .= ($code & $bit) !== 0 ? '<i class="on"></i>' : '<i></i>';
        }

        return $pixels;
    }

    // Every character of the mosaic set is pixels (0x40 to 0x5F included, as MiniPavi's
    // emulator draws them), G2 ones (more than a byte) shown as text; 0x7F is a full block
    // in text too (the emulator's G0 character)
    private static function isPixels(string $bytes, Attributes $attributes): bool
    {
        return $bytes === G0Characters::FULL_BLOCK || $attributes->isMosaic() && \strlen($bytes) === 1;
    }
}
