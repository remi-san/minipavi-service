<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;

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
     * The inputs of an input field: one per line, prefilled with its lines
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
            );
        }

        return new self($fields, $field->validWith);
    }

    /**
     * Whether the key validates the input
     */
    public function isValidatedWith(FunctionKey $key): bool
    {
        return \in_array($key, $this->validWith, strict: true);
    }
}
