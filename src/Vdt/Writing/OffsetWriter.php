<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Playing\ClearedSpaces;
use MiniPaviService\Vdt\Playing\Player;
use MiniPaviService\Vdt\Playing\ScreenListener;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\ShownScreens;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Vdt;

/**
 * Writes again what content draws, moved by Move: what Offset listens to while playing it.
 *
 * On the Minitel, a text zone starts at a delimiter, a space. A row moved left can lose its
 * delimiter to the columns going off the screen: the zone then starts again at a delimiter
 * written in the first text cell it shows in that is written as a space, or in the character
 * moved to column 1, which gives its place up, where the zone shows another background or
 * masking there (ShownScreen::restart()). It listens to one content only, so only write() builds it.
 *
 * @internal
 */
final readonly class OffsetWriter implements ScreenListener
{
    /**
     * @param MovedShownScreen $shown the screen being drawn, as it shows once drawn
     * @param MovedWriter $out writes what is drawn, moved
     */
    private function __construct(
        private MovedShownScreen $shown,
        private MovedWriter $out,
        private Move $move,
    ) {}

    /**
     * The content, moved
     *
     * @throws InvalidValueException for content that scrolls (roll mode)
     */
    public static function write(Vdt $vdt, int $x, int $y): Vdt
    {
        $move = new Move($x, $y);
        $writer = new self(new MovedShownScreen(ShownScreens::of($vdt), $move), new MovedWriter($move), $move);
        (new Player())->play($vdt, $writer);

        return new Vdt($writer->out->vdt());
    }

    /**
     * Writes a character drawn at position, moved: as a delimiter where a lost zone starts
     * again in it, on its row or, for a tall one, on the row above
     */
    public function glyph(Position $position, string $bytes, Attributes $attributes): void
    {
        $restart = $this->shown->restartAt($position->row, $position, $bytes, $attributes);
        $tall = $attributes->height() > 1;
        $above = $tall ? $this->shown->restartAt($position->row - 1, $position, $bytes, $attributes) : null;
        if ($restart === null && $above === null) {
            $this->out->glyph($position, $bytes, $attributes);
            return;
        }
        // As high as the character, unless its top half shows another zone
        if ($restart !== null && (!$tall || $this->shown->showsOnTop($position, $restart))) {
            $this->out->delimiter($position, $attributes, $restart);
            return;
        }
        $this->out->glyph($position, ' ', $attributes);
        $this->delimitHalf($position, $attributes, $restart);
        $this->delimitHalf(new Position($position->row - 1, $position->col), $attributes, $above);
    }

    public function delimiter(Position $position, Attributes $attributes, Zone $zone): void
    {
        if (!$this->shown->shows($position, $attributes)) {
            // Drawn over: its zone doesn't last
            $this->glyph($position, ' ', $attributes);
            return;
        }
        $this->out->delimiter($position, $attributes, $zone);
    }

    /**
     * Writes the character printed before the content with REP: a delimiter where a lost zone
     * starts again in it
     */
    public function priorCharacter(Position $position, Attributes $attributes, ?Zone $delimiter): void
    {
        $delimiter ??= $this->shown->restartAt($position->row, $position, ' ', $attributes);
        $this->out->priorCharacter($position, $attributes, $delimiter);
    }

    public function clear(?string $last): void
    {
        $this->shown->clear();
        $this->out->clear();
    }

    public function raw(string $bytes): void
    {
        $this->out->raw($bytes);
    }

    /**
     * Refused: a Minitel scrolls the whole screen, not the part content is moved to, so a
     * scroll can't be moved with it
     *
     * @throws InvalidValueException always
     */
    public function scrolled(int $rows): void
    {
        throw new InvalidValueException(
            "Content that scrolls (roll mode) can't be moved: a Minitel scrolls the whole screen",
        );
    }

    /**
     * Writes a CAN, moved. On a row moved left, its spaces are written one by one
     * (ClearedSpaces), as a CAN would clear the columns coming from beyond the screen
     */
    public function clearLine(Position $position, Attributes $attributes, ?Zone $delimiter): void
    {
        if ($position->row !== 0 && $this->move->isLeft()) {
            (new ClearedSpaces($position, $attributes, $delimiter))->tellTo($this);
            return;
        }
        // A delimiter drawn over isn't written: its zone doesn't last
        $this->out->clearLine($position, $attributes, $this->shown->shows($position, $attributes) ? $delimiter : null);
    }

    /**
     * Writes a delimiter of zone at normal height over the half of a tall space at position,
     * if the zone starts again there
     */
    private function delimitHalf(Position $position, Attributes $attributes, ?Zone $zone): void
    {
        if ($zone !== null) {
            $this->out->delimiter($position, $attributes->flattened(), $zone);
        }
    }
}
