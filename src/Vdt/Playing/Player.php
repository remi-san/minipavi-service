<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Playing;

use MiniPaviService\Vdt\Screen\Cursor;
use MiniPaviService\Vdt\Vdt;

/**
 * Plays Videotex content on a simulated Minitel screen in page mode: follows the cursor
 * (Screen\Cursor) and the attributes as the content moves and sets them, and tells a
 * ScreenListener what it draws. What Screen and Offset are built on.
 *
 * @internal
 */
final readonly class Player
{
    /**
     * @param Parser $parser cuts the content into tokens; stateless, so one can be shared
     */
    public function __construct(
        private Parser $parser = new Parser(),
    ) {}

    /**
     * Plays the content, telling the listener each character drawn (repetitions included),
     * delimiter, CAN, FF and the bytes sent as they are: each token plays what it does (Token)
     */
    public function play(Vdt $vdt, ScreenListener $listener): void
    {
        $cursor = new Cursor();
        $pen = new Pen($listener);
        foreach ($this->parser->parse($vdt->toString()) as $token) {
            $token->playOn($cursor, $pen);
        }
    }
}
