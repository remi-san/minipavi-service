<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Playing;

use MiniPaviService\Vdt\Screen\CursorSnapshot;

/**
 * A ScreenListener also told, as Player plays content, where the cursor is between its
 * tokens (Player::playFollowingCursor())
 *
 * @internal
 */
interface CursorListener extends ScreenListener
{
    /**
     * The cursor once the first length bytes of the content are played: before each token,
     * and at the end of the content
     */
    public function cursorAt(int $length, CursorSnapshot $cursor): void;
}
