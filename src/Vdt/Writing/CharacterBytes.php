<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

/**
 * A character Writer puts as its bytes, repeated with REP when sent again right after itself
 * (RepeatingOutput::put()). Immutable.
 *
 * @internal
 */
final readonly class CharacterBytes implements OutputCharacter
{
    public function __construct(
        public string $bytes,
    ) {}

    public function putIn(RepeatingOutput $output): void
    {
        $output->put($this->bytes);
    }
}
