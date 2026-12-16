<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt;

use MiniPaviService\Vdt\Writing\StillShownWriter;

/**
 * Writes Videotex content again, compactly, for the screen model (Screen), as the web view
 * posts its screen back: what its screen still shows, each character once, then the cursor
 * as the content leaves it (its position, its attributes, its character set and the zone
 * attributes waiting), and the last character drawn, which a REP draws again. It draws the
 * same screen in the model, and so does content drawn after it, whatever drew it, roll mode
 * included: its size is bounded by the screen, not by what the content drew (StillShownWriter
 * says when it keeps part of the content as it is, and how far a screen scrolled in roll
 * mode may take). Not for content sent to a Minitel: of the bytes sent as they
 * are, which the model doesn't draw, it keeps only the cursor's visibility and scrolling
 * (KeptModes), not the other PRO sequences, the whole screen or row attributes, nor the
 * redefined characters.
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
