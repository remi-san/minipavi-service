<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen;

use MiniPaviService\Minitel\Color;
use MiniPaviService\Vdt\Screen\Attribute\Attribute;
use MiniPaviService\Vdt\Screen\Attribute\BackgroundColor;
use MiniPaviService\Vdt\Screen\Attribute\Blinking;
use MiniPaviService\Vdt\Screen\Attribute\CharacterSize;
use MiniPaviService\Vdt\Screen\Attribute\Charset;
use MiniPaviService\Vdt\Screen\Attribute\Inversion;
use MiniPaviService\Vdt\Screen\Attribute\Masking;
use MiniPaviService\Vdt\Screen\Attribute\TextColor;
use MiniPaviService\Vdt\Screen\Attribute\Underlining;

/**
 * Attributes of a cell, as Videotex content sets them: the charset (text or mosaic), the
 * character attributes (CharacterAttributes: the text colour, the size, blinking and inverse
 * video) and the zone attributes (ZoneAttributes: the background colour, masking and
 * underlining). A positioning (US), a home (RS) or a clear screen (FF) sets them back to
 * defaults(). Each Attribute sets one (with()). Immutable.
 *
 * Underlining is the separation of mosaic characters. In text, it is a zone's (Zone), as the
 * background colour and masking are: the cursor doesn't set them there, and the Screen's cells
 * have those their zone shows. The cursor's background colour is the last one applied: what a
 * mosaic character is drawn on, and a delimiter with no background colour waiting.
 */
