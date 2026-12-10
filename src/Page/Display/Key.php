<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Display;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Vdt\Screen\Attribute\BackgroundColor;
use MiniPaviService\Vdt\Screen\Attribute\Inversion;
use MiniPaviService\Vdt\Screen\Attribute\TextColor;
use MiniPaviService\Vdt\Screen\Attribute\Underlining;
use MiniPaviService\Vdt\Vdt;

/**
 * Function key badge, e.g. " Envoi " in reverse video (<key> in the page XML format)
 */
final readonly class Key implements Element
{
    /** Colour of a key badge, unless another is given: that of <key> and <endkey> */
    public const DEFAULT_COLOR = Color::Green;

    /** Cells of a badge before its label: the delimiter, then a space */
    private const LEAD = 2;

    /**
     * @param Position $position of the badge's first character, a space
     * @param ?Color $bg background around the badge, e.g. to draw it on a colored bar; it applies
     * from the badge's first character, a space
     *
     * @throws InvalidValueException for a label going past the last column (maxLabelLength())
     */
    public function __construct(
        private string $label,
        private Position $position,
        private Color $color,
        private ?Color $bg,
    ) {
        $max = self::maxLabelLength($position);
        $length = Vdt::textLength($label);
        if ($length > $max) {
            // As many columns past the last one as characters over the most it can have
            $end = ScreenSize::COLS + $length - $max;

            throw new InvalidValueException(
                "Key '{$label}' doesn't fit on its row: from column {$position->col}, its label would end in "
                . "column {$end}, past column "
                . ScreenSize::COLS,
            );
        }
    }

    /**
     * Most characters a badge's label can have, the badge starting at start, for the label
     * to end in the last column at the latest
     */
    public static function maxLabelLength(Position $start): int
    {
        return (new Span($start))->length - self::LEAD;
    }

    /**
     * Cells of a badge from start up to its label's last character: the space before it is
     * on the row too, but not necessarily the space after the label, nor the one ending the
     * badge (badge())
     *
     * @throws InvalidValueException if they go past the last column (maxLabelLength())
     */
    private static function labelSpan(string $label, Position $start): Span
    {
        return new Span($start, self::LEAD + Vdt::textLength($label));
    }

    public function toVdt(Terminal $terminal): Vdt
    {
        return Vdt::join(
            Vdt::position($this->position),
            $this->bg === null ? new Vdt() : Vdt::attributes(new BackgroundColor($this->bg)),
            self::badge($this->label, $this->color, $this->position),
        );
    }

    /**
     * Badge of a key, at the cursor, in start: the label in reverse video between spaces,
     * after a delimiter. The space after the label and the one ending the badge are left
     * out where they would wrap past the row's last column
     *
     * @throws InvalidValueException for a label going past the last column (labelSpan())
     */
    public static function badge(string $label, Color $color, Position $start): Vdt
    {
        $end = self::labelSpan($label, $start)->lastColumn();

        return Vdt::join(
            Vdt::attributes(new TextColor(Color::White)),
            Vdt::attributes(Underlining::Underline),
            Vdt::text(' '),
            Vdt::attributes(new TextColor($color)),
            Vdt::attributes(Inversion::Inverse),
            Vdt::text(' ' . $label),
            $end < ScreenSize::COLS ? Vdt::text(' ') : new Vdt(),
            ($end + 1) < ScreenSize::COLS ? self::closing() : new Vdt(),
        );
    }

    /**
     * Space ending the badge: back to white, without reverse video nor underline
     */
    private static function closing(): Vdt
    {
        return Vdt::join(
            Vdt::attributes(new TextColor(Color::White)),
            Vdt::attributes(Inversion::NoInverse, Underlining::NoUnderline),
            Vdt::text(' '),
        );
    }
}
