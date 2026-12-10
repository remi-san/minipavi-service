<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Playing\ClearedSpaces;
use MiniPaviService\Vdt\Playing\Player;
use MiniPaviService\Vdt\Playing\ScreenListener;
use MiniPaviService\Vdt\Playing\StandInSpace;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Screen\Zones;
use MiniPaviService\Vdt\Vdt;
use MiniPaviService\Vdt\Videotex;

/**
 * Writes what the last clear screen (FF) of content leaves of what comes before it: row 0,
 * the status line, which FF doesn't clear, written again from the characters that still show
 * on it (Writer), then the last character drawn, which a REP after the FF draws again, drawn
 * where the FF clears it. What ClearScreens::fromLast() keeps before the FF: as it writes only
 * what still shows, content trimmed again and again doesn't grow. It keeps only what row 0
 * shows, so its memory is bounded by the screen, not by what the content draws. It listens to
 * one content only, so only write() builds it.
 *
 * @internal
 */
final class StillShownWriter implements ScreenListener
{
    // How many characters were drawn: the next one's number, in the order drawn
    private int $drawn = 0;

    /**
     * @var array<int, array{int, DrawnCharacter}> by column of row 0, the character it shows
     *      and its number: no more than the row's columns, whatever the content draws
     */
    private array $shown = [];

    /**
     * @var ?array{array<int, array{int, DrawnCharacter}>, ?string} what the last clear screen
     *      leaves, as shown and the last character drawn at that FF, written once the
     *      content is played, so that an FF costs no writing; null before one
     */
    private ?array $cleared = null;

    private function __construct() {}

    /**
     * What the last clear screen of the content leaves of what comes before it, to write
     * before that FF; empty without a clear screen
     */
    public static function write(Vdt $vdt): Vdt
    {
        $writer = new self();
        (new Player())->play($vdt, $writer);
        if ($writer->cleared === null) {
            return new Vdt('');
        }
        [$shown, $last] = $writer->cleared;

        return new Vdt(self::written($shown) . ($last === null ? '' : Videotex::HOME . $last));
    }

    public function glyph(Position $position, string $bytes, Attributes $attributes): void
    {
        $this->draw(new DrawnCharacter($position, $bytes, $attributes, delimiter: null));
    }

    public function delimiter(Position $position, Attributes $attributes, Zone $zone): void
    {
        $this->draw(new DrawnCharacter($position, ' ', $attributes, $zone));
    }

    /**
     * The character printed before the content, as the space that stands in for it
     * (StandInSpace), as the screen shows it
     */
    public function priorCharacter(Position $position, Attributes $attributes, ?Zone $delimiter): void
    {
        (new StandInSpace($position, $attributes, $delimiter))->tellTo($this);
    }

    /**
     * CAN at position: as the spaces it draws (ClearedSpaces)
     */
    public function clearLine(Position $position, Attributes $attributes, ?Zone $delimiter): void
    {
        (new ClearedSpaces($position, $attributes, $delimiter))->tellTo($this);
    }

    /**
     * What this clear screen leaves, kept to be written by write(): the characters still
     * shown on row 0, then, off row 0 (RS), the last character drawn, which the FF clears but
     * a REP after it draws again
     */
    public function clear(?string $last): void
    {
        $this->cleared = [$this->shown, $last];
    }

    public function raw(string $bytes): void
    {
        // Changes nothing the screen shows
    }

    /**
     * The characters shown on row 0, written in the order drawn, each once
     *
     * @param array<int, array{int, DrawnCharacter}> $shown by column, the character it shows
     *                                                      and its number
     */
    private static function written(array $shown): string
    {
        $characters = [];
        foreach ($shown as [$number, $character]) {
            $characters[$number] = $character;
        }
        ksort($characters);
        $writer = new Writer();
        $zones = new Zones();
        foreach ($characters as $character) {
            $character->writeWith($writer, $zones);
        }

        return $writer->vdt();
    }

    /**
     * Keeps a character drawn as the one the columns of row 0 it covers show, in place of the
     * one they showed (none for one drawn elsewhere, which isn't kept)
     */
    private function draw(DrawnCharacter $character): void
    {
        $number = $this->drawn++;
        foreach ($character->statusRowColumns() as $col) {
            $this->shown[$col] = [$number, $character];
        }
    }
}
