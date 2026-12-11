<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html\HtmlClient;

use MiniPaviService\Client\Html\HtmlClient;
use MiniPaviService\Client\Html\HtmlField;
use MiniPaviService\Client\Html\HtmlForm;
use MiniPaviService\Client\Html\HtmlInput;
use MiniPaviService\Gateway\Command\Command;
use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Minitel\FormField;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputForm;
use MiniPaviService\Minitel\Mask;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Tests\Support\Http\BrowserPages;
use MiniPaviService\Tests\Support\Http\HtmlClients;
use MiniPaviService\Tests\Support\Http\HttpRequests;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the browser posts back with a key, which may be anything, held to the input the
 * service asked for, as the gateway holds what a Minitel sends (MiniPavi 1.6.1,
 * MiniPavi::receiveFromUser()): a line per field of the input, each no longer than its field,
 * without control characters
 */
#[CoversClass(HtmlClient::class)]
#[CoversClass(HtmlField::class)]
#[CoversClass(HtmlForm::class)]
#[CoversClass(HtmlInput::class)]
final class HtmlClientHeldInputTest extends TestCase
{
    /**
     * An input, the lines posted with it, and those the controller gets
     *
     * @return iterable<string, array{Command, list<string>, list<string>}>
     */
    public static function linesPosted(): iterable
    {
        $textField = new InputCommand(new InputField(new Span(new Position(5, 1), 5)));
        $message = new InputCommand(new InputField(new Span(new Position(5, 1), 5), lines: 3));
        $form = new FormCommand(new InputForm([
            new FormField('name', new Span(new Position(1, 1), 4)),
            new FormField('code', new Span(new Position(2, 1), 2), new Mask('*')),
        ]));

        yield 'as many as the fields' => [$form, ['Al', '12'], ['Al', '12']];
        // As the gateway: a line per field, empty if nothing was typed in it
        yield 'none' => [$textField, [], ['']];
        yield 'fewer than the fields' => [$message, ['ab'], ['ab', '', '']];
        yield 'more than the fields' => [$textField, ['abc', 'second line'], ['abc']];
        yield 'longer than a field' => [$form, ['Alice', '1234'], ['Alic', '12']];
        // Characters, not bytes
        yield 'accented, longer than a field' => [$textField, ['éèàçêù'], ['éèàçê']];
        yield 'control characters' => [
            $message,
            ["a\x1Bb\nc", "\x00\x08\x7F\u{85}d", "e\tf\r"],
            ['abc', 'd', 'ef'],
        ];
        // Removed before the line is cut: what is left of it, up to the field's length
        yield 'control characters, then longer than a field' => [$textField, ["\x1B[2Jabcdefgh"], ['[2Jab']];
        // As the gateway sends it: UTF-8
        yield 'not UTF-8' => [$textField, ["ab\xFFc"], ['ab?c']];
    }

    /**
     * @param list<string> $posted
     * @param list<string> $content
     */
    #[DataProvider('linesPosted')]
    public function testTheLinesAreHeldToTheFieldsOfTheInput(Command $input, array $posted, array $content): void
    {
        $page = HtmlClients::page(new GatewayResponse(new Vdt(), '{}', $input));

        $request = self::requestOf(['content' => $posted] + BrowserPages::posted($page, 'ENVOI'));

        self::assertSame($content, $request->content);
    }

    public function testTheLinesHeldAreThoseKeptAfterAResponseWithoutInput(): void
    {
        $page = HtmlClients::page(
            new GatewayResponse(new Vdt(), '{}', new InputCommand(new InputField(new Span(new Position(5, 1), 5)))),
        );
        $waiting = HtmlClients::page(new GatewayResponse(new Vdt(), '{}'), ['content' => [
            "abc\x1Bdefgh",
            'second line',
        ]] + BrowserPages::posted($page, 'ENVOI'));

        self::assertSame(['abcde'], self::requestOf(BrowserPages::posted($waiting, 'SUITE'))->content);
    }

    /**
     * The request the client reads from what the browser posts
     *
     * @param array<string, mixed> $form
     */
    private static function requestOf(array $form): GatewayRequest
    {
        return HtmlClients::client()
            ->exchange(HttpRequests::posting('Mozilla/5.0', [], $form), HtmlClients::SERVICE_URL)
            ->request();
    }
}
