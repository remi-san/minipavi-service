<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html;

use MiniPaviService\Client\Html\HtmlField;
use MiniPaviService\Client\Html\HtmlInput;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use PHPUnit\Framework\TestCase;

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
}
