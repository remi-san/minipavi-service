<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Gateway\Command;

use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Minitel\FormField;
use MiniPaviService\Minitel\InputForm;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use PHPUnit\Framework\TestCase;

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
}
