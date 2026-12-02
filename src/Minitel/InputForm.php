<?php

declare(strict_types=1);

namespace MiniPaviService\Minitel;

use MiniPaviService\InvalidValueException;

/**
 * Form of the Minitel screen: one-line fields where the user types, each read by its name
 * (<form> in the page XML format). Suite and Retour move to the next field and back,
 * Correction and Annulation edit the field, so none of them validates the form: one of the
 * validWith keys does, among Envoi, Répétition and Guide, and Sommaire always does (the
 * gateway doesn't let it be turned off).
 */
final readonly class InputForm
{
    // Fields of a form at most, as the gateway takes them
    public const MAX_FIELDS = 30;

    // Keys that can validate a form: the others move between its fields or edit them
    private const VALIDATING = [FunctionKey::Send, FunctionKey::Refresh, FunctionKey::Guide, FunctionKey::Summary];

    /** @var list<FunctionKey> keys validating the form, Sommaire always among them */
    public array $validWith;

    /**
     * @param list<FormField> $fields in the order Suite moves through them, the cursor starting
     *                                in the first
     * @param list<FunctionKey> $validWith keys validating the form, among Envoi, Répétition,
     *                                     Guide and Sommaire, which is added if missing
     * @param string $spaceChar shown in the empty cells of the fields
     *
     * @throws InvalidValueException for no field or more than MAX_FIELDS, two fields with the
     *                               same name or sharing a cell, or a key that can't validate a
     *                               form
     */
    public function __construct(
        public array $fields,
        array $validWith = [FunctionKey::Send],
        public bool $cursor = true,
        public string $spaceChar = '.',
    ) {
        $count = \count($fields);
        if ($count < 1 || $count > self::MAX_FIELDS) {
            throw new InvalidValueException('A form has 1 to ' . self::MAX_FIELDS . " fields, not {$count}");
        }
        foreach ($fields as $index => $field) {
            foreach (\array_slice($fields, offset: 0, length: $index) as $before) {
                if ($before->name === $field->name) {
                    throw new InvalidValueException("Two fields of the form are named \"{$field->name}\"");
                }
                if ($before->overlaps($field)) {
                    throw new InvalidValueException("Fields \"{$before->name}\" and \"{$field->name}\" overlap");
                }
            }
        }
        foreach ($validWith as $key) {
            if (!\in_array($key, self::VALIDATING, strict: true)) {
                throw new InvalidValueException(
                    "{$key->value} can't validate a form: Suite, Retour, Correction and Annulation move between its fields or edit them",
                );
            }
        }
        $this->validWith = \in_array(FunctionKey::Summary, $validWith, strict: true)
            ? $validWith
            : [...$validWith, FunctionKey::Summary];
    }

    /**
     * What the gateway sent back (one text per field, in order), by the name of each field; a
     * field without text is empty
     *
     * @param list<string> $content
     */
    public function valuesOf(array $content): InputValues
    {
        $texts = [];
        foreach ($this->fields as $index => $field) {
            $texts[$field->name] = $content[$index] ?? '';
        }

        return InputValues::fields($texts);
    }

    /**
     * Checks prefill names fields of this form, so that a misspelt name isn't left out
     * unnoticed, and prefills a masked field with nothing (FormField::checkPrefill())
     *
     * @throws InvalidValueException for texts by line (InputValues::lines()), not by field
     *                               name, for a name that isn't a field of the form, or for
     *                               a masked field prefilled with a text
     */
    public function checkPrefill(InputValues $prefill): void
    {
        $names = $prefill->names();
        if ($names === [] && $prefill->texts() !== []) {
            throw new InvalidValueException('A form is prefilled by field name (InputValues::fields()), not by line');
        }
        $fields = array_map(static fn(FormField $field) => $field->name, $this->fields);
        foreach ($names as $name) {
            if (!\in_array($name, $fields, strict: true)) {
                throw new InvalidValueException(
                    "No field \"{$name}\" in the form to prefill (" . implode(', ', $fields) . ')',
                );
            }
        }
        foreach ($this->textsOf($prefill) as $index => $text) {
            $this->fields[$index]->checkPrefill($text);
        }
    }

    /**
     * The text of each field in values, in the order of the fields; a field without text is
     * empty
     *
     * @return list<string>
     */
    public function textsOf(InputValues $values): array
    {
        return array_map(static fn(FormField $field) => $values->has($field->name)
            ? $values->get($field->name)
            : '', $this->fields);
    }
}
