<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\Scroll;
use MiniPaviService\Vdt\Videotex;

/**
 * The modes of the Minitel that bytes sent as they are set, which content written again keeps
 * (StillShownWriter): the cursor's visibility (CON or COF) and scrolling (Minitel\Scroll),
 * each as the last sequence setting it, so that what is drawn after it on a Minitel goes on in
 * them. Neither changes what the screen model (Screen) draws. Immutable.
 *
 * @internal
 */
final readonly class KeptModes
{
    /**
     * @param string $visibility the last CON or COF; '' before one
     * @param string $scrolling  the last Scroll sequence; '' before one
     */
    public function __construct(
        private string $visibility = '',
        private string $scrolling = '',
    ) {}

    /**
     * The modes once bytes sent as they are (a token of their own) are: the same, but for a
     * mode they set
     */
    public function after(string $bytes): self
    {
        return match ($bytes) {
            Videotex::CURSOR_ON, Videotex::CURSOR_OFF => new self($bytes, $this->scrolling),
            Scroll::On->sequence(), Scroll::Off->sequence() => new self($this->visibility, $bytes),
            default => $this,
        };
    }

    /**
     * The sequences setting them
     */
    public function toString(): string
    {
        return $this->visibility . $this->scrolling;
    }
}
