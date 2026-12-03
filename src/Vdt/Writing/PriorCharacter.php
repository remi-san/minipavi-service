<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

/**
 * The character printed before the content, which can't be known
 * (ScreenListener::priorCharacter()): Writer puts it with REP, which repeats it as long as
 * nothing was printed before (RepeatingOutput::putPrior()). Immutable.
 *
 * @internal
 */
final readonly class PriorCharacter implements OutputCharacter
{
    public function putIn(RepeatingOutput $output): void
    {
        $output->putPrior();
    }
}
