<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;

/**
 * What HtmlClient's page reads, whichever command it comes from (HtmlCommandRenderer): its
 * inputs over the screen, in the order of the texts posted back, and the keys validating them
 * (the others are disabled)
 */
final readonly class HtmlInput
{
    /**
     * @param list<HtmlField> $fields in the order of the texts posted back
     * @param list<FunctionKey> $validWith
     */
    public function __construct(
        public array $fields,
        public array $validWith,
    ) {}

    /**
     * The inputs of an input field: one per line, prefilled with its lines, masked if it is,
     * each with the field's character for its empty cells, as the gateway draws a text field or
     * a message (MiniPavi 1.6.1, MiniPavi::addCommandInputTxt(), addCommandInputMsg())
     */
    public static function ofField(InputCommand $command): self
    {
        $field = $command->field;
        $start = $field->span->start;
        $prefill = $command->prefill->texts();
        $fields = [];
        for ($line = 0; $line < $field->lines; $line++) {
            $fields[] = new HtmlField(
                new Span(new Position($start->row + $line, $start->col), $field->span->length),
                $prefill[$line] ?? '',
                $field->mask,
                $field->display->spaceChar,
            );
        }

        return new self($fields, $field->validWith);
    }

    /**
     * The inputs of a form: one per field, in their order, prefilled by their names, each
     * masked if its field is, with the form's character for their empty cells, as the gateway
     * draws a form (MiniPavi 1.6.1, MiniPavi::addCommandInputForm())
     */
    public static function ofForm(FormCommand $command): self
    {
        $form = $command->form;
        $texts = $form->textsOf($command->prefill);
        $fields = [];
        foreach ($form->fields as $index => $field) {
            $fields[] = new HtmlField($field->span, $texts[$index], $field->mask, $form->display->spaceChar);
        }

        return new self($fields, $form->validWith);
    }

    /**
     * Whether the key validates the input
     */
    public function isValidatedWith(FunctionKey $key): bool
    {
        return \in_array($key, $this->validWith, strict: true);
    }

    /**
     * Checks the key posted validates the input, as only such a key reaches the service
     * through the gateway, which ignores the others (MiniPavi 1.6.1,
     * MiniPavi::receiveFromUser()). The page disables the others: only a page posted by hand
     * has one
     *
     * @throws RefusedPageException for a key that doesn't validate it
     */
    public function checkValidatedWith(FunctionKey $key): void
    {
        if (!$this->isValidatedWith($key)) {
            throw new RefusedPageException(
                "Posted {$key->value}, which doesn't validate the input ("
                . implode(', ', array_column($this->validWith, 'value'))
                . ')',
            );
        }
    }

    /**
     * The lines typed in the input, of those the browser posted (which may be anything), as
     * the gateway sends them: one per field, in their order, each as HtmlField::typed() (none
     * posted: empty); a line past the last field is left out
     *
     * @param list<string> $posted
     *
     * @return list<string>
     */
    public function typed(array $posted): array
    {
        $typed = [];
        foreach ($this->fields as $index => $field) {
            $typed[] = $field->typed($posted[$index] ?? '');
        }

        return $typed;
    }

    /**
     * The input as the Minitel shows it once the lines are typed in (one per field, in their
     * order: what the page posts), each field as HtmlField::drawn() (none typed: empty)
     *
     * @param list<string> $lines
     */
    public function drawn(array $lines): Vdt
    {
        $drawn = [];
        foreach ($this->fields as $index => $field) {
            $drawn[] = $field->drawn($lines[$index] ?? '');
        }

        return Vdt::join(...$drawn);
    }

    /**
     * The screen under the input: the cells of its fields blank (Screen::blanked()), in their
     * attributes, the fields showing their own text over them, where the gateway draws them
     * over what was there
     */
    public function over(Screen $screen): Screen
    {
        foreach ($this->fields as $field) {
            $screen = $screen->blanked($field->span);
        }

        return $screen;
    }
}
