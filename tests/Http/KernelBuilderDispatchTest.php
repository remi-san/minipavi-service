<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Http;

use MiniPaviService\Core\Context\Signing\HmacContextSigner;
use MiniPaviService\Core\Context\Signing\SystemClock;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Http\Dispatch\ConditionalRequestHandler;
use MiniPaviService\Http\Dispatch\FromMiniPaviGateway;
use MiniPaviService\Http\Dispatch\QueryParameterEquals;
use MiniPaviService\Http\Emulator\EmulatorConfig;
use MiniPaviService\Http\GivenClient;
use MiniPaviService\Http\HandlerWiring;
use MiniPaviService\Http\KernelBuilder;
use MiniPaviService\Http\KeyContextSigning;
use MiniPaviService\Http\NoContextSigning;
use MiniPaviService\Http\ServiceClient;
use MiniPaviService\Http\ServiceWiring;
use MiniPaviService\Http\WiredService;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\ConnectionCode;
use MiniPaviService\Tests\Support\Http\HomeKernels;
use MiniPaviService\Tests\Support\Http\MemoryClient;
use MiniPaviService\Tests\Support\Http\MemoryLogger;
use MiniPaviService\Tests\Support\Http\RecordingHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

/**
 * Where the Kernel built sends each request: the browsers to the HTML view or to the emulator,
 * the gateway's to its client, and those of the handlers and clients the service gives
 */
#[CoversClass(HandlerWiring::class)]
#[CoversClass(KernelBuilder::class)]
#[CoversClass(KeyContextSigning::class)]
#[CoversClass(NoContextSigning::class)]
#[CoversClass(ServiceWiring::class)]
#[CoversClass(WiredService::class)]
final class KernelBuilderDispatchTest extends TestCase
{
    private KernelBuilder $builder;

    protected function setUp(): void
    {
        $this->builder = HomeKernels::builder();
    }

    public function testBrowsersAskingWebGetTheServiceWithASignedContext(): void
    {
        $html = (string) HomeKernels::serve(
            $this->builder->withContextKey('secret'),
            query: '',
            path: 'web',
        )->getBody();

        $context = [];
        preg_match('#name="context" value="([^"]*)"#', $html, $context);
        self::assertSame(
            HomeKernels::HOME_CONTEXT,
            (new HmacContextSigner(new SystemClock(), 'secret'))->verify(html_entity_decode($context[1] ?? '')),
        );
        // The page's title is the service's URL, from the request
        self::assertStringContainsString('<title>http://example.org/Svc/index.php', $html);
    }

    /**
     * As PHP's built-in server (php -S) gives it: the path after the script, as PATH_INFO, and
     * in PHP_SELF
     */
    public function testBrowsersAskingWebAsAPathAfterTheScriptGetTheService(): void
    {
        $response = HomeKernels::serve(
            $this->builder->withContextKey('secret'),
            query: 'route=games',
            path: 'web',
            server: [
                'PHP_SELF' => '/Svc/index.php/web',
                'PATH_INFO' => '/web',
            ],
        );
        $html = (string) $response->getBody();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<title>http://example.org/Svc/index.php</title>', $html);
        // The page posts back where it is: /Svc/web, its query kept
        self::assertStringContainsString('<form method="post" class="page">', $html);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function notTheHtmlView(): iterable
    {
        // The query of the HTML view before /web
        yield 'web=true' => ['', 'web=true'];
        yield 'web in another folder' => ['a/web', ''];
        yield 'web after the script' => ['index.php/web', ''];
        yield 'a page of web' => ['web/page', ''];
    }

    #[DataProvider('notTheHtmlView')]
    public function testOtherPathsAreNotTheHtmlView(string $path, string $query): void
    {
        $response = HomeKernels::serve($this->builder->withContextKey('secret'), query: $query, path: $path);

        self::assertSame(302, $response->getStatusCode());
    }

    public function testOtherBrowsersAreSentToTheEmulator(): void
    {
        $response = HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withEmulator(new EmulatorConfig('http://localhost:8081/', 'ws://localhost:8182/', 'services')),
            query: '',
        );

        self::assertSame(302, $response->getStatusCode());
        self::assertStringStartsWith('http://localhost:8081/', $response->getHeaderLine('Location'));
        self::assertSame('', (string) $response->getBody());
    }

