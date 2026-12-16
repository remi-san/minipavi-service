<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Playing\Token;

use MiniPaviService\Minitel\Scroll;
use MiniPaviService\Vdt\Playing\Pen;
use MiniPaviService\Vdt\Screen\Cursor;

/**
 * Sets scrolling (Minitel\Scroll, a PRO2 sequence): roll mode, in which the screen scrolls past
 * the last row and before row 1, or page mode, in which the cursor wraps (Screen\ScreenMode)
 *
 * @internal
 */
final readonly class ScrollSetting extends ErasingNothing
{
    public function __construct(
        private Scroll $scroll,
    ) {
        parent::__construct($scroll->sequence());
    }

    public function playOn(Cursor $cursor, Pen $pen): void
    {
        $pen->setScroll($cursor, $this->scroll);
    }
}
