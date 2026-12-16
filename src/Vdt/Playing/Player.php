<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Playing;

use MiniPaviService\Vdt\Screen\Cursor;
use MiniPaviService\Vdt\Vdt;

/**
 * Plays Videotex content on a simulated Minitel screen, from page mode, as a Minitel starts:
 * follows the cursor (Screen\Cursor) and the attributes as the content moves and sets them,
 * scrolling included, and tells a ScreenListener what it draws. What Screen and Offset are built on.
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

    /**
     * Plays the content as play() does, telling the listener too where the cursor is before
     * each token (CursorListener::cursorAt()), and at the end, unless the content ends with a
     * sequence it cuts (Parser::isCutAt()): what is drawn after it would complete that one
     */
    public function playFollowingCursor(Vdt $vdt, CursorListener $listener): void
    {
        $content = $vdt->toString();
        $cursor = new Cursor();
        $pen = new Pen($listener);
        $offset = null;
        foreach ($this->parser->parse($content) as $offset => $token) {
            $listener->cursorAt($offset, $cursor->snapshot());
            $token->playOn($cursor, $pen);
        }
        if ($offset !== null && $this->parser->isCutAt($content, $offset)) {
            return;
        }
        $listener->cursorAt(\strlen($content), $cursor->snapshot());
    }
}
