<?php

declare(strict_types=1);

namespace MiniPaviService;

use MiniPaviService\Gateway\Command\ReadingCommand;
use MiniPaviService\Message\Message;
use MiniPaviService\Message\MessagesException;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Vdt\Vdt;

/**
 * A screen of the service: what it shows on the Minitel, and how it reads what
 * the user types on it.
 */
interface Page
{
    /**
     * Videotex content of the page, for the user's terminal (Request::$terminal), which some
     * elements depend on (e.g. <endkey>)
     *
     * @param array<string, mixed> $data variables of a template
     */
    public function display(Terminal $terminal, array $data = []): Vdt;

    /**
     * Command reading the page's input (its field, InputCommand, or its form, FormCommand),
     * null if the page has none
     *
     * @param ?InputValues $prefill what its fields are prefilled with: the lines of a field
     *                              (InputValues::lines()), the fields of a form by name
     *                              (InputValues::fields()), e.g. what inputValues() read; null:
     *                              none
     *
     * @throws InvalidValueException for a form's prefill by line, or naming a field it doesn't
     *                               have, or a text for a masked field
     */
    public function inputCommand(?InputValues $prefill = null): ?ReadingCommand;

    /**
     * What the user typed in the page's input (Request::$content), as its values: by name for
     * a form (InputValues::get()), the lines of a field (and for a page without input)
     *
     * @param list<string> $content one text per line of the field, or per field of the form
     */
    public function inputValues(array $content): InputValues;

    /**
     * Text of a message for this page: the page's own (<message>), or the service's
     *
     * @param array<string, mixed> $variables values of its {{placeholders}} (Messages::get())
     *
     * @throws MessagesException for a message without text, or a placeholder without variable
     *                           or whose value isn't text
     */
    public function message(Message $message, array $variables = []): string;
}