final readonly class Attributes
{
    private function __construct(
        private Charset $charset,
        private CharacterAttributes $character,
        private ZoneAttributes $zone,
    ) {}

    /**
     * Attributes of the Minitel as it starts: white text on black, normal size, in text (SI),
     * and every other attribute off
     */
    public static function defaults(): self
    {
        return new self(
            Charset::Text,
            new CharacterAttributes(Color::White, CharacterSize::Normal, Blinking::Fixed, Inversion::NoInverse),
            ZoneAttributes::none(),
        );
    }

    /**
     * These attributes, with the one attribute sets (Attribute::appliedTo())
     */
    public function with(Attribute $attribute): self
    {
        return $attribute->appliedTo($this);
    }

    /**
     * These attributes, with this text (foreground) colour
     */
    public function withForeground(Color $foreground): self
    {
        return new self($this->charset, $this->character->withForeground($foreground), $this->zone);
    }

    /**
     * These attributes, with this background colour
     */
    public function withBackground(Color $background): self
    {
        return new self($this->charset, $this->character, $this->zone->withBackground($background));
    }

    /**
     * These attributes, with this character size
     */
    public function withSize(CharacterSize $size): self
    {
        return new self($this->charset, $this->character->withSize($size), $this->zone);
    }

    /**
     * These attributes, blinking or not
     */
    public function withBlinking(Blinking $blinking): self
    {
        return new self($this->charset, $this->character->withBlinking($blinking), $this->zone);
    }

    /**
     * These attributes, masked or not
     */
    public function withMasking(Masking $masking): self
    {
        return new self($this->charset, $this->character, $this->zone->withMasking($masking));
    }

    /**
     * These attributes, underlined (separated, in mosaic) or not
     */
    public function withUnderlining(Underlining $underlining): self
    {
        return new self($this->charset, $this->character, $this->zone->withUnderlining($underlining));
    }

    /**
     * These attributes, in inverse video or not
     */
    public function withInversion(Inversion $inversion): self
    {
        return new self($this->charset, $this->character->withInversion($inversion), $this->zone);
    }

    /**
     * These attributes, in this charset, SO (mosaic) or SI (text), as the Minitel sets
     * them on every SO and SI, even one that doesn't change the charset (MiniPavi's emulator,
     * setCharType(), #26): normal size, no inverse video, and no separated mosaic. Underline in
     * text is a zone's (Zone), never a character attribute, so neither SO nor SI keeps one
     */
    public function withCharset(Charset $charset): self
    {
        return new self(
            $charset,
            $this->character->withSize(CharacterSize::Normal)->withInversion(Inversion::NoInverse),
            $this->zone->withUnderlining(Underlining::NoUnderline),
        );
    }

    /**
     * Whether the charset is mosaic (SO), not text (SI)
     */
    public function isMosaic(): bool
    {
        return $this->charset === Charset::Mosaic;
    }

    /**
     * The foreground colour: of the text, or of a mosaic's pixels
     */
    public function foreground(): Color
    {
        return $this->character->foreground;
    }

    /**
     * The background colour
     */
    public function background(): Color
    {
        return $this->zone->background;
    }

    /**
     * Whether characters are double height, or double size
     */
    public function isDoubleHeight(): bool
    {
        return $this->character->size->isTall();
    }

    /**
     * Whether characters are double width, or double size
     */
    public function isDoubleWidth(): bool
    {
        return $this->character->size->isWide();
    }

    /**
     * Whether characters blink
     */
    public function isBlinking(): bool
    {
        return $this->character->blinking === Blinking::Blink;
    }

    /**
     * Whether characters are masked
     */
    public function isMasked(): bool
    {
        return $this->zone->masking === Masking::Mask;
    }

    /**
     * Whether underlining is on: in mosaic, the separation (isSeparated())
     */
    public function isUnderlined(): bool
    {
        return $this->zone->underlining === Underlining::Underline;
    }

    /**
     * Whether a mosaic character is drawn with separated pixels: underlining, in mosaic
     */
    public function isSeparated(): bool
    {
        return $this->isMosaic() && $this->isUnderlined();
    }

    /**
     * Whether characters are in inverse video
     */
    public function isInverse(): bool
    {
        return $this->character->inversion === Inversion::Inverse;
    }

    /**
     * Whether ESC M (double height) and ESC O (double size) are accepted on row: not on rows
     * 0 and 1, where the Minitel discards them (checked in MiniPavi's emulator, #172)
     */
    public static function allowsDoubleHeight(int $row): bool
    {
        return $row > 1;
    }

    /**
     * These attributes, with a size that can be set on row: where ESC M and ESC O would be
     * discarded, double height becomes normal size and double size double width (ESC N is
     * accepted on row 1, CharacterSize::flattened()), so that a character written there takes
     * the columns it is given
     */
    public function writableOn(int $row): self
    {
        if (self::allowsDoubleHeight($row)) {
            return $this;
        }

        return $this->flattened();
    }

    /**
     * These attributes, at normal height: double height becomes normal size and double size
     * double width (CharacterSize::flattened()), a character written with them taking the
     * columns, but not the row above, it would
     */
    public function flattened(): self
    {
        return $this->withSize($this->character->size->flattened());
    }

    /**
     * These attributes, at normal width: double width becomes normal size and double size
     * double height (CharacterSize::narrowed()), a character written with them taking one
     * column of the two it would
     */
    public function narrowed(): self
    {
        return $this->withSize($this->character->size->narrowed());
    }

    /**
     * Columns taken by a character: double width only applies to text characters
     */
    public function width(): int
    {
        return $this->isDoubleWidth() && !$this->isMosaic() ? 2 : 1;
    }

    /**
     * Rows taken by a character: double height only applies to text characters, as on the
     * Minitel (which ignores ESC M and ESC O for mosaic)
     */
    public function height(): int
    {
        return $this->isDoubleHeight() && !$this->isMosaic() ? 2 : 1;
    }

    /**
     * The charset: text (SI) or mosaic (SO)
     */
    public function charset(): Charset
    {
        return $this->charset;
    }

    /**
     * The attributes setting these, but the charset (charset(), which SI and SO set:
     * withCharset()), one for each: the text colour, the background colour, the size,
     * blinking, masking, underlining and inverse video, in this order
     *
     * @return list<Attribute>
     */
    public function settings(): array
    {
        return [
            new TextColor($this->character->foreground),
            new BackgroundColor($this->zone->background),
            $this->character->size,
            $this->character->blinking,
            $this->zone->masking,
            $this->zone->underlining,
            $this->character->inversion,
        ];
    }
}
