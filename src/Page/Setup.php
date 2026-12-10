<?php

declare(strict_types=1);

namespace MiniPaviService\Page;

use MiniPaviService\Minitel\Keyboard;
use MiniPaviService\Minitel\LocalEcho;
use MiniPaviService\Minitel\Scroll;
use MiniPaviService\Vdt\Vdt;

/**
 * How a page sets up the Minitel around its drawing (attributes keyboard, echo and scroll of
 * <page>): keyboard and echo are left as they are when null. The page is drawn in page mode,
 * as the screen is modelled: in roll mode, writing the last cell of the last row would scroll
 * the screen up (MiniPavi's emulator, decoder.js, moveCursor()). Then the Minitel is left in
 * the scroll's mode: roll mode is switched on once the page is drawn
 */
final readonly class Setup
{
    // The mode a page is drawn in, as the screen is modelled: page mode
    private const DRAWN_IN = Scroll::Off;

    /**
     * @param ?Scroll $scroll the mode the Minitel is left in once the page is drawn; null:
     *                        the one it is drawn in, page mode
     */
    public function __construct(
        private ?Keyboard $keyboard = null,
        private ?LocalEcho $localEcho = null,
        private ?Scroll $scroll = null,
    ) {}

    /**
     * The drawing, set up: the keyboard and echo given, the mode it is drawn in, the drawing,
     * then the scroll's mode if it is another
     */
    public function around(Vdt $drawing): Vdt
    {
        $leftIn = $this->scroll ?? self::DRAWN_IN;

        return Vdt::join(
            new Vdt(
                ($this->keyboard?->sequence() ?? '') . ($this->localEcho?->sequence() ?? '')
                    . self::DRAWN_IN->sequence(),
            ),
            $drawing,
            new Vdt($leftIn === self::DRAWN_IN ? '' : $leftIn->sequence()),
        );
    }
}
