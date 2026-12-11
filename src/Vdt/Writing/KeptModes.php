<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Vdt\Videotex;

/**
 * The modes of the Minitel that bytes sent as they are set, which content written again keeps
 * (StillShownWriter): the cursor's visibility (CON or COF), as the last sequence setting it,
 * so that what is drawn after it on a Minitel goes on in it. It doesn't change what the screen
 * model (Screen) draws. Immutable.
 *
 * @internal
 */
final readonly class KeptModes
{
    /**
     * @param string $visibility the last CON or COF; '' before one
     */
    public function __construct(
        private string $visibility = '',
    ) {}

    /**
     * The modes once bytes sent as they are (a token of their own) are: the same, but for a
     * mode they set
     */
    public function after(string $bytes): self
    {
        return match ($bytes) {
            Videotex::CURSOR_ON, Videotex::CURSOR_OFF => new self($bytes),
            default => $this,
        };
    }

    /**
     * The sequences setting them
     */
    public function toString(): string
    {
        return $this->visibility;
    }
}
