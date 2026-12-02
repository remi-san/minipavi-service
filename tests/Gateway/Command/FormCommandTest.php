<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Gateway\Command;

use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\FormField;
use MiniPaviService\Minitel\InputForm;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Mask;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FormCommand::class)]
#[CoversClass(FormField::class)]
final class FormCommandTest extends TestCase
{
    public function testIsPrefilledWithTheValuesGiven(): void
    {
        $form = new InputForm([new FormField('name', new Span(new Position(5, 10), 10))]);
        $prefill = InputValues::fields(['name' => 'Rémi']);

        self::assertEquals(InputValues::none(), (new FormCommand($form))->prefill);
        self::assertEquals(new FormCommand($form, $prefill), (new FormCommand($form))->prefilledWith($prefill));
    }

    public function testReadsWhatWasTypedByName(): void
    {
        $form = new InputForm([
            new FormField('name', new Span(new Position(5, 10), 10)),
            new FormField('city', new Span(new Position(6, 10), 10)),
        ]);

        self::assertSame('Paris', (new FormCommand($form))->valuesOf(['Rémi', 'Paris'])->get('city'));
    }

    public function testAMaskedFieldIsntPrefilled(): void
    {
        $form = new InputForm([new FormField('pin', new Span(new Position(5, 10), 10), new Mask('*'))]);

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage("Field \"pin\": a masked field isn't prefilled");

        (new FormCommand($form))->prefilledWith(InputValues::fields(['pin' => '1234']));
    }

    public function testNoPrefillLeavesEveryFieldEmpty(): void
    {
        $form = new InputForm([new FormField('name', new Span(new Position(5, 10), 10))]);

        self::assertSame([''], $form->textsOf((new FormCommand($form, InputValues::lines()))->prefill));
    }
}
