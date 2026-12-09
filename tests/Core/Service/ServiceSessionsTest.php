<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Core\Service;

use MiniPaviService\Controller\ControllerState;
use MiniPaviService\Controller\Parameters\NoParameters;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response\ChangePage;
use MiniPaviService\Controller\Response\DisplayPage;
use MiniPaviService\Controller\Response\KeepingResponse;
use MiniPaviService\Core\Context\ContextSerializer;
use MiniPaviService\Core\Context\KeptRoute;
use MiniPaviService\Core\Context\Signing\ExpiredContextException;
use MiniPaviService\Core\Context\Signing\ForgedContextException;
use MiniPaviService\Core\Context\Signing\HmacContextSigner;
use MiniPaviService\Core\Context\Signing\SystemClock;
use MiniPaviService\Core\Context\UnreadableContextException;
use MiniPaviService\Core\RequestFlow;
use MiniPaviService\Core\RequestServer;
use MiniPaviService\Core\Routing\RouterBuilder;
use MiniPaviService\Core\Service;
use MiniPaviService\Core\Sessions;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\ConnectionCode;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Tests\Support\Context\FixedClock;
use MiniPaviService\Tests\Support\Service\RecordingService;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

/**
 * The service's sessions, as the gateway sees them (Service::handle()): connections,
 * disconnections and background calls, and the context each request comes back with
 */
#[CoversClass(NoParameters::class)]
#[CoversClass(ChangePage::class)]
#[CoversClass(DisplayPage::class)]
#[CoversClass(KeepingResponse::class)]
#[CoversClass(KeptRoute::class)]
#[CoversClass(RequestFlow::class)]
#[CoversClass(RequestServer::class)]
#[CoversClass(Service::class)]
#[CoversClass(Sessions::class)]
#[CoversClass(GatewayResponse::class)]
final class ServiceSessionsTest extends TestCase
{
    private RecordingService $service;

