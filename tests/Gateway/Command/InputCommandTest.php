<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Gateway\Command;

use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Mask;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InputCommand::class)]
final class InputCommandTest extends TestCase
{
    public function testAMaskedFieldIsntPrefilled(): void
    {
        $field = new InputField(new Span(new Position(5, 10), 10), mask: new Mask('*'));

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            "A masked field isn't prefilled: the gateway would show its prefill as it is, not masked",
        );

        (new InputCommand($field))->prefilledWith(InputValues::lines('secret'));
    }

    public function testAMaskedFieldIsReadWithoutPrefill(): void
    {
        $field = new InputField(new Span(new Position(5, 10), 10), mask: new Mask('*'));

        self::assertSame([], (new InputCommand($field))->prefill->texts());
        self::assertSame([''], (new InputCommand($field, InputValues::lines('')))->prefill->texts());
    }

    public function testReadsWhatWasTypedLineByLine(): void
    {
        $message = new InputField(new Span(new Position(5, 1), 40), lines: 2);

        self::assertSame(['Bonjour', 'Rémi'], (new InputCommand($message))->valuesOf(['Bonjour', 'Rémi'])->texts());
    }

    public function testReadsWhatWasTypedBoundedByTheField(): void
    {
        $field = new InputField(new Span(new Position(5, 10), 4));

        self::assertSame(['abcd'], (new InputCommand($field))->valuesOf(['abcdef', 'gh'])->texts());
    }
}
