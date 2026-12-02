<?php

declare(strict_types=1);

namespace MiniPaviService\Gateway\Command;

use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputValues;

/**
 * Command reading an input field, as built by Page::inputCommand(), and sent to the gateway
 * with RunCommand::readInput(): the field, and what it is prefilled with, one text per line.
 * Each client sends it its own way (MiniPaviClient, through MiniPaviCliGateway, as MiniPavi's
 * InputTxt or InputMsg, HtmlClient as form fields).
 */
final readonly class InputCommand implements ReadingCommand
{
    public InputValues $prefill;

    /**
     * @param ?InputValues $prefill text of the field, one per line (InputValues::lines());
     *                              null: none
     */
    public function __construct(
        public InputField $field,
        ?InputValues $prefill = null,
    ) {
        $this->prefill = $prefill ?? InputValues::none();
    }

    public function sendWith(CommandSender $sender): mixed
    {
        return $sender->readInput($this);
    }

    public function prefilledWith(InputValues $prefill): static
    {
        return new static($this->field, $prefill);
    }

    /**
     * What was typed, one text per line
     */
    public function valuesOf(array $content): InputValues
    {
        return InputValues::lines(...$content);
    }
}
