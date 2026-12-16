<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html\HtmlClient;

use MiniPaviService\Client\Html\HtmlClient;
use MiniPaviService\Client\Html\HtmlCommandRenderer;
use MiniPaviService\Client\Html\HtmlExchange;
use MiniPaviService\Client\Html\HtmlForm;
use MiniPaviService\Client\Html\HtmlPageState;
use MiniPaviService\Client\Html\HtmlServiceCalls;
use MiniPaviService\Client\Html\PostedForm;
use MiniPaviService\Gateway\Command\CallMode;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Gateway\Command\ServiceCallCommand;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Message\FrameworkMessage;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\ConnectionCode;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Tests\Support\Http\BrowserPages;
use MiniPaviService\Tests\Support\Http\HtmlClients;
use MiniPaviService\Tests\Support\Http\QueuedResponder;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Calls to a service at once (ServiceCallCommand), which the HTML view makes as the gateway
 * does when they call this service, without waiting for a key
 */
#[CoversClass(HtmlClient::class)]
#[CoversClass(HtmlCommandRenderer::class)]
#[CoversClass(HtmlExchange::class)]
#[CoversClass(HtmlForm::class)]
#[CoversClass(HtmlPageState::class)]
#[CoversClass(HtmlServiceCalls::class)]
#[CoversClass(PostedForm::class)]
final class HtmlClientCallsTest extends TestCase
{
    public function testADirectCallToTheServiceRunsTheNextRequestAtOnce(): void
    {
        $service = new QueuedResponder(
            new GatewayResponse(
                Vdt::position(new Position(row: 2))->append(Vdt::text('Suite')),
                '{"route":"next"}',
                new InputCommand(new InputField(new Span(new Position(5, 1), 10), validWith: [FunctionKey::Send])),
            ),
        );

        $html = HtmlClients::page(
            new GatewayResponse(
                Vdt::position(new Position(row: 1))->append(Vdt::text('Ici')),
                '{"route":"here"}',
                new ServiceCallCommand(HtmlClients::SERVICE_URL, CallMode::Direct),
            ),
            ['key' => 'ENVOI', 'context' => '{"route":"before"}']
            + HtmlClients::signed('{"route":"before"}', lines: ['abc']),
            service: $service,
        );

        // As the gateway calls it: fctn DIRECT, which is no key, the lines it still has from
        // the last input, and the context of the response
        self::assertEquals([new GatewayRequest(null, ['abc'], '{"route":"here"}')], $service->requests);
        // Both responses shown, the page waiting for the second one's input
        $shown = BrowserPages::shownText($html);
        self::assertStringContainsString('Ici', $shown);
        self::assertStringContainsString('Suite', $shown);
        self::assertSame('{"route":"next"}', BrowserPages::hiddenValues($html)['context'] ?? null);
        self::assertCount(1, BrowserPages::fields($html));
    }

    public function testAConnectionToTheServiceItselfIsANewConnectionAtOnce(): void
    {
        $service = new QueuedResponder(new GatewayResponse(Vdt::text('Accueil'), '{"route":"home"}'));

        $html = HtmlClients::page(
            // Without a context, which the gateway doesn't replace
            new GatewayResponse(
                Vdt::text('Au revoir'),
                '',
                new ServiceCallCommand(HtmlClients::SERVICE_URL, CallMode::Connect),
            ),
            ['key' => 'ENVOI', 'context' => '{"route":"before"}']
            + HtmlClients::signed('{"route":"before"}', lines: ['abc']),
            service: $service,
        );

        // Called as by the gateway: fctn DIRECTCNX, a new connection, with the context it kept,
        // the response's being empty (MiniPavi 1.6.1, MiniPavi::processResponseFromService())
        self::assertEquals(
            [new GatewayRequest(ConnectionCode::DirectConnect, ['abc'], '{"route":"before"}')],
            $service->requests,
        );
        self::assertSame('Au revoirAccueil', trim(BrowserPages::shownText($html)));
        self::assertSame('{"route":"home"}', BrowserPages::hiddenValues($html)['context'] ?? null);
    }

