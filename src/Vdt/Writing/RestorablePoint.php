<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Vdt\Screen\CursorSnapshot;

/**
 * A point of content where the cursor is restorable (CursorSnapshot::isRestorable()), from
 * which StillShownWriter writes the content again: what was drawn before it, the cursor and
 * the modes there, then the content after it as it is. Immutable.
 *
 * @internal
 */
final readonly class RestorablePoint
{
    /**
     * @param int             $length how many bytes of the content come before it
     * @param int             $drawn  how many characters were drawn before it
     * @param ?DrawnCharacter $last   the last of them since the last clear screen; null if none
     */
    public function __construct(
        public int $length,
        public CursorSnapshot $cursor,
        public int $drawn,
        public ?DrawnCharacter $last,
        public KeptModes $modes,
    ) {}
}
