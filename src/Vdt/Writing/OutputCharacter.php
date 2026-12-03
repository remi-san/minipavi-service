<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

/**
 * A character Writer puts in its output for a cell (RepeatingOutput): bytes (CharacterBytes),
 * or the character printed before the content (PriorCharacter), each repeated its own way
 *
 * @internal
 */
interface OutputCharacter
{
    /**
     * Puts this character, or one more repetition of it, in output
     */
    public function putIn(RepeatingOutput $output): void;
}
