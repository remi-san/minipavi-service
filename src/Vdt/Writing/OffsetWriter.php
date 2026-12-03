<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Playing\ClearedSpaces;
use MiniPaviService\Vdt\Playing\Player;
use MiniPaviService\Vdt\Playing\ScreenListener;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\ShownScreens;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Vdt;

/**
 * Writes again (MovedWriter) what content draws, moved by x columns right and y rows down
 * (Move): what Offset listens to while playing the content. Characters that end up off the
 * screen are dropped, and row 0, the status line, is not moved. The zones of the moved rows
 * are the content's, as far as they can be: as each screen shows once drawn (ShownScreen,
 * MovedShownScreen), up to the clear screen that erases it, or the end of the content.
 *
 * On a row moved left, the zone the columns going off the screen leave starts again at a
 * delimiter written in the first text space it shows in, in the right half of a
 * double-width character left in column 1, or in the top half of a tall one left alone on
 * the last row, each written as a space (Move::character(), ShownScreen::restart(), #170,
 * #173), as what is drawn there isn't written. Where that zone shows a background or masking
 * in the text character moved to column 1, which has no column left before it for a
 * delimiter, that character gives its place up: it is written as a space, a delimiter of
 * that zone (glyph(), #198). Text moved to column 1 in a zone that is only underlined keeps
 * its glyph, and loses the zone up to that space. That space may be the top half of a tall
 * space drawn from the row below: the delimiter is written at normal height over it, once
 * that space is written. A delimiter something is drawn over later is written as a space, as
 * its zone doesn't last. Each text cell is written with the zone the cells written before it
 * leave (MovedWriter), so that the Writer starts no other.
 *
 * The character a REP repeats before any is drawn, printed before the content, can't be known
 * (ScreenListener::priorCharacter()): it is written with REP too, which repeats it as long as
 * nothing is printed before. It is moved as the space that stands in for it
 * (Move::character()): one column wide where only its right half stays in column 1, or where
 * only its left half shows in column 40, moved left.
 *
 * Its MovedWriter keeps where it is and what it wrote, and its MovedShownScreen the screen
 * being drawn, so it listens to one content only: it is only built, and played to, by write().
 *
 * @internal
 */
final readonly class OffsetWriter implements ScreenListener
{
    /**
     * @param MovedShownScreen $shown the screen being drawn, as it shows once drawn (not
     *                                moved): up to the clear screen that erases it, or the
     *                                end of the content
     * @param MovedWriter $out writes what is drawn, moved
     */
    private function __construct(
        private MovedShownScreen $shown,
        private MovedWriter $out,
        private Move $move,
    ) {}

    /**
     * The content, moved
     */
    public static function write(Vdt $vdt, int $x, int $y): Vdt
    {
        $move = new Move($x, $y);
        $writer = new self(new MovedShownScreen(ShownScreens::of($vdt), $move), new MovedWriter($move), $move);
        (new Player())->play($vdt, $writer);

        return new Vdt($writer->out->vdt());
    }

    /**
     * Writes a character drawn at position, moved. Where the zone of the columns going off
     * the screen starts again in it (MovedShownScreen::restartAt()), on its row or, for a tall
     * one, on the row above, it is written as a space (#198): a delimiter of that zone, as
     * high as it is where its top half shows that zone too (ShownScreen::showsOnTop()),
     * otherwise a tall space with a delimiter at normal height over each half whose row
     * starts a zone again there
     */
    public function glyph(Position $position, string $bytes, Attributes $attributes): void
    {
        $restart = $this->shown->restartAt($position->row, $position, $bytes, $attributes);
        $tall = $attributes->height() > 1;
        $above = $tall ? $this->shown->restartAt($position->row - 1, $position, $bytes, $attributes) : null;
        if ($restart !== null || $above !== null) {
            // A character moved to column 1 a zone starts again in is lost: written as a
            // space, each of its halves the zone of its row (#198)
            $bytes = ' ';
        }
        if ($restart !== null && (!$tall || $this->shown->showsOnTop($position, $restart))) {
            // A tall one starts the zone again on the row above too, where it shows the same
            $this->out->delimiter($position, $attributes, $restart);
            return;
        }
        $this->out->glyph($position, $bytes, $attributes);
        if ($restart !== null) {
            // A tall space whose top half shows another zone, which a tall delimiter would
            // change: a delimiter at normal height over its bottom half
            $this->out->delimiter($position, $attributes->flattened(), $restart);
        }
        if ($above !== null) {
            // The zone of the row above starts again in its top half: a delimiter at normal
            // height over it, once that space is written
            $this->out->delimiter(new Position($position->row - 1, $position->col), $attributes->flattened(), $above);
        }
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
     * The character printed before the content, written with REP (MovedWriter::priorCharacter()).
     * Where the zone of the columns going off the screen starts again
     * (MovedShownScreen::restartAt()), the space that stands in for it is a delimiter of that
     * zone: its attributes are written just before it, which wait, as in the content, if that
     * character isn't a space
     */
    public function priorCharacter(Position $position, Attributes $attributes, ?Zone $delimiter): void
    {
        $delimiter ??= $this->shown->restartAt($position->row, $position, ' ', $attributes);
        $this->out->priorCharacter($position, $attributes, $delimiter);
    }

    public function clear(): void
    {
        $this->shown->clear();
        $this->out->clear();
    }

    public function raw(string $bytes): void
    {
        $this->out->raw($bytes);
    }

    /**
     * CAN, moved: the cleared cells of the moved row stop at the screen's last column
     * (MovedWriter::clearLine()). Moved left, they must stop before the columns that came
     * from beyond the screen: its spaces are written one by one instead, each told to this
     * writer as drawn (ClearedSpaces): the first a delimiter (delimiter(): written while it
     * shows), the others as any space (glyph(): one where the zone of the columns gone off
     * the screen starts again a delimiter, a tall one's top half in the zone of the row
     * above)
     */
    public function clearLine(Position $position, Attributes $attributes, ?Zone $delimiter): void
    {
        if ($position->row !== 0 && $this->move->isLeft()) {
            (new ClearedSpaces($position, $attributes, $delimiter))->tellTo($this);
            return;
        }
        // A delimiter drawn over, on its row and in double height the row above: its zone
        // doesn't last, nor is it written
        $this->out->clearLine($position, $attributes, $this->shown->shows($position, $attributes) ? $delimiter : null);
    }
}
