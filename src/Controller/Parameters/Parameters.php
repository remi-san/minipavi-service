<?php

declare(strict_types=1);

namespace MiniPaviService\Controller\Parameters;

use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;

/**
 * Parameters of a controller, as an immutable object (a readonly class with a property per
 * parameter), read typed in Request::$parameters, and kept by giving them to a Response.
 */
interface Parameters
{
    /**
     * The parameters from the values the context keeps, read with Values so that a missing or
     * invalid one gets its default
     */
    public static function fromValues(Values $values): static;

    /**
     * The values the context keeps: name => JSON value (text, number, bool, null or array)
     *
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
