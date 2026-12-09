<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html\HtmlClient;

use MiniPaviService\Client\Html\HtmlClient;
use MiniPaviService\Client\Html\HtmlCommandRenderer;
use MiniPaviService\Client\Html\HtmlExchange;
use MiniPaviService\Client\Html\HtmlField;
use MiniPaviService\Client\Html\HtmlPageState;
use MiniPaviService\Client\Html\PostedForm;
use MiniPaviService\Controller\Parameters\NoParameters;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response\ChangePage;
use MiniPaviService\Controller\Response\DisplayPage;
use MiniPaviService\Controller\Response\RunCommand;
use MiniPaviService\Core\Context\ContextSerializer;
use MiniPaviService\Core\Context\Signing\HmacContextSigner;
use MiniPaviService\Core\Context\Signing\SystemClock;
use MiniPaviService\Core\Routing\RouterBuilder;
use MiniPaviService\Core\Service;
use MiniPaviService\Core\Sessions;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Http\ServiceRunner;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\ConnectionCode;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputDisplay;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Tests\Support\Http\BrowserPages;
use MiniPaviService\Tests\Support\Http\HtmlClients;
use MiniPaviService\Tests\Support\Http\HttpRequests;
use MiniPaviService\Tests\Support\Http\MemoryLogger;
use MiniPaviService\Tests\Support\Http\QueuedResponder;
use MiniPaviService\Tests\Support\Service\CallbackController;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The requests the HTML view reads from the browser: a connection, the key pressed with what
 * was typed and the page it was pressed on, and the service it navigates
 */
