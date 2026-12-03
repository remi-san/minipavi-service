<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\ShownScreen;
use MiniPaviService\Vdt\Screen\Zone;

/**
 * The screen the content is drawing, as it shows once drawn (ShownScreen), seen through Move:
 * where a zone lost to the columns going off the screen starts again (restartAt()). It goes
 * on to the next screen at each clear screen.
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
     * The zone of row restarted that a delimiter written for the character drawn at position
     * starts again (ShownScreen::restart()), if the zone lost to the columns going off the
     * screen starts again there; restarted is its row, or the row above for a tall one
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
     * Whether a text space drawn at position shows once drawn, not drawn over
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
