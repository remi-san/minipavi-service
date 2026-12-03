<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Vdt\Videotex;

/**
 * The bytes Writer writes, a character sent again right after itself repeated with REP when
 * that is shorter, as is the character printed before the content. The repetitions wait until
 * anything else is sent.
 *
 * @internal
 */
final class RepeatingOutput
{
    private string $vdt = '';
    // Last character sent, and how many more times it is to be repeated
    private ?string $pending = null;
    /** @var non-negative-int */
    private int $repeat = 0;
    // How many times the character printed before the content is to be written with REP
    /** @var non-negative-int */
    private int $priors = 0;

    /**
     * A character, or one more repetition of the last one sent. Writer stops them at the end
     * of the row, within what a REP gives (Videotex::MAX_REPEAT)
     */
    public function put(string $bytes): void
    {
        if ($this->pending === $bytes) {
            $this->repeat++;
            return;
        }
        $this->flush();
        $this->vdt .= $bytes;
        $this->pending = $bytes;
    }

    /**
     * One more repetition of the character printed before the content
     */
    public function putPrior(): void
    {
        $this->priors++;
    }

    /**
     * Bytes sent as they are, after the repetitions waiting
     */
    public function send(string $bytes): void
    {
        $this->flush();
        $this->vdt .= $bytes;
    }

    /**
     * The bytes sent so far, including the repetitions that were still waiting
     */
    public function toString(): string
    {
        $this->flush();
        return $this->vdt;
    }

    // Sends the repetitions of the last character: REP, or the character again when shorter;
    // or those of the character printed before the content, REP
    private function flush(): void
    {
        $repeated = str_repeat($this->pending ?? '', $this->repeat);
        $this->vdt .= \strlen($repeated) <= 2 ? $repeated : Videotex::repeat($this->repeat);
        $this->pending = null;
        $this->repeat = 0;
        if ($this->priors > 0) {
            $this->vdt .= Videotex::repeat($this->priors);
            $this->priors = 0;
        }
    }
}
