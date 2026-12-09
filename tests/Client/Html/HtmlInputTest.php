<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html;

use MiniPaviService\Client\Html\HtmlField;
use MiniPaviService\Client\Html\HtmlInput;
use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Minitel\FormField;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputDisplay;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputForm;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Mask;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HtmlInput::class)]
final class HtmlInputTest extends TestCase
{
    public function testAnInputFieldIsAFieldPerLinePrefilledWithItsLines(): void
    {
        $input = HtmlInput::ofField(
            new InputCommand(
                new InputField(
                    new Span(new Position(20, 5), 10),
                    lines: 3,
                    validWith: [FunctionKey::Send, FunctionKey::Guide],
                ),
                InputValues::lines('a', 'b'),
            ),
        );

        self::assertEquals(
            new HtmlInput([
                new HtmlField(new Span(new Position(20, 5), 10), 'a'),
                new HtmlField(new Span(new Position(21, 5), 10), 'b'),
                new HtmlField(new Span(new Position(22, 5), 10)),
            ], [FunctionKey::Send, FunctionKey::Guide]),
            $input,
        );
        self::assertTrue($input->isValidatedWith(FunctionKey::Guide));
        self::assertFalse($input->isValidatedWith(FunctionKey::Next));
    }

    public function testAFormIsAFieldPerFieldPrefilledByName(): void
    {
        $input = HtmlInput::ofForm(new FormCommand(
            new InputForm([
                new FormField('name', new Span(new Position(6, 8), 15)),
                new FormField('city', new Span(new Position(8, 8), 20)),
            ]),
            InputValues::fields(['city' => 'Paris']),
        ));

        self::assertEquals(
            new HtmlInput([
                new HtmlField(new Span(new Position(6, 8), 15)),
                new HtmlField(new Span(new Position(8, 8), 20), 'Paris'),
            ], [FunctionKey::Send, FunctionKey::Summary]),
            $input,
        );
    }

    public function testAMaskedFieldIsMasked(): void
    {
        $field = HtmlInput::ofField(new InputCommand(
            new InputField(new Span(new Position(20, 5), 10), mask: new Mask('*')),
        ));
        $form = HtmlInput::ofForm(new FormCommand(new InputForm([
            new FormField('login', new Span(new Position(6, 8), 15)),
            new FormField('password', new Span(new Position(8, 8), 15), new Mask('*')),
        ])));

        self::assertEquals([new HtmlField(new Span(new Position(20, 5), 10), mask: new Mask('*'))], $field->fields);
        self::assertEquals(
            [
                new HtmlField(new Span(new Position(6, 8), 15)),
                new HtmlField(new Span(new Position(8, 8), 15), mask: new Mask('*')),
            ],
            $form->fields,
        );
    }

    public function testEachFieldHasTheCharacterOfTheEmptyCellsOfItsInput(): void
    {
        $display = new InputDisplay(spaceChar: '-');
        $field = HtmlInput::ofField(new InputCommand(
            new InputField(new Span(new Position(20, 5), 10), lines: 2, display: $display),
        ));
        $form = HtmlInput::ofForm(new FormCommand(new InputForm([new FormField(
            'login',
            new Span(new Position(6, 8), 15),
        )], display: $display)));

        self::assertSame(['-', '-'], array_map(static fn(HtmlField $field) => $field->spaceChar, $field->fields));
        self::assertSame(['-'], array_map(static fn(HtmlField $field) => $field->spaceChar, $form->fields));
    }

    public function testWithoutACharacterForTheEmptyCellsTheGatewaysIsTaken(): void
    {
        // MiniPavi 1.6.1: a space for a text field or a message (addCommandInputTxt(),
        // addCommandInputMsg()), a dot for a form (addCommandInputForm())
        $display = new InputDisplay(spaceChar: '');
        $field = HtmlInput::ofField(new InputCommand(
            new InputField(new Span(new Position(20, 5), 10), lines: 2, display: $display),
        ));
        $form = HtmlInput::ofForm(new FormCommand(new InputForm([new FormField(
            'login',
            new Span(new Position(6, 8), 15),
        )], display: $display)));

        self::assertSame([' ', ' '], array_map(static fn(HtmlField $field) => $field->spaceChar, $field->fields));
        self::assertSame(['.'], array_map(static fn(HtmlField $field) => $field->spaceChar, $form->fields));
    }
}