#[CoversClass(HtmlClient::class)]
#[CoversClass(HtmlCommandRenderer::class)]
#[CoversClass(HtmlExchange::class)]
#[CoversClass(HtmlField::class)]
#[CoversClass(HtmlPageState::class)]
#[CoversClass(PostedForm::class)]
final class HtmlClientRequestsTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function connections(): iterable
    {
        yield 'no query' => [[]];
        // No other route than the default one: anything else is in the context
        yield 'a route' => [['route' => 'games']];
    }

    /**
     * @param array<string, string> $query
     */
    #[DataProvider('connections')]
    public function testFirstRequestIsAConnection(array $query): void
    {
        self::assertEquals(
            new GatewayRequest(ConnectionCode::Connect),
            HtmlClients::client()
                ->exchange(HttpRequests::to('Mozilla/5.0', $query), HtmlClients::SERVICE_URL)
                ->request(),
        );
    }

    public function testKeyPressedWithWhatWasTyped(): void
    {
        // The page the key is pressed on: its hidden values, posted back as they are
        $screen = Vdt::position(new Position(row: 1))->append(Vdt::text('Menu'));
        $page = HtmlClients::page(
            new GatewayResponse(
                $screen,
                '{"route":"menu"}',
                command: new InputCommand(
                    new InputField(
                        new Span(new Position(2, 1), 4),
                        validWith: [FunctionKey::Send, FunctionKey::Next],
                        display: new InputDisplay(cursor: false, spaceChar: ' '),
                    ),
                    InputValues::lines('ab'),
                ),
            ),
        );
        $form = ['key' => 'ENVOI', 'content' => ['36', '15']] + BrowserPages::hiddenValues($page);

        $exchange = HtmlClients::client()->exchange(
            HttpRequests::posting('Mozilla/5.0', ['route' => 'games'], $form),
            HtmlClients::SERVICE_URL,
        );

        self::assertEquals(
            new GatewayRequest(FunctionKey::Send, ['36', '15'], '{"route":"menu"}'),
            $exchange->request(),
        );
        // With the page posted back: a response leaving the service shows it again, its screen
        // and its input field
        $html = (string) $exchange
            ->respond(new GatewayResponse(new Vdt(), '{}', HtmlClients::leaving()), new QueuedResponder())
            ->getBody();
        self::assertStringContainsString('Menu', BrowserPages::shownText($html));
        // Placed over its cell by that style alone (what it places: HtmlRendererPageTest)
        self::assertSame(
            [['value' => 'ab', 'style' => BrowserPages::place(new Position(row: 2), length: 4)]],
            BrowserPages::fields($html),
        );
        // Underlined without a border, which would take a pixel of the cell from its text
        $rules = BrowserPages::cssRules($html);
        self::assertSame('0', $rules['.field']['border'] ?? null);
        foreach ($rules as $selector => $declarations) {
            if (!str_starts_with($selector, '.field')) {
                continue;
            }
            self::assertSame([], array_filter(array_keys($declarations), static fn(string $property) => str_starts_with(
                $property,
                'border-',
            )), $selector);
        }
        // Its keys: Envoi and Suite only
        self::assertSame(['SUITE', 'ENVOI'], BrowserPages::enabledKeys($html));
        // The whole input posted back as it came
        self::assertSame(BrowserPages::hiddenValues($page)['input'], BrowserPages::hiddenValues($html)['input']);
    }

    public function testAKeyAfterAResponseWithoutAContextSendsThePreviousOne(): void
    {
        // As the gateway, which keeps its context when a response's is empty (MiniPavi 1.6.1,
        // MiniPavi::processResponseFromService())
        $page = HtmlClients::page(new GatewayResponse(Vdt::text('Ici'), ''), [
            'key' => 'ENVOI',
            'context' => '{"route":"before"}',
        ]);

        $form = ['key' => 'SUITE'] + BrowserPages::hiddenValues($page);

        $exchange = HtmlClients::client()->exchange(
            HttpRequests::posting('Mozilla/5.0', [], $form),
            HtmlClients::SERVICE_URL,
        );

        self::assertEquals(new GatewayRequest(FunctionKey::Next, [], '{"route":"before"}'), $exchange->request());
    }

    public function testUnknownKeyIsAConnection(): void
    {
        self::assertSame(
            ConnectionCode::Connect,
            HtmlClients::client()
                ->exchange(HttpRequests::posting('Mozilla/5.0', [], ['key' => 'CNX']), HtmlClients::SERVICE_URL)
                ->request()
                ->key,
        );
    }

    public function testARequestItCouldntReadGetsABlankPageOfThisService(): void
    {
        $html = (string) HtmlClients::client()
            ->unreadable('http://services/Other/index.php')
            ->respond(new GatewayResponse(Vdt::line0('Erreur'), '{}'), new QueuedResponder())
            ->getBody();

        self::assertSame('http://services/Other/index.php', BrowserPages::title($html));
        self::assertStringContainsString('Erreur', BrowserPages::shownText($html));
        // No field: no page was posted
        self::assertSame([], BrowserPages::fields($html));
    }

    public function testConnectionIsRespondedToAtTheUrlItWasSentTo(): void
    {
        $html = (string) HtmlClients::client()
            ->exchange(HttpRequests::to('Mozilla/5.0', []), serviceUrl: 'http://services/Other/index.php')
            ->respond(new GatewayResponse(new Vdt(), '{}'), new QueuedResponder())
            ->getBody();

        self::assertSame('http://services/Other/index.php', BrowserPages::title($html));
    }

    public function testNavigatesTheService(): void
    {
        $routes = new RouterBuilder('home');
        $routes->addRoute('home', new CallbackController(NoParameters::class, static fn(
            Request $request,
        ) => $request->functionKey() === FunctionKey::Send
            ? new ChangePage('games')
            : new DisplayPage(Vdt::clearScreen()->append(Vdt::position(new Position(row: 1)), Vdt::text('HOME')))));
        $routes->addRoute(
            'games',
            new CallbackController(
                NoParameters::class,
                static fn(Request $request) => new DisplayPage(Vdt::clearScreen()->append(
                    Vdt::position(new Position(row: 1)),
                    Vdt::text('GAMES ' . $request->contentAsString()),
                )),
            ),
        );
        $router = $routes->build();
        $runner = new ServiceRunner(
            new Service(
                new Sessions(
                    new ContextSerializer($router, new HmacContextSigner(new SystemClock(), 'secret')),
                    $router,
                ),
                (new MessagesXmlParser())->defaults(),
                logger: new MemoryLogger(),
            ),
            HtmlClients::client(),
        );

        $home = (string) $runner->handle(HttpRequests::to('Mozilla/5.0', []))->getBody();
        self::assertStringContainsString('HOME', BrowserPages::shownText($home));

        // Envoi on the home page, with its hidden values
        $games = (string) $runner->handle(HttpRequests::posting('Mozilla/5.0', [], [
            'key' => 'ENVOI',
            'content' => ['2'],
        ] + BrowserPages::hiddenValues($home)))->getBody();

        self::assertStringContainsString('GAMES', BrowserPages::shownText($games));
        self::assertStringNotContainsString('HOME', BrowserPages::shownText($games));
    }

    public function testAKeyAfterConnectionsToTheServiceItselfPastTheLimitContinuesTheSession(): void
    {
        // Home connects to the service itself on Envoi, and again on each new connection that
        // makes: past the gateway's five calls in a row, the page waits for a key
        $routes = new RouterBuilder('home');
        $routes->addRoute('home', new CallbackController(NoParameters::class, static function (Request $request) {
            if ($request->connectionCode() === ConnectionCode::Connect) {
                return new DisplayPage(Vdt::text('HOME'));
            }
            if ($request->functionKey() === FunctionKey::Next) {
                return new DisplayPage(Vdt::text('NEXT'));
            }

            return RunCommand::connectTo(HtmlClients::SERVICE_URL, Vdt::text('BYE'));
        }));
        $router = $routes->build();
        $logger = new MemoryLogger();
        $runner = new ServiceRunner(
            new Service(
                new Sessions(
                    new ContextSerializer($router, new HmacContextSigner(new SystemClock(), 'secret')),
                    $router,
                ),
                (new MessagesXmlParser())->defaults(),
                logger: $logger,
            ),
            HtmlClients::client(),
        );
        $home = (string) $runner->handle(HttpRequests::to('Mozilla/5.0', []))->getBody();
        $calls = (string) $runner->handle(HttpRequests::posting('Mozilla/5.0', [], [
            'key' => 'ENVOI',
        ] + BrowserPages::hiddenValues($home)))->getBody();
        self::assertSame('HOME' . str_repeat('BYE', times: 6), trim(BrowserPages::shownText($calls)));

        // Suite with the context the gateway kept, home's: no error
        $next = (string) $runner->handle(HttpRequests::posting('Mozilla/5.0', [], [
            'key' => 'SUITE',
        ] + BrowserPages::hiddenValues($calls)))->getBody();

        // Drawn over the screen, as no response clears it
        self::assertSame('HOME' . str_repeat('BYE', times: 6) . 'NEXT', trim(BrowserPages::shownText($next)));
        self::assertSame([], array_filter($logger->records, static fn(array $record) => $record[0] !== 'info'));
    }
}
