<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;

/**
 * The input of HtmlClient's page as JSON, both ways: how HtmlForm posts it back with the page,
 * to show it again when leaving the service is blocked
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
                'masked' => $field->masked,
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
     * A field from its JSON, null without its position and size, or off the screen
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
                // Masked only if it says so: anything else isn't
                $field->isTrue('masked'),
            );
        } catch (InvalidValueException) {
            return null;
        }
    }
}
