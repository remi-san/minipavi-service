<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html\HtmlClient;

use MiniPaviService\Client\Html\HtmlClient;
use MiniPaviService\Client\Html\HtmlCommandRenderer;
use MiniPaviService\Client\Html\HtmlExchange;
use MiniPaviService\Client\Html\HtmlForm;
use MiniPaviService\Client\Html\HtmlPageState;
use MiniPaviService\Client\Html\PostedForm;
use MiniPaviService\Gateway\Command\CallMode;
use MiniPaviService\Gateway\Command\Command;
use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Gateway\Command\ServiceCallCommand;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Minitel\FormField;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputForm;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Tests\Support\Http\BrowserPages;
use MiniPaviService\Tests\Support\Http\HtmlClients;
use MiniPaviService\Tests\Support\Http\HttpRequests;
use MiniPaviService\Tests\Support\Http\QueuedResponder;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What was typed in an input, after a response without one (e.g. waiting for a key), as the
 * gateway keeps it (MiniPavi 1.6.1): only a new input command empties its lines, which it sends
 * again with each key until then
 */
#[CoversClass(HtmlClient::class)]
#[CoversClass(HtmlCommandRenderer::class)]
#[CoversClass(HtmlExchange::class)]
#[CoversClass(HtmlForm::class)]
#[CoversClass(HtmlPageState::class)]
#[CoversClass(PostedForm::class)]
final class HtmlClientTypedLinesTest extends TestCase
{
    public function testAKeyAfterAResponseWithoutInputSendsTheLinesTypedBefore(): void
    {
        $waiting = self::typedIn(self::textField(), ['XY'], new GatewayResponse(Vdt::text('Wait'), '{"n":1}'));

        self::assertEquals(
            new GatewayRequest(FunctionKey::Next, ['XY'], '{"n":1}'),
            self::requestOf($waiting, 'SUITE'),
        );
    }

    public function testTheLinesTypedAreSentAgainUntilANewInput(): void
    {
        $waiting = self::typedIn(self::textField(), ['XY'], new GatewayResponse(Vdt::text('Wait'), '{"n":1}'));
        $stillWaiting = HtmlClients::page(
            new GatewayResponse(Vdt::text('Again'), '{"n":2}'),
            BrowserPages::posted($waiting, 'SUITE'),
        );
        self::assertEquals(
            new GatewayRequest(FunctionKey::Previous, ['XY'], '{"n":2}'),
            self::requestOf($stillWaiting, 'RETOUR'),
        );

        // A new input: its own lines, what is typed in it
        $input = HtmlClients::page(
            new GatewayResponse(new Vdt(), '{"n":3}', self::textField()),
            BrowserPages::posted($stillWaiting, 'SUITE'),
        );
        self::assertEquals(new GatewayRequest(FunctionKey::Send, [''], '{"n":3}'), self::requestOf($input, 'ENVOI'));
    }

    public function testEachLineTypedIsSentAgainInItsOrder(): void
    {
        $form = new FormCommand(new InputForm([
            new FormField('name', new Span(new Position(1, 7), 4)),
            new FormField('city', new Span(new Position(2, 7), 4)),
        ]));

        $waiting = self::typedIn($form, ['Al', ''], new GatewayResponse(new Vdt(), '{}'));

        self::assertSame(['Al', ''], self::requestOf($waiting, 'SUITE')->content);
    }

    public function testACallAtOnceAfterAResponseWithoutInputSendsTheLinesTypedBefore(): void
    {
        $waiting = self::typedIn(self::textField(), ['XY'], new GatewayResponse(Vdt::text('Wait'), '{"n":1}'));
        $service = new QueuedResponder(new GatewayResponse(Vdt::text('Called'), '{"n":3}'));

        HtmlClients::page(
            new GatewayResponse(
                new Vdt(),
                '{"n":2}',
                new ServiceCallCommand(HtmlClients::SERVICE_URL, CallMode::Direct),
            ),
            BrowserPages::posted($waiting, 'SUITE'),
            service: $service,
        );

        self::assertEquals([new GatewayRequest(null, ['XY'], '{"n":2}')], $service->requests);
    }

    public function testTheLinesTypedArePostedAgainWhenLeavingIsBlocked(): void
    {
        $waiting = self::typedIn(self::textField(), ['XY'], new GatewayResponse(Vdt::text('Wait'), '{"n":1}'));

        $blocked = HtmlClients::page(
            new GatewayResponse(new Vdt(), '{}', HtmlClients::leaving()),
            BrowserPages::posted($waiting, 'SOMMAIRE'),
        );

        self::assertEquals(
            new GatewayRequest(FunctionKey::Next, ['XY'], '{"n":1}'),
            self::requestOf($blocked, 'SUITE'),
        );
    }

    /**
     * A field 10 cells long after "Type: " on row 1
     */
    private static function textField(): InputCommand
    {
        return new InputCommand(new InputField(new Span(new Position(1, 7), 10)));
    }

    /**
     * The page showing the response, after the lines were typed in the input and sent with
     * Envoi: the input is the first page's, with "Type: " before it
     *
     * @param list<string> $lines
     */
    private static function typedIn(Command $input, array $lines, GatewayResponse $response): string
    {
        $page = HtmlClients::page(
            new GatewayResponse(Vdt::position(new Position(row: 1))->append(Vdt::text('Type: ')), '{}', $input),
        );

        return HtmlClients::page($response, ['content' => $lines] + BrowserPages::posted($page, 'ENVOI'));
    }

    /**
     * The request the page sends when the key is pressed on it, as the browser posts it
     */
    private static function requestOf(string $html, string $key): GatewayRequest
    {
        return HtmlClients::client()
            ->exchange(
                HttpRequests::posting('Mozilla/5.0', [], BrowserPages::posted($html, $key)),
                HtmlClients::SERVICE_URL,
            )
            ->request();
    }
}
