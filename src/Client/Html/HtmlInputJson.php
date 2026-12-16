<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputDisplay;
use MiniPaviService\Minitel\Mask;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;

/**
 * The input of HtmlClient's page as JSON, both ways: how HtmlForm posts it back with the page
 * (signed: PageSigner), to hold what is typed to it and to show it again when leaving the
 * service is blocked; and, without an input, the lines the gateway keeps
 */
final readonly class HtmlInputJson
{
    /**
     * The input from its JSON (encode()), null if there is none or it can't be read: what the
     * browser posts back may be anything
     */
    public function decode(string $json): ?HtmlInput
    {
        $input = PostedValues::of(json_decode($json, associative: true));
        $fields = [];
        foreach ($input->objects('fields') as $field) {
            $read = self::field($field);
            if ($read === null) {
                return null;
            }
            $fields[] = $read;
        }
        // Without a field, there is nothing to read
        if ($fields === []) {
            return null;
        }
        $validWith = [];
        foreach ($input->texts('validWith') as $name) {
            $key = FunctionKey::tryFrom($name);
            if ($key === null) {
                continue;
            }
            $validWith[] = $key;
        }

        // Without a key it knows, validated with Send, rather than no key at all, which would
        // disable every key of the page
        return new HtmlInput($fields, $validWith === [] ? [FunctionKey::Send] : $validWith);
    }

    /**
     * The input as JSON, read back by decode()
     *
     * @throws \JsonException if it can't be written
     */
    public function encode(HtmlInput $input): string
    {
        $fields = [];
        foreach ($input->fields as $field) {
            $fields[] = [
                'row' => $field->span->start->row,
                'col' => $field->span->start->col,
                'length' => $field->span->length,
                'text' => $field->text,
                // The character shown for each one typed, '' if none
                'mask' => $field->mask->character ?? '',
                'spaceChar' => $field->spaceChar,
            ];
        }

        // Text that isn't UTF-8 (e.g. a prefill from a service that isn't) is replaced (U+FFFD)
        // rather than losing the whole input; any other failure throws
        return json_encode(
            [
                'fields' => $fields,
                // Each key as its value
                'validWith' => $input->validWith,
            ],
            JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE,
        );
    }

    /**
     * The lines kept without an input (HtmlPageState::$lines) from their JSON (encodeLines()),
     * none if they can't be read
     *
     * @return list<string>
     */
    public function decodeLines(string $json): array
    {
        return PostedValues::of(json_decode($json, associative: true))->texts('lines');
    }

    /**
     * The lines kept without an input as JSON, read back by decodeLines()
     *
     * @param list<string> $lines
     *
     * @throws \JsonException if they can't be written
     */
    public function encodeLines(array $lines): string
    {
        // As the input's text (encode())
        return json_encode(['lines' => $lines], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * A field from its JSON, null without its position and size, off the screen, or with a
     * mask or a character for its empty cells that isn't one
     */
    private static function field(PostedValues $field): ?HtmlField
    {
        $row = $field->int('row');
        $col = $field->int('col');
        $length = $field->int('length');
        if ($row === null || $col === null || $length === null) {
            return null;
        }
        try {
            return new HtmlField(
                new Span(new Position($row, $col), $length),
                $field->text('text'),
                self::mask($field->text('mask')),
                // Written with one (HtmlInput): without one (e.g. a page from before it was
                // posted back), the default one
                self::spaceChar($field->text('spaceChar')),
            );
        } catch (InvalidValueException) {
            return null;
        }
    }

    /**
     * The character of a field's empty cells: InputDisplay::SPACE_CHAR for ''
     */
    private static function spaceChar(string $character): string
    {
        return $character === '' ? InputDisplay::SPACE_CHAR : $character;
    }

    /**
     * The mask of a field from its character: none for ''
     *
     * @throws InvalidValueException for a character that isn't a mask's
     */
    private static function mask(string $character): ?Mask
    {
        return $character === '' ? null : new Mask($character);
    }
}
