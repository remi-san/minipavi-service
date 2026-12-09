<?php

declare(strict_types=1);

namespace MiniPaviService\Gateway\Command;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputValues;

/**
 * Command reading an input field, as built by Page::inputCommand(), and sent to the gateway
 * with RunCommand::readInput(): the field, and what it is prefilled with, one text per line.
 * Each client sends it its own way (MiniPaviClient, through MiniPaviCliGateway, as MiniPavi's
 * InputTxt or InputMsg, HtmlClient as form fields).
 */
final readonly class InputCommand extends PrefilledCommand
{
    /**
     * @param ?InputValues $prefill text of the field, one per line (InputValues::lines());
     *                              null: none
     *
     * @throws InvalidValueException for a masked field prefilled with a text
     *                               (InputField::checkPrefill())
     */
    public function __construct(
        public InputField $field,
        ?InputValues $prefill = null,
    ) {
        parent::__construct($field, $prefill);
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
     * What was typed, one text per line, bounded by the field (InputField::valuesOf())
     */
    public function valuesOf(array $content): InputValues
    {
        return $this->field->valuesOf($content);
    }
}