    public function testAConnectionsContextReplacesTheOneKept(): void
    {
        $service = new QueuedResponder(new GatewayResponse(Vdt::text('Accueil'), '{"route":"home"}'));

        HtmlClients::page(
            // A new session's, as a call as a new connection is sent (CallMode::contextSent())
            new GatewayResponse(
                Vdt::text('Au revoir'),
                '{"route":"start"}',
                new ServiceCallCommand(HtmlClients::SERVICE_URL, CallMode::Connect),
            ),
            ['key' => 'ENVOI', 'context' => '{"route":"before"}']
            + HtmlClients::signed('{"route":"before"}', lines: ['abc']),
            service: $service,
        );

        // Called with the response's context, nothing of the one before; but with the lines
        // typed, which the gateway still has
        self::assertEquals(
            [new GatewayRequest(ConnectionCode::DirectConnect, ['abc'], '{"route":"start"}')],
            $service->requests,
        );
    }

    public function testTheGatewayMakesFiveCallsInARowAtMost(): void
    {
        $call = new ServiceCallCommand(HtmlClients::SERVICE_URL, CallMode::Direct);
        $responses = array_map(
            static fn(int $n) => new GatewayResponse(Vdt::text((string) $n), "{\"n\":{$n}}", $call),
            range(1, end: 6),
        );
        $service = new QueuedResponder(...$responses);

        $html = HtmlClients::page(new GatewayResponse(Vdt::text('0'), '{"n":0}', $call), service: $service);

        // The sixth response's call isn't made: the page waits for a key, the next one with the
        // fifth response's context
        self::assertCount(5, $service->requests);
        self::assertSame('{"n":4}', $service->requests[4]->context);
        self::assertSame('012345', trim(BrowserPages::shownText($html)));
        self::assertSame('{"n":5}', BrowserPages::hiddenValues($html)['context'] ?? null);
        self::assertSame([], BrowserPages::fields($html));
    }

    public function testConnectionsToTheServiceItselfPastTheLimitKeepTheLastContext(): void
    {
        $connect = new GatewayResponse(
            Vdt::text('x'),
            '',
            new ServiceCallCommand(HtmlClients::SERVICE_URL, CallMode::Connect),
        );
        $service = new QueuedResponder(...array_fill(0, count: 5, value: $connect));

        $html = HtmlClients::page($connect, ['key' => 'ENVOI', 'context' => '{"route":"before"}'], service: $service);

        // No response gave a context: the gateway keeps the one it had, sends it with each call,
        // and the next key with it
        self::assertSame(
            array_fill(0, count: 5, value: '{"route":"before"}'),
            array_map(static fn(GatewayRequest $request) => $request->context, $service->requests),
        );
        self::assertSame('xxxxxx', trim(BrowserPages::shownText($html)));
        self::assertSame('{"route":"before"}', BrowserPages::hiddenValues($html)['context'] ?? null);
    }

    public function testADirectCallToAnotherServiceIsBlocked(): void
    {
        $service = new QueuedResponder();

        $html = HtmlClients::page(
            new GatewayResponse(
                Vdt::text('Ailleurs'),
                '{"route":"here"}',
                new ServiceCallCommand('https://example.org/', CallMode::Direct),
            ),
            ['key' => 'ENVOI', 'context' => '{"route":"before"}'],
            service: $service,
        );

        // As leaving with a new connection: the user stays where they were
        self::assertSame([], $service->requests);
        self::assertStringNotContainsString('Ailleurs', BrowserPages::shownText($html));
        self::assertStringContainsString(
            (new MessagesXmlParser())->defaults()->get(FrameworkMessage::WebLeave),
            BrowserPages::shownText($html),
        );
        self::assertSame('{"route":"before"}', BrowserPages::hiddenValues($html)['context'] ?? null);
    }

    public function testACallTheServiceDoesntRespondToShowsWhatWasDrawn(): void
    {
        $service = new QueuedResponder(null);

        $html = HtmlClients::page(
            new GatewayResponse(
                Vdt::text('Ici'),
                '{"route":"here"}',
                new ServiceCallCommand(HtmlClients::SERVICE_URL, CallMode::Direct),
            ),
            service: $service,
        );

        // The next key continues the session the call was made in
        self::assertSame('Ici', trim(BrowserPages::shownText($html)));
        self::assertSame('{"route":"here"}', BrowserPages::hiddenValues($html)['context'] ?? null);
        self::assertSame([], BrowserPages::fields($html));
    }
}
