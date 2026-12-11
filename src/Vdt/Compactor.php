<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt;

use MiniPaviService\Vdt\Writing\StillShownWriter;

/**
 * Writes Videotex content again, compactly: what its screen still shows, each character
 * once, then the cursor as the content leaves it (its position and visibility, its
 * attributes, its character set and the zone attributes waiting), and the last character
 * drawn, which a REP draws again. It draws the same screen, and so does content drawn after
 * it, whatever drew it: its size is bounded by the screen, not by what the content drew
 * (StillShownWriter says when it keeps part of the content as it is).
 */
final readonly class Compactor
{
    /**
     * The content, written again from what it still shows
     */
    public function compact(Vdt $vdt): Vdt
    {
        return StillShownWriter::write($vdt);
    }
}