    public function testTheEmulatorLastGivenIsUsed(): void
    {
        $response = HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withEmulator(new EmulatorConfig('http://first:8081/', 'ws://first:8182/', 'services'))
                ->withEmulator(new EmulatorConfig('http://second:8081/', 'ws://second:8182/', 'services')),
            query: '',
        );

        self::assertStringStartsWith('http://second:8081/', $response->getHeaderLine('Location'));
    }

    public function testHandlersOfTheServiceAreTriedFirst(): void
    {
        $api = new RecordingHandler('api');

        $page = (string) HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withHandler(new ConditionalRequestHandler('api', new QueryParameterEquals('web', 'true'), $api)),
            query: 'web=true',
        )->getBody();

        self::assertSame('api', $page);
        self::assertCount(1, $api->requests);
    }

    public function testEveryHandlerGivenIsKept(): void
    {
        $page = (string) HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withHandler(
                    new ConditionalRequestHandler(
                        'first',
                        new QueryParameterEquals('api', 'first'),
                        new RecordingHandler('first'),
                    ),
                )
                ->withHandler(
                    new ConditionalRequestHandler(
                        'second',
                        new QueryParameterEquals('api', 'second'),
                        new RecordingHandler('second'),
                    ),
                ),
            query: 'api=first',
        )->getBody();

        self::assertSame('first', $page);
    }

    /**
     * In a separate process: the gateway's client (MiniPaviCli) reads the request's User-Agent
     * and body from the globals itself
     */
    #[RunInSeparateProcess]
    public function testTheGatewaysRequestsGoToTheGatewaysClient(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = 'MiniPAVI';
        $logger = new MemoryLogger();

        HomeKernels::serve(
            $this->builder->withContextKey('secret')->withLogger($logger),
            query: '',
            userAgent: 'MiniPAVI',
        );

        self::assertContains([LogLevel::DEBUG, 'Request dispatched', ['handler' => 'gateway']], $logger->records);
    }

    public function testAClientOfTheServiceRunsIt(): void
    {
        $page = (string) HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withClient(
                    new ServiceClient(
                        'api',
                        new QueryParameterEquals('api', 'true'),
                        new GivenClient(new MemoryClient(new GatewayRequest(ConnectionCode::Connect))),
                    ),
                ),
            query: 'api=true',
        )->getBody();

        self::assertStringContainsString('HOME', $page);
    }

    /**
     * The framework's clients come before the service's: a service's client for the requests
     * of one of them only gets them by taking its name
     */
    public function testAClientNamedLikeAnotherReplacesItInItsPlace(): void
    {
        $other = new MemoryClient(new GatewayRequest(ConnectionCode::Connect));
        $replacing = new MemoryClient(new GatewayRequest(ConnectionCode::Connect));

        HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withClient(
                    new ServiceClient('other', new QueryParameterEquals('web', 'true'), new GivenClient($other)),
                )
                ->withClient(
                    new ServiceClient('web', new QueryParameterEquals('web', 'true'), new GivenClient($replacing)),
                ),
            query: 'web=true',
        );

        self::assertCount(1, $replacing->responded);
        self::assertSame([], $other->responded);
    }

    public function testAClientNamedGatewayReplacesTheGatewaysClient(): void
    {
        $gateway = new MemoryClient(new GatewayRequest(ConnectionCode::Connect));

        HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withClient(new ServiceClient('gateway', new FromMiniPaviGateway(), new GivenClient($gateway))),
            query: '',
            userAgent: 'MiniPAVI',
        );

        self::assertCount(1, $gateway->responded);
    }

    /**
     * A name PHP would take as an integer key
     */
    public function testAClientNamedLikeANumberReplacesTheOneOfThatName(): void
    {
        $first = new MemoryClient(new GatewayRequest(ConnectionCode::Connect));
        $second = new MemoryClient(new GatewayRequest(ConnectionCode::Connect));

        HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withClient(new ServiceClient('1', new QueryParameterEquals('api', 'true'), new GivenClient($first)))
                ->withClient(new ServiceClient('1', new QueryParameterEquals('api', 'true'), new GivenClient($second))),
            query: 'api=true',
        );

        self::assertCount(1, $second->responded);
        self::assertSame([], $first->responded);
    }

    /**
     * Neither its pages nor their font: browsers asking for them are sent to the emulator
     *
     * @return iterable<string, array{string}>
     */
    public static function theWebClientsPaths(): iterable
    {
        yield 'its pages' => ['web'];
        yield 'their font' => ['fonts/Minitel.ttf'];
    }

    #[DataProvider('theWebClientsPaths')]
    public function testWithoutTheWebClientBrowsersAreSentToTheEmulator(string $path): void
    {
        $response = HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withEmulator(new EmulatorConfig('http://localhost:8081/', 'ws://localhost:8182/', 'services'))
                ->withoutClient('web'),
            query: '',
            path: $path,
        );

        self::assertSame(302, $response->getStatusCode());
        self::assertStringStartsWith('http://localhost:8081/', $response->getHeaderLine('Location'));
    }

    /**
     * In a separate process: the gateway's client (MiniPaviCli) reads the request's User-Agent
     * and body from the globals itself
     */
    #[RunInSeparateProcess]
    public function testWithoutTheWebClientTheGatewaysRequestsStillGoToTheGatewaysClient(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = 'MiniPAVI';
        $logger = new MemoryLogger();

        HomeKernels::serve(
            $this->builder->withContextKey('secret')->withLogger($logger)->withoutClient('web'),
            query: '',
            userAgent: 'MiniPAVI',
        );

        self::assertContains([LogLevel::DEBUG, 'Request dispatched', ['handler' => 'gateway']], $logger->records);
    }

    public function testAClientOfTheServiceCanBeTakenOutAgain(): void
    {
        $api = new MemoryClient(new GatewayRequest(ConnectionCode::Connect));

        $response = HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withClient(new ServiceClient('api', new QueryParameterEquals('api', 'true'), new GivenClient($api)))
                ->withoutClient('api'),
            query: 'api=true',
        );

        self::assertSame(302, $response->getStatusCode());
        self::assertSame([], $api->responded);
    }

    /**
     * A name PHP would take as an integer key
     */
    public function testAClientNamedLikeANumberCanBeTakenOut(): void
    {
        $api = new MemoryClient(new GatewayRequest(ConnectionCode::Connect));

        $response = HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withClient(new ServiceClient('1', new QueryParameterEquals('api', 'true'), new GivenClient($api)))
                ->withoutClient('1'),
            query: 'api=true',
        );

        self::assertSame(302, $response->getStatusCode());
        self::assertSame([], $api->responded);
    }

    /**
     * Its place is kept no more: given again, it is tried after the others
     */
    public function testAClientTakenOutAndGivenAgainIsTriedLast(): void
    {
        $web = new MemoryClient(new GatewayRequest(ConnectionCode::Connect));
        $other = new MemoryClient(new GatewayRequest(ConnectionCode::Connect));

        HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withoutClient('web')
                ->withClient(
                    new ServiceClient('other', new QueryParameterEquals('web', 'true'), new GivenClient($other)),
                )
                ->withClient(new ServiceClient('web', new QueryParameterEquals('web', 'true'), new GivenClient($web))),
            query: 'web=true',
        );

        self::assertCount(1, $other->responded);
        self::assertSame([], $web->responded);
    }

    /**
     * Rather than leave it served, e.g. for a misspelt name
     */
    public function testTakingOutAClientNotGivenThrows(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('No client named Web to take out; the clients are gateway, web');

        $this->builder->withoutClient('Web');
    }

    public function testTakingOutAClientWhenNoneIsLeftThrows(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('No client named web to take out; there are no clients');

        $this->builder->withoutClient('gateway')->withoutClient('web')->withoutClient('web');
    }
}
