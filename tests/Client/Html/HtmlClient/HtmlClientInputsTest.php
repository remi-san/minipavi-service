<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html\HtmlClient;

use MiniPaviService\Client\Html\HtmlClient;
use MiniPaviService\Client\Html\HtmlCommandRenderer;
use MiniPaviService\Client\Html\HtmlExchange;
use MiniPaviService\Client\Html\HtmlField;
use MiniPaviService\Client\Html\HtmlPageState;
use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\FormField;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputForm;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Tests\Support\Http\BrowserPages;
use MiniPaviService\Tests\Support\Http\HtmlClients;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The input of a page of the HTML view, as the browser reads it: its fields, where they are
 * over the screen and what they show, and the keys the user can press
 */
#[CoversClass(HtmlClient::class)]
#[CoversClass(HtmlCommandRenderer::class)]
#[CoversClass(HtmlExchange::class)]
#[CoversClass(HtmlField::class)]
#[CoversClass(HtmlPageState::class)]
final class HtmlClientInputsTest extends TestCase
{
    public function testTextFieldOverTheScreen(): void
    {
        $html = HtmlClients::page(
            new GatewayResponse(
                new Vdt(),
                '{}',
                command: new InputCommand(
                    new InputField(new Span(new Position(24, 16), 2), validWith: [FunctionKey::Send]),
                    InputValues::lines('ab'),
                ),
            ),
        );

        self::assertSame(
            [['value' => 'ab', 'style' => BrowserPages::place(new Position(row: 24, col: 16), length: 2)]],
            BrowserPages::fields($html),
        );
        // What the user types in it (posted as the content, as fields() finds it): as long as
        // the field, typed in at once
        self::assertSame(['2'], BrowserPages::values($html, query: BrowserPages::fieldInputs() . '/@maxlength'));
        self::assertCount(1, BrowserPages::nodes($html, query: BrowserPages::fieldInputs() . '[@autofocus]'));
    }

    public function testMessageFieldHasAnInputPerLine(): void
    {
        $html = HtmlClients::page(
            new GatewayResponse(
                new Vdt(),
                '{}',
                command: new InputCommand(
                    new InputField(new Span(new Position(13, 1), 40), lines: 2, validWith: [FunctionKey::Send]),
                    InputValues::lines('l1', 'l2'),
                ),
            ),
        );

        self::assertSame(
            [
                ['value' => 'l1', 'style' => BrowserPages::place(new Position(row: 13), length: 40)],
                ['value' => 'l2', 'style' => BrowserPages::place(new Position(row: 14), length: 40)],
            ],
            BrowserPages::fields($html),
        );
        // The first line typed in at once
        self::assertSame(
            ['l1'],
            BrowserPages::values($html, query: BrowserPages::fieldInputs() . '[@autofocus]/@value'),
        );
    }

    public function testFormHasAnInputPerFieldInTheirOrder(): void
    {
        $html = HtmlClients::page(new GatewayResponse(new Vdt(), '{}', command: new FormCommand(
            new InputForm([
                new FormField('name', new Span(new Position(6, 8), 15)),
                new FormField('code', new Span(new Position(10, 8), 6)),
                new FormField('city', new Span(new Position(8, 8), 20)),
            ], validWith: [FunctionKey::Guide]),
            InputValues::fields(['city' => 'Paris', 'name' => 'Rémi']),
        )));

        // Posted back in the order of the form's fields: the content the gateway sends
        self::assertSame(
            [
                ['value' => 'Rémi', 'style' => BrowserPages::place(new Position(row: 6, col: 8), length: 15)],
                ['value' => '', 'style' => BrowserPages::place(new Position(row: 10, col: 8), length: 6)],
                ['value' => 'Paris', 'style' => BrowserPages::place(new Position(row: 8, col: 8), length: 20)],
            ],
            BrowserPages::fields($html),
        );
        self::assertSame(
            ['15', '6', '20'],
            BrowserPages::values($html, query: BrowserPages::fieldInputs() . '/@maxlength'),
        );
        self::assertSame(
            ['Rémi'],
            BrowserPages::values($html, query: BrowserPages::fieldInputs() . '[@autofocus]/@value'),
        );
        // Its keys, and Sommaire, which always validates a form
        self::assertSame(['SOMMAIRE', 'GUIDE'], BrowserPages::enabledKeys($html));
    }

    public function testKeysTheInputDoesntAcceptAreDisabled(): void
    {
        $html = HtmlClients::page(
            new GatewayResponse(
                new Vdt(),
                '{}',
                command: new InputCommand(
                    new InputField(new Span(new Position(1, 1), 1), validWith: [FunctionKey::Send, FunctionKey::Next]),
                ),
            ),
        );

        self::assertSame(['SUITE', 'ENVOI'], BrowserPages::enabledKeys($html));
        // Envoi first in the form: the key Enter presses in a field
        self::assertSame('ENVOI', BrowserPages::keys($html)[0]->getAttribute('value'));
        // Shown in the Minitel's layout, whatever their order in the form
        self::assertSame(
            array_map(static fn(FunctionKey $key) => $key->value, FunctionKey::cases()),
            BrowserPages::keysAsShown($html),
        );
    }

    public function testWithoutInputEveryKeyIsEnabled(): void
    {
        $html = HtmlClients::page(new GatewayResponse(new Vdt(), '{}'));

        self::assertSame(
            array_map(static fn(FunctionKey $key) => $key->value, FunctionKey::cases()),
            BrowserPages::keysAsShown($html),
        );
        self::assertCount(8, BrowserPages::enabledKeys($html));
        self::assertSame([], BrowserPages::fields($html));
    }

    public function testKeyLabelsAreMessages(): void
    {
        $html = HtmlClients::page(new GatewayResponse(new Vdt(), '{}'), messages: (new MessagesXmlParser())
            ->defaults()
            ->with([
                'key.send' => 'Valider',
            ]));

        self::assertSame(
            ['Valider'],
            BrowserPages::values($html, query: '//form//button[@name="key"][@value="ENVOI"]'),
        );
    }
}
