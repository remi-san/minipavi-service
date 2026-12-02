<?php

declare(strict_types=1);

namespace MiniPaviService\Gateway\Command;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\InputForm;
use MiniPaviService\Minitel\InputValues;

/**
 * Command reading a form, as built by Page::inputCommand() for a page with a <form>, and sent
 * to the gateway with RunCommand::readInput(): the form, and what its fields are prefilled
 * with, by name. Each client sends it its own way (MiniPaviClient, through MiniPaviCliGateway,
 * as MiniPavi's InputForm, HtmlClient as form fields).
 */
final readonly class FormCommand implements ReadingCommand
{
    public InputValues $prefill;

    /**
     * @param ?InputValues $prefill texts of the fields, by name (InputValues::fields()); a
     *                              field left out is empty; null: none
     *
     * @throws InvalidValueException for a prefill by line, naming a field the form doesn't
     *                               have, or a text for a masked field
     *                               (InputForm::checkPrefill())
     */
    public function __construct(
        public InputForm $form,
        ?InputValues $prefill = null,
    ) {
        $this->prefill = $prefill ?? InputValues::none();
        $form->checkPrefill($this->prefill);
    }

    public function sendWith(CommandSender $sender): mixed
    {
        return $sender->readForm($this);
    }

    public function prefilledWith(InputValues $prefill): static
    {
        return new static($this->form, $prefill);
    }

    /**
     * What was typed, by the name of each field
     */
    public function valuesOf(array $content): InputValues
    {
        return $this->form->valuesOf($content);
    }
}
