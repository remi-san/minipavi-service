<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\ShownScreen;
use MiniPaviService\Vdt\Screen\Zone;

/**
 * The screen the content is drawing, as it shows once drawn (ShownScreen, not moved), up to
 * the clear screen that erases it or the end of the content, as Move moves it: where the zone
 * the columns going off the screen leave starts again (restartAt()).
 *
 * It goes on to the next screen at each clear screen (so it isn't readonly).
 *
 * @internal
 */
final class MovedShownScreen
{
    public function __construct(
        private ShownScreen $shown,
        private readonly Move $move,
    ) {}

    /**
     * The zone of row restarted (not moved) a delimiter written for bytes drawn at position
     * (not moved) starts again, if the zone the columns going off the screen leave starts
     * again there (ShownScreen::restart(), ZoneRestart::isAt()): a text cell written as a
     * space (Move::character() of the character drawn at position: a space, a character
     * whose right half only stays in column 1, #170, or the top half of a tall one alone on
     * the last row, #173), or the text character moved to column 1, which gives its place up
     * (#198), on a moved row (restarted is its row, or the row above for the top half of a
     * tall one). What is drawn there shows once drawn, so it is written
     */
    public function restartAt(int $restarted, Position $position, string $bytes, Attributes $attributes): ?Zone
    {
        if ($restarted === 0 || $attributes->isMosaic()) {
            return null;
        }
        $moved = $this->move->character($position, $bytes, $attributes);
        if ($moved === null) {
            return null;
        }
        $restart = $this->shown->restart($restarted, $this->move->firstCol(), $this->move->lastRow());
        if ($restart === null || !$restart->isAt($position, $moved->bytes, $attributes)) {
            return null;
        }

        return $restart->zone;
    }

    /**
     * Whether a text space drawn at position with these attributes shows once drawn
     * (ShownScreen::shows()): otherwise, it is drawn over
     */
    public function shows(Position $position, Attributes $attributes): bool
    {
        return $this->shown->shows($position, $attributes);
    }

    /**
     * Whether the top half of the tall text character drawn at position still shows, in zone
     * (ShownScreen::showsOnTop())
     */
    public function showsOnTop(Position $position, Zone $zone): bool
    {
        return $this->shown->showsOnTop($position, $zone);
    }

    /**
     * Goes on to the screen the clear screen erasing this one starts (ShownScreen::cleared())
     */
    public function clear(): void
    {
        $this->shown = $this->shown->cleared();
    }
}
