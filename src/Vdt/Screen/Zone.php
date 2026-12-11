<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Vdt\Screen\Attribute\Attribute;
use MiniPaviService\Vdt\Screen\Attribute\BackgroundColor;
use MiniPaviService\Vdt\Screen\Attribute\Charset;
use MiniPaviService\Vdt\Screen\Attribute\Masking;
use MiniPaviService\Vdt\Screen\Attribute\Underlining;

/**
 * The zone attributes, as the Minitel keeps them (MiniPavi's emulator, decoder.js):
 * underline, background colour and masking. In text, they wait for a delimiter, a space drawn
 * while one waits, which starts a zone the cells after it on its row show (Zones). The
 * cursor's zone is the one the last delimiter started, with what waits for the next; a
 * cell's is what it shows. Immutable.
 */
final readonly class Zone
{
    /**
     * @param ZoneAttributes $shown             what the zone shows: its background colour,
     *                                          masking and underline
     * @param ?Underlining   $waitingUnderline  what ESC Z or ESC Y set in text, until a
     *                                          delimiter
     * @param ?Color         $waitingBackground what ESC P to ESC W set in text, until a
     *                                          delimiter or SO
     * @param ?Masking       $waitingMask       what ESC X or ESC _ set, until a delimiter
     */
    private function __construct(
        private ZoneAttributes $shown,
        private ?Underlining $waitingUnderline = null,
        private ?Color $waitingBackground = null,
        private ?Masking $waitingMask = null,
    ) {}

    /**
     * No zone, and nothing waiting: as the Minitel starts, after a positioning, and at the
     * start of each row (black, neither underlined nor masked)
     */
    public static function none(): self
    {
        return new self(ZoneAttributes::none());
    }

    /**
     * This zone, with masking waiting for the next delimiter (Masking::waitingIn())
     */
    public function withMaskWaiting(Masking $mask): self
    {
        return $this->waiting($this->waitingUnderline, $this->waitingBackground, $mask);
    }

    /**
     * This zone, with underlining waiting for the next delimiter (Underlining::waitingIn())
     */
    public function withUnderlineWaiting(Underlining $underline): self
    {
        return $this->waiting($underline, $this->waitingBackground, $this->waitingMask);
    }

    /**
     * This zone, with a background colour waiting for the next delimiter, or SO
     * (BackgroundColor::waitingIn())
     */
    public function withBackgroundWaiting(Color $background): self
    {
        return $this->waiting($this->waitingUnderline, $background, $this->waitingMask);
    }

    /**
     * After SO (mosaic) or SI (text): SO ends the underlined zone, and applies the waiting
     * background colour (attributesAfter()); what else waits still does
     */
    public function withCharset(Charset $charset): self
    {
        if ($charset !== Charset::Mosaic) {
            return $this;
        }

        return new self(
            $this->shown->withUnderlining(Underlining::NoUnderline),
            $this->waitingUnderline,
            null,
            $this->waitingMask,
        );
    }

    /**
     * The character attributes after SO or SI: SO applies the background colour waiting, if
     * one is (setCharType())
     *
     * @param Attributes $attributes the attributes SO or SI sets (Attributes::withCharset())
     */
    public function attributesAfter(Charset $charset, Attributes $attributes): Attributes
    {
        if ($charset !== Charset::Mosaic || $this->waitingBackground === null) {
            return $attributes;
        }

        return $attributes->withBackground($this->waitingBackground);
    }

    /**
     * Whether a space drawn in text now is a delimiter: a zone attribute waits
     */
    public function isWaiting(): bool
    {
        return $this->waitingUnderline !== null || $this->waitingBackground !== null || $this->waitingMask !== null;
    }

    /**
     * Whether the zone shows neither masking nor underline, as no zone does (none()): what the
     * next delimiter keeps of it when they don't wait (delimited()). Its background colour,
     * which no delimiter keeps, isn't read: a positioning, leaving none(), puts a cursor back
     * in a plain zone as it was (Writing\Writer::restoreCursor())
     */
    public function isPlain(): bool
    {
        return $this->shown->masking === Masking::Unmask && $this->shown->underlining === Underlining::NoUnderline;
    }

    /**
     * The zone attributes waiting for the next delimiter, to send them again: the
     * underlining, the background colour and the masking, those that wait
     *
     * @return list<Attribute>
     */
    public function waitingAttributes(): array
    {
        $waiting = [];
        if ($this->waitingUnderline !== null) {
            $waiting[] = $this->waitingUnderline;
        }
        if ($this->waitingBackground !== null) {
            $waiting[] = new BackgroundColor($this->waitingBackground);
        }
        if ($this->waitingMask !== null) {
            $waiting[] = $this->waitingMask;
        }

        return $waiting;
    }

    /**
     * After a delimiter drawn with these character attributes: the zone it starts, with what
     * waited, the rest kept, on the last background colour applied (printDelimiter())
     */
    public function delimited(Attributes $attributes): self
    {
        return new self(
            new ZoneAttributes(
                $this->waitingBackground ?? $attributes->background(),
                $this->waitingMask ?? $this->shown->masking,
                $this->waitingUnderline ?? $this->shown->underlining,
            ),
        );
    }

    /**
     * What a cell of this background shows in this zone, if it isn't text in it: a mosaic, an
     * empty or a delimiter cell, and the text cells after a mosaic or empty one. Its masking,
     * on that background, not underlined (drawRow())
     */
    public function on(Color $background): self
    {
        return new self(new ZoneAttributes($background, $this->shown->masking, Underlining::NoUnderline));
    }

    /**
     * Whether a cell in this zone shows as in that one: the same background, underline and
     * masking
     */
    public function showsAs(self $zone): bool
    {
        return $this->shown->underlining === $zone->shown->underlining && $this->showsBackgroundAndMaskAs($zone);
    }

    /**
     * Whether a cell in this zone shows the same background and masking as in that one,
     * underlined or not
     */
    public function showsBackgroundAndMaskAs(self $zone): bool
    {
        return $this->shown->background === $zone->shown->background && $this->shown->masking === $zone->shown->masking;
    }

    /**
     * The zone's background colour
     */
    public function background(): Color
    {
        return $this->shown->background;
    }

    /**
     * The character attributes of a cell shown in this zone, set by these: its background and
     * masking, and in text its underline (in mosaic, ESC Z is separation, not the zone's)
     */
    public function shownWith(Attributes $attributes): Attributes
    {
        $shown = $attributes->withBackground($this->shown->background)->withMasking($this->shown->masking);
        if ($attributes->isMosaic()) {
            return $shown;
        }

        return $shown->withUnderlining($this->shown->underlining);
    }

    /**
     * The zone attributes setting this zone, at a delimiter: its background colour, masking
     * and underlining, in this order
     *
     * @return list<Attribute>
     */
    public function settings(): array
    {
        return [new BackgroundColor($this->shown->background), $this->shown->masking, $this->shown->underlining];
    }

    private function waiting(?Underlining $underline, ?Color $background, ?Masking $mask): self
    {
        return new self($this->shown, $underline, $background, $mask);
    }
}
