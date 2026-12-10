<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Display;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Vdt\Screen\Attribute\BackgroundColor;
use MiniPaviService\Vdt\Screen\Attribute\CharacterSize;
use MiniPaviService\Vdt\Screen\Attribute\TextColor;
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
     *
     * @throws InvalidValueException for a text going past the last column, which would wrap
     *                               onto the next row, or of a size the Minitel discards on its
     *                               row (TextStyle::checkSizeOn())
     */
    public function __construct(
        private string $text,
        private Position $position,
        private bool $centered,
        private TextStyle $style,
        private bool $fill,
    ) {
        $style->checkSizeOn($position->row, $text);
        [$start, $spaces] = $this->lead();
        $end = $this->next($start, $spaces) - 1;
        if ($end > ScreenSize::COLS) {
            throw new InvalidValueException(
                "Text '{$text}' doesn't fit on its row: it would end in column {$end}, past column " . ScreenSize::COLS,
            );
        }
    }

    public function toVdt(Terminal $terminal): Vdt
    {
        $size = $this->style->size;
        [$start, $spaces] = $this->lead();

        return Vdt::join(
            Vdt::position(new Position($this->position->row, $start)),
            $size === null ? new Vdt() : Vdt::attributes($size),
            $this->style->bg === null ? new Vdt() : Vdt::attributes(new BackgroundColor($this->style->bg)),
            Vdt::attributes(new TextColor($this->style->color)),
            Vdt::text(str_repeat(' ', $spaces)),
            Vdt::text($this->text),
            $this->after($this->next($start, $spaces)),
        );
    }

    /**
     * Columns of a character: two in double width (and double size), otherwise one
     */
    private function charWidth(): int
    {
        return Attributes::defaults()
            ->with($this->style->size ?? CharacterSize::Normal)
            ->width();
    }

    /**
     * Column after the text's last character, where what follows it is written (after()),
     * writing starting at column start with spaces before the text (lead())
     */
    private function next(int $start, int $spaces): int
    {
        return $start + (($spaces + Vdt::textLength($this->text)) * $this->charWidth());
    }

    /**
     * Where writing starts, and the spaces written there before the text, in its size: up to
     * the text when centered and filled, otherwise one delimiter for a background colour (in
     * column 1, the text one character right, when there is no room before it)
     *
     * @return list{int, non-negative-int} the column, then the number of spaces
     */
    private function lead(): array
    {
        $charWidth = $this->charWidth();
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
    private function after(int $next): Vdt
    {
        $charWidth = $this->charWidth();
        if ($this->fill) {
            $size = $this->style->size;

            return $next > ScreenSize::COLS
                ? new Vdt()
                : Vdt::join($size === null ? new Vdt() : Vdt::attributes($size->narrowed()), Vdt::clearLine());
        }
        if ($this->style->bg === null || ($next + $charWidth - 1) > ScreenSize::COLS) {
            return new Vdt();
        }

        return Vdt::attributes(new BackgroundColor(Color::Black))->append(Vdt::text(' '));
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