    protected function setUp(): void
    {
        $this->service = new RecordingService();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function contextsOfADisconnection(): iterable
    {
        yield 'none' => [''];
        yield 'invalid' => ['not a context'];
        yield 'valid' => ['{"route":"directory","states":{},"parameters":{}}'];
    }

    #[DataProvider('contextsOfADisconnection')]
    public function testDisconnectionDoesNotReadTheContext(string $context): void
    {
        self::assertNull($this->service->handle(new GatewayRequest(ConnectionCode::Disconnect, [], $context)));
        self::assertSame([], $this->service->requests());
        // Nothing went wrong
        self::assertSame([[LogLevel::INFO, 'Disconnection', []]], $this->service->logger->records);
    }

    #[DataProvider('contextsOfADisconnection')]
    public function testBackgroundCallGetsNoResponseNorReadsTheContext(string $context): void
    {
        self::assertNull($this->service->handle(new GatewayRequest(ConnectionCode::BackgroundCall, [], $context)));
        self::assertSame([], $this->service->requests());
        self::assertSame([LogLevel::INFO], $this->service->levels());
    }

    public function testBackgroundCallIsLoggedWithItsCode(): void
    {
        $this->service->handle(new GatewayRequest(ConnectionCode::BackgroundCall));

        self::assertSame(
            [[LogLevel::INFO, 'Background call, not responded to', ['fctn' => 'BGCALL-WM-']]],
            $this->service->logger->records,
        );
    }

    public function testContextsOfConnectionsAndBackgroundCallsArentChecked(): void
    {
        // Their context isn't read: a service signing its contexts doesn't refuse it
        $router = $this->service->router();
        $service = new Service(
            new Sessions(new ContextSerializer($router, new HmacContextSigner(new SystemClock(), 'secret')), $router),
            (new MessagesXmlParser())->defaults(),
            logger: $this->service->logger,
        );

        self::assertSame(
            'menu',
            RecordingService::contentOf($service->handle(new GatewayRequest(ConnectionCode::Connect, [], 'forged'))),
        );
        self::assertNull($service->handle(new GatewayRequest(ConnectionCode::BackgroundCall, [], 'forged')));
        self::assertSame([LogLevel::INFO, LogLevel::INFO], $this->service->levels());
    }

    public function testForgedContextIsAnError(): void
    {
        $router = $this->service->router();
        $service = new Service(
            new Sessions(new ContextSerializer($router, new HmacContextSigner(new SystemClock(), 'secret')), $router),
            (new MessagesXmlParser())->defaults(),
            logger: $this->service->logger,
        );

        $response = $service->handle(
            new GatewayRequest(FunctionKey::Send, [], '{"route":"directory","states":{},"parameters":{}}'),
        );

        self::assertStringContainsString(RecordingService::errorMessage(), RecordingService::line0($response));
        self::assertInstanceOf(ForgedContextException::class, $this->service->error());
        // Not started again at the default route: no controller ran
        self::assertSame([], $this->service->requests());
    }

    public function testExpiredContextIsAnError(): void
    {
        // Signed by the service, sent back a second after its lifetime
        $clock = new FixedClock();
        $context = (new HmacContextSigner($clock, 'secret', lifetime: 60))->sign(
            '{"route":"directory","states":{},"parameters":{}}',
        );
        $router = $this->service->router();
        $service = new Service(
            new Sessions(
                new ContextSerializer($router, new HmacContextSigner($clock->later(61), 'secret', lifetime: 60)),
                $router,
            ),
            (new MessagesXmlParser())->defaults(),
            logger: $this->service->logger,
        );

        $response = $service->handle(new GatewayRequest(FunctionKey::Send, [], $context));

        self::assertStringContainsString(RecordingService::errorMessage(), RecordingService::line0($response));
        self::assertSame([LogLevel::ERROR], $this->service->levels());
        self::assertInstanceOf(ExpiredContextException::class, $this->service->error());
        // Not started again at the default route: no controller ran
        self::assertSame([], $this->service->requests());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableContexts(): iterable
    {
        yield 'missing' => [''];
        yield 'not JSON' => ['not a context'];
        yield 'not a JSON object' => ['"directory"'];
    }

    #[DataProvider('unreadableContexts')]
    public function testUnreadableContextIsAnError(string $context): void
    {
        $response = $this->service->handle(new GatewayRequest(FunctionKey::Send, [], $context));

        self::assertStringContainsString(RecordingService::errorMessage(), RecordingService::line0($response));
        self::assertSame([LogLevel::ERROR], $this->service->levels());
        self::assertInstanceOf(UnreadableContextException::class, $this->service->error());
        // Not started again at the default route: no controller ran
        self::assertSame([], $this->service->requests());
    }

    /**
     * @return iterable<string, array{ConnectionCode}>
     */
    public static function connections(): iterable
    {
        yield 'new connection' => [ConnectionCode::Connect];
        yield 'connection from another service' => [ConnectionCode::DirectConnect];
    }

    #[DataProvider('connections')]
    public function testConnectionStartsAtTheDefaultRoute(ConnectionCode $code): void
    {
        self::assertSame(
            'menu',
            RecordingService::contentOf($this->service->handle(
                new GatewayRequest($code, ['typed before'], 'not a context'),
            )),
        );
        // A new session: at init, and without what was typed before
        $menu = $this->service->lastRequest('menu');
        self::assertSame(ControllerState::Init, $menu->state);
        self::assertSame([$code, []], [$menu->key, $menu->content]);
        self::assertSame([[LogLevel::INFO, 'Connection', ['fctn' => $code->value]]], $this->service->logger->records);
    }

    public function testAKeyTheFrameworkDoesntKnowContinuesTheSession(): void
    {
        $directory = $this->service->press($this->service->connect(), key: FunctionKey::Send);

        // E.g. DIRECT, after a CallMode::Direct call (GatewayRequest::keyOf())
        self::assertSame(
            'code 36',
            RecordingService::contentOf($this->service->handle(
                new GatewayRequest(null, ['36'], $directory->context, $this->service->terminal),
            )),
        );
        self::assertSame([null, ['36']], [
            $this->service->lastRequest('directory')->key,
            $this->service->lastRequest('directory')->content,
        ]);
    }

    public function testKeyRunsTheControllerTheUserIsAt(): void
    {
        $directory = $this->service->press($this->service->connect(), key: FunctionKey::Send);

        self::assertSame(
            'code 3615',
            RecordingService::contentOf($this->service->press(
                $directory,
                key: FunctionKey::Send,
                content: [
                    '36',
                    '15',
                ],
            )),
        );
    }

    public function testUnknownRouteStartsAgainAtTheDefaultRoute(): void
    {
        // A context of a previous version of the service, at a route removed since
        $routes = new RouterBuilder('removed');
        $routes->addRoute('removed', $this->service->controller(
            'removed',
            NoParameters::class,
            static fn(Request $request) => new DisplayPage(new Vdt('removed')),
        ));
        $previous = $routes->build();
        $context =
            (new Service(
                new Sessions(new ContextSerializer($previous), $previous),
                (new MessagesXmlParser())->defaults(),
            ))->handle(new GatewayRequest(ConnectionCode::Connect, terminal: $this->service->terminal))->context ?? '';

        $response = $this->service->handle(
            new GatewayRequest(FunctionKey::Send, ['1'], $context, $this->service->terminal),
        );

        self::assertSame('menu', RecordingService::contentOf($response));
        // As a new connection: the input was for a screen that doesn't exist any more
        $menu = $this->service->lastRequest('menu');
        self::assertSame(ControllerState::Init, $menu->state);
        self::assertSame([null, []], [$menu->key, $menu->content]);
        self::assertSame(
            [[
                LogLevel::WARNING,
                'Unknown route in the context, starting again at the default route',
                ['route' => 'removed'],
            ]],
            $this->service->logger->records,
        );
    }
}
