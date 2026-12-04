<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Display;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Vdt\Screen\Attribute\CharacterSize;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Vdt;

/**
 * Text at a position, or centered on its row (<text> in the page XML format)
 *
 * On a Minitel, a text background colour starts at a delimiter (a space) and runs along the
 * row to the next one: a text with one is written after a space, and ended by a space on
 * black where the row has room for it
 */
final readonly class Text implements Element
{
    /**
     * @param TextStyle $style its colour, background colour and size
     * @param bool $fill paints the rest of the row (and, when centered, the start of the row)
     *                   with the style's background colour
     */
    public function __construct(
        private string $text,
        private Position $position,
        private bool $centered,
        private TextStyle $style,
        private bool $fill,
    ) {}

    public function toVdt(Terminal $terminal): Vdt
    {
        // Characters of double width take two columns each
        $size = $this->style->size;
        $charWidth = Attributes::defaults()
            ->with($size ?? CharacterSize::Normal)
            ->width();
        [$start, $spaces] = $this->lead($charWidth);

        return Vdt::join(
            Vdt::position(new Position($this->position->row, $start)),
            $size === null ? new Vdt() : Vdt::attributes($size),
            Vdt::backgroundColor($this->style->bg),
            Vdt::textColor($this->style->color),
            Vdt::text(str_repeat(' ', $spaces)),
            Vdt::text($this->text),
            $this->after($start + (($spaces + Vdt::textLength($this->text)) * $charWidth), $charWidth),
        );
    }

    /**
     * Where writing starts, and the spaces written there before the text, in its size: up to
     * the text when centered and filled, otherwise one delimiter for a background colour (in
     * column 1, the text one character right, when there is no room before it)
     *
     * @return list{int, non-negative-int} the column, then the number of spaces
     */
    private function lead(int $charWidth): array
    {
        $column = $this->column($charWidth);
        $delimiters = $this->style->bg === null ? 0 : 1;
        if (!$this->centered || !$this->fill) {
            return [max(1, $column - ($delimiters * $charWidth)), $delimiters];
        }

        // A column being at least 1 and a character 1 or 2 columns wide, it is never
        // negative, but Mago types intdiv() as int
        /** @var non-negative-int $pad */
        $pad = intdiv($column - 1, $charWidth);

        return [1, max($delimiters, $pad)];
    }

    /**
     * What is written after the text, from column next: filled, the row cleared at normal
     * width (a wide CAN would wrap); otherwise a space on black ending a background colour,
     * if it fits. Nothing once the text reaches the last column
     */
    private function after(int $next, int $charWidth): Vdt
    {
        if ($this->fill) {
            $size = $this->style->size;

            return $next > ScreenSize::COLS
                ? new Vdt()
                : Vdt::join($size === null ? new Vdt() : Vdt::attributes($size->narrowed()), Vdt::clearLine());
        }
        if ($this->style->bg === null || ($next + $charWidth - 1) > ScreenSize::COLS) {
            return new Vdt();
        }

        return Vdt::backgroundColor(Color::Black)->append(Vdt::text(' '));
    }

    /**
     * Column of the text: its position's, or, centered, that of Position::centered(), its
     * characters charWidth columns wide. MiniPaviCli::writeCentered counts one column per
     * character, and starts one column too far left when the width is even
     */
    private function column(int $charWidth): int
    {
        return $this->centered
            ? Position::centered($this->position->row, Vdt::textLength($this->text) * $charWidth)->col
            : $this->position->col;
    }
}
