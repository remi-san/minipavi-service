<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;

/**
 * An input command as JSON, both ways: how HtmlForm posts it back with the page, to know, when
 * the page is posted, which fields the user filled in
 */
final readonly class InputCommandJson
{
    /**
     * The command from its JSON (encode()), null if there is none or it can't be read: what
     * the browser posts back may be anything
     */
    public function decode(string $json): ?InputCommand
    {
        $command = json_decode($json, associative: true);
        // Without its position and size, there is no field
        $row = $command['row'] ?? null;
        $col = $command['col'] ?? null;
        $length = $command['length'] ?? null;
        $lines = $command['lines'] ?? null;
        if (!(\is_int($row) && \is_int($col) && \is_int($length) && \is_int($lines))) {
            return null;
        }
        $validWith = [];
        foreach (\is_array($command['validWith'] ?? null) ? $command['validWith'] : [] as $name) {
            $key = \is_string($name) ? FunctionKey::tryFrom($name) : null;
            if ($key === null) {
                continue;
            }
            $validWith[] = $key;
        }
        $prefill = array_values(array_map(
            static fn(mixed $line) => \is_string($line) ? $line : '',
            \is_array($command['prefill'] ?? null) ? $command['prefill'] : [],
        ));
        // What is missing (or can't be read, e.g. no key it knows) has the field's defaults:
        // validated with Send, spaces shown as dots
        $given = ['cursor' => ($command['cursor'] ?? true) === true];
        if ($validWith !== []) {
            $given['validWith'] = $validWith;
        }
        if (\is_string($command['spaceChar'] ?? null)) {
            $given['spaceChar'] = $command['spaceChar'];
        }
        try {
            $field = new InputField(new Span(new Position($row, $col), $length), $lines, ...$given);
        } catch (InvalidValueException) {
            // Off the screen
            return null;
        }

        return new InputCommand($field, InputValues::lines(...$prefill));
    }

    /**
     * The command as JSON, read back by decode()
     *
     * @throws \JsonException if it can't be written
     */
    public function encode(InputCommand $command): string
    {
        $field = $command->field;

        // Text that isn't UTF-8 (e.g. a prefill from a service that isn't) is replaced (U+FFFD)
        // rather than losing the whole command; any other failure throws
        return json_encode(
            [
                'row' => $field->span->start->row,
                'col' => $field->span->start->col,
                'length' => $field->span->length,
                'lines' => $field->lines,
                // Each key as its value
                'validWith' => $field->validWith,
                'cursor' => $field->cursor,
                'spaceChar' => $field->spaceChar,
                'prefill' => $command->prefill->texts(),
            ],
            JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE,
        );
    }
}
