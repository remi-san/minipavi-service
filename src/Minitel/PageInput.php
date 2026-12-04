<?php

declare(strict_types=1);

namespace MiniPaviService\Minitel;

use MiniPaviService\InvalidValueException;

/**
 * What a page reads from the user: an input field (InputField), prefilled by line, or a form
 * (InputForm), prefilled by the name of each field. Each checks its prefill its own way.
 */
interface PageInput
{
    /**
     * Checks it can be prefilled with prefill
     *
     * @throws InvalidValueException for a prefill it can't take, e.g. a text for a masked
     *                               field
     */
    public function checkPrefill(InputValues $prefill): void;
}
