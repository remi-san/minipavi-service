<?php

declare(strict_types=1);

namespace MiniPaviService\Gateway\Command;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\InputValues;

/**
 * Command reading what the user types on a page (Page::inputCommand()), sent with
 * RunCommand::readInput(): an input field (InputCommand) or a form (FormCommand). It is
 * prefilled, and names what comes back, its own way: by line for a field, by name for a form.
 */
interface ReadingCommand extends Command
{
    /**
     * This command, its fields prefilled with prefill (what isn't given is empty)
     *
     * @throws InvalidValueException for a prefill the input can't take, e.g. a text for a
     *                               masked field
     */
    public function prefilledWith(InputValues $prefill): static;

    /**
     * What the gateway sends back for this command (GatewayRequest::$content, one text per
     * line or field, in order), as its values
     *
     * @param list<string> $content
     */
    public function valuesOf(array $content): InputValues;
}
